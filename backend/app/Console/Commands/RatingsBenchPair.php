<?php

namespace App\Console\Commands;

use App\Services\RatingBench\BenchEngine;
use App\Services\RatingBench\BenchRunner;
use App\Services\RatingBench\BenchSynthetic;
use Illuminate\Console\Command;

/**
 * Проверка деления сдвига в паре на пляже (16.12): P0, P2 (k=0.10 и 0.20, применённый и на пляже) и P1 —
 * пример победы/поражения, накрутка слабого, потери сильного с новичками, точность и калибровка прогноза.
 * Чистый dry-run на синтетике, БД не трогает, ничего не включает. Результат — JSON.
 */
class RatingsBenchPair extends Command
{
    protected $signature = 'ratings:bench-pair {--seeds=4} {--reps=300} {--out=/tmp/ratings-bench-pair}';
    protected $description = 'Стенд деления сдвига в паре на пляже: P0/P2/P1 — пример, накрутка, потери сильного, точность (dry-run)';

    private const BASE = ['v1' => true, 'v3' => true, 'f1' => true, 'f2' => true, 'f2_offset' => 0.5, 'reliability' => 0.0];

    private function variants(): array
    {
        return [
            'P0' => [],
            'P2 k=0.10' => ['p2_k' => 0.10, 'p2_beach' => true],
            'P2 k=0.20' => ['p2_k' => 0.20, 'p2_beach' => true],
            'P1' => ['p1' => true],
        ];
    }

    /** Один матч: пара 4.50+2.60 против 3.00+3.00 (опытные), победа или поражение первой пары. Возвращает изменения рейтинга четверых. */
    private function example(array $ov, bool $win, float $sigma): array
    {
        $e = new BenchEngine(self::BASE + $ov, array_fill(1, 4, 'm'), [], []);
        $r0 = [1 => 4.50, 2 => 2.60, 3 => 3.00, 4 => 3.00];
        foreach ($r0 as $u => $r) $e->seedPlayer('beach', $u, $r, $sigma, 30);
        $sets = $win ? [[21, 15, 21], [21, 15, 21]] : [[15, 21, 21], [15, 21, 21]];
        $e->process(['id' => 1, 'ts' => 1000, 'dir' => 'beach', 'teamA' => [1, 2], 'teamB' => [3, 4], 'rosterA' => [1, 2], 'rosterB' => [3, 4],
            'lineup_known' => true, 'weight' => 1.0, 'sets' => $sets, 'winner' => $win ? 'A' : 'B', 'kb' => false, 'evening' => null]);
        $out = [];
        foreach ($r0 as $u => $r) $out[$u] = round($e->playerRating('beach', $u) - $r, 3);
        return $out;
    }

    /** Сыграть матч по «истинной» силе пар (bo1/bo3 вперемешку, как в прежнем стенде). */
    private function play(BenchEngine $e, int $g, array $A, array $B, float $sA, float $sB): bool
    {
        $pr = 1 / (1 + exp(-0.9 * ($sA - $sB)));
        $targets = $g % 2 ? [21] : [21, 21, 15]; $need = count($targets) === 1 ? 1 : 2; $wa = 0; $wb = 0; $sets = [];
        foreach ($targets as $T) {
            if ($wa === $need || $wb === $need) break;
            $a = 0; $b = 0; while (true) { (mt_rand() / mt_getrandmax()) < $pr ? $a++ : $b++; if (($a >= $T || $b >= $T) && abs($a - $b) >= 2) break; }
            $sets[] = [$a, $b, $T]; $a > $b ? $wa++ : $wb++;
        }
        $e->process(['id' => $g + 1, 'ts' => 1000 + $g * 3600, 'dir' => 'beach', 'teamA' => $A, 'teamB' => $B, 'rosterA' => $A, 'rosterB' => $B,
            'lineup_known' => true, 'weight' => 1.0, 'sets' => $sets, 'winner' => $wa > $wb ? 'A' : 'B', 'kb' => false, 'evening' => null]);
        return $wa > $wb;
    }

    private function pct(array $v, float $q): float { sort($v); return $v[(int) round($q * (count($v) - 1))]; }

    /**
     * Сценарий: игрок 1 (сила $s1) всё время в паре с партнёром(ами) из пула $partners (сила $sp), против пар по 3.00.
     * Контрольные точки — число игр. Возвращает по каждой точке: рейтинг игрока 1 (среднее, p10, p90), средний рейтинг партнёров, доля побед пары.
     */
    private function scenario(array $ov, string $model, int $reps, float $s1, float $sp, int $nPartners, array $checks): array
    {
        $acc = []; $wins = 0; $games = 0; $partnerR = [];
        $maxG = max($checks);
        for ($rep = 1; $rep <= $reps; $rep++) {
            mt_srand(900000 + $rep);
            $truth = [1 => $s1]; $partners = range(2, 1 + $nPartners); $opps = range(2 + $nPartners, 7 + $nPartners);
            foreach ($partners as $u) $truth[$u] = $sp; foreach ($opps as $u) $truth[$u] = 3.00;
            $decl = ['beach' => []]; foreach ($truth as $u => $r) $decl['beach'][$u][] = ['at' => 0, 'rating' => $r, 'source' => 'organizer'];
            $e = new BenchEngine(self::BASE + $ov, array_fill(1, 7 + $nPartners, 'm'), $decl, ['beach' => $truth]);
            for ($g = 0; $g < $maxG; $g++) {
                $p = $partners[$g % $nPartners]; $o = $opps; shuffle($o);
                $w = $this->play($e, $g, [1, $p], [$o[0], $o[1]], BenchSynthetic::pairStrength([$s1, $sp], $model), 3.00);
                $wins += $w ? 1 : 0; $games++;
                if (in_array($g + 1, $checks, true)) {
                    $acc[$g + 1]['r1'][] = $e->playerRating('beach', 1);
                    $pr = 0.0; foreach ($partners as $u) $pr += $e->playerRating('beach', $u); $acc[$g + 1]['rp'][] = $pr / $nPartners;
                }
            }
        }
        $out = [];
        foreach ($checks as $c) {
            $v = $acc[$c]['r1']; $m = array_sum($v) / count($v);
            $out[$c] = ['mean' => round($m, 3), 'drift' => round($m - $s1, 3), 'p10' => $this->pct($v, 0.10), 'p90' => $this->pct($v, 0.90),
                'partner_mean' => round(array_sum($acc[$c]['rp']) / count($acc[$c]['rp']), 3)];
        }
        $out['win_rate'] = round($wins / max(1, $games), 3);
        return $out;
    }

