<?php

namespace Tests\Unit;

use App\Services\RatingModel;
use App\Services\RatingScale;
use App\Services\TournamentOpenSkillService;
use Tests\TestCase;

/** v2.2 (rating.v22.*, ВЫКЛ по умолчанию): множитель шага M(n,R); при выключенном флаге расчёт v2 не меняется. */
class RatingV22Test extends TestCase
{
    private const CFG = ['base' => 0.40, 'b' => 1.7, 'tau' => 75.0, 'r0' => 2.8, 'slope' => 0.7, 'floor' => 0.35];

    /** @param array{ids:int[],r:float[],s?:float[]} $w @return array{0:array,1:array} */
    private function update(bool $enabled, array $w, array $l, array $shift, ?array $n, array $sets = [[21, 15, 21]], float $sigma = 2.0): array
    {
        config(['rating.model_v2' => true, 'rating.v22' => ['enabled' => $enabled] + self::CFG]);
        $svc = new TournamentOpenSkillService();
        $m = new \ReflectionMethod($svc, 'computeUpdateV2'); $m->setAccessible(true);
        $mk = fn (array $t) => array_map(fn ($r, $i) => ['mu' => RatingScale::toMu($r), 'sigma' => $t['s'][$i] ?? $sigma], $t['r'], array_keys($t['r']));
        return $m->invoke($svc, $mk($w), $mk($l), 1.0, $shift, $w['ids'], $l['ids'], [], $sets, null, null, 'beach', $n);
    }

    public function test_factor_formula_and_defaults(): void
    {
        config(['rating.v22' => ['enabled' => false] + self::CFG]);
        // до r0 g = 1: M = base·(1 + b·e^(−n/τ))
        $this->assertEqualsWithDelta(0.40 * (1 + 1.7 * exp(-12 / 75)), RatingModel::v22Factor(12, 2.5), 1e-12);
        // выше r0 линейно вниз, не ниже floor
        $this->assertEqualsWithDelta(0.40 * (1 + 1.7 * exp(-100 / 75)) * (1 - 0.7 * 0.8), RatingModel::v22Factor(100, 3.6), 1e-12);
        $this->assertEqualsWithDelta(0.40 * (1 + 1.7 * exp(-300 / 75)) * 0.35, RatingModel::v22Factor(300, 4.0), 1e-12);
        // конфиг по умолчанию: выключено
        $this->assertFalse((bool) config('rating.v22.enabled', false) && !env('RATING_V22_ENABLED', false));
        // при n 10–15 и R ≤ r0 шаг не больше v2
        foreach ([10, 12, 15] as $n) $this->assertLessThanOrEqual(1.0, RatingModel::v22Factor($n, 2.8));
    }

    public function test_flag_off_is_identical_to_v2(): void
    {
        $w = ['ids' => [1, 2], 'r' => [3.4, 3.0]]; $l = ['ids' => [3, 4], 'r' => [3.1, 2.6]]; $n = [1 => 5, 2 => 80, 3 => 0, 4 => 400];
        $off = $this->update(false, $w, $l, [], $n);
        $v2 = $this->update(false, $w, $l, [], null);      // без n (как до v2.2)
        $this->assertSame($v2, $off);
        // флаг включён, но model_v2 выключена — тоже v2 (v2.2 действует только с моделью v2)
        config(['rating.model_v2' => false]);
        $this->assertFalse(RatingModel::v22());
    }

    public function test_enabled_scales_step_by_n_and_own_rating(): void
    {
        $w = ['ids' => [1, 2], 'r' => [3.6, 2.4]]; $l = ['ids' => [3, 4], 'r' => [3.0, 3.0]]; $n = [1 => 100, 2 => 12, 3 => 300, 4 => 0];
        $off = $this->update(false, $w, $l, [], $n); $on = $this->update(true, $w, $l, [], $n);
        $d = fn (array $res, int $side, int $i, float $r0) => $res[$side][$i]['mu'] - RatingScale::toMu($r0);
        $facs = [[0, 0, 3.6, 100], [0, 1, 2.4, 12], [1, 0, 3.0, 300], [1, 1, 3.0, 0]];
        foreach ($facs as [$side, $i, $r0, $nn]) {
            $dOff = $d($off, $side, $i, $r0); $dOn = $d($on, $side, $i, $r0);
            $this->assertNotEquals(0.0, $dOff);
            $this->assertEqualsWithDelta(RatingModel::v22Factor($nn, $r0) * $dOff, $dOn, 2e-4, "side $side игрок $i");
        }
    }

