<?php

namespace Tests\Unit;

use App\Services\RatingBench\BenchEngine;
use App\Services\RatingBench\BenchSynthetic;
use App\Services\TournamentOpenSkillService;
use Tests\TestCase;

/** Формулы стенда ratings:bench: V0 совпадает с боевым расчётом, пределы множителей, потолки, поправки. */
class RatingBenchTest extends TestCase
{
    private function eng(array $ov = [], array $genders = [], array $ratings = []): BenchEngine
    {
        $decl = [];
        foreach ($ratings as $u => $r) $decl['classic'][$u][] = ['at' => 0, 'rating' => $r, 'source' => 'organizer'];
        return new BenchEngine($ov + ['reliability' => 0.0], $genders, $decl);
    }

    private function match(array $A, array $B, string $winner = 'A', ?array $sets = null, array $extra = []): array
    {
        return $extra + ['id' => 1, 'ts' => 1000000, 'dir' => 'classic', 'teamA' => $A, 'teamB' => $B, 'rosterA' => $A, 'rosterB' => $B,
            'lineup_known' => true, 'weight' => 1.0, 'sets' => $sets, 'winner' => $winner, 'kb' => false, 'evening' => null];
    }

    private function dMu(BenchEngine $e, int $uid, float $before): float
    {
        return $e->players('classic')[$uid]['mu'] - $before;
    }

    public function test_v0_matches_production_compute_update(): void
    {
        $r = [1 => 3.4, 2 => 3.0, 3 => 3.8, 4 => 2.6];
        $e = $this->eng([], [], $r);
        $mu = fn ($x) => $e->toMu($x);
        $e->process($this->match([1, 2], [3, 4], 'A'));

        $svc = new TournamentOpenSkillService();
        $m = new \ReflectionMethod($svc, 'computeUpdate'); $m->setAccessible(true);
        $sg = 3.0;
        $w = [['mu' => $mu(3.4), 'sigma' => $sg], ['mu' => $mu(3.0), 'sigma' => $sg]];
        $l = [['mu' => $mu(3.8), 'sigma' => $sg], ['mu' => $mu(2.6), 'sigma' => $sg]];
        [$nw, $nl] = $m->invoke($svc, $w, $l, 1.0, [], [1, 2], [3, 4], [], []);
        $this->assertEqualsWithDelta($nw[0]['mu'], $e->players('classic')[1]['mu'], 1e-3);
        $this->assertEqualsWithDelta($nl[1]['mu'], $e->players('classic')[4]['mu'], 1e-3);
        $this->assertEqualsWithDelta($nw[0]['sigma'], $e->players('classic')[1]['sigma'], 1e-3);
    }

    public function test_set_stats_symmetry_and_monotonicity(): void
    {
        [$pw, $em] = BenchEngine::setStats(0.5, 25);
        $this->assertEqualsWithDelta(0.5, $pw, 1e-6);
        $this->assertEqualsWithDelta(0.0, $em, 1e-6);
        [$pw7, $em7] = BenchEngine::setStats(0.7, 25);
        $this->assertGreaterThan(0.9, $pw7);
        $this->assertGreaterThan($em, $em7);
        // в длинной партии фаворит выигрывает чаще, чем в короткой
        $this->assertGreaterThan(BenchEngine::setStats(0.6, 15)[0], BenchEngine::setStats(0.6, 25)[0]);
    }

    public function test_v2_multiplier_stays_in_range(): void
    {
        $r = [1 => 3.0, 2 => 3.0];
        $base = $this->eng(['cap' => 5.0], [], $r); $b0 = $base->players('classic');
        $base->process($this->match([1], [2], 'A')); $d0 = $base->players('classic')[1]['mu'] - $base->toMu(3.0);
        foreach ([[[25, 0, 25], [25, 0, 25]], [[25, 24, 25], [26, 24, 25]]] as $sets) {
            $e = $this->eng(['v2' => true, 'cap' => 5.0], [], $r);
            $e->process($this->match([1], [2], 'A', $sets));
            $d = $e->players('classic')[1]['mu'] - $e->toMu(3.0);
            $this->assertGreaterThanOrEqual(0.6 * $d0 - 1e-6, $d);
            // стенд после матча округляет μ до тысячных, как колонка numeric(6,3); допуск на это округление
            $this->assertLessThanOrEqual(1.4 * $d0 + 1e-3, $d);
            $this->assertGreaterThan(0, $d, 'победитель не уходит в минус');
        }
        // разгром сильнее, чем волевая победа
        $big = $this->eng(['v2' => true, 'cap' => 5.0], [], $r); $big->process($this->match([1], [2], 'A', [[25, 5, 25], [25, 6, 25]]));
        $tight = $this->eng(['v2' => true, 'cap' => 5.0], [], $r); $tight->process($this->match([1], [2], 'A', [[26, 24, 25], [26, 24, 25]]));
        $this->assertGreaterThan($tight->players('classic')[1]['mu'], $big->players('classic')[1]['mu']);
    }

    public function test_v3_winner_not_negative_unless_allowed(): void
    {
        $r = [1 => 3.0, 2 => 3.0];
        $sets = [[25, 23, 25], [25, 23, 25], [0, 15, 15]];   // победа 2:1 по партиям, но по очкам хуже
        $e = $this->eng(['v3' => true], [], $r); $e->process($this->match([1], [2], 'A', $sets));
        $this->assertGreaterThanOrEqual($e->toMu(3.0) - 1e-9, $e->players('classic')[1]['mu']);
        $e2 = $this->eng(['v3' => true, 'allow_winner_loss' => true], [], $r); $e2->process($this->match([1], [2], 'A', $sets));
        $this->assertLessThan($e2->toMu(3.0), $e2->players('classic')[1]['mu']);
    }

