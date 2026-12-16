<?php

namespace App\Console\Commands;

use App\Services\RatingBench\BenchEngine;
use Illuminate\Console\Command;

/**
 * Для документа игрокам: вариант А (v2, потолок от σ — без FAST_CONVERGE) против варианта Б (v2 + FAST_CONVERGE: σ заявленного 5.0).
 * Новичок заявил «Начальный» (1.25); в каждой игре сокомандники и соперники — «Средние» (2.50), каждый раз новые (замороженные, их рейтинг не учитывается).
 * Сценарии: 1) побеждает все игры; 2) половина побед; 3) «недооценил себя» — на деле «Средний+», побеждает 75% (случайно). Dry-run, БД не трогает.
 */
class RatingsBenchFastVsF1 extends Command
{
    protected $signature = 'ratings:bench-fast-vs-f1 {--runs=1000} {--games=60} {--out=/tmp/ratings-fast-vs-f1} {--v22 : с множителем шага v2.2 (боевые значения rating.v22)}';
    protected $description = 'Вариант А (F1) против варианта Б (FAST_CONVERGE): траектории новичка (dry-run)';

    private const START = 1.25;
    private const TARGET = 2.50;
    private const BASE = ['v1' => true, 'v3' => true, 'f1' => true, 'f2' => true, 'f2_offset' => 0.5, 'f5' => true, 'reliability' => 1.0];

    private function run1(string $dir, array $model, string $scen, int $games, int $seed): array
    {
        $ns = $dir === 'classic' ? 5 : 1; $no = $dir === 'classic' ? 6 : 2; $T = $dir === 'classic' ? 25 : 21;
        mt_srand($seed);
        $e = new BenchEngine(self::BASE + $this->v22() + ($dir === 'classic' ? ['p2_k' => 0.10] : []) + $model, [], ['classic' => [1 => [['at' => 0, 'rating' => self::START, 'source' => 'self']]], 'beach' => [1 => [['at' => 0, 'rating' => self::START, 'source' => 'self']]]]);
        if ($scen === 'all') $wins = array_fill(0, $games, true);
        elseif ($scen === 'half') { $wins = array_merge(array_fill(0, intdiv($games, 2), true), array_fill(0, $games - intdiv($games, 2), false)); shuffle($wins); }
        else { $wins = []; for ($g = 0; $g < $games; $g++) $wins[] = mt_rand(1, 100) <= 75; }
        $c = [];
        for ($g = 1; $g <= $games; $g++) {
            $A = [1]; $B = [];
            for ($i = 0; $i < $ns; $i++) { $id = 1000 + $g * 100 + $i; $e->seedPlayer($dir, $id, 2.50, 3.0, 10); $A[] = $id; }
            for ($i = 0; $i < $no; $i++) { $id = 1000 + $g * 100 + 50 + $i; $e->seedPlayer($dir, $id, 2.50, 3.0, 10); $B[] = $id; }
            $win = $wins[$g - 1]; $pt = $win ? [25, 20] : [20, 25];
            $e->process(['id' => $g, 'ts' => 1000 + $g * 86400, 'dir' => $dir, 'teamA' => $A, 'teamB' => $B, 'rosterA' => $A, 'rosterB' => $B,
                'lineup_known' => true, 'weight' => 1.0, 'sets' => [[$pt[0], $pt[1], $T], [$pt[0], $pt[1], $T]], 'winner' => $win ? 'A' : 'B', 'kb' => false, 'evening' => null]);
            $c[$g] = $e->playerRating($dir, 1);
        }
        return $c;
    }

    private function v22(): array
    {
        return $this->option('v22') ? ['v22' => true, 'v22_base' => 0.40, 'v22_b' => 1.7, 'v22_tau' => 75.0, 'v22_r0' => 2.8, 'v22_slope' => 0.7, 'v22_floor' => 0.35] : [];
    }

    public function handle(): int
    {
        $out = rtrim((string) $this->option('out'), '/'); @mkdir($out, 0775, true);
        $runs = max(1, (int) $this->option('runs')); $games = max(40, (int) $this->option('games'));
        $q = function (array $v, float $p) { sort($v); return $v[(int) min(count($v) - 1, floor($p * count($v)))]; };
        $res = ['generated_at' => now()->toDateTimeString(), 'runs' => $runs, 'games' => $games, 'results' => []];
        foreach (['classic', 'beach'] as $dir) foreach (['all' => 1, 'half' => $runs, 'under' => $runs] as $scen => $n) foreach (['A' => [], 'B' => ['fast' => true]] as $var => $ov) {
            $curves = [];
            for ($r = 0; $r < $n; $r++) $curves[] = $this->run1($dir, $ov, $scen, $games, 9000 + $r);
            $med = []; $p10 = []; $p90 = [];
            for ($g = 1; $g <= $games; $g++) { $col = array_column($curves, $g); $med[$g] = round($q($col, 0.5), 3); $p10[$g] = round($q($col, 0.1), 3); $p90[$g] = round($q($col, 0.9), 3); }
            $hits = [];
            foreach ($curves as $c) foreach ($c as $g => $v) if ($v >= self::TARGET - 1e-9) { $hits[] = $g; break; }
            sort($hits);
            $sd = function (int $g) use ($curves) { $v = array_column($curves, $g); $m = array_sum($v) / count($v); return sqrt(array_sum(array_map(fn ($x) => ($x - $m) ** 2, $v)) / count($v)); };
            $res['results']["$dir|$scen|$var"] = ['median' => $med, 'p10' => $p10, 'p90' => $p90, 'reach_share' => round(count($hits) / $n, 3),
                'reach_median' => count($hits) * 2 >= $n ? $hits[intdiv(count($hits), 2)] : null,
                'at' => ['5' => $med[5], '10' => $med[10], '20' => $med[20], '40' => $med[40]], 'sd' => ['10' => round($sd(10), 3), '20' => round($sd(20), 3), '40' => round($sd(40), 3)]];
            $r = $res['results']["$dir|$scen|$var"];
            $this->line(sprintf('%s %s %s reach_med=%s share=%s @5/10/20/40=%s sd20=%s', $dir, $scen, $var, json_encode($r['reach_median']), $r['reach_share'], json_encode($r['at']), $r['sd']['20']));
        }
        file_put_contents("$out/fast_vs_f1.json", json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->info("OK: $out/fast_vs_f1.json");
        return self::SUCCESS;
    }
}
