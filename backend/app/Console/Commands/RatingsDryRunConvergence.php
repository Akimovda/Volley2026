<?php

namespace App\Console\Commands;

use App\Services\LevelScaleService;
use App\Services\TournamentOpenSkillService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Dry-run «быстрой сходимости» (решение владельца 12.12.2026): пересчёт истории при лимите ±0.40 на первых матчах и разной
 * стартовой σ заявленного рейтинга против текущих правил. Всё в транзакциях с откатом, пишется только отчёт.
 */
class RatingsDryRunConvergence extends Command
{
    protected $signature = 'ratings:dryrun-convergence {--report= : путь к отчёту} {--sigmas=3.5,4.5,5.5,6.5 : варианты sigma_declared} {--cap=0.40 : лимит на первых матчах} {--people= : путь к списку игроков со сменой уровня по их шкале (для уведомлений о пересчёте; считает только первый σ)}';
    protected $description = 'Dry-run быстрой сходимости рейтинга: лимит первых матчей и σ заявленного старта (с откатом)';

    public function handle(TournamentOpenSkillService $svc): int
    {
        $orig = config('rating');
        $cap = (float) $this->option('cap');
        $sigmas = array_map('floatval', explode(',', (string) $this->option('sigmas')));

        $base = $this->pass($svc, $orig, ['fast_converge_enabled' => false]);   // текущие правила
        $scen = [];
        foreach ($sigmas as $s) {
            $scen[(string) $s] = $this->pass($svc, $orig, ['fast_converge_enabled' => true, 'max_delta_first_matches' => $cap, 'sigma_declared_fast' => $s]);
        }
        config(['rating' => $orig]);

        if ($this->option('people')) {
            return $this->people($base, reset($scen), (string) $this->option('people'));
        }

        $fmt = fn ($v) => $v === null ? '—' : number_format((float) $v, 2, '.', '');
        $key = fn ($r) => $r->direction . ':' . $r->user_id;
        $baseMap = $base->mapWithKeys(fn ($r) => [$key($r) => $r]);

        $out = ["# Dry-run быстрой сходимости рейтинга\n",
            "Копия прода от " . now()->format('d.m.Y H:i') . ". Правила: лимит изменения за матч **±" . number_format($cap, 2) . "** для первых {$orig['fast_converge_matches']} учтённых матчей игрока в направлении (дальше ±" . number_format((float) $orig['max_delta_per_match'], 2) . "); σ заявленного старта — варианты ниже (сейчас " . $fmt($orig['sigma_declared']) . "). Сравнение — с текущим результатом пересчёта по действующим правилам (он совпадает с рейтингами на проде: проверка ниже).\n"];

        // sanity: текущий пересчёт = users.*_rating на проде
        $same = $base->filter(fn ($r) => $r->rating_before !== null && abs($r->rating_after - $r->rating_before) < 0.005)->count();
        $had = $base->filter(fn ($r) => $r->rating_before !== null)->count();
        $out[] = "Проверка движка: по действующим правилам пересчёт воспроизводит текущий рейтинг у $same из $had игроков с игровым рейтингом (игроков с играми: {$base->count()}).\n";

        $bt = $this->backtests;
        $out[] = "## Бэктест: насколько рейтинг ДО матча предсказывает исход ({$bt[0]['n']} матчей; log-loss — ниже лучше, 0.693 = «монетка»)\n";
        $out[] = "| вариант | log-loss | угадано победителей |\n|---|---|---|";
        $out[] = sprintf('| текущие правила (±%.2f, σ %s) | %.4f | %.0f%% |', (float) $orig['max_delta_per_match'], $fmt($orig['sigma_declared']), $bt[0]['logloss'], $bt[0]['acc'] * 100);
        $i = 1;
        foreach ($scen as $s => $rows) {
            $out[] = sprintf('| ±%.2f на первых матчах, σ %s | %.4f | %.0f%% |', $cap, $s, $bt[$i]['logloss'], $bt[$i]['acc'] * 100);
            $i++;
        }
        $out[] = "\n## Сводка по вариантам σ\n";
        $out[] = "| σ старта | игроков, у кого рейтинг изменится (≥0.01) | средний сдвиг по модулю | макс. сдвиг | смен уровня вверх | вниз |\n|---|---|---|---|---|---|";
        foreach ($scen as $s => $rows) {
            $d = $rows->map(fn ($r) => ($baseMap[$key($r)] ?? null) ? round($r->rating_after - $baseMap[$key($r)]->rating_after, 2) : null)->filter(fn ($x) => $x !== null);
            $up = $down = 0;
            foreach ($rows as $r) {
                $b = $baseMap[$key($r)] ?? null;
                if (!$b) continue;
                $la = LevelScaleService::platformLevelForRating((float) $r->rating_after);
                $lb = LevelScaleService::platformLevelForRating((float) $b->rating_after);
                $la > $lb ? $up++ : ($la < $lb ? $down++ : null);
            }
            $out[] = sprintf('| %s | %d из %d | %s | %s | %d | %d |', $s, $d->filter(fn ($x) => abs($x) >= 0.01)->count(), $d->count(), $fmt($d->map(fn ($x) => abs($x))->avg()), $fmt($d->map(fn ($x) => abs($x))->max()), $up, $down);
        }

        foreach ($scen as $s => $rows) {
            $out[] = "\n## σ = $s: распределение сдвигов относительно текущего рейтинга\n";
            $b = ['< −1.00' => 0, '−1.00…−0.50' => 0, '−0.50…−0.25' => 0, '−0.25…−0.10' => 0, '−0.10…+0.10' => 0, '+0.10…+0.25' => 0, '+0.25…+0.50' => 0, '+0.50…+1.00' => 0, '> +1.00' => 0];
            $list = [];
            foreach ($rows as $r) {
                $bb = $baseMap[$key($r)] ?? null;
                if (!$bb) continue;
                $d = round($r->rating_after - $bb->rating_after, 2);
                $k = $d < -1 ? '< −1.00' : ($d < -0.5 ? '−1.00…−0.50' : ($d < -0.25 ? '−0.50…−0.25' : ($d < -0.1 ? '−0.25…−0.10' : ($d <= 0.1 ? '−0.10…+0.10' : ($d <= 0.25 ? '+0.10…+0.25' : ($d <= 0.5 ? '+0.25…+0.50' : ($d <= 1 ? '+0.50…+1.00' : '> +1.00')))))));
                $b[$k]++;
                $list[] = [$r, $bb, $d];
            }
            $out[] = "| сдвиг | игроков |\n|---|---|";
            foreach ($b as $k => $v) $out[] = "| $k | $v |";
            usort($list, fn ($x, $y) => abs($y[2]) <=> abs($x[2]));
            $out[] = "\nТоп-20 крупнейших сдвигов:\n";
            $out[] = "| игрок | напр. | игр | заявлено (старт) | сейчас | новое | Δ | уровень |\n|---|---|---|---|---|---|---|---|";
            foreach (array_slice($list, 0, 20) as [$r, $bb, $d]) {
                $out[] = sprintf('| %s (#%d) | %s | %d | %s | %s | %s | %+.2f | %d→%d |', $r->pname, $r->user_id, $r->direction, $r->games_counted,
                    $fmt($this->declared[$r->direction . ':' . $r->user_id] ?? null), $fmt($bb->rating_after), $fmt($r->rating_after), $d,
                    LevelScaleService::platformLevelForRating((float) $bb->rating_after), LevelScaleService::platformLevelForRating((float) $r->rating_after));
            }
            $lc = array_filter($list, fn ($x) => LevelScaleService::platformLevelForRating((float) $x[0]->rating_after) != LevelScaleService::platformLevelForRating((float) $x[1]->rating_after));
            $out[] = "\nСмена уровня у " . count($lc) . " игроков" . (count($lc) ? ':' : '.');
            foreach ($lc as [$r, $bb, $d]) {
                $out[] = sprintf('- %s (#%d, %s, игр %d): %s → %s (уровень %d→%d)', $r->pname, $r->user_id, $r->direction, $r->games_counted, $fmt($bb->rating_after), $fmt($r->rating_after),
                    LevelScaleService::platformLevelForRating((float) $bb->rating_after), LevelScaleService::platformLevelForRating((float) $r->rating_after));
            }
        }

        $path = $this->option('report') ?: base_path('report/ratings_convergence_dryrun.md');
        @mkdir(dirname($path), 0775, true);
        file_put_contents($path, implode("\n", $out) . "\n");
        $this->info("Отчёт: $path");

        return self::SUCCESS;
    }