    public function test_f1_cap_depends_on_sigma(): void
    {
        $r = [1 => 3.0, 2 => 3.0];
        $e = new BenchEngine(['f1' => true, 'reliability' => 0.0], [], []);   // оба без заявленного → σ 8.33 → потолок 0.50
        $m = new \ReflectionMethod($e, 'capRating'); $m->setAccessible(true);
        $this->assertEqualsWithDelta(0.50, $m->invoke($e, ['sigma' => 8.3, 'n' => 0]), 1e-9);
        $this->assertEqualsWithDelta(0.20, $m->invoke($e, ['sigma' => 2.0, 'n' => 9]), 1e-9);
        $this->assertEqualsWithDelta(0.35, $m->invoke($e, ['sigma' => 3.5, 'n' => 4]), 1e-9);
    }

    public function test_f1_scales_sigma_reduction_when_clipped(): void
    {
        $r = [1 => 3.0, 2 => 3.0];
        $a = $this->eng(['f1' => false, 'cap' => 0.01], [], $r); $a->process($this->match([1], [2], 'A'));
        $b = $this->eng(['f1' => true, 'f1_hi' => 0.01, 'f1_lo' => 0.01], [], $r); $b->process($this->match([1], [2], 'A'));
        // без F1 σ падает полностью, с F1 при обрезке — пропорционально
        $this->assertLessThan($b->players('classic')[1]['sigma'], $a->players('classic')[1]['sigma']);
    }

    public function test_f4_sigma_growth_capped(): void
    {
        $e = $this->eng(['f4' => true], [], [1 => 3.0, 2 => 3.0]);
        $e->process($this->match([1], [2], 'A'));
        $s1 = $e->players('classic')[1]['sigma'];
        $this->assertLessThan(3.0, $s1, 'после матча σ упала');
        // три года без игр: σ вырастает, но не выше 3.5 (до учёта самого матча, который её снова снижает)
        $e->process($this->match([1], [2], 'A', null, ['ts' => 1000000 + 86400 * 365 * 3]));
        $this->assertLessThanOrEqual(3.5, $e->players('classic')[1]['sigma']);
        $this->assertGreaterThan($s1 - 0.5, $e->players('classic')[1]['sigma'], 'рост за перерыв заметен');
    }

    public function test_f2_applies_without_women_le_men_threshold(): void
    {
        $g = [1 => 'f', 2 => 'f', 3 => 'm', 4 => 'm', 5 => 'm', 6 => 'm'];
        $r = array_fill_keys([1, 2, 3, 4, 5, 6], 3.0);
        $A = [1, 2, 3]; $B = [4, 5, 6];   // 2 женщины на 1 мужчину: боевое правило сдвиг не применяет
        $legacy = $this->eng([], $g, $r); $legacy->process($this->match($A, $B, 'A'));
        $f2 = $this->eng(['f2' => true, 'f2_offset' => 0.5], $g, $r); $f2->process($this->match($A, $B, 'A'));
        $this->assertEqualsWithDelta(0.5, $legacy->rows[0]['pw'], 1e-6, 'боевое правило: без сдвига при женщин > мужчин');
        $this->assertLessThan(0.5, $f2->rows[0]['pw'], 'F2: команда с женщинами слабее в прогнозе');
    }

    public function test_kb_evening_cap(): void
    {
        $e = $this->eng(['kb' => true, 'kb_w21' => 1.0, 'kb_cap_event' => 0.40, 'cap' => 5.0], [], [1 => 3.0, 2 => 3.0, 3 => 3.0, 4 => 3.0]);
        for ($i = 0; $i < 30; $i++) {
            $e->process($this->match([1, 2], [3, 4], 'A', [[21, 5, 21]], ['kb' => true, 'evening' => 'kb1', 'ts' => 1000000 + $i]));
        }
        $this->assertLessThanOrEqual(0.40 + 1e-6, ($e->players('classic')[1]['mu'] - $e->toMu(3.0)) * 0.2);
    }

    public function test_kb_not_rated_when_flag_off(): void
    {
        $e = $this->eng([], [], [1 => 3.0, 2 => 3.0]);
        $e->process($this->match([1], [2], 'A', [[21, 5, 21]], ['kb' => true, 'evening' => 'x']));
        $this->assertEqualsWithDelta($e->toMu(3.0), $e->players('classic')[1]['mu'], 1e-9);
        $this->assertFalse($e->rows[0]['rated']);
    }

    public function test_synthetic_is_deterministic(): void
    {
        $g = new BenchSynthetic();
        $a = $g->generate(7, ['weeks' => 6]); $b = $g->generate(7, ['weeks' => 6]); $c = $g->generate(8, ['weeks' => 6]);
        $this->assertSame(md5(json_encode($a['matches'])), md5(json_encode($b['matches'])));
        $this->assertNotSame(md5(json_encode($a['matches'])), md5(json_encode($c['matches'])));
        $this->assertNotEmpty(array_filter($a['matches'], fn ($m) => $m['kb']));
    }
}