    /** Точность и калибровка на синтетике (пляж). */
    private function accuracy(array $ov, array $sets): array
    {
        $runner = new BenchRunner(); $rm = []; $early = []; $ll = []; $sh = []; $ac = []; $br = []; $bins = [];
        foreach ($sets as $ds) {
            $r = $runner->run(self::BASE + $ov, $ds); $e = $r['engine'];
            $x = []; foreach ($e->players('beach') as $u => $s) { if ($s['n'] >= 5 && isset($ds['truth']['beach'][$u])) $x[] = ($e->toRating($s['mu']) - $ds['truth']['beach'][$u]) ** 2; }
            $rm[] = $x ? sqrt(array_sum($x) / count($x)) : 0.0;
            $cv = array_filter($e->truthCurve(), fn ($k) => $k <= 20, ARRAY_FILTER_USE_KEY); $early[] = $cv ? array_sum($cv) / count($cv) : 0.0;
            $sl = $r['slices']['beach']; $ll[] = $sl['logloss']; $sh[] = $sl['share_rmse']; $ac[] = $sl['acc']; $br[] = $sl['brier'];
            foreach ($e->rows as $row) {
                if ($row['dir'] !== 'beach' || $row['kb']) continue;
                $fav = max($row['pw'], 1 - $row['pw']); $favWon = $row['pw'] >= 0.5 ? 1 : 0;
                $b = min(4, (int) floor(($fav - 0.5) * 10)); $bins[$b][0] = ($bins[$b][0] ?? 0) + 1; $bins[$b][1] = ($bins[$b][1] ?? 0) + $fav; $bins[$b][2] = ($bins[$b][2] ?? 0) + $favWon;
            }
        }
        $a = fn (array $v) => round(array_sum($v) / count($v), 4);
        ksort($bins); $tot = array_sum(array_column($bins, 0)); $ece = 0.0; $cal = [];
        foreach ($bins as $b => [$n, $sp, $sw]) {
            $ece += $n / $tot * abs($sp / $n - $sw / $n);
            $cal[] = ['bin' => (0.5 + $b * 0.1) . '–' . ($b === 4 ? '1.0' : (0.6 + $b * 0.1)), 'n' => $n, 'pred' => round($sp / $n, 3), 'real' => round($sw / $n, 3)];
        }
        return ['rmse' => $a($rm), 'rmse_early' => $a($early), 'logloss' => $a($ll), 'brier' => $a($br), 'share_rmse' => $a($sh), 'acc' => $a($ac), 'ece' => round($ece, 4), 'calib' => $cal];
    }

    public function handle(): int
    {
        $out = rtrim((string) $this->option('out'), '/'); @mkdir($out, 0775, true);
        $seeds = max(1, (int) $this->option('seeds')); $reps = max(10, (int) $this->option('reps'));
        $res = ['generated_at' => now()->toDateTimeString(), 'seeds' => $seeds, 'reps' => $reps];

        foreach ($this->variants() as $name => $ov) {
            foreach ([2.0, 3.5] as $sigma) {
                $res['example']["σ=$sigma"][$name] = ['win' => $this->example($ov, true, $sigma), 'loss' => $this->example($ov, false, $sigma)];
            }
            $this->line("example $name " . json_encode($res['example']['σ=2'][$name] ?? []));
        }
        foreach (['mean', 'pull', 'serve'] as $model) {
            foreach ($this->variants() as $name => $ov) {
                $res['boost'][$model][$name] = $this->scenario($ov, $model, $reps, 2.60, 4.50, 1, [20, 40]);          // слабый 2.60 с фиксированным сильным 4.50
                $res['newbies'][$model][$name] = $this->scenario($ov, $model, $reps, 4.50, 2.00, 6, [20, 40]);        // сильный 4.50 с ротацией новичков 2.00
                $this->line("scenarios[$model] $name boost20=" . $res['boost'][$model][$name][20]['mean'] . " boost40=" . $res['boost'][$model][$name][40]['mean'] . " strong20=" . $res['newbies'][$model][$name][20]['mean']);
            }
        }
        $gen = new BenchSynthetic();
        foreach (['mean', 'pull', 'serve'] as $model) {
            $bs = []; for ($s = 1; $s <= $seeds; $s++) $bs[] = $gen->generate(100 + $s, ['beach_model' => $model]);
            foreach ($this->variants() as $name => $ov) {
                $res['accuracy'][$model][$name] = $this->accuracy($ov, $bs);
                $this->line("accuracy[$model] $name rmse=" . $res['accuracy'][$model][$name]['rmse'] . ' ll=' . $res['accuracy'][$model][$name]['logloss']);
            }
        }
        file_put_contents("$out/pair.json", json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->info("OK: $out/pair.json");
        return self::SUCCESS;
    }
}
