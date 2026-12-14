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
}
