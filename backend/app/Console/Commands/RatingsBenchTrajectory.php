<?php

namespace App\Console\Commands;

use App\Services\RatingBench\BenchEngine;
use Illuminate\Console\Command;

/**
 * Траектории новичка в модели v2 с решениями 15.12 (F2 на матч, классика — P2, пляж — P1 + защита от бустинга). Dry-run, БД не трогает.
 * Старт — «Начальный» (середина уровня 1.00–1.49 = 1.25, σ самооценки 3.5), цель — «Средний» 2.50.
 */
class RatingsBenchTrajectory extends Command
{
    protected $signature = 'ratings:bench-trajectory {--runs=1000} {--ref-runs=200} {--games=60} {--out=/tmp/ratings-bench-traj} {--k=0.10} {--G=1.0} {--m=0.5} {--v22 : с множителем шага v2.2 (боевые значения rating.v22)} {--persistent : реалистичный режим: сокомандники и соперники постоянные, их рейтинг обновляется теми же правилами; пляж — P0}';
    protected $description = 'Траектории новичка v2: «Начальный» → «Средний» (dry-run)';

    private const START = 1.25;
    private const TARGET = 2.50;
    private const BASE = ['v1' => true, 'v3' => true, 'f1' => true, 'f2' => true, 'f2_offset' => 0.5, 'f5' => true, 'reliability' => 1.0];

    private const SCORES = [   // [победа, поражение] по партиям с точки зрения героя; цель партии подставляется ниже
        'typical' => [[25, 20], [20, 25]],
        'crush' => [[25, 10], [10, 25]],
        'narrow' => [[25, 23], [23, 25]],
    ];

    private function game(BenchEngine $e, string $dir, array $model, float $oppLevel, bool $win, string $score, float $weight, int $g): void
    {
        $ns = $dir === 'classic' ? 5 : 1; $no = $dir === 'classic' ? 6 : 2; $T = $dir === 'classic' ? 25 : 21;
        $base = 1000 + $g * 100;
        $A = [1]; $B = [];
        for ($i = 0; $i < $ns; $i++) { $id = $base + $i; $e->seedPlayer($dir, $id, self::START, 3.0, 10); $A[] = $id; }
        for ($i = 0; $i < $no; $i++) { $id = $base + 50 + $i; $e->seedPlayer($dir, $id, $oppLevel, 3.0, 10); $B[] = $id; }
        [$w, $l] = self::SCORES[$score];
        $pt = $win ? $w : $l;
        $sets = [[$pt[0], $pt[1], $T], [$pt[0], $pt[1], $T]];   // 2:0 в нужную сторону
        $e->process(['id' => $g, 'ts' => 1000 + $g * 86400, 'dir' => $dir, 'teamA' => $A, 'teamB' => $B, 'rosterA' => $A, 'rosterB' => $B,
            'lineup_known' => true, 'weight' => $weight, 'sets' => $sets, 'winner' => $win ? 'A' : 'B', 'kb' => false, 'evening' => null]);
    }

    private function traj(string $dir, array $model, float $oppLevel, string $mode, string $score, float $weight, int $games, int $runs): array
    {
        $curves = [];
        for ($r = 0; $r < $runs; $r++) {
            mt_srand(7000 + $r);
            $e = new BenchEngine(self::BASE + $this->v22() + $model, [], ['classic' => [1 => [['at' => 0, 'rating' => self::START, 'source' => 'self']]], 'beach' => [1 => [['at' => 0, 'rating' => self::START, 'source' => 'self']]]]);
            $wins = $mode === 'all' ? array_fill(0, $games, true) : array_merge(array_fill(0, intdiv($games, 2), true), array_fill(0, $games - intdiv($games, 2), false));
            if ($mode === 'half') shuffle($wins);
            $c = [];
            for ($g = 1; $g <= $games; $g++) { $this->game($e, $dir, $model, $oppLevel, $wins[$g - 1], $score, $weight, $g); $c[$g] = $e->playerRating($dir, 1); }
            $curves[] = $c;
        }
        $q = fn (array $v, float $p) => (function () use ($v, $p) { sort($v); return $v[(int) min(count($v) - 1, floor($p * count($v)))]; })();
        $med = []; $p10 = []; $p90 = [];
        for ($g = 1; $g <= $games; $g++) { $col = array_column($curves, $g); $med[$g] = round($q($col, 0.5), 3); $p10[$g] = round($q($col, 0.1), 3); $p90[$g] = round($q($col, 0.9), 3); }
        $reach = [];
        foreach ($curves as $c) { $hit = null; foreach ($c as $g => $v) if ($v >= self::TARGET - 1e-9) { $hit = $g; break; } $reach[] = $hit; }
        $hits = array_values(array_filter($reach, fn ($x) => $x !== null)); sort($hits);
        return ['median' => $med, 'p10' => $p10, 'p90' => $p90, 'reach_share' => round(count($hits) / $runs, 3),
            'reach_median' => count($hits) * 2 >= $runs ? $hits[intdiv(count($hits), 2)] : null,
            'at' => ['10' => $med[10] ?? null, '20' => $med[20] ?? null, '40' => $med[40] ?? null]];
    }

