<?php

namespace Tests\Feature;

use App\Models\EventOccurrence;
use App\Models\EventTeam;
use App\Models\EventTeamMember;
use App\Models\OrganizerMinorApproval as A;
use App\Models\User;
use App\Services\EventRegistrationGuard;
use App\Services\MinorsAccessService;
use App\Services\PlayerRatingService as P;
use App\Services\TournamentTeamService;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/**
 * Этап 3: допуск мероприятий по диапазону рейтинга, лимит суммы, подростки на взрослых мероприятиях.
 */
class Stage3RatingAdmissionTest extends PgsqlTestCase
{
    private function range(EventOccurrence $occ, ?float $min, ?float $max, string $dir = 'classic'): EventOccurrence
    {
        $occ->event->forceFill([$dir . '_rating_min' => $min, $dir . '_rating_max' => $max])->save();

        return $occ->fresh(['event.gameSettings']);
    }

    private function rated(float $r, string $dir = 'classic', array $attrs = []): User
    {
        $u = $this->makeUser($attrs + ['birth_date' => now()->subYears(30)->toDateString()]);
        P::set($u, $dir, $r, 'organizer', $this->ratingActor());

        return $u->fresh();
    }

    private function ok(User $u, EventOccurrence $occ): object
    {
        return app(EventRegistrationGuard::class)->quickCheck($u->fresh(), $occ->fresh(['event.gameSettings']));
    }

    public function test_admission_on_boundaries(): void
    {
        $occ = $this->range($this->classic42(), 3.50, 4.99);
        $this->assertSame('level_too_low', $this->ok($this->rated(3.49), $occ)->code);
        $this->assertTrue($this->ok($this->rated(3.50), $occ)->allowed);
        $this->assertTrue($this->ok($this->rated(4.99), $occ)->allowed);
        $this->assertSame('level_too_high', $this->ok($this->rated(5.00), $occ)->code);
    }

    public function test_occurrence_overrides_event_range(): void
    {
        $occ = $this->range($this->classic42(), 3.50, 4.99);
        $occ->forceFill(['classic_rating_min' => 5.0, 'classic_rating_max' => 5.99])->save();
        $occ = $occ->fresh(['event.gameSettings']);
        $this->assertTrue($this->ok($this->rated(5.2), $occ)->allowed);
        $this->assertFalse($this->ok($this->rated(4.0), $occ)->allowed);
    }

    public function test_child_event_has_no_level_restriction(): void
    {
        $occ = $this->classic42();
        $occ->event->forceFill(['age_policy' => 'child', 'child_age_min' => 6, 'child_age_max' => 17])->save();
        $kid = $this->makeUser(['birth_date' => now()->subYears(12)->toDateString()]);
        P::set($kid, 'classic', 6.0, 'organizer', $this->ratingActor());
        $this->assertTrue($this->ok($kid, $occ)->allowed, 'уровни в детских мероприятиях не режутся');
    }

    public function test_teen_unconfirmed_gets_pending_message_then_confirmation_passes(): void
    {
        $occ = $this->range($this->classic42(), 4.00, 5.00);
        $teen = $this->makeUser(['birth_date' => now()->subYears(16)->toDateString()]);
        P::set($teen, 'classic', 4.5, 'self', $teen);
        $r = $this->ok($teen, $occ);
        $this->assertFalse($r->allowed);
        $this->assertSame('level_pending', $r->code);
        $this->assertStringContainsString('подтверждени', $r->message);

        P::confirm($teen->fresh(), 'classic', $this->ratingActor());
        $this->assertTrue($this->ok($teen, $occ)->allowed);
    }

    // ───────── подростки на взрослых мероприятиях ─────────

    private function adultEvent(string $policy = 'approval'): EventOccurrence
    {
        $occ = $this->range($this->classic42(), 3.50, 4.99);
        $occ->event->forceFill(['age_policy' => 'adult', 'minors_policy' => $policy])->save();

        return $occ->fresh(['event.gameSettings']);
    }

