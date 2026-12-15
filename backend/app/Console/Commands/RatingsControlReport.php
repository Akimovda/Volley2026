<?php

namespace App\Console\Commands;

use App\Services\RatingBench\BenchMetrics;
use App\Services\RatingBench\BenchRealData;
use App\Services\RatingBench\BenchRunner;
use App\Services\UserNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Контрольный отчёт рейтинга по 5 критериям (ок / проблема). Ничего не применяет.
 *  --mode=preview — v2 против текущих рейтингов (dry-run; финальный отчёт перед включением);
 *  --mode=monthly — изменения за месяц по снимку рейтингов (первый запуск без снимка — как preview, снимок снимается после отчёта).
 * Критерии 1–2 (точность v2 и калибровка) — на матчах последних --months месяцев. Результат — файл + уведомление владельцу (id 1).
 */
class RatingsControlReport extends Command
{
    protected $signature = 'ratings:control-report {--mode=monthly : monthly|preview} {--months=3} {--no-send} {--no-snapshot}';
    protected $description = 'Контрольный отчёт рейтинга по 5 критериям (точность, калибровка, группы, смены уровня, застрявшие)';

    private const V2 = ['v1' => true, 'v3' => true, 'f1' => true, 'f2' => true, 'f2_offset' => 0.5, 'f5' => true, 'p2_k' => 0.10];