    /** Постоянные сокомандники/соперники (рейтинг обновляется), новичок побеждает 50% игр со Средними (2.50). */
    private function trajPersistent(string $dir, array $model, float $mateLevel, float $weight, int $games, int $runs): array
    {
        $ns = $dir === 'classic' ? 5 : 1; $no = $dir === 'classic' ? 6 : 2; $T = $dir === 'classic' ? 25 : 21;
        $curves = [];
        for ($r = 0; $r < $runs; $r++) {
            mt_srand(9000 + $r);
            $e = new BenchEngine(self::BASE + $this->v22() + $model, [], ['classic' => [1 => [['at' => 0, 'rating' => self::START, 'source' => 'self']]], 'beach' => [1 => [['at' => 0, 'rating' => self::START, 'source' => 'self']]]]);
            $A = [1]; $B = [];
            for ($i = 0; $i < $ns; $i++) { $id = 100 + $i; $e->seedPlayer($dir, $id, $mateLevel, 3.0, 10); $A[] = $id; }
            for ($i = 0; $i < $no; $i++) { $id = 200 + $i; $e->seedPlayer($dir, $id, 2.50, 3.0, 10); $B[] = $id; }
            $wins = array_merge(array_fill(0, intdiv($games, 2), true), array_fill(0, $games - intdiv($games, 2), false)); shuffle($wins);
            $c = [];
            for ($g = 1; $g <= $games; $g++) {
                $win = $wins[$g - 1]; $pt = $win ? [25, 20] : [20, 25];
                $e->process(['id' => $g, 'ts' => 1000 + $g * 86400, 'dir' => $dir, 'teamA' => $A, 'teamB' => $B, 'rosterA' => $A, 'rosterB' => $B,
                    'lineup_known' => true, 'weight' => $weight, 'sets' => [[$pt[0], $pt[1], $T], [$pt[0], $pt[1], $T]], 'winner' => $win ? 'A' : 'B', 'kb' => false, 'evening' => null]);
                $c[$g] = $e->playerRating($dir, 1);
            }
            $curves[] = $c;
        }
        $q = function (array $v, float $p) { sort($v); return $v[(int) min(count($v) - 1, floor($p * count($v)))]; };
        $med = []; $p10 = []; $p90 = [];
        for ($g = 1; $g <= $games; $g++) { $col = array_column($curves, $g); $med[$g] = round($q($col, 0.5), 3); $p10[$g] = round($q($col, 0.1), 3); $p90[$g] = round($q($col, 0.9), 3); }
        $hits = [];
        foreach ($curves as $c) foreach ($c as $g => $v) if ($v >= self::TARGET - 1e-9) { $hits[] = $g; break; }
        sort($hits);
        return ['median' => $med, 'p10' => $p10, 'p90' => $p90, 'reach_share' => round(count($hits) / $runs, 3),
            'reach_median' => count($hits) * 2 >= $runs ? $hits[intdiv(count($hits), 2)] : null,
            'at' => ['10' => $med[10], '20' => $med[20], '40' => $med[40]]];
    }

    private function v22(): array
    {
        return $this->option('v22') ? ['v22' => true, 'v22_base' => 0.40, 'v22_b' => 1.7, 'v22_tau' => 75.0, 'v22_r0' => 2.8, 'v22_slope' => 0.7, 'v22_floor' => 0.35] : [];
    }

