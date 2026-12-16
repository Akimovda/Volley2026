<?php

declare(strict_types=1);

namespace App\Services\RatingBench;

/**
 * Синтетическая история с известной истинной силой. Розыгрыш: P(выиграть розыгрыш) = logistic(kappa · разница средней силы команд).
 * Женщина в команде, где есть мужчина, играет на (сила − delta_f). Классика 6×6 (bo3 до 25/25/15), пляж 2×2 (bo3 21/21/15 или bo1),
 * вечер Короля пляжа (группа из 4, 3 игры со сменой пар, одна партия до 21 или 15). Сид фиксированный — результат воспроизводим.
 */
final class BenchSynthetic
{
    private int $s;
    private function rnd(): float { return mt_rand() / mt_getrandmax(); }
    private function norm(): float { $u = max(1e-12, $this->rnd()); return sqrt(-2 * log($u)) * cos(2 * M_PI * $this->rnd()); }
    private function pick(array $a, int $n): array { $k = array_keys($a); shuffle($k); return array_map(fn ($i) => $a[$i], array_slice($k, 0, $n)); }

    /**
     * Истинная сила пары на пляже: mean — среднее; pull — сильный «тянет» (ближе к max); serve — подают в слабого (ближе к min).
     * @param float[] $vals силы игроков (после поправки по полу)
     */
    public static function pairStrength(array $vals, string $model, float $theta = 0.6): float
    {
        $mean = array_sum($vals) / count($vals);
        return match ($model) {
            'pull' => $mean + $theta * (max($vals) - $mean),
            'serve' => $mean + $theta * (min($vals) - $mean),
            default => $mean,
        };
    }