    /**
     * Список для уведомлений о пересчёте: у кого сменился УРОВЕНЬ по шкале контекста самого игрока (бренд → регион → платформа).
     * Без смены уровня по его шкале уведомление не нужно. Охват каналов — по реальной фильтрации UserNotificationService.
     */
    private function people($base, $fast, string $path): int
    {
        $key = fn ($r) => $r->direction . ':' . $r->user_id;
        $baseMap = $base->mapWithKeys(fn ($r) => [$key($r) => $r]);
        $users = \App\Models\User::query()->with('city')->whereIn('id', $fast->pluck('user_id')->unique())->get()->keyBy('id');
        $svc = app(\App\Services\UserNotificationService::class);
        $norm = new \ReflectionMethod($svc, 'normalizeChannels');
        $norm->setAccessible(true);
        $fmt = fn ($v) => number_format((float) $v, 2, '.', '');
        $dirName = ['classic' => 'Классика', 'beach' => 'Пляжка'];
        $items = [];
        foreach ($fast as $r) {
            $b = $baseMap[$key($r)] ?? null;
            $u = $users[$r->user_id] ?? null;
            if (!$b || !$u) continue;
            $scope = level_terminology_scope_for_user($u);
            $scale = \App\Services\LevelScaleService::resolve(['scope' => $scope, 'brand_id' => $u->brand_id]);
            $from = \App\Services\LevelScaleService::itemForRating($scale, (float) $b->rating_after);
            $to = \App\Services\LevelScaleService::itemForRating($scale, (float) $r->rating_after);
            if ($from['position'] === $to['position']) continue;
            $items[] = ['u' => $u, 'dir' => $r->direction, 'games' => (int) $r->games_counted, 'before' => (float) $b->rating_after, 'after' => (float) $r->rating_after,
                'from' => $from['name_ru'], 'to' => $to['name_ru'], 'up' => $to['position'] > $from['position'], 'scope' => $scope . ($u->brand_id ? '+brand' . $u->brand_id : '')];
        }
        usort($items, fn ($a, $b) => [$b['up'], $a['u']->id] <=> [$a['up'], $b['u']->id]);

        $out = ["# Пересчёт рейтинга: кому придёт уведомление (dry-run, копия прода от " . now()->format('d.m.Y H:i') . ")\n",
            "Правила: σ заявленного " . config('rating.sigma_declared_fast') . ", ±" . config('rating.max_delta_first_matches') . " на первых " . config('rating.fast_converge_matches') . " матчах. Уровень — по шкале игрока (бренд → регион → платформа). Без смены уровня по его шкале уведомления нет.\n"];
        $perUser = [];
        foreach ($items as $i) $perUser[$i['u']->id][] = $i;
        $up = collect($items)->where('up', true)->pluck('u.id')->unique()->count();
        $down = collect($items)->where('up', false)->pluck('u.id')->unique()->count();
        $out[] = "Игроков с уведомлением: **" . count($perUser) . "** (повышение: $up, понижение: $down; у кого в обоих направлениях разное — считается в обеих группах). Записей «направление»: " . count($items) . ".\n";

        $ch = ['in_app' => 0, 'telegram' => 0, 'vk' => 0, 'max' => 0, 'push' => 0];
        foreach ($perUser as $uid => $rows) {
            $got = $norm->invoke($svc, ['in_app', 'telegram', 'vk', 'max', 'push'], $rows[0]['u']);
            foreach ((array) $got as $c) { if (isset($ch[$c])) $ch[$c]++; }
        }
        $out[] = "Охват каналов (с учётом отключённых): сайт {$ch['in_app']}, Telegram {$ch['telegram']}, VK {$ch['vk']}, MAX {$ch['max']}, push {$ch['push']}.\n";
        $out[] = "| игрок | напр. | игр | было → стало | уровень по шкале игрока | шкала |\n|---|---|---|---|---|---|";
        foreach ($items as $i) {
            $u = $i['u'];
            $out[] = sprintf('| %s (#%d) | %s | %d | %s → %s | %s %s %s | %s |', trim($u->last_name . ' ' . $u->first_name) ?: $u->name, $u->id, $dirName[$i['dir']] ?? $i['dir'], $i['games'],
                $fmt($i['before']), $fmt($i['after']), $i['from'], $i['up'] ? '↑' : '↓', $i['to'], $i['scope']);
        }
        @mkdir(dirname($path), 0775, true);
        file_put_contents($path, implode("\n", $out) . "\n");
        $this->info("Список: $path (игроков: " . count($perUser) . ")");

        return self::SUCCESS;
    }