    public function handle(): int
    {
        if ($this->option('persistent')) return $this->handlePersistent();
        $out = rtrim((string) $this->option('out'), '/'); @mkdir($out, 0775, true);
        $runs = max(1, (int) $this->option('runs')); $ref = max(1, (int) $this->option('ref-runs')); $games = max(40, (int) $this->option('games'));
        $k = (float) $this->option('k'); $G = (float) $this->option('G'); $m = (float) $this->option('m');
        $models = [
            'classic' => ['решения 15.12 (P2, k=' . $k . ')' => ['p2_k' => $k], 'P0 (как сейчас)' => []],
            'beach' => ['решения 15.12 (P1+защита G=' . $G . ', m=' . $m . ')' => ['p1' => true, 'boost_G' => $G, 'boost_m' => $m], 'P0 (как сейчас)' => []],
        ];
        $weights = ['tournament' => 1.0, 'rated_game' => 0.5];   // рейтинговая игра = friendly_weight 0.5
        $scen = [
            '1_wins_equals' => ['opp' => 1.25, 'mode' => 'all', 'score' => 'typical'],
            '2_wins_middle' => ['opp' => 2.50, 'mode' => 'all', 'score' => 'typical'],
            '3_half_middle' => ['opp' => 2.50, 'mode' => 'half', 'score' => 'typical'],
            '4a_half_crush' => ['opp' => 2.50, 'mode' => 'half', 'score' => 'crush'],
            '4b_half_narrow' => ['opp' => 2.50, 'mode' => 'half', 'score' => 'narrow'],
        ];
        $res = ['generated_at' => now()->toDateTimeString(), 'start' => self::START, 'target' => self::TARGET, 'games' => $games, 'runs' => $runs, 'results' => []];
        foreach ($models as $dir => $variants) foreach ($weights as $wn => $w) foreach ($scen as $sn => $sc) foreach ($variants as $vn => $ov) {
            $isRef = str_starts_with($vn, 'P0');
            $n = $sc['mode'] === 'half' ? ($isRef ? $ref : $runs) : 1;
            $r = $this->traj($dir, $ov, $sc['opp'], $sc['mode'], $sc['score'], $w, $games, $n);
            $res['results']["$dir|$wn|$sn|$vn"] = $r;
            $this->line(sprintf('%s %s %s [%s] reach_med=%s share=%s @10/20/40=%s', $dir, $wn, $sn, $vn, json_encode($r['reach_median']), $r['reach_share'], json_encode($r['at'])));
        }
        // потолок: побеждает только равных (Начальный), 400 игр
        foreach ($models as $dir => $variants) foreach ($weights as $wn => $w) foreach ($variants as $vn => $ov) {
            $r = $this->traj($dir, $ov, 1.25, 'all', 'typical', $w, 400, 1);
            $res['ceiling']["$dir|$wn|$vn"] = ['at' => ['10' => $r['median'][10], '40' => $r['median'][40], '100' => $r['median'][100], '200' => $r['median'][200], '400' => $r['median'][400]]];
            $this->line("потолок $dir $wn [$vn] " . json_encode($res['ceiling']["$dir|$wn|$vn"]['at']));
        }
        file_put_contents("$out/traj.json", json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->info("OK: $out/traj.json");
        return self::SUCCESS;
    }

    private function handlePersistent(): int
    {
        $out = rtrim((string) $this->option('out'), '/'); @mkdir($out, 0775, true);
        $runs = max(1, (int) $this->option('runs')); $games = max(40, (int) $this->option('games')); $k = (float) $this->option('k');
        $res = ['generated_at' => now()->toDateTimeString(), 'runs' => $runs, 'games' => $games, 'results' => []];
        $models = ['classic' => ["P2 k=$k" => ['p2_k' => $k], 'P0' => []], 'beach' => ['P0' => []]];
        foreach ($models as $dir => $variants) foreach (['tournament' => 1.0, 'rated_game' => 0.5] as $wn => $w) foreach (['in_middle_team' => 2.50, 'in_newbie_team' => 1.25] as $sn => $mate) foreach ($variants as $vn => $ov) {
            $r = $this->trajPersistent($dir, $ov, $mate, $w, $games, $runs);
            $res['results']["$dir|$wn|$sn|$vn"] = $r;
            $this->line(sprintf('%s %s %s [%s] reach_med=%s share=%s @10/20/40=%s', $dir, $wn, $sn, $vn, json_encode($r['reach_median']), $r['reach_share'], json_encode($r['at'])));
        }
        file_put_contents("$out/traj2.json", json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->info("OK: $out/traj2.json");
        return self::SUCCESS;
    }
}
