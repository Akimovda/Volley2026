<?php

namespace Tests\Feature;

use App\Models\EventTeam;
use App\Models\EventTeamMember;
use App\Models\MinorLevelHold;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\MinorLevelHoldService;
use App\Services\PlayerRatingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BuildsGameEvents;
use Tests\Support\PgsqlTestCase;

/** Подростки с неподтверждённым уровнем >3.49: запись «на подтверждении организатора», решения, напоминания, запрос после мероприятия. */
class MinorLevelHoldTest extends PgsqlTestCase
{
    use BuildsGameEvents;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rating.minor_hold_enabled' => true]);
    }

    private function teen(array $a = []): User
    {
        return $this->makeUser(array_merge([
            'phone' => '+7999' . random_int(1000000, 9999999), 'profile_completed_at' => now(),
            'birth_date' => now()->subYears(15)->toDateString(),
            'classic_rating' => 4.50, 'classic_level' => 6, 'classic_rating_games' => 0, 'classic_rating_source' => 'self',
        ], $a));
    }

    private function notes(int $userId, string $type)
    {
        return UserNotification::query()->where('user_id', $userId)->where('type', $type)->get();
    }

    public function test_registration_goes_on_hold_and_organizer_is_asked(): void
    {
        $occ = $this->classic42();
        $teen = $this->teen();
        $staff = $this->makeUser();
        DB::table('organizer_staff')->insert(['organizer_id' => $this->organizer()->id, 'staff_user_id' => $staff->id, 'created_at' => now(), 'updated_at' => now()]);

        $reg = $this->seatDirect($occ, null, $teen);

        $hold = MinorLevelHold::query()->where('registration_id', $reg->id)->first();
        $this->assertNotNull($hold);
        $this->assertSame('held', $hold->status);
        $this->assertSame($this->organizer()->id, (int) $hold->organizer_id);
        $this->assertCount(1, $this->notes($this->organizer()->id, 'minor_hold_request'));
        $this->assertCount(1, $this->notes($staff->id, 'minor_hold_request'));
        $this->assertTrue($this->isActive($occ, $teen), 'место держится');
        $this->assertTrue(MinorLevelHoldService::isUserHeld($teen->id, $occ->event_id, $occ->id));
        $this->assertTrue(PlayerRatingService::rating($teen, 'classic') > 3.49);
        $this->assertNull($teen->fresh()->classic_rating_confirmed_at, 'уровень НЕ подтверждается');
    }

    public function test_no_hold_for_adult_confirmed_teen_low_level_organizer_added_or_flag_off(): void
    {
        $occ = $this->classic42();
        $adult = $this->makeUser(['birth_date' => now()->subYears(30)->toDateString(), 'classic_rating' => 5.0, 'classic_level' => 7]);
        $low = $this->teen(['classic_rating' => 3.00, 'classic_level' => 4]);
        $conf = $this->teen(['classic_rating_confirmed_at' => now(), 'classic_rating_confirmed_by' => $this->organizer()->id, 'classic_rating_confirmed_value' => 4.50]);
        foreach ([$adult, $low, $conf] as $u) {
            $this->seatDirect($occ, null, $u);
        }
        $this->assertSame(0, MinorLevelHold::query()->count());

        // организатор добавил сам — решение принято
        $t = $this->teen();
        $this->actingAs($this->organizer());
        $this->seatDirect($occ, null, $t);
        $this->assertSame(0, MinorLevelHold::query()->count());
        auth()->logout();

        config(['rating.minor_hold_enabled' => false]);
        $this->seatDirect($occ, null, $this->teen());
        $this->assertSame(0, MinorLevelHold::query()->count());
    }

    public function test_allow_covers_next_events_of_same_organizer_without_asking_again_and_keeps_level_unconfirmed(): void
    {
        $teen = $this->teen();
        $occ1 = $this->classic42();
        $h1 = MinorLevelHold::query()->where('registration_id', $this->seatDirect($occ1, null, $teen)->id)->first();

        $this->actingAs($this->organizer());
        app(MinorLevelHoldService::class)->allow($h1, $this->organizer());
        $this->assertSame('allowed', $h1->fresh()->status);
        $this->assertCount(1, $this->notes($teen->id, 'minor_hold_allowed'));

        $occ2 = $this->classic42();
        auth()->logout();
        $reg2 = $this->seatDirect($occ2, null, $teen);
        $h2 = MinorLevelHold::query()->where('registration_id', $reg2->id)->first();
        $this->assertSame('auto', $h2->status);
        $this->assertCount(1, $this->notes($this->organizer()->id, 'minor_hold_request'), 'повторно не спрашиваем');
        $this->assertNull($teen->fresh()->classic_rating_confirmed_at);

        // другой организатор — спрашиваем заново
        $other = $this->makeUser(['role' => 'organizer']);
        $prev = $this->organizer;
        $this->organizer = $other;
        $occ3 = $this->classic42();
        $this->organizer = $prev;
        $h3 = MinorLevelHold::query()->where('registration_id', $this->seatDirect($occ3, null, $teen)->id)->first();
        $this->assertSame('held', $h3->status);
        $this->assertCount(1, $this->notes($other->id, 'minor_hold_request'));
    }

    public function test_reject_removes_registration_frees_place_and_notifies_player_gently(): void
    {
        $occ = $this->classic42();
        $teen = $this->teen();
        $reg = $this->seatDirect($occ, null, $teen);
        $hold = MinorLevelHold::query()->where('registration_id', $reg->id)->first();

        app(MinorLevelHoldService::class)->reject($hold, $this->organizer());

        $this->assertSame('rejected', $hold->fresh()->status);
        $this->assertFalse($this->isActive($occ, $teen));
        $n = $this->notes($teen->id, 'minor_hold_rejected')->first();
        $this->assertNotNull($n);
        $this->assertStringContainsString('/events', (string) ($n->payload['button_url'] ?? ''));
        $this->assertStringContainsString('direction=classic', (string) ($n->payload['button_url'] ?? ''));
    }

    public function test_only_deciders_can_decide(): void
    {
        $occ = $this->classic42();
        $hold = MinorLevelHold::query()->where('registration_id', $this->seatDirect($occ, null, $this->teen())->id)->first();
        $stranger = $this->makeUser(['role' => 'organizer']);

        $this->actingAs($stranger)->post(route('org.minors.hold_allow', $hold))->assertForbidden();
        $this->actingAs($stranger)->post(route('org.minors.hold_reject', $hold))->assertForbidden();
        $this->assertSame('held', $hold->fresh()->status);

        $this->actingAs($this->organizer())->get(route('org.minors'))->assertOk()->assertSee('Разрешить');
        $this->actingAs($this->organizer())->post(route('org.minors.hold_allow', $hold))->assertRedirect();
        $this->assertSame('allowed', $hold->fresh()->status);
    }

    public function test_team_registration_is_held_and_reject_removes_member(): void
    {
        $occ = $this->makeGame('beach', ['format' => 'tournament']);
        $cap = $this->makeUser(['birth_date' => now()->subYears(30)->toDateString()]);
        $teen = $this->teen(['beach_rating' => 4.50, 'beach_level' => 6, 'beach_rating_games' => 0, 'beach_rating_source' => 'self', 'classic_rating' => null, 'classic_level' => null]);
        $team = EventTeam::query()->forceCreate(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'captain_user_id' => $cap->id,
            'name' => 'Пара', 'team_kind' => 'beach_pair', 'status' => 'draft', 'invite_code' => 'T' . Str::random(8)]);
        EventTeamMember::query()->forceCreate(['event_team_id' => $team->id, 'user_id' => $cap->id, 'team_role' => 'captain', 'confirmation_status' => 'confirmed', 'position_order' => 1]);
        $m = EventTeamMember::query()->forceCreate(['event_team_id' => $team->id, 'user_id' => $teen->id, 'team_role' => 'player', 'confirmation_status' => 'confirmed', 'position_order' => 2]);

        $hold = MinorLevelHold::query()->where('team_member_id', $m->id)->first();
        $this->assertNotNull($hold);
        $this->assertSame('beach', $hold->direction);
        $this->assertSame('held', $hold->status);
        $this->assertCount(1, $this->notes($this->organizer()->id, 'minor_hold_request'));
        $this->assertSame(0, MinorLevelHold::query()->where('user_id', $cap->id)->count());

        app(MinorLevelHoldService::class)->reject($hold, $this->organizer());
        $this->assertNull(EventTeamMember::query()->find($m->id));
        $this->assertSame('rejected', $hold->fresh()->status);
    }

    public function test_reminders_24h_and_3h_are_sent_once_and_registration_is_not_removed(): void
    {
        $occ = $this->classic42();
        $teen = $this->teen();
        $reg = $this->seatDirect($occ, null, $teen);
        $hold = MinorLevelHold::query()->where('registration_id', $reg->id)->first();
        $svc = app(MinorLevelHoldService::class);

        $hold->forceFill(['starts_at' => now('UTC')->addHours(30)])->save();
        $this->assertSame(0, $svc->remind());

        $hold->forceFill(['starts_at' => now('UTC')->addHours(20)])->save();
        $this->assertSame(1, $svc->remind());
        $this->assertSame(0, $svc->remind(), 'повтор за 24 ч не шлём');
        $this->assertCount(1, $this->notes($this->organizer()->id, 'minor_hold_reminder'));

        $hold->forceFill(['starts_at' => now('UTC')->addHours(2)])->save();
        $this->assertSame(1, $svc->remind());
        $this->assertSame(0, $svc->remind());
        $this->assertCount(2, $this->notes($this->organizer()->id, 'minor_hold_reminder'));

        // решения нет — запись остаётся, автоматически не снимается
        $this->assertSame('held', $hold->fresh()->status);
        $this->assertTrue($this->isActive($occ, $teen));
    }

    public function test_review_request_after_event_then_one_reminder_after_3_days_and_stops_after_confirm(): void
    {
        $occ = $this->classic42();
        $teen = $this->teen();
        $hold = MinorLevelHold::query()->where('registration_id', $this->seatDirect($occ, null, $teen)->id)->first();
        $svc = app(MinorLevelHoldService::class);
        $svc->allow($hold, $this->organizer());

        $hold->forceFill(['starts_at' => now('UTC')->addHour()])->save();
        $this->assertSame(0, $svc->reviews(), 'до конца мероприятия — рано');

        $hold->forceFill(['starts_at' => now('UTC')->subHours(5)])->save();
        $this->assertSame(1, $svc->reviews());
        $this->assertSame(0, $svc->reviews());
        $this->assertCount(1, $this->notes($this->organizer()->id, 'minor_level_review'));

        // через 3 дня — одно напоминание
        $this->assertSame(1, $svc->reviews(now('UTC')->addDays(3)->addMinute()));
        $this->assertSame(0, $svc->reviews(now('UTC')->addDays(7)));
        $this->assertCount(2, $this->notes($this->organizer()->id, 'minor_level_review'));

        // после подтверждения уровня запрос больше не напоминается
        auth()->logout();
        $occ2 = $this->classic42();
        $t2 = $this->teen();
        $h2 = MinorLevelHold::query()->where('registration_id', $this->seatDirect($occ2, null, $t2)->id)->first();
        $svc->allow($h2, $this->organizer());
        $h2->forceFill(['starts_at' => now('UTC')->subHours(5)])->save();
        $svc->reviews();
        $h2->refresh();
        $this->assertNotNull($h2->review_asked_at);
        DB::table('users')->where('id', $t2->id)->update(['classic_rating_confirmed_at' => now(), 'classic_rating_confirmed_by' => $this->organizer()->id, 'classic_rating_confirmed_value' => 4.50]);
        $before = $this->notes($this->organizer()->id, 'minor_level_review')->count();
        $svc->reviews(now('UTC')->addDays(4));
        $this->assertSame($before, $this->notes($this->organizer()->id, 'minor_level_review')->count());
    }

    public function test_cancel_by_player_withdraws_hold(): void
    {
        $occ = $this->classic42();
        $reg = $this->seatDirect($occ, null, $this->teen());
        $this->cancelReg($reg);
        $this->assertSame('withdrawn', MinorLevelHold::query()->where('registration_id', $reg->id)->value('status'));
    }

    public function test_real_http_join_path_creates_hold_for_event_without_rating_range(): void
    {
        $occ = $this->classic42();
        $teen = $this->teen();
        $this->joinHttp($teen, $occ, 'outside');
        $this->assertTrue($this->isActive($occ, $teen), 'запись оформлена');
        $hold = MinorLevelHold::query()->where('user_id', $teen->id)->first();
        $this->assertNotNull($hold, 'и без диапазона рейтинга организатор получает запрос');
        $this->assertSame('held', $hold->status);
    }
}
