<?php

declare(strict_types=1);

namespace App\Services\RatingBench;

/** Прогон вариантов по наборам данных, композитный балл и жадный отбор лучшей комбинации. */
final class BenchRunner
{
    /** @param array{matches:array,genders:array,declared:array,truth?:array} $ds */
    public function run(array $overrides, array $ds): array
    {
        $e = new BenchEngine($overrides, $ds['genders'], $ds['declared'] ?? [], $ds['truth'] ?? []);
        foreach ($ds['matches'] as $m) $e->process($m);
        $truth = $ds['truth'] ?? [];
        $byG = ['f' => [], 'm' => []]; $all = [];
        foreach ($truth as $d => $tt) foreach ($e->players($d) as $u => $s) {
            if ($s['n'] < 5 || !isset($tt[$u])) continue;
            $x = ($e->toRating($s['mu']) - $tt[$u]) ** 2; $all[] = $x; $byG[$ds['genders'][$u] ?? 'm'][] = $x;
        }
        $rm = fn (array $a) => $a ? sqrt(array_sum($a) / count($a)) : null;
        $curve = $e->truthCurve();
        $early = array_filter($curve, fn ($k) => $k <= 20, ARRAY_FILTER_USE_KEY);
        usort($e->jumps, fn ($a, $b) => $b[0] <=> $a[0]);
        return [
            'slices' => BenchMetrics::slices($e->rows),
            'series' => $e->series, 'final' => $e->health(), 'curve' => $curve,
            'truth_rmse' => $rm($all), 'truth_rmse_women' => $rm($byG['f']), 'truth_rmse_men' => $rm($byG['m']),
            'truth_early' => $early ? array_sum($early) / count($early) : null,
            'stuck' => count($e->stuck()), 'jumps' => array_slice($e->jumps, 0, 5), 'engine' => $e,
        ];
    }

    /** Усреднение результатов run() по нескольким наборам. */
    public function average(array $runs): array
    {
        $sl = [];
        foreach (array_keys($runs[0]['slices']) as $k) $sl[$k] = BenchMetrics::avg(array_map(fn ($r) => $r['slices'][$k], $runs));
        $num = fn (string $k) => ($v = array_filter(array_column($runs, $k), fn ($x) => $x !== null)) ? array_sum($v) / count($v) : null;
        $curve = [];
        foreach ($runs as $r) foreach ($r['curve'] as $n => $v) { $curve[$n][] = $v; }
        ksort($curve);
        return ['slices' => $sl, 'truth_rmse' => $num('truth_rmse'), 'truth_rmse_women' => $num('truth_rmse_women'), 'truth_rmse_men' => $num('truth_rmse_men'),
            'truth_early' => $num('truth_early'), 'stuck' => $num('stuck'),
            'curve' => array_map(fn ($a) => array_sum($a) / count($a), $curve),
            'series' => $runs[0]['series'], 'jumps' => $runs[0]['jumps']];
    }

    /** Композитный балл (меньше — лучше): скорость/точность восстановления силы + ошибка доли очков + log-loss. */
    public static function score(array $avg): float
    {
        return (float) ($avg['truth_early'] ?? 0) + 0.5 * (float) ($avg['slices']['all']['share_rmse'] ?? 0) + 0.2 * (float) ($avg['slices']['all']['logloss'] ?? 0);
    }

    public function evaluate(array $overrides, array $datasets): array
    {
        $runs = []; foreach ($datasets as $ds) { $r = $this->run($overrides, $ds); unset($r['engine']); $runs[] = $r; }
        return $this->average($runs);
    }

    /** Жадный прямой отбор флагов по композитному баллу на синтетике. */
    public function greedy(array $datasets, float $minGain = 0.002): array
    {
        $cur = []; $curAvg = $this->evaluate($cur, $datasets); $best = self::score($curAvg); $steps = [['added' => 'V0', 'score' => $best, 'overrides' => $cur]];
        $left = BenchParams::addable();
        while ($left) {
            $cand = null; $candScore = $best - $minGain; $candAvg = null;
            foreach ($left as $name => $ov) {
                $tries = $name === 'F2' ? [0.25, 0.50, 0.75, 1.00] : [null];
                foreach ($tries as $off) {
                    $o = array_merge($cur, $ov, $off !== null ? ['f2_offset' => $off] : []);
                    $a = $this->evaluate($o, $datasets); $sc = self::score($a);
                    if ($sc < $candScore) { $candScore = $sc; $cand = [$name, $o]; $candAvg = $a; }
                }
            }
            if (!$cand) break;
            [$name, $cur] = $cand; unset($left[$name]); $best = $candScore;
            if ($name === 'V2') unset($left['V3']); if ($name === 'V3') unset($left['V2']);
            $steps[] = ['added' => $name, 'score' => $best, 'overrides' => $cur];
        }
        return ['steps' => $steps, 'best' => $cur, 'best_avg' => $curAvg = $this->evaluate($cur, $datasets)];
    }
}
