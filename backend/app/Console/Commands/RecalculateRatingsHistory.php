<?php

namespace App\Console\Commands;

use App\Services\TournamentOpenSkillService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Этап 5: пересчёт рейтингов игроков по всей истории турнирных и рейтинговых матчей по новым правилам.
 * Без --apply — dry-run: всё считается в транзакции и откатывается, пишется только отчёт.
 */
class RecalculateRatingsHistory extends Command
{
    protected $signature = 'ratings:recalc-history {--model-v2 : dry-run модели v2 (V1+V3+F1+F2+F5+Король пляжа) против текущей модели} {--json= : (с --model-v2) путь JSON с итогами по игрокам} {--apply : применить (без флага — dry-run с откатом)} {--report= : путь к файлу отчёта (dry-run)} {--no-notify : при --apply не слать уведомления (записи «Пересчёт рейтинга» в ленту — всё равно)}';
    protected $description = 'Пересчитать рейтинги игроков (OpenSkill → 1.00–7.00) по истории матчей; без --apply — dry-run с отчётом';

    public function handle(TournamentOpenSkillService $service): int
    {
        $apply = (bool) $this->option('apply');
        $report = null;

        if ($this->option('model-v2')) {
            if ($apply) {
                $this->error('--model-v2 только для dry-run: применение — после решения владельца (RATING_MODEL_V2=true и --apply).');

                return self::FAILURE;
            }

            return $this->dryRunV2($service);
        }

        if (!$apply) {
            // три прохода в транзакциях с откатом: «прошлый dry-run» (без новых смягчений), «без поправки надёжности», «как есть»
            $orig = config('rating');
            $legacy = $this->pass($service, $orig, ['reliability_enabled' => false, 'unknown_lineup_weight' => 1.0, 'max_delta_per_match' => 999.0]);
            $noRel = $this->pass($service, $orig, ['reliability_enabled' => false]);
            $cur = $this->pass($service, $orig, []);
            config(['rating' => $orig]);
            $report = $this->buildReport($cur['rows'], $cur['stats'], $legacy, $noRel);
            $res = ['matches' => $cur['stats']['matches'], 'players' => $cur['rows']->count()];
        } else {
            $announcer = app(\App\Services\RatingRecalcAnnouncer::class);
            $batch = \App\Services\RatingRecalcAnnouncer::newBatch();
            $before = \App\Services\RatingRecalcAnnouncer::begin($batch);
            $res = $service->rebuildAll(false, null, true);
            $auto = (bool) config('rating.auto_level_notify', false);
            // с включённым автоуведомлением ручных рассылок нет: запись в ленту/откат — как раньше, уведомления — только автоматические (лимит 7 дней, разовый текст при первом пересчёте)
            $ann = $announcer->announce($before, !$auto && !$this->option('no-notify'), null, null, $batch);
            if ($auto) {
                $ann['auto'] = $announcer->autoNotify($before);
                $this->info('Автоуведомления: ' . json_encode($ann['auto']));
            }
            $this->info("Партия $batch: записей в ленте «Пересчёт рейтинга» {$ann['changed']}; уведомлений {$ann['notified']} (повышение {$ann['up']}, понижение {$ann['down']})");
            if ($this->option('no-notify')) {
                $this->info("Уведомления — отдельно: php artisan ratings:recalc-notify --batch=$batch  (откат: ratings:recalc-rollback --batch=$batch)");
            }
        }

        $this->info(($apply ? 'ПРИМЕНЕНО' : 'DRY-RUN (откат)') . ": матчей {$res['matches']}, игроков с рейтингом из игр {$res['players']}");
        if (!$apply && $report !== null) {
            $path = $this->option('report') ?: base_path('report/ratings_recalc_dryrun.md');
            @mkdir(dirname($path), 0775, true);
            file_put_contents($path, $report);
            $this->info("Отчёт: $path");
        }

        return self::SUCCESS;
    }