    /** @var array<string,float> заявленный рейтинг (последний якорь до первой игры) по [направление:игрок], для отчёта */
    private array $declared = [];

    /** @var array{n:int,logloss:float,acc:float} */
    private array $lastBacktest = [];
    /** @var array<string,array> бэктест по сценариям */
    private array $backtests = [];

    /**
     * Бэктест: P(победа победителей) по μ/σ ДО матча (без поправок надёжной силы), победители = игроки с Δμ ≥ 0.
     * log-loss — чем ниже, тем лучше рейтинг до матча предсказывал исход.
     */
    private function backtest(): array
    {
        $beta = (new \ReflectionClassConstant(TournamentOpenSkillService::class, 'BETA'))->getValue();
        $rows = DB::table('player_rating_history')->whereNotNull('match_id')->orderBy('match_id')->get(['match_id', 'mu_before', 'sigma_before', 'mu_delta'])->groupBy('match_id');
        $n = 0; $ll = 0.0; $ok = 0;
        foreach ($rows as $rs) {
            $w = $rs->filter(fn ($r) => (float) $r->mu_delta >= 0); $l = $rs->filter(fn ($r) => (float) $r->mu_delta < 0);
            if ($w->isEmpty() || $l->isEmpty()) continue;
            $k = min($w->count(), $l->count());
            $muW = $w->sum(fn ($r) => (float) $r->mu_before) * $k / $w->count(); $muL = $l->sum(fn ($r) => (float) $r->mu_before) * $k / $l->count();
            $sW = $w->sum(fn ($r) => (float) $r->sigma_before ** 2) * $k / $w->count(); $sL = $l->sum(fn ($r) => (float) $r->sigma_before ** 2) * $k / $l->count();
            $c = sqrt(2 * $beta ** 2 + $sW + $sL);
            $t = ($muW - $muL) / $c;
            $p = 0.5 * (1 + $this->erf($t / sqrt(2)));
            $p = min(0.999, max(0.001, $p));
            $ll += -log($p); $n++; $ok += $p > 0.5 ? 1 : 0;
        }

        return ['n' => $n, 'logloss' => $n ? $ll / $n : 0.0, 'acc' => $n ? $ok / $n : 0.0];
    }