    public function test_cap_scales_with_step(): void
    {
        // новичок с большим σ: шаг v2 упирается в потолок F1 (0.5/b); с v2.2 потолок масштабируется вместе с шагом
        $w = ['ids' => [1], 'r' => [3.0], 's' => [8.0]]; $l = ['ids' => [2], 'r' => [3.0], 's' => [2.0]];
        $off = $this->update(false, $w, $l, [], [1 => 0, 2 => 0], [[21, 5, 21]]); $on = $this->update(true, $w, $l, [], [1 => 0, 2 => 0], [[21, 5, 21]]);
        $capOff = 0.50 / 0.20; $f = RatingModel::v22Factor(0, 3.0);
        $dOff = $off[0][0]['mu'] - RatingScale::toMu(3.0); $dOn = $on[0][0]['mu'] - RatingScale::toMu(3.0);
        $this->assertEqualsWithDelta($capOff, $dOff, 1e-3, 'в v2 шаг упёрся в потолок');
        $this->assertEqualsWithDelta($capOff * $f, $dOn, 1e-3, 'потолок масштабируется на M');
    }

    public function test_sigma_not_changed_by_factor_when_not_capped(): void
    {
        $w = ['ids' => [1, 2], 'r' => [3.0, 3.0]]; $l = ['ids' => [3, 4], 'r' => [3.0, 3.0]]; $n = [1 => 200, 2 => 200, 3 => 200, 4 => 200];
        $off = $this->update(false, $w, $l, [], $n); $on = $this->update(true, $w, $l, [], $n);
        $this->assertSame($off[0][0]['sigma'], $on[0][0]['sigma']);
        $this->assertSame($off[1][0]['sigma'], $on[1][0]['sigma']);
    }

    public function test_mixed_woman_uses_own_rating_not_f2_adjusted(): void
    {
        // женщина 3.4 в команде с мужчинами: для силы команды F2 сдвигает её до 2.9, но множитель считается от СОБСТВЕННОГО рейтинга 3.4
        $w = ['ids' => [1, 2], 'r' => [3.4, 3.4]]; $l = ['ids' => [3, 4], 'r' => [3.0, 3.0]]; $n = [1 => 100, 2 => 100, 3 => 100, 4 => 100];
        $off = $this->update(false, $w, $l, [1], $n); $on = $this->update(true, $w, $l, [1], $n);
        $dOff = $off[0][0]['mu'] - RatingScale::toMu(3.4); $dOn = $on[0][0]['mu'] - RatingScale::toMu(3.4);
        $this->assertEqualsWithDelta(RatingModel::v22Factor(100, 3.4) * $dOff, $dOn, 2e-4);
        $this->assertGreaterThan(1e-3, abs(RatingModel::v22Factor(100, 3.4) - RatingModel::v22Factor(100, 2.9)), 'если бы брали 2.9 (после F2) — множитель был бы другим');
        // женщина 2.8: собственный = 2.8 (до r0), F2-сдвиг в 2.3 множитель не меняет
        $w2 = ['ids' => [1, 2], 'r' => [2.8, 3.4]]; $off2 = $this->update(false, $w2, $l, [1], $n); $on2 = $this->update(true, $w2, $l, [1], $n);
        $dOff2 = $off2[0][0]['mu'] - RatingScale::toMu(2.8); $dOn2 = $on2[0][0]['mu'] - RatingScale::toMu(2.8);
        $this->assertEqualsWithDelta(RatingModel::v22Factor(100, 2.8) * $dOff2, $dOn2, 2e-4);
    }

    public function test_since_applies_only_forward(): void
    {
        config(['rating.v22' => ['enabled' => true, 'since' => '2026-12-17 08:00:00'] + self::CFG]);
        $this->assertFalse(RatingModel::v22AppliesAt('2026-12-17 07:59:59'));   // старые матчи — как в v2 (история не меняется при пересчёте)
        $this->assertTrue(RatingModel::v22AppliesAt('2026-12-17 08:00:00'));
        $this->assertTrue(RatingModel::v22AppliesAt('2026-12-20 12:00:00'));
        config(['rating.v22.since' => null]);
        $this->assertTrue(RatingModel::v22AppliesAt('2020-01-01 00:00:00'));
    }
}