    /** Dry-run модели v2 против текущей: отчёт (гистограмма, смены уровня, топ роста/падения, женщины в миксе) + JSON. Ничего не применяет. */
    private function dryRunV2(TournamentOpenSkillService $service): int
    {
        $orig = config('rating');
        $old = $this->pass($service, $orig, ['model_v2' => false]);
        $new = $this->pass($service, $orig, ['model_v2' => true]);
        config(['rating' => $orig]);
        $key = fn ($r) => $r->direction . ':' . $r->user_id;
        $oldMap = $old['rows']->keyBy($key);
        // женщины, игравшие в командах, где есть мужчина (микс)
        $mixWomen = DB::table('event_team_members as w')->join('users as uw', 'uw.id', '=', 'w.user_id')
            ->where('uw.gender', 'f')->where('w.confirmation_status', 'confirmed')
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('event_team_members as m')->join('users as um', 'um.id', '=', 'm.user_id')
                ->whereColumn('m.event_team_id', 'w.event_team_id')->where('um.gender', 'm')->where('m.confirmation_status', 'confirmed'))
            ->pluck('w.user_id')->unique()->flip()->all();
        $out = [];
        foreach ($new['rows'] as $r) {
            $o = $oldMap[$key($r)] ?? null;
            $out[] = ['user_id' => (int) $r->user_id, 'name' => $r->pname, 'dir' => $r->direction, 'gender' => $r->gender, 'games' => (int) $r->games_counted,
                'stored' => $r->rating_before === null ? null : (float) $r->rating_before, 'old_model' => $o ? (float) $o->rating_after : null,
                'new_model' => (float) $r->rating_after, 'level_before' => $r->level_before, 'level_old' => $o?->level_after, 'level_new' => $r->level_after,
                'mix_woman' => isset($mixWomen[$r->user_id]), 'sigma' => (float) $r->sigma];
        }
        if ($this->option('json')) {
            file_put_contents((string) $this->option('json'), json_encode(['generated_at' => now()->toDateTimeString(), 'stats_new' => $new['stats'], 'rows' => $out], JSON_UNESCAPED_UNICODE));
            $this->info('JSON: ' . $this->option('json'));
        }
        $changed = collect($out)->filter(fn ($x) => $x['old_model'] !== null && abs($x['new_model'] - $x['old_model']) >= 0.005)->count();
        $this->info('DRY-RUN модели v2 (откат): игроков ' . count($out) . ", у скольких рейтинг отличается от текущей модели: $changed");

