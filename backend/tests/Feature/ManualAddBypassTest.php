<?php

namespace Tests\Feature;

use App\Models\EventTeam;
use App\Models\EventTeamMember;
use App\Models\User;
use App\Services\PlayerRatingService as P;
use App\Services\TournamentTeamService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BuildsGameEvents;
use Tests\Support\PgsqlTestCase;

/** Ручное добавление (организатор/админ): в обход диапазона и «надёжной силы», с предупреждением; лимит суммы — по заявленному. */
class ManualAddBypassTest extends PgsqlTestCase
{
    use BuildsGameEvents;

    private function adult(array $a = []): User
    {
        return $this->makeUser(array_merge(['profile_completed_at' => now(), 'birth_date' => now()->subYears(30)->toDateString()], $a));
    }

    /** Классический турнир 4.00–5.00, организатор (с правом), пустая команда. */
    private function setup3(bool $flag = true): array
    {
        $org = $this->makeUser(['role' => 'organizer']);
        if ($flag) {
            DB::table('users')->where('id', $org->id)->update(['can_adjust_rating' => true]);
        }
        $prev = $this->organizer;
        $this->organizer = $org->fresh();
        $occ = $this->makeGame('classic', ['format' => 'tournament']);
        $this->organizer = $prev;
        DB::table('events')->where('id', $occ->event_id)->update(['classic_rating_min' => 4.00, 'classic_rating_max' => 5.00]);
        $cap = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 6, 'classic_rating_confirmed_value' => 4.50, 'classic_rating_confirmed_at' => now()]);
        $team = EventTeam::query()->forceCreate([
            'event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'captain_user_id' => $cap->id,
            'name' => 'Команда', 'team_kind' => 'classic_team', 'status' => 'draft', 'invite_code' => 'T' . Str::random(8),
        ]);
        EventTeamMember::query()->forceCreate(['event_team_id' => $team->id, 'user_id' => $cap->id, 'team_role' => 'captain', 'position_code' => 'setter', 'role_code' => 'setter', 'confirmation_status' => 'confirmed', 'position_order' => 1]);

        return [$org->fresh(), $occ->event->fresh(), $team->fresh()];
    }

    public function test_rating_sum_limit_uses_declared_rating_not_the_reliable_one(): void
    {
        $occ = $this->makeGame('beach', ['format' => 'tournament']);
        DB::table('event_tournament_settings')->updateOrInsert(['event_id' => $occ->event->id], ['max_rating_sum' => 7.50, 'created_at' => now(), 'updated_at' => now()]);
        $a = $this->adult(['beach_rating' => 4.00, 'beach_rating_games' => 0]);
        $b = $this->adult(['beach_rating' => 4.00, 'beach_rating_games' => 0]);
        $this->assertSame(3.00, P::effectiveRating($a, 'beach')); // надёжная сила 3.00+3.00=6.00 < 7.50, но заявленная сумма 8.00 > 7.50
        $team = EventTeam::query()->forceCreate(['event_id' => $occ->event->id, 'occurrence_id' => $occ->id, 'captain_user_id' => $a->id,
            'name' => 'Пара', 'team_kind' => 'beach_pair', 'status' => 'draft', 'invite_code' => 'T' . Str::random(8)]);
        foreach ([[$a, 'captain'], [$b, 'player']] as $i => [$u, $role]) {
            EventTeamMember::query()->forceCreate(['event_team_id' => $team->id, 'user_id' => $u->id, 'team_role' => $role, 'confirmation_status' => 'confirmed', 'position_order' => $i + 1]);
        }
        $issues = implode('|', app(TournamentTeamService::class)->checkRequirements($team->fresh())['issues']);
        $this->assertStringContainsString('Сумма рейтингов (8.00)', $issues);
    }

    public function test_team_manual_add_asks_for_confirmation_then_adds_without_confirming_rating(): void
    {
        [$org, $event, $team] = $this->setup3(false);
        $p = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 0]); // надёжная сила 3.00 < 4.00 → PENDING
        $url = route('tournamentTeams.addMemberByOrganizer', [$event, $team]);
        $body = ['user_id' => $p->id, 'team_role' => 'player', 'position_code' => 'outside'];

        $r = $this->actingAs($org)->post($url, $body);
        $r->assertSessionHas('range_confirm');
        $this->assertStringContainsString('не подтверждён играми', session('range_confirm')['message']);
        $this->assertStringContainsString('4.00–5.00', session('range_confirm')['message']);
        $this->assertNull(session('range_confirm')['confirm_value']); // у организатора без права галочки нет
        $this->assertSame(0, EventTeamMember::where('event_team_id', $team->id)->where('user_id', $p->id)->count());

        $this->actingAs($org)->post($url, $body + ['range_ok' => 1])->assertSessionHasNoErrors();
        $m = EventTeamMember::where('event_team_id', $team->id)->where('user_id', $p->id)->first();
        $this->assertNotNull($m);
        $this->assertTrue((bool) ($m->meta['range_override'] ?? false));
        $p->refresh();
        $this->assertSame(3.00, P::effectiveRating($p, 'classic')); // добавление рейтинг НЕ подтвердило
        $this->assertNull($p->classic_rating_confirmed_by);
    }

    public function test_team_manual_add_with_right_can_confirm_rating_and_flag_is_ignored_without_right(): void
    {
        [$org, $event, $team] = $this->setup3(true);
        $p = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 0]);
        $url = route('tournamentTeams.addMemberByOrganizer', [$event, $team]);
        $body = ['user_id' => $p->id, 'team_role' => 'player', 'position_code' => 'outside'];

        $this->actingAs($org)->post($url, $body)->assertSessionHas('range_confirm');
        $this->assertSame(4.50, (float) session('range_confirm')['confirm_value']); // галочка «Подтвердить рейтинг 4.50»
        $this->actingAs($org)->post($url, $body + ['range_ok' => 1, 'confirm_rating' => 1]);
        $p->refresh();
        $this->assertSame(4.50, P::effectiveRating($p, 'classic'));
        $this->assertSame($org->id, (int) $p->classic_rating_confirmed_by);
    }

    public function test_override_member_does_not_block_team_application_check(): void
    {
        [$org, $event, $team] = $this->setup3(false);
        $p = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 0]);
        $this->actingAs($org)->post(route('tournamentTeams.addMemberByOrganizer', [$event, $team]), ['user_id' => $p->id, 'team_role' => 'player', 'position_code' => 'outside', 'range_ok' => 1]);
        $this->assertSame([], app(\App\Services\MemberEligibilityService::class)->checkTeamMembers($team->fresh()));
        // обычный путь (без обхода) тот же игрок — отказ по надёжной силе
        $issues = app(\App\Services\MemberEligibilityService::class)->checkMember($p, $event);
        $this->assertNotEmpty($issues);
    }

    public function test_event_manual_add_warns_then_adds_and_skips_waiting_list(): void
    {
        $org = $this->makeUser(['role' => 'organizer']);
        DB::table('users')->where('id', $org->id)->update(['can_adjust_rating' => true]);
        $org = $org->fresh();
        $prev = $this->organizer;
        $this->organizer = $org;
        $occ = $this->makeGame('classic');
        $this->organizer = $prev;
        DB::table('events')->where('id', $occ->event_id)->update(['stats_rated' => true, 'classic_rating_min' => 4.00, 'classic_rating_max' => 5.00]);
        $p = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 0]);
        $url = route('events.registrations.add', ['event' => $occ->event_id]);
        $body = ['user_id' => $p->id, 'occurrence_id' => $occ->id, 'position' => 'outside'];

        $this->actingAs($org)->post($url, $body)->assertSessionHas('range_confirm');
        $this->assertSame(0, DB::table('event_registrations')->where('event_id', $occ->event_id)->where('user_id', $p->id)->count());

        $this->actingAs($org)->post($url, $body + ['range_ok' => 1]);
        $this->assertSame(1, DB::table('event_registrations')->where('event_id', $occ->event_id)->where('user_id', $p->id)->count());
        // запрос «ждёт решения» не создаётся — решение принято вручную
        $this->assertSame(0, \App\Services\MinorsAccessService::unconfirmedAdultLevels([$org->id])->count());
        $this->assertSame(3.00, P::effectiveRating($p->fresh(), 'classic'));
    }

    public function test_substitution_by_captain_is_checked_organizer_gets_warning(): void
    {
        [$org, $event, $team] = $this->setup3(false);
        $cap = User::find($team->captain_user_id);
        $orig = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 6, 'classic_rating_confirmed_value' => 4.50, 'classic_rating_confirmed_at' => now()]);
        EventTeamMember::query()->forceCreate(['event_team_id' => $team->id, 'user_id' => $orig->id, 'team_role' => 'player', 'position_code' => 'outside', 'role_code' => 'outside', 'confirmation_status' => 'confirmed', 'position_order' => 2]);
        $sub = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 0]);
        $seasonId = DB::table('tournament_seasons')->insertGetId(['organizer_id' => $org->id, 'name' => 'S', 'slug' => 's-' . Str::random(6), 'direction' => 'classic', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $leagueId = DB::table('tournament_leagues')->insertGetId(['season_id' => $seasonId, 'name' => 'L', 'created_at' => now(), 'updated_at' => now()]);
        $url = route('leagues.substitutions.store', $leagueId);
        $body = ['occurrence_id' => $team->occurrence_id, 'team_id' => $team->id, 'original_player_id' => $orig->id, 'substitute_player_id' => $sub->id, 'substitute_source' => 'external'];

        // капитан — отказ с причиной
        $this->actingAs($cap)->post($url, $body)->assertSessionHasErrors('substitute');
        $this->assertStringContainsString('не подтверждён играми', session('errors')->first('substitute'));
        $this->assertSame(0, DB::table('team_substitutions')->count());
        // организатор — предупреждение, затем замена
        $this->actingAs($org)->post($url, $body)->assertSessionHas('range_confirm');
        $this->actingAs($org)->post($url, $body + ['range_ok' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('team_substitutions')->count());
    }

    public function test_saved_team_add_warns_per_player_then_adds_and_confirms_only_ticked(): void
    {
        $org = $this->makeUser(['role' => 'organizer']);
        DB::table('users')->where('id', $org->id)->update(['can_adjust_rating' => true]);
        $org = $org->fresh();
        $prev = $this->organizer;
        $this->organizer = $org;
        $occ = $this->makeGame('classic');
        $this->organizer = $prev;
        DB::table('events')->where('id', $occ->event_id)->update(['stats_rated' => true, 'classic_rating_min' => 4.00, 'classic_rating_max' => 5.00]);
        $ok = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 6, 'classic_rating_confirmed_value' => 4.50, 'classic_rating_confirmed_at' => now()]);
        $new1 = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 0]);
        $new2 = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 0]);
        $teamId = DB::table('user_teams')->insertGetId(['user_id' => $ok->id, 'name' => 'Сохранённая', 'direction' => 'classic', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$ok, $new1, $new2] as $u) {
            DB::table('user_team_members')->insert(['user_team_id' => $teamId, 'user_id' => $u->id, 'role_code' => 'player', 'created_at' => now(), 'updated_at' => now()]);
        }
        $url = route('events.registrations.add', ['event' => $occ->event_id]);
        $body = ['user_team_id' => $teamId, 'occurrence_id' => $occ->id, 'position' => 'outside'];

        $this->actingAs($org)->post($url, $body)->assertSessionHas('range_confirm');
        $items = session('range_confirm')['items'];
        $this->assertCount(2, $items); // только игроки с неподтверждённым рейтингом; подтверждённый — без предупреждения
        $this->assertEqualsCanonicalizing([$new1->id, $new2->id], array_column($items, 'user_id'));
        $this->assertSame(0, DB::table('event_registrations')->where('event_id', $occ->event_id)->count());

        // «Да, добавить», галочка подтверждения только у первого
        $this->actingAs($org)->post($url, $body + ['range_ok' => 1, 'confirm_rating_users' => [$new1->id]]);
        $this->assertSame(3, DB::table('event_registrations')->where('event_id', $occ->event_id)->count());
        $this->assertSame(4.50, P::effectiveRating($new1->fresh(), 'classic'));
        $this->assertSame(3.00, P::effectiveRating($new2->fresh(), 'classic')); // не отмечен — рейтинг НЕ подтверждён
        $this->assertSame(0, \App\Services\MinorsAccessService::unconfirmedAdultLevels([$org->id])->count()); // запросов нет
    }
}