    public function handle(): int
    {
        $mode = (string) $this->option('mode'); $months = max(1, (int) $this->option('months'));
        $since = now()->subMonths($months)->timestamp;
        $L = ['# Контрольный отчёт рейтинга — ' . now('Europe/Moscow')->format('d.m.Y H:i') . ' МСК (' . ($mode === 'preview' ? 'dry-run v2 против текущих' : 'за месяц') . ')'];

        // 1–2. точность и калибровка на матчах последних N месяцев (стенд на реальных данных, БД не меняет)
        config(['rating.auto_known_lineup' => true]);
        $d = (new BenchRealData())->load(); $res = [];
        foreach (['V0' => [], 'V2' => self::V2] as $nm => $ov) {
            $e = (new BenchRunner())->run($ov, $d)['engine'];
            $rows = array_values(array_filter($e->rows, fn ($r) => !$r['kb'] && $r['ts'] >= $since));
            $s = BenchMetrics::summarize($rows);
            $bins = [];
            foreach ($rows as $x) {
                $pf = max($x['pw'], 1 - $x['pw']); $won = $x['pw'] > 0.5 ? 1 : ($x['pw'] == 0.5 ? 0.5 : 0); $b = min(4, (int) floor(($pf - 0.5) / 0.1));
                $bins[$b]['n'] = ($bins[$b]['n'] ?? 0) + 1; $bins[$b]['p'] = ($bins[$b]['p'] ?? 0) + $pf; $bins[$b]['w'] = ($bins[$b]['w'] ?? 0) + $won;
            }
            ksort($bins);
            $res[$nm] = ['s' => $s, 'bins' => $bins];
        }
        $n = $res['V2']['s']['n'] ?? 0;
        $ll0 = $res['V0']['s']['logloss'] ?? null; $ll2 = $res['V2']['s']['logloss'] ?? null;
        $ok1 = $n >= 20 && $ll2 !== null && $ll2 <= $ll0 + 0.01;
        $v1 = $n < 20 ? "мало данных ($n матчей)" : ($ok1 ? 'ок' : '⚠ проблема');
        $L[] = "\n## 1. Точность v2 на матчах за $months мес. — $v1";
        $L[] = sprintf('Матчей %d. V0: log-loss %.3f, угадано %.1f%%. v2: log-loss %.3f, угадано %.1f%%. Порог: v2 не хуже V0 больше чем на 0.01.',
            $n, $ll0, 100 * ($res['V0']['s']['acc'] ?? 0), $ll2, 100 * ($res['V2']['s']['acc'] ?? 0));
        $cal = []; $maxGap = 0.0; $calOk = true;
        foreach ($res['V2']['bins'] as $b => $v) {
            $pred = $v['p'] / $v['n']; $act = $v['w'] / $v['n']; $cal[] = sprintf('%d–%d%%: ждали %.2f, факт %.2f (n=%d)', 50 + 10 * $b, 60 + 10 * $b, $pred, $act, $v['n']);
            if ($v['n'] >= 10) { $maxGap = max($maxGap, abs($pred - $act)); }
        }
        $calOk = $maxGap <= 0.10;
        $L[] = "\n## 2. Калибровка по корзинам (v2) — " . ($calOk ? 'ок' : '⚠ проблема');
        $L[] = implode("\n", $cal) . sprintf("\nМаксимальный разрыв в корзинах с n≥10: %.2f (порог 0.10).", $maxGap);

        // 3–5. изменения: preview — v2 против текущих; monthly — по снимку
        [$rows, $note] = $this->changes($mode);
        $L[] = "\n## 3. Средние изменения по группам" . ($note ? " ($note)" : '');
        $groups = ['мужчины' => fn ($r) => $r['gender'] === 'm', 'женщины в миксе' => fn ($r) => $r['gender'] === 'f' && $r['mix'], 'новички (<5 игр)' => fn ($r) => $r['games'] < 5, 'опытные (≥5 игр)' => fn ($r) => $r['games'] >= 5];
        $okG = true; $gl = [];
        foreach ($groups as $gn => $f) {
            $x = array_values(array_filter($rows, $f)); if (!$x) continue;
            $m = array_sum(array_column($x, 'd')) / count($x); $ma = array_sum(array_map(fn ($r) => abs($r['d']), $x)) / count($x);
            if (abs($m) > 0.10) $okG = false;
            $gl[$gn] = $m; $L[] = sprintf('- %s: %+.3f (по модулю %.3f, n=%d)', $gn, $m, $ma, count($x));
        }
        if (isset($gl['мужчины'], $gl['женщины в миксе']) && abs($gl['мужчины'] - $gl['женщины в миксе']) > 0.05) $okG = false;
        $L[] = 'Порог: |среднее| ≤ 0.10 в каждой группе, разница мужчины / женщины в миксе ≤ 0.05 — ' . ($okG ? 'ок' : '⚠ проблема');

        $ch = array_values(array_filter($rows, fn ($r) => $r['l0'] && $r['l1'] && $r['l0'] !== $r['l1']));
        $up = count(array_filter($ch, fn ($r) => $r['l1'] > $r['l0'])); $okL = count($rows) === 0 || count($ch) <= 0.15 * count($rows);
        $L[] = "\n## 4. Смены уровня — " . ($okL ? 'ок' : '⚠ проблема');
        $L[] = sprintf('%d из %d игроков (вверх %d, вниз %d). Порог: не больше 15%% игроков.', count($ch), count($rows), $up, count($ch) - $up);

        $stuck = count(array_filter($rows, fn ($r) => $r['games'] >= 5 && abs($r['d']) < 0.02)); $exp = count(array_filter($rows, fn ($r) => $r['games'] >= 5));
        $at3 = count(array_filter($rows, fn ($r) => abs($r['r1'] - 3.0) < 1e-9));
        $mean0 = $rows ? array_sum(array_column($rows, 'r0')) / count($rows) : 0; $mean1 = $rows ? array_sum(array_column($rows, 'r1')) / count($rows) : 0;
        $ok5 = ($exp === 0 || $stuck <= 0.30 * $exp) && abs($mean1 - $mean0) <= 0.15;
        $L[] = "\n## 5. «Застрявшие» и средний рейтинг — " . ($ok5 ? 'ок' : '⚠ проблема');
        $L[] = sprintf('С ≥5 играми почти без движения (<0.02): %d из %d. Ровно 3.00: %d. Средний рейтинг %.3f → %.3f. Порог: застрявших ≤30%% опытных, сдвиг среднего ≤0.15.', $stuck, $exp, $at3, $mean0, $mean1);

        $text = implode("\n", $L);
        $dir = storage_path('app/rating-reports'); @mkdir($dir, 0775, true);
        $file = $dir . '/' . now('Europe/Moscow')->format('Y-m-d') . "-$mode.md"; file_put_contents($file, $text);
        $this->line($text); $this->info("Файл: $file");
        if (!$this->option('no-send')) {
            try {
                app(UserNotificationService::class)->create(userId: 1, type: 'rating_control_report', title: '📊 Контрольный отчёт рейтинга', body: mb_substr($text, 0, 3500), payload: [], channels: ['in_app', 'telegram']);
            } catch (\Throwable $e) { $this->error('Уведомление не отправлено: ' . $e->getMessage()); }
        }
        if ($mode === 'monthly' && !$this->option('no-snapshot')) $this->snapshot();

        return self::SUCCESS;
    }

