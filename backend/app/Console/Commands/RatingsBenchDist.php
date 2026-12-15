<?php

namespace App\Console\Commands;

use App\Services\RatingBench\BenchEngine;
use App\Services\RatingBench\BenchRunner;
use App\Services\RatingBench\BenchSynthetic;
use Illuminate\Console\Command;

/**
 * Стенд распределения сдвига внутри команды (решения 15.12): классика — гибрид P2 (k), пляж — личное ожидание P1 + защита от бустинга (G, m).
 * Чистый dry-run на синтетике, БД не трогает. Результат — JSON.
 */
class RatingsBenchDist extends Command
{
    protected $signature = 'ratings:bench-dist {--seeds=4} {--reps=200} {--out=/tmp/ratings-bench-dist}';
    protected $description = 'Стенд P2 (классика) / P1 + защита от бустинга (пляж) на синтетике (dry-run)';

    /** Базовая боевая модель v2 (V1+V3+F1+F2 на матч). */
    private const BASE = ['v1' => true, 'v3' => true, 'f1' => true, 'f2' => true, 'f2_offset' => 0.5, 'reliability' => 0.0];

    private function ev(array $ov, array $sets, string $dir): array
    {
        $runner = new BenchRunner();
        $rm = []; $ll = []; $sh = []; $ac = []; $early = [];
        foreach ($sets as $ds) {
            $r = $runner->run(self::BASE + $ov, $ds); $e = $r['engine'];
            $x = [];
            foreach ($e->players($dir) as $u => $s) { if ($s['n'] >= 5 && isset($ds['truth'][$dir][$u])) $x[] = ($e->toRating($s['mu']) - $ds['truth'][$dir][$u]) ** 2; }
            $rm[] = $x ? sqrt(array_sum($x) / count($x)) : 0.0;
            $sl = $r['slices'][$dir]; $ll[] = $sl['logloss']; $sh[] = $sl['share_rmse']; $ac[] = $sl['acc'];
            $cv = array_filter($e->truthCurve(), fn ($k) => $k <= 20, ARRAY_FILTER_USE_KEY); $early[] = $cv ? array_sum($cv) / count($cv) : 0.0;
        }
        $a = fn (array $v) => round(array_sum($v) / count($v), 4);
        return ['rmse' => $a($rm), 'rmse_early' => $a($early), 'logloss' => $a($ll), 'share_rmse' => $a($sh), 'acc' => $a($ac)];
    }

    /** Бустинг: слабый (2.60) 20 игр подряд с сильным (4.50) против пар по 3.00; средний итоговый рейтинг слабого и сильного. */
    private function boost(array $ov, string $model, int $reps): array
    {
        $fw = []; $fs = [];
        for ($rep = 1; $rep <= $reps; $rep++) {
            mt_srand(900000 + $rep);
            $truth = [1 => 2.60, 2 => 4.50]; for ($u = 3; $u <= 8; $u++) $truth[$u] = 3.00;
            $decl = ['beach' => []]; foreach ($truth as $u => $r) $decl['beach'][$u][] = ['at' => 0, 'rating' => $r, 'source' => 'organizer'];
            $e = new BenchEngine(self::BASE + $ov, array_fill(1, 8, 'm'), $decl, ['beach' => $truth]);
            for ($g = 0; $g < 20; $g++) {
                $opp = [3, 4, 5, 6, 7, 8]; shuffle($opp); $B = [$opp[0], $opp[1]]; $A = [1, 2];
                $sA = BenchSynthetic::pairStrength([2.60, 4.50], $model); $sB = 3.00;
                $pr = 1 / (1 + exp(-0.9 * ($sA - $sB)));
                $targets = $g % 2 ? [21] : [21, 21, 15]; $need = count($targets) === 1 ? 1 : 2; $wa = 0; $wb = 0; $sets = [];
                foreach ($targets as $T) {
                    if ($wa === $need || $wb === $need) break;
                    $a = 0; $b = 0; while (true) { (mt_rand() / mt_getrandmax()) < $pr ? $a++ : $b++; if (($a >= $T || $b >= $T) && abs($a - $b) >= 2) break; }
                    $sets[] = [$a, $b, $T]; $a > $b ? $wa++ : $wb++;
                }
                $e->process(['id' => $g + 1, 'ts' => 1000 + $g * 3600, 'dir' => 'beach', 'teamA' => $A, 'teamB' => $B, 'rosterA' => $A, 'rosterB' => $B,
                    'lineup_known' => true, 'weight' => 1.0, 'sets' => $sets, 'winner' => $wa > $wb ? 'A' : 'B', 'kb' => false, 'evening' => null]);
            }
            $fw[] = $e->playerRating('beach', 1); $fs[] = $e->playerRating('beach', 2);
        }
        $mw = array_sum($fw) / count($fw); $ms = array_sum($fs) / count($fs);
        return ['weak_mean' => round($mw, 3), 'weak_drift' => round($mw - 2.60, 3), 'strong_mean' => round($ms, 3), 'strong_drift' => round($ms - 4.50, 3)];
    }

    public function handle(): int
    {
        $out = rtrim((string) $this->option('out'), '/'); @mkdir($out, 0775, true);
        $seeds = max(1, (int) $this->option('seeds')); $reps = max(10, (int) $this->option('reps'));
        $gen = new BenchSynthetic(); $res = ['generated_at' => now()->toDateTimeString(), 'seeds' => $seeds, 'reps' => $reps];

        // 1. Классика: P0 против P2(k)
        $cl = []; $sets = []; for ($s = 1; $s <= $seeds; $s++) $sets[] = $gen->generate($s);
        $cl['P0'] = $this->ev([], $sets, 'classic'); $this->line('classic P0 ' . json_encode($cl['P0']));
        foreach ([0.05, 0.10, 0.15, 0.20, 0.30, 0.50, 1.00] as $k) { $cl["P2(k=$k)"] = $this->ev(['p2_k' => $k], $sets, 'classic'); $this->line("classic P2 k=$k " . json_encode($cl["P2(k=$k)"])); }
        $res['classic'] = $cl;

        // 2. Пляж: три модели «правды»
        $variants = ['P0' => [], 'P1' => ['p1' => true]];
        foreach ([0.50, 0.75, 1.00, 1.50] as $G) foreach ([0.0, 0.25, 0.50, 0.75] as $m) $variants["P1+защита(G=$G,m=$m)"] = ['p1' => true, 'boost_G' => $G, 'boost_m' => $m];
        foreach ([0.50, 1.00] as $G) foreach ([0.0, 0.50] as $m) $variants["P0+защита(G=$G,m=$m)"] = ['boost_G' => $G, 'boost_m' => $m];
        $beach = [];
        foreach (['mean', 'pull', 'serve'] as $model) {
            $bs = []; for ($s = 1; $s <= $seeds; $s++) $bs[] = $gen->generate(100 + $s, ['beach_model' => $model]);
            foreach ($variants as $name => $ov) {
                $beach[$model][$name] = $this->ev($ov, $bs, 'beach') + ['boost' => $this->boost($ov, $model, $reps)];
                $this->line("beach[$model] $name " . json_encode($beach[$model][$name]));
            }
        }
        $res['beach'] = $beach;
        file_put_contents("$out/dist.json", json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->info("OK: $out/dist.json");
        return self::SUCCESS;
    }
}