    private function teen(float $r = 4.0): User
    {
        $t = $this->makeUser(['birth_date' => now()->subYears(16)->toDateString()]);
        P::set($t, 'classic', $r, 'self', $t);
        $t->forceFill(['classic_rating_games' => 5])->save(); // 5+ матчей: проверяем подростковую логику, не допуск по надёжной силе

        return $t->fresh();
    }

    public function test_strict_refuses_teen(): void
    {
        $occ = $this->adultEvent('strict');
        $r = $this->ok($this->teen(), $occ);
        $this->assertFalse($r->allowed);
        $this->assertSame('age_blocked', $r->code);
    }

    public function test_approval_flow_request_throttle_approve_reject_revoke(): void
    {
        $occ = $this->adultEvent();
        $svc = app(MinorsAccessService::class);
        $teen = $this->teen(4.0);
        $org = $this->organizer();

        // quickCheck без побочных эффектов: кнопка активна, запрос не создан
        $this->assertSame('minor_request', $this->ok($teen, $occ)->code);
        $this->assertSame(0, A::count());

        $res = $svc->evaluate($teen, $occ->event, $occ, true);
        $this->assertSame(MinorsAccessService::REQUEST_NEEDED, $res['status']);
        $this->assertSame(1, A::where('status', 'pending')->count());
        $n1 = DB::table('user_notifications')->where('user_id', $org->id)->where('type', 'minor_access_requested')->count();
        $this->assertSame(1, $n1);

        // повтор в пределах 24 ч — без нового уведомления
        $again = $svc->evaluate($teen, $occ->event, $occ, true);
        $this->assertSame(MinorsAccessService::PENDING, $again['status']);
        $this->assertSame($n1, DB::table('user_notifications')->where('user_id', $org->id)->where('type', 'minor_access_requested')->count());

        // место не занято
        $this->assertSame(0, DB::table('event_registrations')->where('user_id', $teen->id)->count());

        // одобрение: уровень подтверждён, запись проходит на ЛЮБОЕ взрослое мероприятие организатора
        $ap = A::first();
        DB::table('users')->where('id', $org->id)->update(['can_adjust_rating' => true]);   // подтверждение уровня — только при праве
        $svc->approve($ap, $org->fresh());
        $this->assertFalse(P::needsConfirmation($teen->fresh(), 'classic'));
        $occ2 = $this->adultEvent();
        $this->assertTrue($this->ok($teen, $occ2)->allowed);
        $this->assertNotSame('minor_request', $this->ok($teen, $occ2)->code);

        // у другого организатора одобрение не действует
        $other = $this->makeUser(['role' => 'organizer']);
        $occ2->event->forceFill(['organizer_id' => $other->id])->save();
        $this->assertSame('minor_request', $this->ok($teen, $occ2->fresh(['event.gameSettings']))->code);

        // отзыв: новые закрыты (как rejected), создания нового запроса нет
        $svc->revoke($ap->fresh(), $org);
        $this->assertFalse($this->ok($teen, $occ)->allowed);
        $svc->evaluate($teen, $occ->event, $occ, true);
        $this->assertSame('revoked', $ap->fresh()->status);

        // отклонение: новый запрос не создаётся
        $svc->reject($ap->fresh(), $org);
        $r = $svc->evaluate($teen, $occ->event, $occ, true);
        $this->assertSame(MinorsAccessService::REJECTED, $r['status']);
        $this->assertSame('rejected', $ap->fresh()->status);
    }

    public function test_rating_out_of_range_creates_no_request(): void
    {
        $occ = $this->adultEvent();
        $teen = $this->teen(2.0);
        $r = app(MinorsAccessService::class)->evaluate($teen, $occ->event, $occ, true);
        $this->assertSame(MinorsAccessService::LEVEL, $r['status']);
        $this->assertSame(0, A::count());
    }

