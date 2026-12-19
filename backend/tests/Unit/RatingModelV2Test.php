<?php

namespace Tests\Unit;

use App\Services\RatingBench\BenchEngine;
use App\Services\RatingModel;
use App\Services\TournamentOpenSkillService;
use Tests\TestCase;

/** Модель v2 в боевом сервисе совпадает со стендом ratings:bench (BEST-F3); выключатель и поправка по полу. */
class RatingModelV2Test extends TestCase
{
    private function prodUpdate(array $w, array $l, array $shift, ?array $sets, ?string $evening = null, float $weight = 1.0): array
    {
        config(['rating.model_v2' => true]);
        $svc = new TournamentOpenSkillService();
        $m = new \ReflectionMethod($svc, 'computeUpdateV2'); $m->setAccessible(true);
        $wr = array_map(fn ($r) => ['mu' => (new BenchEngine([]))->toMu($r), 'sigma' => 3.0], $w['r']);
        $lr = array_map(fn ($r) => ['mu' => (new BenchEngine([]))->toMu($r), 'sigma' => 3.0], $l['r']);
        return $m->invoke($svc, $wr, $lr, $weight, $shift, $w['ids'], $l['ids'], [], $sets, $evening);
    }

    private function bench(array $A, array $B, array $genders, array $sets, array $extra = [], array $ov = []): BenchEngine
    {
        $decl = [];
        foreach ($A['ids'] as $i => $u) $decl['classic'][$u][] = ['at' => 0, 'rating' => $A['r'][$i], 'source' => 'organizer'];
        foreach ($B['ids'] as $i => $u) $decl['classic'][$u][] = ['at' => 0, 'rating' => $B['r'][$i], 'source' => 'organizer'];
        $e = new BenchEngine($ov + ['v1' => true, 'v3' => true, 'f1' => true, 'f2' => true, 'f2_offset' => 0.5, 'reliability' => 0.0], $genders, $decl);
        $e->process($extra + ['id' => 1, 'ts' => 1000, 'dir' => 'classic', 'teamA' => $A['ids'], 'teamB' => $B['ids'], 'rosterA' => $A['ids'], 'rosterB' => $B['ids'],
            'lineup_known' => true, 'weight' => 1.0, 'sets' => $sets, 'winner' => 'A', 'kb' => false, 'evening' => null]);
        return $e;
    }

    public function test_prod_v2_matches_bench_best(): void
    {
        config(['rating.gender_offset' => 0.5]);
        $A = ['ids' => [1, 2], 'r' => [3.4, 3.1]]; $B = ['ids' => [3, 4], 'r' => [3.0, 2.8]];
        $g = [1 => 'm', 2 => 'f', 3 => 'm', 4 => 'f'];
        $setsA = [[25, 20, 25], [20, 25, 25], [15, 10, 15]];   // A выиграла 2:1
        $e = $this->bench($A, $B, $g, $setsA);
        [$nw, $nl] = $this->prodUpdate($A, $B, [2, 4], $setsA);
        foreach ([1 => $nw[0], 2 => $nw[1], 3 => $nl[0], 4 => $nl[1]] as $uid => $p) {
            $s = $e->players('classic')[$uid];
            $this->assertEqualsWithDelta($s['mu'], $p['mu'], 2e-3, "mu игрока $uid");
            $this->assertEqualsWithDelta($s['sigma'], $p['sigma'], 2e-3, "sigma игрока $uid");
        }
    }

    public function test_prod_v2_winner_never_loses_rating(): void
    {
        $A = ['ids' => [1, 2], 'r' => [3.0, 3.0]]; $B = ['ids' => [3, 4], 'r' => [3.0, 3.0]];
        [$nw, $nl] = $this->prodUpdate($A, $B, [], [[25, 23, 25], [25, 23, 25], [0, 15, 15]]);
        $mu0 = (new BenchEngine([]))->toMu(3.0);
        foreach ($nw as $p) $this->assertGreaterThanOrEqual($mu0 - 1e-6, $p['mu']);
        foreach ($nl as $p) $this->assertLessThanOrEqual($mu0 + 1e-6, $p['mu']);
    }