    private function erf(float $x): float
    {
        $s = $x < 0 ? -1 : 1; $x = abs($x);
        $t = 1 / (1 + 0.3275911 * $x);
        $y = 1 - (((((1.061405429 * $t - 1.453152027) * $t) + 1.421413741) * $t - 0.284496736) * $t + 0.254829592) * $t * exp(-$x * $x);

        return $s * $y;
    }

    private function pass(TournamentOpenSkillService $svc, array $orig, array $override)
    {
        config(['rating' => $orig]);
        foreach ($override as $k => $v) {
            config(["rating.$k" => $v]);
        }
        $rows = collect();
        $svc->rebuildAll(true, function () use (&$rows) {
            $this->lastBacktest = $this->backtest();
            $rows = DB::table('player_rating_recalc as r')->join('users as u', 'u.id', '=', 'r.user_id')
                ->where('r.games_counted', '>', 0)
                ->get(['r.*', DB::raw("COALESCE(NULLIF(TRIM(CONCAT(u.last_name,' ',u.first_name)),''), u.name) as pname")]);
        }, true);
        $this->backtests[] = $this->lastBacktest;
        if (!$this->declared) {
            foreach (DB::table('player_rating_anchors')->whereNotNull('rating')->orderBy('effective_from')->get() as $a) {
                $this->declared[$a->direction . ':' . $a->user_id] ??= (float) $a->rating;
            }
        }

        return $rows;
    }
}