    /** @return array{0:array,1:?string} строки: gender, mix, games, d (изменение), l0/l1 (уровни), r0/r1 (рейтинги) */
    private function changes(string $mode): array
    {
        $prev = $mode === 'monthly' ? DB::table('rating_snapshots')->where('taken_on', '<=', now()->subDays(25)->toDateString())->max('taken_on') : null;
        $mix = DB::table('event_team_members as w')->join('users as uw', 'uw.id', '=', 'w.user_id')->where('uw.gender', 'f')->where('w.confirmation_status', 'confirmed')
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('event_team_members as m')->join('users as um', 'um.id', '=', 'm.user_id')
                ->whereColumn('m.event_team_id', 'w.event_team_id')->where('um.gender', 'm')->where('m.confirmation_status', 'confirmed'))
            ->pluck('w.user_id')->unique()->flip()->all();
        $out = [];
        if ($prev) {
            foreach (DB::table('rating_snapshots as s')->join('users as u', 'u.id', '=', 's.user_id')->where('s.taken_on', $prev)->get(['s.*', 'u.gender']) as $s) {
                $col = $s->direction . '_rating'; $lv = $s->direction . '_level'; $gm = $s->direction . '_rating_games';
                $u = DB::table('users')->where('id', $s->user_id)->first([$col, $lv, $gm]);
                if (!$u || $u->$col === null || $s->rating === null) continue;
                $out[] = ['gender' => $s->gender, 'mix' => isset($mix[$s->user_id]), 'games' => (int) $u->$gm, 'd' => (float) $u->$col - (float) $s->rating,
                    'l0' => $s->level, 'l1' => $u->$lv, 'r0' => (float) $s->rating, 'r1' => (float) $u->$col];
            }
            return [$out, "за месяц, снимок $prev"];
        }
        $f = tempnam(sys_get_temp_dir(), 'rv2');
        Artisan::call('ratings:recalc-history', ['--model-v2' => true, '--json' => $f, '--report' => $f . '.md']);
        foreach ((json_decode((string) file_get_contents($f), true)['rows'] ?? []) as $r) {
            if ($r['stored'] === null) continue;
            $out[] = ['gender' => $r['gender'], 'mix' => (bool) $r['mix_woman'], 'games' => (int) $r['games'], 'd' => $r['new_model'] - $r['stored'],
                'l0' => $r['level_before'], 'l1' => $r['level_new'], 'r0' => (float) $r['stored'], 'r1' => (float) $r['new_model']];
        }
        @unlink($f); @unlink($f . '.md');

        return [$out, $mode === 'monthly' ? 'снимка месячной давности ещё нет — v2 против текущих' : 'v2 против текущих рейтингов, dry-run'];
    }

    private function snapshot(): void
    {
        $today = now()->toDateString();
        foreach (['classic', 'beach'] as $d) {
            $rows = DB::table('users')->whereNotNull($d . '_rating')->get(['id', $d . '_rating as r', $d . '_level as l', $d . '_rating_games as g']);
            foreach ($rows->chunk(500) as $ch) {
                DB::table('rating_snapshots')->insertOrIgnore($ch->map(fn ($u) => ['taken_on' => $today, 'user_id' => $u->id, 'direction' => $d, 'rating' => $u->r, 'level' => $u->l, 'games' => (int) $u->g])->all());
            }
        }
    }
}