    public function test_prod_v2_loser_who_beats_expectation_gets_zero_shift_and_sigma_stays(): void
    {
        // сильные (4.5) выиграли у слабых (1.5) на тесной партии 25:24 — слабые лучше ожиданий, но проиграли: μ не растёт, σ почти не падает
        $A = ['ids' => [1, 2], 'r' => [4.5, 4.5]]; $B = ['ids' => [3, 4], 'r' => [1.5, 1.5]];
        [$nw, $nl] = $this->prodUpdate($A, $B, [], [[25, 24, 25], [25, 24, 25]]);
        $muB = (new BenchEngine([]))->toMu(1.5);
        foreach ($nl as $p) {
            $this->assertEqualsWithDelta($muB, $p['mu'], 1e-6);
            $this->assertGreaterThan(3.0 - 0.02, $p['sigma']);      // σ старта 3.0 почти не изменилась
        }
        $muA = (new BenchEngine([]))->toMu(4.5);
        foreach ($nw as $p) $this->assertGreaterThanOrEqual($muA - 1e-6, $p['mu']);
    }

    public function test_prod_v2_kb_evening_cap(): void
    {
        config(['rating.model_v2' => true, 'rating.kb_cap_event' => 0.40]);
        $svc = new TournamentOpenSkillService();
        $m = new \ReflectionMethod($svc, 'computeUpdateV2'); $m->setAccessible(true);
        $mu = (new BenchEngine([]))->toMu(3.0);
        $w = [['mu' => $mu, 'sigma' => 8.3], ['mu' => $mu, 'sigma' => 8.3]]; $l = $w;
        $cum = 0.0;
        for ($i = 0; $i < 12; $i++) {
            [$nw] = $m->invoke($svc, $w, $l, 1.0, [], [1, 2], [3, 4], [], [[21, 5, 21]], 'kb1');
            $cum += ($nw[0]['mu'] - $mu) * 0.2;
        }
        $this->assertLessThanOrEqual(0.40 + 1e-3, $cum);
        $this->assertGreaterThan(0.39, $cum);
    }

    public function test_set_stats_same_as_bench(): void
    {
        foreach ([[0.5, 25], [0.63, 21], [0.4, 15]] as [$p, $T]) {
            $this->assertEqualsWithDelta(BenchEngine::setStats($p, $T)[0], RatingModel::setStats($p, $T)[0], 1e-12);
            $this->assertEqualsWithDelta(BenchEngine::setStats($p, $T)[1], RatingModel::setStats($p, $T)[1], 1e-12);
        }
    }

    public function test_gender_offset_single_parameter_in_quality(): void
    {
        $q = new \App\Services\PlayerQualityService();
        $team = [['rating' => 3.5, 'is_female' => true], ['rating' => 3.5, 'is_female' => true], ['rating' => 3.5, 'is_female' => false]];
        config(['rating.model_v2' => false]);
        $this->assertEqualsWithDelta(3.5, $q->compute($team), 1e-9, 'женщин > мужчин — без понижения (как раньше)');
        config(['rating.model_v2' => true, 'rating.gender_offset' => 0.5]);
        $this->assertEqualsWithDelta((3.0 + 3.0 + 3.5) / 3, $q->compute($team), 0.006, 'v2: −0.50 каждой женщине, пока есть мужчина');
        $this->assertEqualsWithDelta(3.5, $q->compute([['rating' => 3.5, 'is_female' => true], ['rating' => 3.5, 'is_female' => true]]), 1e-9, 'без мужчин поправки нет');
    }

    private function shiftFor(array $w, array $l, array $g): array
    {
        $svc = new TournamentOpenSkillService();
        $m = new \ReflectionMethod($svc, 'womenAnyShift'); $m->setAccessible(true);
        return $m->invoke($svc, $w, $l, $g);
    }