    /** @return array{matches:array,genders:array,declared:array,truth:array,players:array} */
    public function generate(int $seed, array $o = []): array
    {
        $o += ['delta_f' => 0.6, 'kappa' => 0.9, 'weeks' => 78, 'n_classic' => 80, 'n_beach' => 80, 'women' => 0.38,
            'unknown_lineup' => 0.20, 'kb' => true, 'beach_model' => 'mean', 'drift' => 0.0];   // drift — σ недельного случайного изменения силы (рейтинга)
        mt_srand($seed);
        $base = 1780272000; // 2026-06-01 UTC
        $gender = []; $truth = ['classic' => [], 'beach' => []]; $declared = [];
        $join = []; $leave = [];
        $ids = ['classic' => [], 'beach' => []];
        for ($u = 1; $u <= 120; $u++) {
            $gender[$u] = $this->rnd() < $o['women'] ? 'f' : 'm';
            $s0 = max(1.3, min(6.5, 3.3 + 0.8 * $this->norm()));
            $join[$u] = (int) ($this->rnd() * 200); $leave[$u] = $join[$u] + 150 + (int) ($this->rnd() * 400);
            if ($u <= $o['n_classic']) { $truth['classic'][$u] = round($s0, 2); $ids['classic'][] = $u; }
            if ($u > 120 - $o['n_beach']) { $truth['beach'][$u] = round(max(1.3, min(6.5, $s0 + 0.3 * $this->norm())), 2); $ids['beach'][] = $u; }
            foreach (['classic', 'beach'] as $d) {
                if (!isset($truth[$d][$u])) continue;
                $r = $this->rnd(); $at = $base + ($join[$u] - 1) * 86400;
                if ($r < 0.60) $declared[$d][$u][] = ['at' => $at, 'rating' => round(max(1.0, min(7.0, $truth[$d][$u] + 0.5 * $this->norm())), 2), 'source' => 'self'];
                elseif ($r < 0.75) $declared[$d][$u][] = ['at' => $at, 'rating' => round(max(1.0, min(7.0, $truth[$d][$u] + 0.25 * $this->norm())), 2), 'source' => 'organizer'];
            }
        }
        $matches = []; $mid = 0;
        $active = fn (string $d, int $day) => array_values(array_filter($ids[$d], fn ($u) => $join[$u] <= $day && $leave[$u] >= $day && $this->rnd() < 0.55));
        // истина: женщина слабее в матче, где на площадке есть мужчина (у любой из команд), независимо от своей команды
        $contrib = function (string $d, array $team, bool $hasMan) use (&$truth, $gender, $o): float {
            $vals = []; foreach ($team as $u) $vals[] = $truth[$d][$u] - (($gender[$u] === 'f' && $hasMan) ? $o['delta_f'] : 0.0);
            return $d === 'beach' ? self::pairStrength($vals, $o['beach_model']) : array_sum($vals) / count($vals);
        };
        $sim = function (float $pr, int $T): array {
            $a = 0; $b = 0;
            while (true) { $this->rnd() < $pr ? $a++ : $b++; if (($a >= $T || $b >= $T) && abs($a - $b) >= 2) return [$a, $b]; }
        };
        $snake = function (string $d, array $pool, int $size) use (&$truth): array {
            usort($pool, fn ($x, $y) => ($truth[$d][$y] + 0.35 * $this->norm()) <=> ($truth[$d][$x] + 0.35 * $this->norm()));
            $A = []; $B = []; foreach ($pool as $i => $u) { if ($i % 4 === 0 || $i % 4 === 3) { $A[] = $u; } else { $B[] = $u; } }
            return [$A, $B];
        };
        $play = function (string $d, array $A, array $B, array $targets, int $ts, bool $kb, ?string $ev, bool $lineupKnown, array $extraA = [], array $extraB = []) use (&$matches, &$mid, $contrib, $sim, $o, $gender) {
            $hasMan = false; foreach (array_merge($A, $B) as $u) if ($gender[$u] === 'm') { $hasMan = true; break; }
            $pr = 1 / (1 + exp(-$o['kappa'] * ($contrib($d, $A, $hasMan) - $contrib($d, $B, $hasMan))));
            $need = count($targets) === 1 ? 1 : 2; $wa = 0; $wb = 0; $sets = [];
            foreach ($targets as $i => $T) {
                if ($wa === $need || $wb === $need) break;
                [$a, $b] = $sim($pr, $T); $sets[] = [$a, $b, $T]; $a > $b ? $wa++ : $wb++;
            }
            $matches[] = ['id' => ++$mid, 'ts' => $ts, 'dir' => $d, 'teamA' => $A, 'teamB' => $B,
                'rosterA' => array_merge($A, $extraA), 'rosterB' => array_merge($B, $extraB), 'lineup_known' => $lineupKnown,
                'weight' => 1.0, 'sets' => $sets, 'winner' => $wa > $wb ? 'A' : 'B', 'kb' => $kb, 'evening' => $ev];
        };
        for ($w = 0; $w < $o['weeks']; $w++) {
            if ($o['drift'] > 0) foreach ($truth as $d0 => $tt) foreach ($tt as $u0 => $v0) $truth[$d0][$u0] = round(max(1.3, min(6.5, $v0 + $o['drift'] * $this->norm())), 3);
            // классика: два вечера в неделю, 12 игроков, 3 матча со сменой составов
            foreach ([2, 4] as $dd) {
                $day = $w * 7 + $dd; $pool = $active('classic', $day);
                if (count($pool) < 12) continue;
                $pool = $this->pick($pool, 12);
                for ($g = 0; $g < 3; $g++) {
                    [$A, $B] = $snake('classic', $pool, 6);
                    $known = $this->rnd() >= $o['unknown_lineup'];
                    $absent = array_values(array_diff($ids['classic'], $pool));
                    $xa = $known ? [] : $this->pick($absent, 1); $xb = $known ? [] : $this->pick(array_diff($absent, $xa), 1);
                    $play('classic', $A, $B, [25, 25, 15], $base + $day * 86400 + $g * 3600, false, null, $known, $xa, $xb);
                    shuffle($pool);
                }
            }
            // пляж: 8 игроков, 5 матчей в парах
            $day = $w * 7 + 5; $pool = $active('beach', $day);
            if (count($pool) >= 8) {
                $pool = $this->pick($pool, 8);
                for ($g = 0; $g < 5; $g++) {
                    shuffle($pool);
                    $bo3 = $this->rnd() < 0.5;
                    $play('beach', [$pool[0], $pool[1]], [$pool[2], $pool[3]], $bo3 ? [21, 21, 15] : [21], $base + $day * 86400 + $g * 2400, false, null, true);
                    $pool = array_merge(array_slice($pool, 4), array_slice($pool, 0, 4));
                }
            }
            // Король пляжа: каждую вторую неделю, две группы по 4
            if ($o['kb'] && $w % 2 === 1) {
                $day = $w * 7 + 6; $pool = $active('beach', $day);
                if (count($pool) >= 8) {
                    $pool = $this->pick($pool, 8);
                    foreach ([0, 1] as $gi) {
                        $grp = array_slice($pool, $gi * 4, 4); $ev = "kb{$w}_{$gi}"; $T = ($w % 4 === 1) ? 21 : 15;
                        foreach ([[[0, 1], [2, 3]], [[0, 2], [1, 3]], [[0, 3], [1, 2]]] as $k => [$pa, $pb]) {
                            $play('beach', [$grp[$pa[0]], $grp[$pa[1]]], [$grp[$pb[0]], $grp[$pb[1]]], [$T], $base + $day * 86400 + $gi * 600 + $k * 1500, true, $ev, true);
                        }
                    }
                }
            }
        }
        usort($matches, fn ($x, $y) => [$x['ts'], $x['id']] <=> [$y['ts'], $y['id']]);
        return ['matches' => $matches, 'genders' => $gender, 'declared' => $declared, 'truth' => $truth];
    }
}
