<?php

namespace App\Services;

/** Единый выключатель модели рейтинга v2 и поправка по полу (F2). См. config/rating.php. */
final class RatingModel
{
    public static function v2(): bool
    {
        return (bool) config('rating.model_v2', false);
    }

    public static function genderOffset(): float
    {
        return (float) config('rating.gender_offset', 0.50);
    }

    /** Рейтинг женщины в команде, где есть мужчина (F2): −gender_offset, не ниже 1.00. */
    public static function womanAdjusted(float $rating): float
    {
        return round(max(1.0, $rating - self::genderOffset()), 2);
    }

    /** v2.2 (за флагом rating.v22.enabled, по умолчанию выключено): множитель шага μ. Действует только вместе с model_v2. */
    public static function v22(): bool
    {
        return self::v2() && (bool) config('rating.v22.enabled', false);
    }

    /** v2.2 «только вперёд»: действует ли множитель на матч с датой $at (UTC 'Y-m-d H:i:s'); rating.v22.since пусто — на все матчи. */
    public static function v22AppliesAt(?string $at): bool
    {
        $since = config('rating.v22.since');
        return !$since || ($at !== null && $at >= (string) $since);
    }

    /**
     * Множитель шага M(n, R) = base · (1 + b·e^(−n/τ)) · g(R); g = 1 до r0, далее 1 − slope·(R − r0), не ниже floor.
     * n — учтённые матчи игрока в этом направлении до матча; R — собственный рейтинг игрока (без поправки F2). Потолок F1 масштабируется так же.
     */
    public static function v22Factor(int $n, float $rating): float
    {
        $c = (array) config('rating.v22', []);
        $m = 1.0 + (float) ($c['b'] ?? 1.7) * exp(-max(0, $n) / max(1e-9, (float) ($c['tau'] ?? 75.0)));
        $r0 = (float) ($c['r0'] ?? 2.8);
        $g = $rating <= $r0 ? 1.0 : max((float) ($c['floor'] ?? 0.35), 1.0 - (float) ($c['slope'] ?? 0.7) * ($rating - $r0));
        return (float) ($c['base'] ?? 0.40) * $m * $g;
    }

    private static array $setTab = [];

    /**
     * Статистика одной партии до T очков (счёт до T, разрыв 2) при вероятности розыгрыша p у команды A:
     * [P(A выиграла партию), E[(a−b)/(2T)]]. Точный расчёт по состояниям счёта, кэшируется по (p округлённая до 0.01, T).
     */
    public static function setStats(float $p, int $T): array
    {
        $p = max(0.01, min(0.99, round($p, 2)));
        $key = $p . ':' . $T;
        if (isset(self::$setTab[$key])) return self::$setTab[$key];
        $q = 1 - $p; $N = $T + 40;
        $dp = array_fill(0, $N + 1, array_fill(0, $N + 1, 0.0));
        $dp[0][0] = 1.0; $pw = 0.0; $em = 0.0; $mass = 0.0;
        for ($a = 0; $a <= $N; $a++) {
            for ($b = 0; $b <= $N; $b++) {
                $m = $dp[$a][$b];
                if ($m <= 0) continue;
                if (($a >= $T || $b >= $T) && abs($a - $b) >= 2) {
                    $mass += $m; if ($a > $b) $pw += $m; $em += $m * ($a - $b) / (2 * $T);
                    continue;
                }
                if ($a + 1 <= $N) $dp[$a + 1][$b] += $m * $p;
                if ($b + 1 <= $N) $dp[$a][$b + 1] += $m * $q;
            }
        }
        $mass = max($mass, 1e-12);

        return self::$setTab[$key] = [$pw / $mass, $em / $mass];
    }
}
