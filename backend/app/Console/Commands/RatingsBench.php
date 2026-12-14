<?php

namespace App\Console\Commands;

use App\Services\RatingBench\BenchParams;
use App\Services\RatingBench\BenchRealData;
use App\Services\RatingBench\BenchRunner;
use App\Services\RatingBench\BenchSynthetic;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Стенд сравнения вариантов расчёта рейтинга (dry-run). Ничего не пишет в БД и в users.*_rating; real — только SELECT.
 * Варианты: V0 как сейчас; V1 партии; V2 очки (MOV); V3 как DUPR; F1 потолок от σ; F2 пол; F3 надёжная сила; F4 рост σ; F5 явка;
 * FAST быстрая сходимость; KB — Король пляжа. Результат — JSON (графики и отчёт строит tools/ratings_bench_report.py).
 */
class RatingsBench extends Command
{
    protected $signature = 'ratings:bench {--source=synthetic : synthetic|real} {--seeds=3} {--out=/tmp/ratings-bench} {--best= : JSON переопределений для варианта BEST (real)} {--extra= : JSON {имя: переопределения} — дополнительные варианты} {--quick}';
    protected $description = 'Стенд вариантов расчёта рейтинга (dry-run, БД не меняет)';

    public function handle(): int
    {
        $out = rtrim((string) $this->option('out'), '/');
        @mkdir($out, 0775, true);
        $src = (string) $this->option('source');
        $runner = new BenchRunner();
        $res = ['generated_at' => now()->toDateTimeString(), 'source' => $src];

        if ($src === 'synthetic') {
            $seeds = max(1, (int) $this->option('seeds'));
            $gen = new BenchSynthetic();
            $sets = [];
            for ($s = 1; $s <= $seeds; $s++) $sets[] = $gen->generate($s);
            $res['synthetic_info'] = ['seeds' => $seeds, 'matches_per_seed' => count($sets[0]['matches']),
                'players' => count($sets[0]['genders']), 'kb_matches' => count(array_filter($sets[0]['matches'], fn ($m) => $m['kb']))];
            $variants = [];
            foreach (BenchParams::presets() as $name => $ov) {
                $variants[$name] = $runner->evaluate($ov, $sets); $variants[$name]['score'] = BenchRunner::score($variants[$name]);
                $this->line(sprintf('%-10s score=%.4f truth_early=%.3f', $name, $variants[$name]['score'], $variants[$name]['truth_early']));
            }
            $res['variants'] = $variants;
            $extra = json_decode((string) $this->option('extra'), true) ?: [];
            if (!$this->option('quick')) {
                $g = $runner->greedy($sets);
                $res['greedy'] = ['steps' => $g['steps'], 'best' => $g['best']];
                $variants['BEST'] = $g['best_avg']; $variants['BEST']['score'] = BenchRunner::score($g['best_avg']);
                $res['variants'] = $variants;
                $this->line('BEST: ' . json_encode($g['best']));
                // Король пляжа: сетка веса/потолка на лучшей комбинации
                $kb = [];
                $noKb = $runner->evaluate($g['best'], $sets);
                $kb['base_no_kb'] = ['truth_rmse' => $noKb['truth_rmse'], 'beach_ll' => $noKb['slices']['beach']['logloss'] ?? null, 'kb_ll' => $noKb['slices']['king_beach']['logloss'] ?? null];
                foreach ([[0.3, 0.2], [0.5, 0.35], [0.7, 0.5]] as [$w21, $w15]) foreach ([0.2, 0.4, 0.6] as $cap) {
                    $a = $runner->evaluate(array_merge($g['best'], ['kb' => true, 'kb_w21' => $w21, 'kb_w15' => $w15, 'kb_cap_event' => $cap]), $sets);
                    $kb["w21={$w21},w15={$w15},cap={$cap}"] = ['truth_rmse' => $a['truth_rmse'], 'beach_ll' => $a['slices']['beach']['logloss'] ?? null, 'kb_ll' => $a['slices']['king_beach']['logloss'] ?? null, 'score' => BenchRunner::score($a)];
                }
                $res['kb_grid'] = $kb;
                // проверка на новых сидах, которых жадный отбор не видел
                $val = []; for ($sd = 21; $sd <= 25; $sd++) $val[] = $gen->generate($sd);
                foreach (['V0' => [], 'BEST' => $g['best']] + $extra as $nm => $ov) {
                    $a = $runner->evaluate($ov, $val); $a['score'] = BenchRunner::score($a); unset($a['series']);
                    $res['validation'][$nm] = $a;
                }
                // Пол: сетка поправки при разной истинной разнице женщин в миксе
                $f2 = [];
                foreach ([0.3, 0.6, 0.9] as $delta) {
                    $dsets = [$gen->generate(11, ['delta_f' => $delta]), $gen->generate(12, ['delta_f' => $delta])];
                    foreach (['none' => ['f2' => false], '0.25' => ['f2' => true, 'f2_offset' => 0.25], '0.50' => ['f2' => true, 'f2_offset' => 0.5], '0.75' => ['f2' => true, 'f2_offset' => 0.75], '1.00' => ['f2' => true, 'f2_offset' => 1.0]] as $k => $ov) {
                        $a = $runner->evaluate($ov, $dsets);
                        $f2["delta={$delta}"][$k] = ['truth_women' => $a['truth_rmse_women'], 'truth_men' => $a['truth_rmse_men'], 'mixed_ll' => $a['slices']['mixed']['logloss'] ?? null, 'mixed_share' => $a['slices']['mixed']['share_rmse'] ?? null];
                    }
                }
                $res['f2_grid'] = $f2;
                foreach ($extra as $nm => $ov) { $a = $runner->evaluate($ov, $sets); $a['score'] = BenchRunner::score($a); $res['variants'][$nm] = $a; }
            }
        } else {
            $d = (new BenchRealData())->load();
            $res['data_report'] = $d['report'];
            $variants = BenchParams::presets();
            if ($this->option('best')) $variants['BEST'] = json_decode((string) $this->option('best'), true) ?: [];
            foreach (json_decode((string) $this->option('extra'), true) ?: [] as $nm => $ov) $variants[$nm] = $ov;
            $users = [];
            $out2 = [];
            foreach ($variants as $name => $ov) {
                $r = $runner->run($ov, $d); $e = $r['engine']; unset($r['engine'], $r['curve']);
                $r['stuck_list'] = count($e->stuck());
                $fin = [];
                foreach (['classic', 'beach'] as $dir) foreach ($e->players($dir) as $u => $s) $fin[$dir][$u] = ['rating' => $e->toRating($s['mu']), 'sigma' => round($s['sigma'], 2), 'n' => $s['n']];
                $r['final_players'] = $fin;
                $out2[$name] = $r;
            }
            $res['variants'] = $out2;
            $ids = [];
            foreach ($out2['V0']['final_players'] as $dir => $pl) foreach ($pl as $u => $x) $ids[$u] = true;
            $res['names'] = DB::table('users')->whereIn('id', array_keys($ids))->get(['id', 'first_name', 'last_name', 'gender'])
                ->mapWithKeys(fn ($u) => [$u->id => trim($u->last_name . ' ' . $u->first_name) . ' (' . $u->gender . ')'])->all();
            $res['current_ratings'] = DB::table('users')->whereIn('id', array_keys($ids))->get(['id', 'classic_rating', 'beach_rating'])->keyBy('id')->map(fn ($u) => [$u->classic_rating, $u->beach_rating])->all();
        }
        $file = "$out/{$src}.json";
        file_put_contents($file, json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR));
        $this->info("OK: $file");
        return self::SUCCESS;
    }
}
