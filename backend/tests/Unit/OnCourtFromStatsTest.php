<?php

namespace Tests\Unit;

use App\Services\RatingBench\OnCourtFromStats;
use App\Services\TournamentOpenSkillService;
use Tests\TestCase;

/** Состав из статистики: правило весов и ограничение P2. БД не нужна. */
class OnCourtFromStatsTest extends TestCase
{
    public function test_four_cases_and_skip_without_reserves(): void
    {
        $this->assertNull(OnCourtFromStats::weights([1, 2, 3, 4, 5, 6], [1, 2, 3, 4, 5, 6], 6));
        $this->assertNull(OnCourtFromStats::weights([1, 2, 3, 4, 5, 6, 7], [], 6));

        $eq = OnCourtFromStats::weights([1, 2, 3, 4, 5, 6, 7], [1, 2, 3, 4, 5, 6], 6);
        $this->assertEqualsCanonicalizing([1, 2, 3, 4, 5, 6], array_keys($eq));
        $this->assertEqualsWithDelta(1.0, $eq[1], 1e-9);

        $more = OnCourtFromStats::weights([1, 2, 3, 4, 5, 6, 7, 8], [1, 2, 3, 4, 5, 6, 7, 8], 6);
        $this->assertCount(8, $more);
        $this->assertEqualsWithDelta(6 / 8, $more[8], 1e-9);
        $this->assertArrayNotHasKey(9, $more);

        $less = OnCourtFromStats::weights([1, 2, 3, 4, 5, 6, 7], [1, 2, 3, 4, 5], 6);
        $this->assertEqualsWithDelta(1.0, $less[1], 1e-9);
        $this->assertEqualsWithDelta(0.5, $less[6], 1e-9);
        $this->assertEqualsWithDelta(0.5, $less[7], 1e-9);
        $this->assertEqualsWithDelta(6.0, array_sum($less), 1e-9);
    }

    public function test_outsider_in_stats_does_not_count(): void
    {
        $w = OnCourtFromStats::weights([1, 2, 3, 4, 5, 6, 7], [1, 2, 3, 4, 5, 6, 99], 6);
        $this->assertArrayNotHasKey(99, $w);
        $this->assertCount(6, $w);
    }

    public function test_p2_weighted_shift_not_above_same_rating_full_player(): void
    {
        $svc = new TournamentOpenSkillService();
        $m = new \ReflectionMethod($svc, 'computeUpdateV2');
        $m->setAccessible(true);
        // Два игрока с крайними одинаковыми рейтингами в одной команде: вес 0.5 и вес 1.
        $ratings = [
            ['mu' => 15.0, 'sigma' => 3.0], // uid 1, rating 1.00, вес 1
            ['mu' => 15.0, 'sigma' => 3.0], // uid 2, rating 1.00, вес 0.5
            ['mu' => 45.0, 'sigma' => 3.0], // uid 3, rating 7.00, вес 1
            ['mu' => 45.0, 'sigma' => 3.0], // uid 4, rating 7.00, вес 0.5
        ];
        $opp = [
            ['mu' => 25.0, 'sigma' => 3.0],
            ['mu' => 25.0, 'sigma' => 3.0],
            ['mu' => 25.0, 'sigma' => 3.0],
            ['mu' => 25.0, 'sigma' => 3.0],
            ['mu' => 25.0, 'sigma' => 3.0],
            ['mu' => 25.0, 'sigma' => 3.0],
        ];
        $seat = [1 => 1.0, 2 => 0.5, 3 => 1.0, 4 => 0.5, 10 => 1, 11 => 1, 12 => 1, 13 => 1, 14 => 1, 15 => 1];
        [$nw] = $m->invoke($svc, $ratings, $opp, 1.0, [], [1, 2, 3, 4], [10, 11, 12, 13, 14, 15], [], [[25, 10, 25], [25, 10, 25]], null, null, 'classic', null, $seat, null);
        $d1 = abs($nw[0]['mu'] - 15.0);
        $d2 = abs($nw[1]['mu'] - 15.0);
        $d3 = abs($nw[2]['mu'] - 45.0);
        $d4 = abs($nw[3]['mu'] - 45.0);
        $this->assertLessThanOrEqual($d1 * 0.5 + 1e-6, $d2, 'вес 0.5 при том же низком рейтинге не больше половины');
        $this->assertLessThanOrEqual($d3 * 0.5 + 1e-6, $d4, 'вес 0.5 при том же высоком рейтинге не больше половины');
    }

    public function test_flag_off_update_ignores_absent_weights(): void
    {
        $svc = new TournamentOpenSkillService();
        $m = new \ReflectionMethod($svc, 'computeUpdateV2');
        $m->setAccessible(true);
        $w = [['mu' => 26.0, 'sigma' => 3.0], ['mu' => 24.0, 'sigma' => 3.0]];
        $l = [['mu' => 25.0, 'sigma' => 3.0], ['mu' => 25.0, 'sigma' => 3.0]];
        $sets = [[25, 20, 25], [25, 18, 25]];
        [$a] = $m->invoke($svc, $w, $l, 1.0, [], [1, 2], [3, 4], [], $sets, null, null, 'classic', null);
        [$b] = $m->invoke($svc, $w, $l, 1.0, [], [1, 2], [3, 4], [], $sets, null, null, 'classic', null, null, null);
        $this->assertSame($a[0]['mu'], $b[0]['mu']);
        $this->assertSame($a[1]['sigma'], $b[1]['sigma']);
    }
}
