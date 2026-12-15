<?php

namespace Tests\Feature;

use App\Jobs\RecalculateTournamentRatingsJob;
use App\Models\PlayerCareerStats;
use App\Models\User;
use App\Services\MatchPlayedService;
use App\Services\TournamentOpenSkillService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Tests\Support\PgsqlTestCase;

/** «Кто играл»: отметки по матчу, состав команды по умолчанию, влияние на рейтинг (F5), напоминания организатору. */
class MatchPlayedTest extends PgsqlTestCase
{
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rating.played_asks_since' => '2000-01-01 00:00:00', 'rating.auto_known_lineup' => false]);   // старые сценарии — с малыми заявками: автосостав выключен
    }

    private function ev(?User $org = null, array $extra = []): array
    {
        $org ??= $this->organizer();
        $eid = DB::table('events')->insertGetId($extra + ['title' => 'Турнир ' . ++$this->seq, 'direction' => 'classic', 'format' => 'tournament', 'organizer_id' => $org->id,
            'starts_at' => now()->subDays(2), 'duration_sec' => 7200, 'created_at' => now(), 'updated_at' => now()]);
        $sid = DB::table('tournament_stages')->insertGetId(['event_id' => $eid, 'type' => 'round_robin', 'name' => 'S', 'created_at' => now(), 'updated_at' => now()]);
        return ['event' => $eid, 'stage' => $sid, 'org' => $org];
    }

    private function team(int $eventId, array $users): int
    {
        $tid = DB::table('event_teams')->insertGetId(['event_id' => $eventId, 'captain_user_id' => $users[0]->id, 'name' => 'К' . ++$this->seq,
            'team_kind' => 'tournament', 'invite_code' => 'c' . $this->seq . bin2hex(random_bytes(4)), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($users as $u) {
            DB::table('event_team_members')->insert(['event_team_id' => $tid, 'user_id' => $u->id, 'confirmation_status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
        }
        return $tid;
    }

    private function match(array $ev, int $home, int $away, string $at = '2026-12-01 10:00:00'): int
    {
        return DB::table('tournament_matches')->insertGetId(['stage_id' => $ev['stage'], 'team_home_id' => $home, 'team_away_id' => $away, 'winner_team_id' => $home,
            'status' => 'completed', 'scored_at' => $at, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function trio(): array
    {
        return [$this->makeUser(), $this->makeUser(), $this->makeUser()];
    }

    private function mu(User $u): ?float
    {
        $v = PlayerCareerStats::where('user_id', $u->id)->where('direction', 'classic')->value('mu');
        return $v === null ? null : (float) $v;
    }

    public function test_marks_limit_rating_to_marked_players(): void
    {
        $ev = $this->ev(); [$a1, $a2, $a3] = $this->trio(); [$b1, $b2] = [$this->makeUser(), $this->makeUser()];
        $ta = $this->team($ev['event'], [$a1, $a2, $a3]); $tb = $this->team($ev['event'], [$b1, $b2]);
        $m = $this->match($ev, $ta, $tb);
        app(TournamentOpenSkillService::class)->rebuildAll();
        $this->assertNotNull($this->mu($a3), 'без отметок считается весь заявленный состав');

        DB::table('player_rating_recalc')->delete();
        $matchModel = \App\Models\TournamentMatch::find($m);
        (new MatchPlayedService())->saveTeam($matchModel, $ta, [$a1->id, $a2->id], $ev['org']->id);
        (new MatchPlayedService())->saveTeam($matchModel, $tb, [$b1->id, $b2->id], $ev['org']->id);
        PlayerCareerStats::query()->delete();
        app(TournamentOpenSkillService::class)->rebuildAll();
        $this->assertNull($this->mu($a3), 'не отмеченный игрок в матче не участвует');
        $this->assertNotNull($this->mu($a1));
    }

    public function test_marked_match_has_full_weight(): void
    {
        $ev = $this->ev(); [$a1, $a2] = [$this->makeUser(), $this->makeUser()]; [$b1, $b2] = [$this->makeUser(), $this->makeUser()];
        foreach ([$a1, $a2, $b1, $b2] as $u) {
            DB::table('player_rating_anchors')->insert(['user_id' => $u->id, 'direction' => 'classic', 'rating' => 3.0, 'source' => 'organizer', 'effective_from' => '2000-01-01 00:00:00']);
        }
        $ta = $this->team($ev['event'], [$a1, $a2]); $tb = $this->team($ev['event'], [$b1, $b2]);
        $m = $this->match($ev, $ta, $tb);
        app(TournamentOpenSkillService::class)->rebuildAll();
        $mu0 = (float) \App\Services\RatingScale::toMu(3.0);
        $half = $this->mu($a1) - $mu0;
        $matchModel = \App\Models\TournamentMatch::find($m);
        $svc = new MatchPlayedService();
        $svc->saveTeam($matchModel, $ta, [$a1->id, $a2->id], 1); $svc->saveTeam($matchModel, $tb, [$b1->id, $b2->id], 1);
        PlayerCareerStats::query()->delete();
        app(TournamentOpenSkillService::class)->rebuildAll();
        $full = $this->mu($a1) - $mu0;
        $this->assertEqualsWithDelta(2 * abs($half), abs($full), 0.05, 'с отметкой вес матча полный (без ×0.5)');
    }

    public function test_team_default_used_and_match_marks_override(): void
    {
        $ev = $this->ev(); [$a1, $a2, $a3] = $this->trio(); [$b1, $b2] = [$this->makeUser(), $this->makeUser()];
        $ta = $this->team($ev['event'], [$a1, $a2, $a3]); $tb = $this->team($ev['event'], [$b1, $b2]);
        $m1 = $this->match($ev, $ta, $tb, '2026-12-01 10:00:00'); $m2 = $this->match($ev, $ta, $tb, '2026-12-01 11:00:00');
        $svc = new MatchPlayedService();
        $svc->saveTeamDefault($ta, [$a1->id, $a2->id], 1);
        $svc->saveTeamDefault($tb, [$b1->id, $b2->id], 1);
        PlayerCareerStats::query()->delete();
        app(TournamentOpenSkillService::class)->rebuildAll();
        $this->assertNull($this->mu($a3), 'состав по умолчанию: третий игрок не играл ни в одном матче');
        // отметки по матчу сильнее состава по умолчанию
        $svc->saveTeam(\App\Models\TournamentMatch::find($m2), $ta, [$a1->id, $a3->id], 1);
        PlayerCareerStats::query()->delete();
        app(TournamentOpenSkillService::class)->rebuildAll();
        $this->assertNotNull($this->mu($a3), 'в матче 2 отмечен a3 — он играет');
        $this->assertSame([$a1->id, $a2->id], collect(MatchPlayedService::teamDefault($ta))->sort()->values()->all());
    }

    public function test_save_from_score_form_only_roster_and_dispatches_recalc(): void
    {
        Queue::fake();
        $ev = $this->ev(); [$a1, $a2] = [$this->makeUser(), $this->makeUser()]; $stranger = $this->makeUser(); [$b1, $b2] = [$this->makeUser(), $this->makeUser()];
        $ta = $this->team($ev['event'], [$a1, $a2]); $tb = $this->team($ev['event'], [$b1, $b2]);
        $m = \App\Models\TournamentMatch::with('stage')->find($this->match($ev, $ta, $tb));
        (new MatchPlayedService())->saveFromScoreForm($m, ['home' => [$a1->id, $stranger->id], 'away' => [$b1->id, $b2->id]], $ev['org']->id);
        $this->assertSame([$a1->id], MatchPlayedService::marked($m->id, $ta), 'чужой игрок не попадает в состав');
        Queue::assertPushed(RecalculateTournamentRatingsJob::class);
        // пустой выбор не стирает сохранённое
        (new MatchPlayedService())->saveFromScoreForm($m, ['home' => []], 1);
        $this->assertSame([$a1->id], MatchPlayedService::marked($m->id, $ta));
    }

    public function test_team_page_default_saving_access(): void
    {
        Queue::fake();
        $ev = $this->ev(); [$a1, $a2] = [$this->makeUser(), $this->makeUser()];
        $ta = $this->team($ev['event'], [$a1, $a2]);
        $url = "/events/{$ev['event']}/teams/$ta/played";
        $this->actingAs($this->makeUser())->post($url, ['played' => [$a1->id]])->assertForbidden();
        $this->actingAs($a1)->post($url, ['played' => [$a2->id]])->assertRedirect();
        $this->assertSame([$a2->id], MatchPlayedService::teamDefault($ta));
        $this->actingAs($ev['org'])->post($url, ['played' => [$a1->id, $a2->id]])->assertRedirect();
        $this->assertCount(2, MatchPlayedService::teamDefault($ta));
    }

    public function test_played_page_access_and_save(): void
    {
        Queue::fake();
        $ev = $this->ev(); [$a1, $a2] = [$this->makeUser(), $this->makeUser()]; [$b1, $b2] = [$this->makeUser(), $this->makeUser()];
        $ta = $this->team($ev['event'], [$a1, $a2]); $tb = $this->team($ev['event'], [$b1, $b2]);
        $m = $this->match($ev, $ta, $tb);
        $this->actingAs($a1)->get("/events/{$ev['event']}/played")->assertForbidden();
        $this->actingAs($ev['org'])->get("/events/{$ev['event']}/played")->assertOk()->assertSee(__('tournaments.played_same'));
        $this->actingAs($ev['org'])->post("/events/{$ev['event']}/played", ['m' => [$m => ['home' => [$a1->id], 'away' => [$b1->id, $b2->id]]]])->assertRedirect();
        $this->assertSame([$a1->id], MatchPlayedService::marked($m, $ta));
    }

    public function test_asks_first_then_24h_then_3d_then_stop(): void
    {
        $org = $this->organizer();
        $staff = $this->makeUser();
        DB::table('organizer_staff')->insert(['organizer_id' => $org->id, 'staff_user_id' => $staff->id, 'created_at' => now(), 'updated_at' => now()]);
        $ev = $this->ev($org); [$a1, $a2] = [$this->makeUser(), $this->makeUser()]; [$b1, $b2] = [$this->makeUser(), $this->makeUser()];
        $this->match($ev, $this->team($ev['event'], [$a1, $a2]), $this->team($ev['event'], [$b1, $b2]));
        $count = fn () => DB::table('user_notifications')->where('type', 'match_played_ask')->count();

        Artisan::call('matches:played-asks');
        $this->assertSame(2, $count(), 'организатору и помощнику');
        Artisan::call('matches:played-asks');
        $this->assertSame(2, $count(), 'повторно в тот же момент не шлём');
        Carbon::setTestNow(now()->addHours(25)); Artisan::call('matches:played-asks');
        $this->assertSame(4, $count(), 'напоминание через 24 ч');
        Carbon::setTestNow(now()->addDays(3)); Artisan::call('matches:played-asks');
        $this->assertSame(6, $count(), 'ещё одно через 3 дня');
        Carbon::setTestNow(now()->addDays(2)); Artisan::call('matches:played-asks');
        $this->assertSame(6, $count(), 'дальше не напоминаем');
        Carbon::setTestNow();
    }

    public function test_no_ask_when_lineups_known_or_event_not_over(): void
    {
        $org = $this->organizer();
        $ev = $this->ev($org); [$a1, $a2] = [$this->makeUser(), $this->makeUser()]; [$b1, $b2] = [$this->makeUser(), $this->makeUser()];
        $ta = $this->team($ev['event'], [$a1, $a2]); $tb = $this->team($ev['event'], [$b1, $b2]);
        $m = $this->match($ev, $ta, $tb);
        $svc = new MatchPlayedService(); Queue::fake();
        $svc->saveTeam(\App\Models\TournamentMatch::find($m), $ta, [$a1->id], 1); $svc->saveTeam(\App\Models\TournamentMatch::find($m), $tb, [$b1->id], 1);
        Artisan::call('matches:played-asks');
        $this->assertSame(0, DB::table('user_notifications')->where('type', 'match_played_ask')->count());

        $ev2 = $this->ev($org, ['starts_at' => now()->addHour()]);
        $this->match($ev2, $this->team($ev2['event'], [$a1, $a2]), $this->team($ev2['event'], [$b1, $b2]));
        Artisan::call('matches:played-asks');
        $this->assertSame(0, DB::table('user_notifications')->where('type', 'match_played_ask')->count(), 'мероприятие ещё не закончилось');
    }

    public function test_live_lineup_has_priority_over_marks(): void
    {
        $ev = $this->ev(); [$a1, $a2, $a3] = $this->trio(); [$b1, $b2] = [$this->makeUser(), $this->makeUser()];
        $ta = $this->team($ev['event'], [$a1, $a2, $a3]); $tb = $this->team($ev['event'], [$b1, $b2]);
        $m = $this->match($ev, $ta, $tb);
        // live-протокол: в партиях играли a1, a2, b1, b2
        foreach ([[$ta, $a1], [$ta, $a2], [$tb, $b1], [$tb, $b2]] as $i => [$t, $u]) {
            DB::table('match_set_lineups')->insert(['match_id' => $m, 'set_number' => 1, 'team_id' => $t, 'user_id' => $u->id, 'position' => 'OH', 'zone' => $i + 1]);
        }
        $mm = \App\Models\TournamentMatch::find($m);
        $svc = new MatchPlayedService();
        $svc->saveTeam($mm, $ta, [$a3->id], 1);           // отметка противоречит протоколу — протокол точнее
        $svc->saveTeam($mm, $tb, [$b1->id, $b2->id], 1);
        app(TournamentOpenSkillService::class)->rebuildAll();
        $this->assertNotNull($this->mu($a1));
        $this->assertNull($this->mu($a3), 'расстановка из протокола важнее отметок');
    }

    public function test_per_set_lineup_gives_contribution_only_for_sets_played(): void
    {
        config(['rating.model_v2' => true]);
        $ev = $this->ev();
        $us = [$this->makeUser(), $this->makeUser(), $this->makeUser(), $this->makeUser(), $this->makeUser()];   // a1 a2 a3 | b1 b2
        [$a1, $a2, $a3, $b1, $b2] = $us;
        foreach ($us as $u) {
            DB::table('player_rating_anchors')->insert(['user_id' => $u->id, 'direction' => 'classic', 'rating' => 3.0, 'source' => 'organizer', 'effective_from' => '2000-01-01 00:00:00']);
        }
        $ta = $this->team($ev['event'], [$a1, $a2, $a3]); $tb = $this->team($ev['event'], [$b1, $b2]);
        $m = $this->match($ev, $ta, $tb);
        DB::table('tournament_matches')->where('id', $m)->update(['score_home' => json_encode([25, 25, 25]), 'score_away' => json_encode([20, 20, 20])]);
        $mm = \App\Models\TournamentMatch::with('stage')->find($m);
        $svc = new MatchPlayedService();
        $svc->saveTeam($mm, $tb, [$b1->id, $b2->id], 1);
        $svc->saveTeam($mm, $ta, [$a1->id, $a2->id, $a3->id], 1);       // на весь матч — все трое
        app(TournamentOpenSkillService::class)->rebuildAll();
        $full = $this->mu($a3);

        // a3 играл только в 1-й партии, a2 — в двух последних
        $svc->saveSets($mm, $ta, [1 => [$a1->id, $a3->id], 2 => [$a1->id, $a2->id], 3 => [$a1->id, $a2->id]], 1);
        PlayerCareerStats::query()->delete();
        app(TournamentOpenSkillService::class)->rebuildAll();
        $mu0 = \App\Services\RatingScale::toMu(3.0);
        $this->assertGreaterThan($mu0, $this->mu($a3), 'a3 получил вклад за партию, где играл');
        $this->assertLessThan($this->mu($a1), $this->mu($a3), 'играл меньше партий — меньший вклад, чем у a1 (все партии)');
        $this->assertLessThan($full, $this->mu($a3) - 1e-9, 'меньше, чем при «играл все партии»');
        $this->assertSame([1 => [$a1->id, $a3->id], 2 => [$a1->id, $a2->id], 3 => [$a1->id, $a2->id]], MatchPlayedService::markedSets($m, $ta) ? array_map(fn ($x) => collect($x)->sort()->values()->all(), MatchPlayedService::markedSets($m, $ta)) : []);
    }

    public function test_clear_per_set_marks_returns_whole_match_lineup(): void
    {
        $ev = $this->ev(); [$a1, $a2] = [$this->makeUser(), $this->makeUser()]; [$b1, $b2] = [$this->makeUser(), $this->makeUser()];
        $ta = $this->team($ev['event'], [$a1, $a2]); $tb = $this->team($ev['event'], [$b1, $b2]);
        $mm = \App\Models\TournamentMatch::with('stage')->find($this->match($ev, $ta, $tb));
        $svc = new MatchPlayedService();
        $svc->saveTeam($mm, $ta, [$a1->id, $a2->id], 1);
        $svc->saveSets($mm, $ta, [1 => [$a1->id], 2 => [$a2->id]], 1);
        $this->assertCount(2, MatchPlayedService::markedSets($mm->id, $ta));
        $svc->saveSets($mm, $ta, [], 1);
        $this->assertSame([], MatchPlayedService::markedSets($mm->id, $ta));
        $this->assertCount(2, MatchPlayedService::marked($mm->id, $ta), 'состав на весь матч остался');
    }

    public function test_score_form_renders_who_played_block_with_sets_option(): void
    {
        $ev = $this->ev(); [$a1, $a2] = [$this->makeUser(), $this->makeUser()]; [$b1, $b2] = [$this->makeUser(), $this->makeUser()];
        $ta = $this->team($ev['event'], [$a1, $a2]); $tb = $this->team($ev['event'], [$b1, $b2]);
        $m = DB::table('tournament_matches')->insertGetId(['stage_id' => $ev['stage'], 'team_home_id' => $ta, 'team_away_id' => $tb, 'status' => 'scheduled', 'created_at' => now(), 'updated_at' => now()]);
        $html = $this->actingAs($ev['org'])->get("/tournament-matches/$m/score")->assertOk()->getContent();
        $this->assertStringContainsString('name="played[home][]"', $html);
        $this->assertStringContainsString('name="played_by_set"', $html);
        $this->assertStringContainsString('name="played_sets[3][away][]"', $html);
    }

    public function test_team_page_shows_who_plays_block_for_captain(): void
    {
        $ev = $this->ev(); [$a1, $a2] = [$this->makeUser(), $this->makeUser()];
        $ta = $this->team($ev['event'], [$a1, $a2]);
        $html = $this->actingAs($a1)->get("/events/{$ev['event']}/teams/$ta")->getContent();
        $this->assertStringContainsString(__('tournaments.played_team_title'), $html);
        $this->assertStringContainsString("/events/{$ev['event']}/teams/$ta/played", $html);
    }

    public function test_events_finished_before_cutoff_are_not_asked(): void
    {
        config(['rating.played_asks_since' => now()->addDay()->toDateTimeString()]);
        $ev = $this->ev(); [$a1, $a2] = [$this->makeUser(), $this->makeUser()]; [$b1, $b2] = [$this->makeUser(), $this->makeUser()];
        $this->match($ev, $this->team($ev['event'], [$a1, $a2]), $this->team($ev['event'], [$b1, $b2]));
        Artisan::call('matches:played-asks');
        $this->assertSame(0, DB::table('user_notifications')->where('type', 'match_played_ask')->count());
    }

    public function test_organizer_sees_button_on_event_page_for_past_event_without_notifications(): void
    {
        config(['rating.played_asks_since' => now()->addDay()->toDateTimeString()]);   // прошлое мероприятие — уведомлений нет
        $ev = $this->ev(null, ['registration_mode' => 'team']); [$a1, $a2] = [$this->makeUser(), $this->makeUser()]; [$b1, $b2] = [$this->makeUser(), $this->makeUser()];
        $occ = DB::table('event_occurrences')->insertGetId(['event_id' => $ev['event'], 'uniq_key' => 'u' . $ev['event'], 'starts_at' => now()->subDays(2), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('tournament_stages')->where('id', $ev['stage'])->update(['occurrence_id' => $occ]);
        $this->match($ev, $this->team($ev['event'], [$a1, $a2]), $this->team($ev['event'], [$b1, $b2]));
        Artisan::call('matches:played-asks');
        $this->assertSame(0, DB::table('user_notifications')->where('type', 'match_played_ask')->count());
        $this->assertCount(1, \App\Services\MatchPlayedService::matchesOf($ev['event'], $occ), 'матч доступен для отметки через страницу');
        $this->actingAs($ev['org'])->get("/events/{$ev['event']}/played?occurrence=$occ")->assertOk();
    }

    // ───────── автосостав: заявка не больше формата (классика 6) → состав известен (решение 15.12) ─────────

    private function sixTeam(int $eventId, int $n = 6, bool $anchors = false): array
    {
        $us = []; for ($i = 0; $i < $n; $i++) $us[] = $this->makeUser();
        if ($anchors) foreach ($us as $u) DB::table('player_rating_anchors')->insert(['user_id' => $u->id, 'direction' => 'classic', 'rating' => 3.0, 'source' => 'organizer', 'effective_from' => '2000-01-01 00:00:00']);
        return [$this->team($eventId, $us), $us];
    }

    public function test_auto_roster_known_full_weight_like_marked_and_no_ask(): void
    {
        config(['rating.auto_known_lineup' => true, 'rating.model_v2' => true]);   // в расчёте рейтинга автосостав — только при v2
        $ev = $this->ev();
        [$ta, $ua] = $this->sixTeam($ev['event'], 6, true); [$tb, $ub] = $this->sixTeam($ev['event'], 6, true);
        $m = $this->match($ev, $ta, $tb);
        $mm = \App\Models\TournamentMatch::with('stage')->find($m);
        $this->assertTrue(MatchPlayedService::isKnown($mm), 'ровно 6 и 6 — состав известен');
        $this->assertSame([$m => [$ta => 6, $tb => 6]], MatchPlayedService::autoKnownTeams(collect([$mm])));

        app(TournamentOpenSkillService::class)->rebuildAll();
        $mu0 = (float) \App\Services\RatingScale::toMu(3.0);
        $auto = $this->mu($ua[0]) - $mu0;

        config(['rating.auto_known_lineup' => false]);                       // то же, но «как отмеченный организатором»
        $svc = new MatchPlayedService();
        $svc->saveTeam($mm, $ta, collect($ua)->pluck('id')->all(), 1); $svc->saveTeam($mm, $tb, collect($ub)->pluck('id')->all(), 1);
        PlayerCareerStats::query()->delete();
        app(TournamentOpenSkillService::class)->rebuildAll();
        $this->assertEqualsWithDelta($this->mu($ua[0]) - $mu0, $auto, 1e-6, 'автосостав = отметка всех: полный вес');

        config(['rating.auto_known_lineup' => true]);
        DB::table('match_played_marks')->delete();
        Artisan::call('matches:played-asks');
        $this->assertSame(0, DB::table('user_notifications')->where('type', 'match_played_ask')->count(), 'напоминание не шлём');
        $this->actingAs($ev['org'])->get("/events/{$ev['event']}/played")->assertOk()->assertSee('Состав известен (все 6)');
    }

    public function test_v0_rating_ignores_auto_roster_but_reminders_and_form_use_it(): void
    {
        config(['rating.auto_known_lineup' => true, 'rating.model_v2' => false]);
        $ev = $this->ev();
        [$ta, $ua] = $this->sixTeam($ev['event'], 6, true); [$tb] = $this->sixTeam($ev['event'], 6, true);
        $mm = \App\Models\TournamentMatch::with('stage')->find($this->match($ev, $ta, $tb));
        $this->assertTrue(MatchPlayedService::isKnown($mm), 'для напоминаний/формы состав известен');
        app(TournamentOpenSkillService::class)->rebuildAll();
        $mu0 = (float) \App\Services\RatingScale::toMu(3.0);
        $v0 = $this->mu($ua[0]) - $mu0;
        config(['rating.model_v2' => true]); PlayerCareerStats::query()->delete();
        app(TournamentOpenSkillService::class)->rebuildAll();
        $this->assertNotNull($this->mu($ua[0]));
        // V0: вес ×0.5 как раньше (состав «неизвестен»); без флага v2 дельта вдвое меньше, чем при отметке всех
        config(['rating.model_v2' => false, 'rating.auto_known_lineup' => false]);
        $svc = new MatchPlayedService();
        $svc->saveTeam($mm, $ta, collect($ua)->pluck('id')->all(), 1);
        $svc->saveTeam($mm, $tb, \DB::table('event_team_members')->where('event_team_id', $tb)->pluck('user_id')->all(), 1);
        PlayerCareerStats::query()->delete();
        app(TournamentOpenSkillService::class)->rebuildAll();
        $marked = $this->mu($ua[0]) - $mu0;
        $this->assertEqualsWithDelta(2 * abs($v0), abs($marked), 0.05, 'V0 с автосоставом = вес ×0.5, как до правила');
    }

    public function test_roster_larger_than_format_still_pending_and_asks(): void
    {
        config(['rating.auto_known_lineup' => true]);
        $ev = $this->ev();
        [$ta] = $this->sixTeam($ev['event'], 7); [$tb] = $this->sixTeam($ev['event'], 6);
        $mm = \App\Models\TournamentMatch::with('stage')->find($this->match($ev, $ta, $tb));
        $this->assertFalse(MatchPlayedService::isKnown($mm), '7 в заявке — просим отметить');
        $this->assertTrue(MatchPlayedService::teamKnown($mm, $tb), 'вторая команда (6) известна');
        Artisan::call('matches:played-asks');
        $this->assertGreaterThan(0, DB::table('user_notifications')->where('type', 'match_played_ask')->count());
    }

    public function test_protocol_lineup_makes_match_known_no_ask_and_form_shows_protocol(): void
    {
        config(['rating.auto_known_lineup' => true]);
        $ev = $this->ev();
        [$ta, $ua] = $this->sixTeam($ev['event'], 8); [$tb, $ub] = $this->sixTeam($ev['event'], 8);   // заявки больше формата — без протокола были бы в ожидании
        $m = $this->match($ev, $ta, $tb);
        $mm = \App\Models\TournamentMatch::with('stage')->find($m);
        $this->assertFalse(MatchPlayedService::isKnown($mm));
        foreach ([[$ta, $ua], [$tb, $ub]] as [$t, $users]) {
            foreach (array_slice($users, 0, 6) as $i => $u) {
                DB::table('match_set_lineups')->insert(['match_id' => $m, 'set_number' => 1, 'team_id' => $t, 'user_id' => $u->id, 'position' => 'OH', 'zone' => $i + 1]);
            }
        }
        $this->assertTrue(MatchPlayedService::isKnown($mm), 'расстановка из протокола — состав известен');
        $this->assertCount(0, MatchPlayedService::pendingMatches((int) $ev["event"], null));
        $this->assertSame(6, MatchPlayedService::protocolKnownTeams(collect([$mm]))[$m][$ta]);
        $this->assertSame([], MatchPlayedService::autoKnownTeams(collect([$mm])), 'это не автосостав');
        $state = MatchPlayedService::formState(collect([$mm]));
        $this->assertCount(6, $state[$m]['home'], 'в форме отмечены игравшие по протоколу');
        Artisan::call('matches:played-asks');
        $this->assertSame(0, DB::table('user_notifications')->where('type', 'match_played_ask')->count(), 'напоминание не шлём');
    }

    public function test_smaller_roster_known_and_marks_override_auto(): void
    {
        config(['rating.auto_known_lineup' => true]);
        $ev = $this->ev();
        [$ta, $ua] = $this->sixTeam($ev['event'], 5); [$tb, $ub] = $this->sixTeam($ev['event'], 4);
        $mm = \App\Models\TournamentMatch::with('stage')->find($this->match($ev, $ta, $tb));
        $this->assertTrue(MatchPlayedService::isKnown($mm), 'меньше 6 — играли неполным составом, считаем всех');
        (new MatchPlayedService())->saveTeam($mm, $ta, [$ua[0]->id, $ua[1]->id], 1);   // поправка (травма, опоздание)
        app(TournamentOpenSkillService::class)->rebuildAll();
        $this->assertNull($this->mu($ua[4]), 'отметка организатора сильнее автосостава');
        $this->assertNotNull($this->mu($ua[0]));
    }

    public function test_ask_already_sent_is_not_repeated_when_lineups_auto_known(): void
    {
        config(['rating.auto_known_lineup' => true]);
        $ev = $this->ev();
        [$ta] = $this->sixTeam($ev['event'], 6); [$tb] = $this->sixTeam($ev['event'], 6);
        $this->match($ev, $ta, $tb);
        DB::table('match_played_asks')->insert(['event_id' => $ev['event'], 'occurrence_id' => null, 'first_at' => now()->subDays(2), 'created_at' => now(), 'updated_at' => now()]);
        Artisan::call('matches:played-asks');
        $this->assertSame(0, DB::table('user_notifications')->where('type', 'match_played_ask')->count(), 'напоминание +24 ч по автоизвестному составу не уходит');
        $this->assertNotNull(DB::table('match_played_asks')->where('event_id', $ev['event'])->value('done_at'));
    }

    public function test_reserve_announce_one_per_decider_with_links_no_repeats_and_remind_only_without_marks(): void
    {
        $org = $this->organizer(); $staff = $this->makeUser();
        DB::table('organizer_staff')->insert(['organizer_id' => $org->id, 'staff_user_id' => $staff->id, 'created_at' => now(), 'updated_at' => now()]);
        $ev1 = $this->ev($org); $ev2 = $this->ev($org);
        foreach ([$ev1, $ev2] as $ev) { [$ta] = $this->sixTeam($ev['event'], 7); [$tb] = $this->sixTeam($ev['event'], 6); $this->match($ev, $ta, $tb); }
        $ids = $ev1['event'] . ',' . $ev2['event'];
        Artisan::call('matches:played-reserve-announce', ['--events' => $ids]);
        $this->assertSame(0, DB::table('user_notifications')->where('type', 'match_played_ask')->count(), 'без --send только тексты');

        Artisan::call('matches:played-reserve-announce', ['--events' => $ids, '--send' => true]);
        $n = DB::table('user_notifications')->where('type', 'match_played_ask')->get();
        $this->assertCount(2, $n, 'по одному организатору и помощнику, не по мероприятию');
        $this->assertStringContainsString('Отметьте, кто играл — это поможет рейтингу', $n->first()->title);
        $this->assertStringContainsString("/events/{$ev1['event']}/played", $n->first()->body);
        $this->assertStringContainsString("/events/{$ev2['event']}/played", $n->first()->body);
        Artisan::call('matches:played-reserve-announce', ['--events' => $ids, '--send' => true]);
        $this->assertSame(2, DB::table('user_notifications')->where('type', 'match_played_ask')->count(), 'повторно не шлём');

        // напоминание: только по мероприятию без отметок
        $m = \App\Models\TournamentMatch::where('stage_id', $ev1['stage'])->first();
        (new MatchPlayedService())->saveTeam($m, (int) $m->team_home_id, [DB::table('event_team_members')->where('event_team_id', $m->team_home_id)->value('user_id')], $org->id);
        Artisan::call('matches:played-reserve-announce', ['--events' => $ids, '--send' => true, '--remind' => true]);
        $last = DB::table('user_notifications')->where('type', 'match_played_ask')->orderByDesc('id')->first();
        $this->assertStringContainsString("/events/{$ev2['event']}/played", $last->body);
        $this->assertStringNotContainsString("/events/{$ev1['event']}/played", $last->body, 'по мероприятию с отметками напоминания нет');
    }

    public function test_control_report_runs_and_writes_file_without_sending(): void
    {
        Artisan::call('ratings:control-report', ['--mode' => 'preview', '--no-send' => true, '--no-snapshot' => true]);
        $out = (string) file_get_contents(storage_path('app/rating-reports/' . now('Europe/Moscow')->format('Y-m-d') . '-preview.md'));
        $this->assertStringContainsString('## 1. Точность v2', $out);
        $this->assertStringContainsString('## 5. «Застрявшие»', $out);
        $this->assertSame(0, DB::table('user_notifications')->where('type', 'rating_control_report')->count());
    }
}
