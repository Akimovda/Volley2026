<?php

namespace Tests\Feature;

use App\Models\PlayerCareerStats;
use App\Models\User;
use App\Services\PlayerRatingService as P;
use App\Services\RatingDeltaService;
use App\Services\RatingScale;
use App\Services\TournamentOpenSkillService;
use App\Services\UserMergeService;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** Этап 5: рейтинг из игр (OpenSkill → 1.00–7.00), пересчёт истории. */
class Stage5RatingTest extends PgsqlTestCase
{
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rating.games_enabled' => true]);
    }

    private function player(float $rating, string $gender = 'm', array $extra = []): User
    {
        $u = $this->makeUser(array_merge(['gender' => $gender], $extra));
        $this->seedAnchor($u, $rating, 'self');
        DB::table('users')->where('id', $u->id)->update(['classic_rating' => $rating, 'classic_rating_source' => 'self', 'classic_level' => 4]);
        return $u->fresh();
    }

    private function seedAnchor(User $u, ?float $rating, string $source, string $from = '2000-01-01 00:00:00'): void
    {
        DB::table('player_rating_anchors')->insert(['user_id' => $u->id, 'direction' => 'classic', 'rating' => $rating, 'source' => $source, 'effective_from' => $from]);
    }

    /** @return array{event:int, stage:int} */
    private function event(bool $friendly = false): array
    {
        $eid = DB::table('events')->insertGetId(['title' => 'Т' . ++$this->seq, 'direction' => 'classic', 'format' => $friendly ? 'game' : 'tournament',
            'stats_rated' => $friendly, 'collect_stats' => $friendly, 'organizer_id' => $this->organizer()->id, 'created_at' => now(), 'updated_at' => now()]);
        $sid = DB::table('tournament_stages')->insertGetId(['event_id' => $eid, 'type' => $friendly ? 'friendly' : 'round_robin', 'name' => 'S', 'created_at' => now(), 'updated_at' => now()]);
        return ['event' => $eid, 'stage' => $sid];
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

    /** Завершённый матч: home побеждает (если $homeWins). */
    private function match(array $ev, int $home, int $away, string $at, bool $homeWins = true): int
    {
        return DB::table('tournament_matches')->insertGetId(['stage_id' => $ev['stage'], 'team_home_id' => $home, 'team_away_id' => $away,
            'winner_team_id' => $homeWins ? $home : $away, 'status' => 'completed', 'scored_at' => $at, 'created_at' => $at, 'updated_at' => $at]);
    }

    /** Состав на площадке известен: записи match_set_lineups для всех игроков команды. */
    private function lineup(int $matchId, int $teamId, array $users): void
    {
        foreach ($users as $i => $u) {
            DB::table('match_set_lineups')->insert(['match_id' => $matchId, 'set_number' => 1, 'team_id' => $teamId, 'user_id' => $u->id, 'position' => 'OH', 'zone' => ($i % 6) + 1]);
        }
    }

    private function rebuild(): void
    {
        app(TournamentOpenSkillService::class)->rebuildAll();
    }

    private function mu(User $u): float
    {
        return (float) PlayerCareerStats::where('user_id', $u->id)->where('direction', 'classic')->value('mu');
    }

    private function squad(float $rating, int $n = 6, string $g = 'm'): array
    {
        return array_map(fn () => $this->player($rating, $g), range(1, $n));
    }

    public function test_scale_roundtrip_and_clamp(): void
    {
        $this->assertSame(3.00, RatingScale::toRating(25.0));
        $this->assertEqualsWithDelta(25.0, RatingScale::toMu(3.0), 1e-9);
        $this->assertSame(7.00, RatingScale::toRating(100));
        $this->assertSame(1.00, RatingScale::toRating(-50));
        $this->assertEqualsWithDelta(36.25, RatingScale::toMu(5.25), 1e-9);
    }

    public function test_start_is_declared_rating_and_rating_is_written_from_mu(): void
    {
        $a = $this->squad(4.0); $b = $this->squad(4.0);
        $ev = $this->event();
        $this->match($ev, $this->team($ev['event'], $a), $this->team($ev['event'], $b), '2026-10-01 10:00:00');
        $this->rebuild();

        $w = $a[0]->fresh(); $l = $b[0]->fresh();
        $this->assertSame('games', $w->classic_rating_source);
        $this->assertGreaterThan(4.0, (float) $w->classic_rating);
        $this->assertLessThan(4.0, (float) $l->classic_rating);
        $this->assertEquals(RatingScale::toRating($this->mu($w)), (float) $w->classic_rating);
        $this->assertSame(0, DB::table('player_rating_adjustments')->where('user_id', $w->id)->count(), 'игры не пишут в журнал ручных правок');
        $this->assertTrue((bool) $w->classic_rating_provisional, 'σ=3.5 после одной игры > 3.0 — предварительный');
    }

    public function test_rated_game_moves_half_as_much_as_tournament(): void
    {
        $t1 = $this->squad(4.0); $t2 = $this->squad(4.0);
        $f1 = $this->squad(4.0); $f2 = $this->squad(4.0);
        $e1 = $this->event(); $e2 = $this->event(true);
        $this->match($e1, $this->team($e1['event'], $t1), $this->team($e1['event'], $t2), '2026-10-01 10:00:00');
        $this->match($e2, $this->team($e2['event'], $f1), $this->team($e2['event'], $f2), '2026-10-01 11:00:00');
        $this->rebuild();

        $start = RatingScale::toMu(4.0);
        $dT = $this->mu($t1[0]) - $start;
        $dF = $this->mu($f1[0]) - $start;
        $this->assertGreaterThan(0, $dT);
        $this->assertEqualsWithDelta(0.5, $dF / $dT, 0.01);
        $sT = 3.5 - (float) PlayerCareerStats::where('user_id', $t1[0]->id)->value('sigma');
        $sF = 3.5 - (float) PlayerCareerStats::where('user_id', $f1[0]->id)->value('sigma');
        $this->assertEqualsWithDelta(0.5, $sF / $sT, 0.02, 'σ уменьшается тоже вдвое слабее');
    }

    public function test_bench_player_gets_nothing_when_lineup_known_and_all_members_when_not(): void
    {
        $a = $this->squad(4.0, 7); $b = $this->squad(4.0, 6);
        $ev = $this->event();
        $ta = $this->team($ev['event'], $a); $tb = $this->team($ev['event'], $b);
        $m1 = $this->match($ev, $ta, $tb, '2026-10-01 10:00:00');
        foreach (array_slice($a, 0, 6) as $i => $u) {
            DB::table('match_set_lineups')->insert(['match_id' => $m1, 'set_number' => 1, 'team_id' => $ta, 'user_id' => $u->id, 'position' => 'OH', 'zone' => $i + 1]);
        }
        $this->rebuild();
        $this->assertNull(PlayerCareerStats::where('user_id', $a[6]->id)->where('direction', 'classic')->value('total_matches') ? 1 : null);
        $this->assertSame(4.0, (float) $a[6]->fresh()->classic_rating, 'запасной рейтинг не получил');
        $this->assertSame(1, DB::table('player_rating_recalc')->where('user_id', $a[0]->id)->value('games_counted'));
        $this->assertNull(DB::table('player_rating_recalc')->where('user_id', $a[6]->id)->value('games_counted'));

        // без записей состава — все подтверждённые игроки команды
        $c = $this->squad(4.0, 7); $d = $this->squad(4.0, 6);
        $e2 = $this->event();
        $this->match($e2, $this->team($e2['event'], $c), $this->team($e2['event'], $d), '2026-10-02 10:00:00');
        $this->rebuild();
        $this->assertSame(1, DB::table('player_rating_recalc')->where('user_id', $c[6]->id)->value('games_counted'));
    }

    public function test_substitute_who_came_in_counts(): void
    {
        $a = $this->squad(4.0, 7); $b = $this->squad(4.0, 6);
        $ev = $this->event();
        $ta = $this->team($ev['event'], $a); $tb = $this->team($ev['event'], $b);
        $m = $this->match($ev, $ta, $tb, '2026-10-01 10:00:00');
        foreach (array_slice($a, 0, 6) as $i => $u) {
            DB::table('match_set_lineups')->insert(['match_id' => $m, 'set_number' => 1, 'team_id' => $ta, 'user_id' => $u->id, 'position' => 'OH', 'zone' => $i + 1]);
        }
        DB::table('match_lineup_events')->insert(['match_id' => $m, 'set_number' => 1, 'team_id' => $ta, 'type' => 'substitution', 'out_user_id' => $a[0]->id, 'in_user_id' => $a[6]->id, 'seq' => 1]);
        $this->rebuild();
        $this->assertSame(1, DB::table('player_rating_recalc')->where('user_id', $a[6]->id)->value('games_counted'));
    }

    public function test_mixed_team_women_shift_changes_expectation_only(): void
    {
        // A: 2 женщины + 4 мужчины (4.5), B: мужчины 4.5. Победа A «неожиданнее» → мужчины A растут сильнее, чем в чисто мужской A.
        $mk = function (string $kind): array {
            $men = $this->squad(4.5, $kind === 'mixed' ? 4 : 6);
            $women = $kind === 'mixed' ? [$this->player(4.5, 'f'), $this->player(4.5, 'f')] : [];
            $b = $this->squad(4.5);
            $ev = $this->event();
            $this->match($ev, $this->team($ev['event'], array_merge($men, $women)), $this->team($ev['event'], $b), '2026-10-01 10:00:00');
            return [$men[0], $women[0] ?? null];
        };
        [$manMixed, $woman] = $mk('mixed');
        [$manPure] = $mk('pure');
        $wMen = $this->squad(4.5); $wOm = array_map(fn () => $this->player(4.5, 'f'), range(1, 6));
        $ev = $this->event();
        $this->match($ev, $this->team($ev['event'], $wOm), $this->team($ev['event'], $wMen), '2026-10-01 12:00:00');
        $this->rebuild();

        $start = RatingScale::toMu(4.5);
        $this->assertGreaterThan($this->mu($manPure) - $start, $this->mu($manMixed) - $start, 'смешанная команда оценена слабее → выигрыш весомее');
        // однополая женская команда против мужской — без поправки: Δ как у чисто мужской
        $this->assertEqualsWithDelta($this->mu($manPure) - $start, $this->mu($wOm[0]) - $start, 0.001);
        // свой μ женщины обновляется как обычно (одно число, без сдвига)
        $this->assertEqualsWithDelta($this->mu($manMixed) - $start, $this->mu($woman) - $start, 0.001);
    }

    public function test_organizer_anchor_is_a_reset_point_and_survives_rebuild(): void
    {
        $a = $this->squad(3.0); $b = $this->squad(3.0);
        $ev = $this->event();
        $ta = $this->team($ev['event'], $a); $tb = $this->team($ev['event'], $b);
        $this->match($ev, $ta, $tb, '2026-10-01 10:00:00');
        $this->match($ev, $ta, $tb, '2026-10-20 10:00:00');
        $this->seedAnchor($a[0], 5.00, 'organizer', '2026-10-10 00:00:00');
        $this->rebuild();

        $h = DB::table('player_rating_history')->where('user_id', $a[0]->id)->orderBy('id')->get();
        $this->assertCount(2, $h);
        $this->assertEqualsWithDelta(RatingScale::toMu(5.0), (float) $h[1]->mu_before, 0.001, 'вторая игра идёт от точки отсчёта');
        $this->assertEqualsWithDelta(3.0, (float) $h[1]->sigma_before, 0.001, 'σ «умеренная»');
        $this->assertGreaterThan(5.0, (float) $a[0]->fresh()->classic_rating);
        $this->assertTrue((bool) $a[0]->fresh()->classic_rating_provisional, '2 матча < 5 — предварительный');
        $this->assertSame(2, (int) $a[0]->fresh()->classic_rating_games);
    }

    public function test_organizer_set_through_service_creates_anchor_and_self_after_games_is_ignored(): void
    {
        $a = $this->squad(3.0); $b = $this->squad(3.0);
        $ev = $this->event();
        $this->match($ev, $this->team($ev['event'], $a), $this->team($ev['event'], $b), '2026-10-01 10:00:00');
        $this->rebuild();
        $u = $a[0]->fresh();
        $cur = (float) $u->classic_rating;

        $this->assertNull(P::set($u, 'classic', 6.0, 'self', $u), 'self после первой игры не двигает рейтинг');
        $this->assertNull(P::set($u, 'classic', 6.0, 'test', $u));
        $this->assertEquals($cur, (float) $u->fresh()->classic_rating);
        $this->assertSame(1, DB::table('player_rating_anchors')->where('user_id', $u->id)->where('source', 'self')->count(), 'только исходный якорь');

        $org = $this->ratingActor();
        P::set($u->fresh(), 'classic', 5.50, 'organizer', $org);
        $this->assertSame(1, DB::table('player_rating_anchors')->where('user_id', $u->id)->where('source', 'organizer')->count());
        $this->rebuild();
        $this->assertEquals(5.50, (float) $u->fresh()->classic_rating, 'правка организатора пережила пересчёт');
    }

    public function test_teen_is_confirmed_by_games_from_five_matches(): void
    {
        $teen1 = $this->player(3.0, 'm', ['birth_date' => now()->subYears(15)->toDateString()]);   // 4 матча
        $teen2 = $this->player(3.0, 'm', ['birth_date' => now()->subYears(15)->toDateString()]);   // 5 матчей
        $ta = [$teen1, $teen2, ...$this->squad(3.0, 4)]; $tb = $this->squad(3.0, 6);
        $ev = $this->event();
        $a = $this->team($ev['event'], $ta); $b = $this->team($ev['event'], $tb);
        for ($i = 1; $i <= 5; $i++) {
            $m = $this->match($ev, $a, $b, "2026-10-0$i 10:00:00", $i % 2 === 1);
            $this->lineup($m, $a, $i === 5 ? [$teen2, ...array_slice($ta, 2)] : $ta);
            $this->lineup($m, $b, $tb);
        }
        $this->rebuild();

        $this->assertSame(4, (int) $teen1->fresh()->classic_rating_games);
        $this->assertNull($teen1->fresh()->classic_rating_confirmed_at, '4 матча — предварительный, не подтверждён');
        $this->assertSame(5, (int) $teen2->fresh()->classic_rating_games);
        $this->assertFalse((bool) $teen2->fresh()->classic_rating_provisional);
        $this->assertNotNull($teen2->fresh()->classic_rating_confirmed_at, 'с 5-го матча подтверждён играми');
    }

    public function test_unknown_lineup_weighs_half_and_rating_change_is_capped(): void
    {
        $k1 = $this->squad(3.0); $k2 = $this->squad(3.0); $u1 = $this->squad(3.0); $u2 = $this->squad(3.0);
        $e1 = $this->event(); $e2 = $this->event();
        $ka = $this->team($e1['event'], $k1); $kb = $this->team($e1['event'], $k2);
        $m = $this->match($e1, $ka, $kb, '2026-10-01 10:00:00');
        $this->lineup($m, $ka, $k1); $this->lineup($m, $kb, $k2);
        $this->match($e2, $this->team($e2['event'], $u1), $this->team($e2['event'], $u2), '2026-10-01 11:00:00');
        $this->rebuild();
        $start = RatingScale::toMu(3.0);
        $known = $this->mu($k1[0]) - $start; $unknown = $this->mu($u1[0]) - $start;
        $this->assertGreaterThan(0, $unknown);
        $this->assertEqualsWithDelta(0.5, $unknown / $known, 0.01, 'состав неизвестен — вес 0.5');

        // сильнейший «сюрприз»: за матч рейтинг не меняется больше чем на 0.20 (без подтяжки новичков — проверяем именно ограничение)
        config(['rating.reliability_enabled' => false]);
        $w = $this->squad(1.5); $l = $this->squad(6.5);
        $e3 = $this->event();
        $ta = $this->team($e3['event'], $w); $tb = $this->team($e3['event'], $l);
        $m3 = $this->match($e3, $ta, $tb, '2026-10-02 10:00:00');
        $this->lineup($m3, $ta, $w); $this->lineup($m3, $tb, $l);
        $this->rebuild();
        $this->assertEqualsWithDelta(1.5 + 0.20, (float) $w[0]->fresh()->classic_rating, 0.011);
        $this->assertEqualsWithDelta(6.5 - 0.20, (float) $l[0]->fresh()->classic_rating, 0.011);
        config(['rating.reliability_enabled' => true]);
    }

    public function test_reliable_strength_pulls_preliminary_players_to_three_and_caps_unconfirmed_teen(): void
    {
        $run = function (bool $reliable, bool $teen): float {
            config(['rating.reliability_enabled' => $reliable]);
            $extra = $teen ? ['birth_date' => now()->subYears(15)->toDateString()] : [];
            $a = [$this->player(5.0, 'm', $extra), ...$this->squad(5.0, 5)]; $b = $this->squad(3.0);
            $ev = $this->event();
            $ta = $this->team($ev['event'], $a); $tb = $this->team($ev['event'], $b);
            $m = $this->match($ev, $ta, $tb, '2026-10-01 10:00:00');
            $this->lineup($m, $ta, $a); $this->lineup($m, $tb, $b);
            $this->rebuild();
            return $this->mu($a[0]) - RatingScale::toMu(5.0);
        };
        $off = $run(false, false);
        $on = $run(true, false);
        // новички (0 матчей) в оценке силы = 3.00 → победа над равными «неожиданнее», чем при заявленных 5.0 против 3.0
        $this->assertGreaterThan($off, $on);
        // свой μ обновляется по настоящему μ: старт — заявленный рейтинг, Δ в пределах ограничения ±0.20 рейтинга (1.0 μ)
        $this->assertLessThanOrEqual(1.0 + 1e-6, $on);
        $this->assertGreaterThanOrEqual(0, $off);

        // подросток без подтверждения: сила не выше 3.49 (и 0 матчей → 3.00) — тот же результат, что у взрослого новичка
        $this->assertEqualsWithDelta($on, $run(true, true), 0.001);
        config(['rating.reliability_enabled' => true]);
    }

    public function test_strength_uses_state_at_match_time(): void
    {
        // у игрока 5 матчей к моменту шестого → n/5 = 1 → сила = настоящий рейтинг, без подтяжки
        $a = $this->squad(5.0); $b = $this->squad(3.0);
        $ev = $this->event();
        $ta = $this->team($ev['event'], $a); $tb = $this->team($ev['event'], $b);
        $ids = [];
        for ($i = 1; $i <= 6; $i++) {
            $m = $this->match($ev, $ta, $tb, "2026-10-0$i 10:00:00");
            $this->lineup($m, $ta, $a); $this->lineup($m, $tb, $b);
            $ids[] = $m;
        }
        $this->rebuild();
        $h = DB::table('player_rating_history')->where('user_id', $a[0]->id)->orderBy('id')->get();
        $this->assertCount(6, $h);
        $d1 = $h[0]->mu_after - $h[0]->mu_before;   // n=0: сила 3.00 против 3.00 — выигрыш весомый
        $d6 = $h[5]->mu_after - $h[5]->mu_before;   // n=5: сила 5.0 против 3.0 — выигрыш ожидаем, Δ меньше
        $this->assertGreaterThan($d6, $d1);
    }

    public function test_provisional_marker_and_hints_by_match_count(): void
    {
        $this->assertFalse(RatingScale::isProvisional(0));
        $this->assertTrue(RatingScale::isProvisional(1));
        $this->assertTrue(RatingScale::isProvisional(4));
        $this->assertFalse(RatingScale::isProvisional(5));

        $u0 = $this->player(3.0);
        $this->assertSame('3.00', level_rating_text($u0, 'classic'));
        $this->assertSame(__('levelscheme.declared'), level_provisional_text($u0, 'classic'));
        $u1 = $this->player(3.0); $u1->classic_rating_provisional = true; $u1->classic_rating_games = 2;
        $this->assertSame('≈3.00', level_rating_text($u1, 'classic'));
        $this->assertSame(__('levelscheme.provisional'), level_provisional_text($u1, 'classic'));
        $u5 = $this->player(3.0); $u5->classic_rating_games = 7;
        $this->assertSame('3.00', level_rating_text($u5, 'classic'));
        $this->assertSame('', level_provisional_text($u5, 'classic'));
    }

    public function test_clamp_and_rebuild_is_idempotent_and_deleting_match_restores_declared(): void
    {
        $a = $this->squad(6.95); $b = $this->squad(6.95);
        $ev = $this->event();
        $ta = $this->team($ev['event'], $a); $tb = $this->team($ev['event'], $b);
        $ids = [];
        for ($i = 0; $i < 6; $i++) {
            $ids[] = $m = $this->match($ev, $ta, $tb, '2026-10-0' . ($i + 1) . ' 10:00:00');
            $this->lineup($m, $ta, $a); $this->lineup($m, $tb, $b);
        }
        $this->rebuild();
        $this->assertSame(7.00, (float) $a[0]->fresh()->classic_rating);
        $this->assertLessThan(6.95, (float) $b[0]->fresh()->classic_rating);
        $first = (float) $a[1]->fresh()->classic_rating;
        $mu1 = $this->mu($a[1]);

        $this->rebuild();
        $this->assertEquals($mu1, $this->mu($a[1]), 'повторный пересчёт не накручивает');
        $this->assertEquals($first, (float) $a[1]->fresh()->classic_rating);

        DB::table('tournament_matches')->whereIn('id', $ids)->delete();
        $this->rebuild();
        $this->assertEquals(6.95, (float) $a[1]->fresh()->classic_rating, 'матчей нет — рейтинг по заявленному');
        $this->assertSame('self', $a[1]->fresh()->classic_rating_source);
        $this->assertFalse((bool) $a[1]->fresh()->classic_rating_provisional);
    }

    public function test_unequal_team_sizes_do_not_blow_up_ratings(): void
    {
        // старый матч без состава: 6 «подтверждённых» против 9 — победа меньшей команды не должна давать скачок
        $a = $this->squad(3.0, 6); $b = $this->squad(3.0, 9);
        $ev = $this->event();
        $this->match($ev, $this->team($ev['event'], $a), $this->team($ev['event'], $b), '2026-10-01 10:00:00');
        $this->rebuild();
        $d = $this->mu($a[0]) - RatingScale::toMu(3.0);
        $this->assertGreaterThan(0, $d);
        $this->assertLessThan(1.5, $d);
        $this->assertGreaterThan(3.0, (float) PlayerCareerStats::where('user_id', $a[0]->id)->value('sigma'), 'σ не обваливается');
    }

    public function test_event_registrations_are_not_touched(): void
    {
        $before = DB::table('event_registrations')->count();
        $a = $this->squad(4.0); $b = $this->squad(4.0);
        $ev = $this->event();
        $this->match($ev, $this->team($ev['event'], $a), $this->team($ev['event'], $b), '2026-10-01 10:00:00');
        $this->rebuild();
        $this->assertSame($before, DB::table('event_registrations')->count());
    }

    public function test_merged_account_is_counted_by_common_history(): void
    {
        $p = $this->player(3.0); $s = $this->player(3.0);
        $x = $this->squad(3.0, 5); $y = $this->squad(3.0, 5);
        $e1 = $this->event(); $e2 = $this->event();
        $this->match($e1, $this->team($e1['event'], array_merge([$p], $x)), $this->team($e1['event'], $this->squad(3.0, 6)), '2026-10-01 10:00:00');
        $this->match($e2, $this->team($e2['event'], array_merge([$s], $y)), $this->team($e2['event'], $this->squad(3.0, 6)), '2026-10-02 10:00:00');
        $this->rebuild();
        $this->assertSame(1, DB::table('player_rating_recalc')->where('user_id', $p->id)->value('games_counted'));

        $actor = $this->organizer();
        $this->actingAs($actor);
        app(UserMergeService::class)->merge($p->fresh(), $s->fresh(), $actor);
        $this->rebuild(); // в проде это делает джоба, поставленная merge()
        $this->assertSame(2, DB::table('player_rating_recalc')->where('user_id', $p->id)->value('games_counted'));
        $this->assertSame(0, DB::table('player_rating_anchors')->where('user_id', $s->id)->count());
    }

    public function test_switch_off_does_not_write_user_ratings_or_snapshot(): void
    {
        config(['rating.games_enabled' => false]);
        $a = $this->squad(4.0); $b = $this->squad(4.0);
        $ev = $this->event();
        $this->match($ev, $this->team($ev['event'], $a), $this->team($ev['event'], $b), '2026-10-01 10:00:00');
        $this->rebuild();
        $this->assertSame(4.0, (float) $a[0]->fresh()->classic_rating);
        $this->assertSame('self', $a[0]->fresh()->classic_rating_source);
        $this->assertSame(0, DB::table('player_rating_recalc')->where('user_id', $a[0]->id)->count());
        $this->assertGreaterThan(RatingScale::toMu(4.0), $this->mu($a[0]), 'внутренние μ при этом считаются');

        // явная запись (команда ratings:recalc-history --apply) работает независимо от выключателя
        app(TournamentOpenSkillService::class)->rebuildAll(false, null, true);
        $this->assertSame('games', $a[0]->fresh()->classic_rating_source);
        $this->assertSame(1, DB::table('player_rating_recalc')->where('user_id', $a[0]->id)->count());
    }

    public function test_last_event_delta_sums_event_matches_and_expires(): void
    {
        RatingDeltaService::flush();
        $a = $this->squad(4.0); $b = $this->squad(4.0);
        $old = $this->event(); $new = $this->event();
        $ta = $this->team($old['event'], $a); $tb = $this->team($old['event'], $b);
        $this->match($old, $ta, $tb, now()->subDays(6)->format('Y-m-d H:i:s'));            // старое мероприятие (6 дн.)
        $ta2 = $this->team($new['event'], $a); $tb2 = $this->team($new['event'], $b);
        $this->match($new, $ta2, $tb2, now()->subDays(2)->format('Y-m-d H:i:s'));          // последнее — два матча
        $this->match($new, $ta2, $tb2, now()->subDays(2)->addHour()->format('Y-m-d H:i:s'));
        $this->rebuild();
        RatingDeltaService::flush();

        $h = DB::table('player_rating_history')->where('user_id', $a[0]->id)->where('event_id', $new['event'])->orderBy('id')->get();
        $this->assertCount(2, $h);
        $exp = 0.0;
        foreach ($h as $r) { $exp += RatingScale::toRating((float) $r->mu_after) - RatingScale::toRating((float) $r->mu_before); }
        $d = RatingDeltaService::get($a[0]->id, 'classic');
        $this->assertNotNull($d);
        $this->assertEqualsWithDelta(round($exp, 2), $d['delta'], 0.0001);
        $this->assertGreaterThan(0, $d['delta']);
        $this->assertStringContainsString('Т', $d['event']);
        $this->assertSame(now()->subDays(2)->addHour()->format('Y-m-d H'), $d['date']->format('Y-m-d H'));
        $this->assertLessThan(0, RatingDeltaService::get($b[0]->id, 'classic')['delta']);
        $this->assertNull(RatingDeltaService::get($a[0]->id, 'beach'), 'по направлению');

        // ручная правка организатора в изменение не входит (в history её нет)
        P::set($a[0]->fresh(), 'classic', 6.0, 'organizer', $this->ratingActor());
        RatingDeltaService::flush();
        $this->assertEqualsWithDelta(round($exp, 2), RatingDeltaService::get($a[0]->id, 'classic')['delta'], 0.0001);

        // дольше 10 дней — не показываем; выключатель — не показываем
        config(['rating.delta_show_days' => 1]);
        RatingDeltaService::flush();
        $this->assertNull(RatingDeltaService::get($a[0]->id, 'classic'));
        config(['rating.delta_show_days' => 10, 'rating.games_enabled' => false]);
        RatingDeltaService::flush();
        $this->assertNull(RatingDeltaService::get($a[0]->id, 'classic'));
        config(['rating.games_enabled' => true]);
        RatingDeltaService::flush();
    }

    public function test_delta_component_renders_signed_small_number_with_tip(): void
    {
        RatingDeltaService::flush();
        $a = $this->squad(4.0); $b = $this->squad(4.0);
        $ev = $this->event();
        $this->match($ev, $this->team($ev['event'], $a), $this->team($ev['event'], $b), now()->subDay()->format('Y-m-d H:i:s'));
        $this->rebuild();
        RatingDeltaService::flush();
        $html = \Illuminate\Support\Facades\Blade::render('<x-rating-delta :user-id="$id" dir="classic" />', ['id' => $a[0]->id]);
        $this->assertMatchesRegularExpression('/rdelta-up.*info-tip-trigger">\+0\.\d{2}<\/span><span class="info-tip-content">За «Т\d+», \d{2}\.\d{2}\.\d{4}</', $html);
        $html2 = \Illuminate\Support\Facades\Blade::render('<x-rating-delta :user-id="$id" dir="classic" />', ['id' => $b[0]->id]);
        $this->assertStringContainsString('rdelta-down', $html2);
        $this->assertStringContainsString('−0.', $html2);
    }

    public function test_dry_run_changes_nothing(): void
    {
        $a = $this->squad(4.0); $b = $this->squad(4.0);
        $ev = $this->event();
        $this->match($ev, $this->team($ev['event'], $a), $this->team($ev['event'], $b), '2026-10-01 10:00:00');
        $seen = null;
        app(TournamentOpenSkillService::class)->rebuildAll(true, function () use ($a, &$seen) {
            $seen = (float) User::find($a[0]->id)->classic_rating;
        });
        $this->assertGreaterThan(4.0, $seen);
        $this->assertSame(4.0, (float) $a[0]->fresh()->classic_rating);
        $this->assertSame(0, DB::table('player_rating_recalc')->where('user_id', $a[0]->id)->count());
    }

    /** Один матч: слабая команда (1.0) побеждает сильную (7.0) — большой скачок; возвращает [Δрейтинга победителя, σ победителя]. */
    private function upsetOnce(): array
    {
        $a = $this->squad(1.0); $b = $this->squad(7.0);
        $ev = $this->event();
        $this->match($ev, $this->team($ev['event'], $a), $this->team($ev['event'], $b), '2026-10-01 10:00:00');
        $this->rebuild();
        $w = $a[0]->fresh();
        $sigma = (float) PlayerCareerStats::where('user_id', $w->id)->where('direction', 'classic')->value('sigma');

        return [round((float) $w->classic_rating - 1.0, 2), $sigma];
    }

    public function test_fast_convergence_is_off_by_default_and_switch_controls_rules(): void
    {
        $this->assertFalse((bool) config('rating.fast_converge_enabled'));
        config(['rating.max_delta_first_matches' => 0.01]);          // при выключенном флаге значение не действует
        [$d0, $s0] = $this->upsetOnce();
        $this->assertGreaterThan(0.02, $d0);

        config(['rating.fast_converge_enabled' => true, 'rating.max_delta_first_matches' => 0.40]);
        [$d1, $s1] = $this->upsetOnce();
        $this->assertGreaterThan($d0, $d1, 'старт с σ 5.0 двигает рейтинг сильнее');
        $this->assertGreaterThan($s0, $s1, 'σ после матча выше');
    }

    public function test_fast_convergence_higher_cap_applies_to_first_five_matches_only(): void
    {
        // обычный лимит занижен до 0.03, у первых матчей — 0.40: первые пять двигают рейтинг заметно, шестой — не больше 0.03
        config(['rating.fast_converge_enabled' => true, 'rating.max_delta_first_matches' => 0.40, 'rating.max_delta_per_match' => 0.03]);
        $a = $this->squad(1.0); $b = $this->squad(7.0);
        $prev = 1.0; $deltas = [];
        foreach (range(1, 6) as $i) {
            $ev = $this->event();
            $this->match($ev, $this->team($ev['event'], $a), $this->team($ev['event'], $b), sprintf('2026-10-%02d 10:00:00', $i));
            $this->rebuild();
            $r = (float) $a[0]->fresh()->classic_rating;
            $deltas[$i] = round($r - $prev, 2);
            $prev = $r;
        }
        foreach (range(1, 5) as $i) {
            $this->assertGreaterThan(0.031, $deltas[$i], "матч $i: лимит первых матчей выше обычного; " . json_encode($deltas));
        }
        $this->assertLessThanOrEqual(0.0301, $deltas[6], 'шестой матч — обычный лимит');
    }
}