    public function test_f2_is_per_match_all_women_of_both_teams_when_any_man_on_court(): void
    {
        $g = [];
        foreach (range(1, 6) as $i) $g[$i] = 'f';                       // 1–6: Ж
        foreach ([7, 8] as $i) $g[$i] = 'm';                            // 7–8: М
        foreach (range(9, 12) as $i) $g[$i] = 'f';                      // 9–12: Ж
        foreach (range(13, 18) as $i) $g[$i] = 'f';                     // 13–18: Ж (отдельная команда)
        foreach (range(19, 24) as $i) $g[$i] = 'm';                     // 19–24: М
        foreach (range(25, 27) as $i) $g[$i] = 'm';
        foreach (range(28, 30) as $i) $g[$i] = 'f';

        // 6Ж vs 2М+4Ж: поправка ВСЕМ женщинам обеих команд (6 + 4)
        $this->assertEqualsCanonicalizing(array_merge(range(1, 6), range(9, 12)), $this->shiftFor(range(1, 6), [7, 8, 9, 10, 11, 12], $g));
        // 6Ж vs 6Ж и 6М vs 6М — без поправки
        $this->assertSame([], $this->shiftFor(range(1, 6), range(13, 18), $g));
        $this->assertSame([], $this->shiftFor(range(19, 24), [25, 26, 27, 7, 8, 100], $g + [100 => 'm']));
        // 3М+3Ж vs 6М: поправка трём женщинам
        $this->assertEqualsCanonicalizing([28, 29, 30], $this->shiftFor([25, 26, 27, 28, 29, 30], range(19, 24), $g));
    }

    public function test_f2_bench_6w_vs_2m4w_favorite_is_mixed_team_and_pure_matches_have_no_offset(): void
    {
        $g = []; foreach (range(1, 6) as $i) $g[$i] = 'f'; foreach ([7, 8] as $i) $g[$i] = 'm'; foreach (range(9, 12) as $i) $g[$i] = 'f';
        $decl = ['classic' => []]; foreach (range(1, 12) as $u) $decl['classic'][$u][] = ['at' => 0, 'rating' => 3.0, 'source' => 'organizer'];
        $run = function (array $A, array $B, array $g) use ($decl) {
            $e = new BenchEngine(['v1' => true, 'v3' => true, 'f1' => true, 'f2' => true, 'f2_offset' => 0.5, 'reliability' => 0.0], $g, $decl);
            $e->process(['id' => 1, 'ts' => 1000, 'dir' => 'classic', 'teamA' => $A, 'teamB' => $B, 'rosterA' => $A, 'rosterB' => $B,
                'lineup_known' => true, 'weight' => 1.0, 'sets' => [[25, 20, 25]], 'winner' => 'A', 'kb' => false, 'evening' => null]);
            return $e->rows[0]['pw'];   // вероятность победы победителя (A), по оценке силы до матча
        };
        $this->assertLessThan(0.5, $run(range(1, 6), [7, 8, 9, 10, 11, 12], $g), '6Ж слабее: фаворит 2М+4Ж');
        $this->assertEqualsWithDelta(0.5, $run(range(1, 6), range(1, 6), $g), 1e-6);
        $gm = array_fill(1, 12, 'm');
        $this->assertEqualsWithDelta(0.5, $run(range(1, 6), range(7, 12), $gm), 1e-6, '6М vs 6М — без поправки');
    }

