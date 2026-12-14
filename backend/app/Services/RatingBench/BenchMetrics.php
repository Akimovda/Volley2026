<?php

declare(strict_types=1);

namespace App\Services\RatingBench;

/** Метрики прогноза и здоровья по строкам BenchEngine::$rows. */
final class BenchMetrics
{
    /** @param array<int,array> $rows */
    public static function summarize(array $rows): array
    {
        $n = count($rows);
        if ($n === 0) return ['n' => 0];
        $ll = 0.0; $br = 0.0; $ac = 0.0; $se = 0.0; $ae = 0.0; $bias = 0.0; $sn = 0;
        foreach ($rows as $r) {
            $ll += -log(max(1e-9, $r['pw'])); $br += (1 - $r['pw']) ** 2; $ac += $r['correct'];
            if ($r['share'] !== null) { $d = $r['pr'] - $r['share']; $se += $d * $d; $ae += abs($d); $bias += $d; $sn++; }
        }
        return [
            'n' => $n, 'logloss' => $ll / $n, 'brier' => $br / $n, 'acc' => $ac / $n,
            'share_n' => $sn, 'share_rmse' => $sn ? sqrt($se / $sn) : null, 'share_mae' => $sn ? $ae / $sn : null, 'share_bias' => $sn ? $bias / $sn : null,
        ];
    }

    /** Все нужные разрезы. «Всего» — без Короля пляжа (он считается отдельно). */
    public static function slices(array $rows): array
    {
        $nk = array_values(array_filter($rows, fn ($r) => !$r['kb']));
        $f = fn (callable $c, array $src = null) => self::summarize(array_values(array_filter($src ?? $nk, $c)));
        return [
            'all' => self::summarize($nk),
            'classic' => $f(fn ($r) => $r['dir'] === 'classic'),
            'beach' => $f(fn ($r) => $r['dir'] === 'beach'),
            'mixed' => $f(fn ($r) => $r['mixed']),
            'not_mixed' => $f(fn ($r) => !$r['mixed']),
            'newbie' => $f(fn ($r) => $r['newbie']),
            'experienced' => $f(fn ($r) => !$r['newbie']),
            'king_beach' => self::summarize(array_values(array_filter($rows, fn ($r) => $r['kb']))),
        ];
    }

    /** Среднее по числовым полям списка метрик (для усреднения по сидам). */
    public static function avg(array $list): array
    {
        $out = [];
        foreach ($list as $m) foreach ($m as $k => $v) if (is_numeric($v)) { $out[$k][] = $v; }
        return array_map(fn ($a) => array_sum($a) / count($a), $out);
    }
}