    public function test_birthday_18_passes_without_approval(): void
    {
        $occ = $this->adultEvent();
        $teen = $this->teen(4.0);
        $teen->forceFill(['birth_date' => now()->subYears(18)->subDay()->toDateString()])->save();
        $r = $this->ok($teen, $occ);
        $this->assertTrue($r->allowed);
        $this->assertNotSame('minor_request', $r->code);
    }

    public function test_merge_keeps_stronger_status(): void
    {
        $org = $this->organizer();
        $p = $this->makeUser();
        $s = $this->makeUser();
        A::query()->forceCreate(['organizer_id' => $org->id, 'user_id' => $p->id, 'status' => 'rejected']);
        A::query()->forceCreate(['organizer_id' => $org->id, 'user_id' => $s->id, 'status' => 'approved']);
        MinorsAccessService::mergeUsers($p->id, $s->id);
        $this->assertSame(1, A::where('user_id', $p->id)->count());
        $this->assertSame('approved', A::where('user_id', $p->id)->value('status'));
        $this->assertSame(0, A::where('user_id', $s->id)->count());
    }

    // ───────── лимит суммы рейтингов ─────────

    private function pair(float $a, float $b, float $limit): array
    {
        $occ = $this->makeGame('beach', ['format' => 'tournament']);
        DB::table('event_tournament_settings')->updateOrInsert(['event_id' => $occ->event->id], [
            'max_rating_sum' => $limit, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cap = $this->rated($a, 'beach');
        $mate = $this->rated($b, 'beach');
        $team = EventTeam::query()->forceCreate([
            'event_id' => $occ->event->id, 'occurrence_id' => $occ->id, 'captain_user_id' => $cap->id,
            'name' => 'Пара', 'team_kind' => 'beach_pair', 'status' => 'draft', 'invite_code' => 'T' . \Illuminate\Support\Str::random(8),
        ]);
        foreach ([[$cap, 'captain'], [$mate, 'player']] as $i => [$u, $role]) {
            EventTeamMember::query()->forceCreate([
                'event_team_id' => $team->id, 'user_id' => $u->id, 'team_role' => $role,
                'confirmation_status' => 'confirmed', 'position_order' => $i + 1,
            ]);
        }

        return app(TournamentTeamService::class)->checkRequirements($team->fresh())['issues'];
    }

    public function test_rating_sum_limit_blocks_above_and_passes_below(): void
    {
        $over = implode('|', $this->pair(3.5, 3.5, 6.50));
        $this->assertStringContainsString('Сумма рейтингов', $over);
        $under = implode('|', $this->pair(3.0, 3.0, 6.50));
        $this->assertStringNotContainsString('Сумма рейтингов', $under);
        $equal = implode('|', $this->pair(3.25, 3.25, 6.50));
        $this->assertStringNotContainsString('Сумма рейтингов', $equal);
    }

    public function test_shift_down_one_level_examples(): void
    {
        $f = fn ($r) => \App\Services\LevelScaleService::shiftDownOneLevel($r);
        $this->assertSame(3.75, $f(4.50));
        $this->assertSame(2.25, $f(3.00));
        $this->assertSame(1.75, $f(2.25));
        $this->assertSame(1.00, $f(1.20));
        $this->assertSame(1.00, $f(1.00));
        $this->assertSame(1.25, $f(1.75)); // «Начальный+» → «Начальный»: 1.00 + 0.5*0.5
    }

    public function test_quality_factor_gender_correction_matches_old_logic_on_level_middles(): void
    {
        $q = new \App\Services\PlayerQualityService();
        // середины уровней: 4 (3.00) и 5 (3.75) мужчины, женщина 4 (3.00): женщин <= мужчин → её вклад 2.25
        $v = $q->compute([
            ['rating' => 3.00, 'is_female' => false],
            ['rating' => 3.75, 'is_female' => false],
            ['rating' => 3.00, 'is_female' => true],
        ]);
        $this->assertSame(round((3.00 + 3.75 + 2.25) / 3, 2), $v);
        // женщин больше мужчин — без понижения
        $v2 = $q->compute([
            ['rating' => 3.00, 'is_female' => false],
            ['rating' => 3.00, 'is_female' => true],
            ['rating' => 3.00, 'is_female' => true],
        ]);
        $this->assertSame(3.00, $v2);
        // однополая игра (только женщины) — без поправки; без рейтингов — null
        $this->assertSame(3.00, $q->compute([['rating' => 3.00, 'is_female' => true]]));
        $this->assertNull($q->compute([['rating' => null, 'is_female' => false]]));
    }

    public function test_events_filter_intersects_range_and_includes_unlimited(): void
    {
        $a = $this->range($this->classic42(), 3.50, 4.99);        // пересекается с 4.00–4.50
        $b = $this->range($this->classic42(), 1.00, 2.49);        // не пересекается
        $c = $this->classic42();                                   // без ограничений — подходит всем
        $q = \App\Models\Event::query()->whereIn('id', [$a->event_id, $b->event_id, $c->event_id]);
        \App\Services\EventIndexService::applyRatingRangeFilter($q, 'classic', '4.00', '4.50');
        $ids = $q->pluck('id')->all();
        $this->assertContains($a->event_id, $ids);
        $this->assertContains($c->event_id, $ids);
        $this->assertNotContains($b->event_id, $ids);
    }

    public function test_range_text_is_always_exact(): void
    {
        // решение владельца 12.12.2026: диапазон показывается точно, как выбрал организатор
        $this->assertSame('3.50–4.99', rating_range_text('3.50', '4.99'));
        $this->assertSame('2.00–7.00', rating_range_text('2.00', '7.00'));
        $this->assertSame('1.00–3.99', rating_range_text('1.00', '3.99'));
        $this->assertSame('1.00–7.00', rating_range_text('1.00', '7.00'));
        // не заданная граница — край шкалы; обе не заданы (без ограничений) — тоже 1.00–7.00
        $this->assertSame('2.00–7.00', rating_range_text('2.00', null));
        $this->assertSame('1.00–3.50', rating_range_text(null, '3.50'));
        $this->assertSame('1.00–7.00', rating_range_text(null, null));
        $this->assertSame('1.00–7.00', rating_range_text('', ''));
    }

    public function test_range_label_shows_open_edges_as_scale_edges(): void
    {
        $this->assertStringContainsString('2.00–7.00', \App\Services\RatingRangeService::label('2.00', null));
        $this->assertStringContainsString('1.00–3.50', \App\Services\RatingRangeService::label(null, '3.50'));
        $this->assertStringContainsString('1.00–7.00', \App\Services\RatingRangeService::label('1.00', '7.00'));
        $this->assertStringContainsString('1.00–7.00', \App\Services\RatingRangeService::label(null, null));
    }

    public function test_premium_two_pairs_saved_independently(): void
    {
        $u = $this->makeUser();
        $this->makePremium($u);
        $this->actingAs($u)->post(route('premium.settings.update'), [
            'weekly_digest' => 1,
            'notify_classic_rating_min' => '2,50', 'notify_classic_rating_max' => '3.49',
            'notify_beach_rating_min' => '4.00', 'notify_beach_rating_max' => '',
        ])->assertSessionHasNoErrors();
        $sub = DB::table('premium_subscriptions')->where('user_id', $u->id)->first();
        $this->assertSame('2.50', number_format((float) $sub->notify_classic_rating_min, 2, '.', ''));
        $this->assertSame('3.49', number_format((float) $sub->notify_classic_rating_max, 2, '.', ''));
        $this->assertSame('4.00', number_format((float) $sub->notify_beach_rating_min, 2, '.', ''));
        $this->assertNull($sub->notify_beach_rating_max);
    }

    public function test_premium_digest_filters_per_direction_by_intersection(): void
    {
        // город не зависит от данных тестовой базы: свой, если справочник пуст
        $cityId = DB::table('cities')->value('id')
            ?? DB::table('cities')->insertGetId(['name' => 'Тестоград', 'country_code' => 'RU', 'timezone' => 'Europe/Moscow', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('locations')->where('id', $this->locationId())->update(['city_id' => $cityId]);

        $mk = function (string $dir, ?float $min, ?float $max) {
            $occ = $dir === 'beach' ? $this->beach2x2() : $this->classic42();
            $occ->event->forceFill([$dir . '_rating_min' => $min, $dir . '_rating_max' => $max])->save();
            $occ->forceFill(['starts_at' => now('UTC')->addMinutes(5)])->save();

            return $occ->event_id;
        };
        $cHit = $mk('classic', 3.50, 4.99);
        $cMiss = $mk('classic', 5.00, 6.99);
        $bHit = $mk('beach', 1.00, 2.49);
        $bMiss = $mk('beach', 4.00, 5.99);
        $open = $mk('classic', null, null);

        $u = $this->makeUser(['city_id' => $cityId]);
        $this->makePremium($u);
        DB::table('premium_subscriptions')->where('user_id', $u->id)->update([
            'weekly_digest' => true,
            'notify_classic_rating_min' => 4.00, 'notify_classic_rating_max' => 4.50,   // пересекается с 3.50–4.99
            'notify_beach_rating_min' => 1.00, 'notify_beach_rating_max' => 2.00,       // пересекается с 1.00–2.49
        ]);

        \Illuminate\Support\Facades\Artisan::call('premium:weekly-digest');
        $n = DB::table('user_notifications')->where('user_id', $u->id)->where('type', 'weekly_digest')->first();
        $this->assertNotNull($n, 'дайджест отправлен');
        $ids = json_decode(is_string($n->payload) ? $n->payload : json_encode($n->payload), true)['event_ids'] ?? [];
        foreach ([$cHit, $bHit, $open] as $id) { $this->assertContains($id, $ids); }
        foreach ([$cMiss, $bMiss] as $id) { $this->assertNotContains($id, $ids); }
    }

    public function test_teen_level_pending_notifies_organizer_once_per_24h(): void
    {
        $occ = $this->range($this->classic42(), 4.00, 5.00);
        $teen = $this->makeUser(['birth_date' => now()->subYears(16)->toDateString()]);
        P::set($teen, 'classic', 4.5, 'self', $teen);
        $teen = $teen->fresh();
        $svc = app(MinorsAccessService::class);
        $org = $this->organizer();

        $this->assertTrue($svc->notifyLevelPending($teen, $occ->event, $occ));
        $this->assertFalse($svc->notifyLevelPending($teen, $occ->event, $occ), 'повтор в пределах 24 ч — без уведомления');
        $n = DB::table('user_notifications')->where('user_id', $org->id)->where('type', 'minor_level_pending')->get();
        $this->assertCount(1, $n);
        $this->assertStringContainsString('Сильный', $n[0]->body);

        // попытка записи без самой записи: подросток виден в списке «Подростки» организатора
        $rows = MinorsAccessService::unconfirmedLevels([$org->id]);
        $this->assertTrue($rows->contains(fn ($r) => (int) $r->user->id === (int) $teen->id && $r->direction === 'classic'));

        // подтверждён — больше не «ждёт»: уведомления нет
        P::confirm($teen, 'classic', $this->ratingActor());
        $this->assertFalse($svc->notifyLevelPending($teen->fresh(), $occ->event, $occ));
        // взрослому — никогда
        $adult = $this->rated(4.5);
        $this->assertFalse($svc->notifyLevelPending($adult, $occ->event, $occ));
    }
}