    public function test_p2_keeps_team_sum_and_gives_stronger_player_smaller_share_on_win(): void
    {
        $A = [1, 2, 3]; $B = [4, 5, 6]; $r = [1 => 4.5, 2 => 3.0, 3 => 2.0, 4 => 3.0, 5 => 3.0, 6 => 3.0];
        $decl = ['classic' => []]; foreach ($r as $u => $x) $decl['classic'][$u][] = ['at' => 0, 'rating' => $x, 'source' => 'organizer'];
        $run = function (array $ov) use ($A, $B, $decl) {
            $e = new BenchEngine(["v1" => true, "v3" => true, "reliability" => 0.0] + $ov, array_fill(1, 6, 'm'), $decl);
            $e->process(['id' => 1, 'ts' => 1000, 'dir' => 'classic', 'teamA' => $A, 'teamB' => $B, 'rosterA' => $A, 'rosterB' => $B,
                'lineup_known' => true, 'weight' => 1.0, 'sets' => [[25, 18, 25], [25, 20, 25]], 'winner' => 'A', 'kb' => false, 'evening' => null]);
            return array_map(fn ($u) => $e->players('classic')[$u]['mu'] - $e->toMu($decl['classic'][$u][0]['rating']), array_combine($A, $A));
        };
        $p0 = $run([]); $p2 = $run(['p2_k' => 0.3]);
        // каждый μ пишется с точностью колонки (3 знака), сумма трёх округлений может разойтись на 0.001
        $this->assertEqualsWithDelta(array_sum($p0), array_sum($p2), 1.5e-3, 'сумма сдвигов команды сохраняется');
        $this->assertLessThan($p0[1], $p2[1], 'сильнейший при победе получает меньше');
        $this->assertGreaterThan($p0[3], $p2[3], 'слабейший — больше');
    }

    public function test_prod_p2_matches_bench_and_is_classic_only(): void
    {
        config(['rating.model_v2' => true, 'rating.p2_k' => 0.10]);
        $A = ['ids' => [1, 2, 3], 'r' => [4.2, 3.0, 2.0]]; $B = ['ids' => [4, 5, 6], 'r' => [3.0, 3.1, 2.9]];
        $sets = [[25, 20, 25], [25, 22, 25]];
        $decl = ['classic' => []]; foreach (array_merge($A['ids'], $B['ids']) as $i => $u) $decl['classic'][$u][] = ['at' => 0, 'rating' => array_merge($A['r'], $B['r'])[$i], 'source' => 'organizer'];
        $e = new BenchEngine(['v1' => true, 'v3' => true, 'f1' => true, 'reliability' => 0.0, 'p2_k' => 0.10], [], $decl);
        $e->process(['id' => 1, 'ts' => 1000, 'dir' => 'classic', 'teamA' => $A['ids'], 'teamB' => $B['ids'], 'rosterA' => $A['ids'], 'rosterB' => $B['ids'],
            'lineup_known' => true, 'weight' => 1.0, 'sets' => $sets, 'winner' => 'A', 'kb' => false, 'evening' => null]);

        $svc = new TournamentOpenSkillService();
        $m = new \ReflectionMethod($svc, 'computeUpdateV2'); $m->setAccessible(true);
        $mu = fn ($r) => (new BenchEngine([]))->toMu($r);
        $wr = array_map(fn ($r) => ['mu' => $mu($r), 'sigma' => 3.0], $A['r']); $lr = array_map(fn ($r) => ['mu' => $mu($r), 'sigma' => 3.0], $B['r']);
        [$nw] = $m->invoke($svc, $wr, $lr, 1.0, [], $A['ids'], $B['ids'], [], $sets, null, null, 'classic');
        foreach ($A['ids'] as $i => $u) $this->assertEqualsWithDelta($e->players('classic')[$u]['mu'], $nw[$i]['mu'], 2e-3, "P2 mu игрока $u");
        $this->assertGreaterThan($nw[0]['mu'] - $mu(4.2), $nw[2]['mu'] - $mu(2.0), 'слабейший получил больше сильнейшего');

        [$nwBeach] = $m->invoke($svc, $wr, $lr, 1.0, [], $A['ids'], $B['ids'], [], $sets, null, null, 'beach');
        [$nwNone] = $m->invoke($svc, $wr, $lr, 1.0, [], $A['ids'], $B['ids'], [], $sets, null, null, null);
        $this->assertEqualsWithDelta($nwNone[0]['mu'], $nwBeach[0]['mu'], 1e-9, 'пляж без P2');
    }
}