        return self::SUCCESS;
    }

    /** Один dry-run проход с переопределением config('rating.*'); возвращает строки итога по игрокам и счётчики. */
    private function pass(TournamentOpenSkillService $service, array $orig, array $override): array
    {
        config(['rating' => $orig]);
        foreach ($override as $k => $v) {
            config(["rating.$k" => $v]);
        }
        $out = ['rows' => collect(), 'stats' => []];
        $res = $service->rebuildAll(true, function () use (&$out) {
            $out['rows'] = DB::table('player_rating_recalc as r')->join('users as u', 'u.id', '=', 'r.user_id')
                ->where('r.games_counted', '>', 0)
                ->get(['r.*', 'u.birth_date', 'u.gender', DB::raw("COALESCE(NULLIF(TRIM(CONCAT(u.last_name,' ',u.first_name)),''), u.name) as pname"),
                    'u.classic_rating_confirmed_at as cc', 'u.beach_rating_confirmed_at as bc']);
        }, true);
        $out['stats'] = $res['stats'];

        return $out;
    }

    private function buildReport($rows, array $stats, array $legacy, array $noRel): string
    {
        $legacyMap = $legacy['rows']->mapWithKeys(fn ($r) => [$r->direction . ':' . $r->user_id => $r->rating_after]);
        $noRelMap = $noRel['rows']->mapWithKeys(fn ($r) => [$r->direction . ':' . $r->user_id => $r->rating_after]);
        $fmt = fn ($v) => $v === null ? '—' : number_format((float) $v, 2, '.', '');
        $anch = DB::table('player_rating_anchors')->where('source', 'organizer')->select('user_id', 'direction')->distinct()->get()
            ->map(fn ($a) => $a->direction . ':' . $a->user_id)->flip();

        $out = ["# Пересчёт рейтингов по истории — dry-run (правила: порог 5 матчей, вес при неизвестном составе, ±0.20 за матч, надёжная сила)\n", 'Игроков с играми: ' . $rows->count() . "\n"];
        $delta = fn ($r) => $r->rating_before === null ? null : round($r->rating_after - $r->rating_before, 2);

        $changed = $rows->filter(fn ($r) => $r->rating_before === null || abs($delta($r) ?? 1) >= 0.005);
        $out[] = '## Сколько изменится: ' . $changed->count() . ' из ' . $rows->count() . "\n";
        $b = ['< −1.00' => 0, '−1.00…−0.50' => 0, '−0.50…−0.25' => 0, '−0.25…−0.10' => 0, '−0.10…+0.10' => 0, '+0.10…+0.25' => 0, '+0.25…+0.50' => 0, '+0.50…+1.00' => 0, '> +1.00' => 0, 'не было рейтинга' => 0];
        foreach ($rows as $r) {
            $d = $delta($r);
            if ($d === null) { $b['не было рейтинга']++; continue; }
            $k = $d < -1 ? '< −1.00' : ($d < -0.5 ? '−1.00…−0.50' : ($d < -0.25 ? '−0.50…−0.25' : ($d < -0.1 ? '−0.25…−0.10' : ($d <= 0.1 ? '−0.10…+0.10' : ($d <= 0.25 ? '+0.10…+0.25' : ($d <= 0.5 ? '+0.25…+0.50' : ($d <= 1 ? '+0.50…+1.00' : '> +1.00')))))));
            $b[$k]++;
        }
        $out[] = "| сдвиг рейтинга | игроков |\n|---|---|";
        foreach ($b as $k => $v) $out[] = "| $k | $v |";

        $up = $down = 0; $pairs = [];
        foreach ($rows as $r) {
            if ($r->level_before && $r->level_after && $r->level_before != $r->level_after) {
                $r->level_after > $r->level_before ? $up++ : $down++;
                $pairs[$r->level_before . '→' . $r->level_after] = ($pairs[$r->level_before . '→' . $r->level_after] ?? 0) + 1;
            }
        }
        $out[] = "\n## Смена уровня: вверх $up, вниз $down\n";
        ksort($pairs);
        $out[] = "| пара уровней | игроков |\n|---|---|";
        foreach ($pairs as $k => $v) $out[] = "| $k | $v |";

        $key = fn ($r) => $r->direction . ':' . $r->user_id;
        $out[] = "\n## Топ-30 крупнейших сдвигов (по новым правилам; рядом — прошлый dry-run и вариант без поправки надёжности)\n";
        $out[] = "| игрок | напр. | игр | было | стало | Δ | по прошлому dry-run | без надёжной силы | предв. | уровень |\n|---|---|---|---|---|---|---|---|---|---|";
        $top = $rows->filter(fn ($r) => $delta($r) !== null)->sortByDesc(fn ($r) => abs($delta($r)))->take(30);
        foreach ($top as $r) {
            $out[] = sprintf('| %s (#%d) | %s | %d | %s | %s | %+.2f | %s | %s | %s | %s→%s |', $r->pname, $r->user_id, $r->direction, $r->games_counted,
                $fmt($r->rating_before), $fmt($r->rating_after), $delta($r), $fmt($legacyMap[$key($r)] ?? null), $fmt($noRelMap[$key($r)] ?? null),
                $r->provisional ? '≈' : 'нет', $r->level_before, $r->level_after);
        }
        $legTop = $legacy['rows']->filter(fn ($r) => $r->rating_before !== null)->sortByDesc(fn ($r) => abs($r->rating_after - $r->rating_before))->take(30)->map($key)->all();
        $inBoth = count(array_intersect($legTop, $top->map($key)->all()));
        $out[] = "\nТоп-30 совпадает с прошлым dry-run на $inBoth позиций из 30. Максимальный сдвиг: прошлый dry-run "
            . $fmt($legacy['rows']->filter(fn ($r) => $r->rating_before !== null)->map(fn ($r) => abs($r->rating_after - $r->rating_before))->max())
            . ', сейчас ' . $fmt($rows->filter(fn ($r) => $r->rating_before !== null)->map(fn ($r) => abs($r->rating_after - $r->rating_before))->max()) . '.';

        $out[] = "\n## Эффект «надёжной силы» (п.5)\n";
        $out[] = "- Матчей всего: {$stats['matches']}; побед над командой, где есть «предварительный» игрок (< 5 учтённых матчей на момент матча): {$stats['with_prelim_loser']}; "
            . "где предварительных большинство: {$stats['majority_prelim_loser']}.";
        $shift = $rows->filter(fn ($r) => isset($noRelMap[$key($r)]))->map(fn ($r) => round($r->rating_after - $noRelMap[$key($r)], 2));
        $out[] = '- Разница итогового рейтинга «с надёжной силой» − «без»: средняя ' . $fmt($shift->avg()) . ', по модулю ≤0.05: ' . $shift->filter(fn ($d) => abs($d) <= 0.05)->count()
            . ', >0.10 по модулю: ' . $shift->filter(fn ($d) => abs($d) > 0.10)->count() . ', максимум по модулю ' . $fmt($shift->map(fn ($d) => abs($d))->max()) . '.';
        $changedByRel = $rows->filter(fn ($r) => isset($noRelMap[$key($r)]) && \App\Services\LevelScaleService::platformLevelForRating($r->rating_after) != \App\Services\LevelScaleService::platformLevelForRating((float) $noRelMap[$key($r)]))->count();
        $out[] = "- Уровень из-за поправки изменился у $changedByRel игроков (относительно варианта без неё).";

        $chg = $rows->filter(fn ($r) => $r->level_before && $r->level_after && $r->level_before != $r->level_after)->sortBy('user_id');
        $out[] = "\n## Все, кто сменил уровень: " . $chg->count() . "\n";
        $out[] = "| игрок | напр. | игр | было | стало | уровень | по прошлому dry-run (рейтинг) |\n|---|---|---|---|---|---|---|";
        foreach ($chg as $r) {
            $out[] = sprintf('| %s (#%d) | %s | %d | %s | %s | %s→%s | %s |', $r->pname, $r->user_id, $r->direction, $r->games_counted,
                $fmt($r->rating_before), $fmt($r->rating_after), $r->level_before, $r->level_after, $fmt($legacyMap[$key($r)] ?? null));
        }

        $isMinor = fn ($r) => $r->birth_date && \Carbon\Carbon::parse($r->birth_date)->age < 18;
        $minors = $rows->filter($isMinor);
        $out[] = "\n## Подростки: " . $minors->count() . "\n";
        $out[] = "| игрок | напр. | игр | было | стало | по прошлому dry-run | подтверждён (сейчас) |\n|---|---|---|---|---|---|---|";
        foreach ($minors as $r) {
            $conf = ($r->direction === 'classic' ? $r->cc : $r->bc) ? 'да' : 'нет';
            $out[] = sprintf('| %s (#%d) | %s | %d | %s | %s | %s | %s |', $r->pname, $r->user_id, $r->direction, $r->games_counted,
                $fmt($r->rating_before), $fmt($r->rating_after), $fmt($legacyMap[$key($r)] ?? null), $conf);
        }
        $out[] = "\n(Колонка «подтверждён (сейчас)» — состояние ДО применения пересчёта: у всех подтверждение выставила миграция 11.12; после применения подросток подтверждается играми с 5-го матча.)";

        $org = $rows->filter(fn ($r) => DB::table('player_rating_anchors')->where('user_id', $r->user_id)->where('direction', $r->direction)->where('source', 'organizer')->exists());
        $out[] = "\n## С правками организатора: " . $org->count() . "\n";
        foreach ($org as $r) {
            $out[] = sprintf('- %s (#%d) %s: игр %d, было %s, стало %s', $r->pname, $r->user_id, $r->direction, $r->games_counted, $fmt($r->rating_before), $fmt($r->rating_after));
        }

        $prov = $rows->where('provisional', true)->count();
        $out[] = "\n## «Предварительный» (меньше 5 учтённых матчей в направлении): $prov из " . $rows->count() . "\n";
        $out[] = 'Распределение игр: ' . collect([1, 2, 3, 4, 5, 8, 12])->map(fn ($n) => "≥$n: " . $rows->where('games_counted', '>=', $n)->count())->implode(', ');
        $out[] = 'Без значка «≈» (5+ матчей): ' . ($rows->count() - $prov) . '. Игроков без игр («Заявленный уровень — игр в рейтинге пока нет») здесь не считаем.';

        return implode("\n", $out) . "\n";
    }
}
