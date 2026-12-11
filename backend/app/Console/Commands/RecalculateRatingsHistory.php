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
    protected $signature = 'ratings:recalc-history {--apply : применить (без флага — dry-run с откатом)} {--report= : путь к файлу отчёта (dry-run)}';
    protected $description = 'Пересчитать рейтинги игроков (OpenSkill → 1.00–7.00) по истории матчей; без --apply — dry-run с отчётом';

    public function handle(TournamentOpenSkillService $service): int
    {
        $apply = (bool) $this->option('apply');
        $report = null;

        $res = $service->rebuildAll(!$apply, function () use (&$report) {
            $report = $this->buildReport();
        });

        $this->info(($apply ? 'ПРИМЕНЕНО' : 'DRY-RUN (откат)') . ": матчей {$res['matches']}, игроков с рейтингом из игр {$res['players']}");
        if (!$apply && $report !== null) {
            $path = $this->option('report') ?: base_path('report/ratings_recalc_dryrun.md');
            @mkdir(dirname($path), 0775, true);
            file_put_contents($path, $report);
            $this->info("Отчёт: $path");
        }

        return self::SUCCESS;
    }

    private function buildReport(): string
    {
        $rows = DB::table('player_rating_recalc as r')->join('users as u', 'u.id', '=', 'r.user_id')
            ->where('r.games_counted', '>', 0)
            ->get(['r.*', 'u.birth_date', 'u.gender', DB::raw("COALESCE(NULLIF(TRIM(CONCAT(u.last_name,' ',u.first_name)),''), u.name) as pname"),
                'u.classic_rating_confirmed_at as cc', 'u.beach_rating_confirmed_at as bc']);
        $anch = DB::table('player_rating_anchors')->where('source', 'organizer')->select('user_id', 'direction')->distinct()->get()
            ->map(fn ($a) => $a->direction . ':' . $a->user_id)->flip();

        $out = ["# Пересчёт рейтингов по истории — dry-run\n", 'Игроков с играми: ' . $rows->count() . "\n"];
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

        $out[] = "\n## Топ-30 крупнейших сдвигов\n";
        $out[] = "| игрок | напр. | игр | было | стало | Δ | σ | предв. | уровень |\n|---|---|---|---|---|---|---|---|---|";
        foreach ($rows->filter(fn ($r) => $delta($r) !== null)->sortByDesc(fn ($r) => abs($delta($r)))->take(30) as $r) {
            $out[] = sprintf('| %s (#%d) | %s | %d | %.2f | %.2f | %+.2f | %.2f | %s | %s→%s |', $r->pname, $r->user_id, $r->direction, $r->games_counted,
                $r->rating_before, $r->rating_after, $delta($r), $r->sigma, $r->provisional ? 'да' : 'нет', $r->level_before, $r->level_after);
        }

        $isMinor = fn ($r) => $r->birth_date && \Carbon\Carbon::parse($r->birth_date)->age < 18;
        $minors = $rows->filter($isMinor);
        $out[] = "\n## Подростки: " . $minors->count() . "\n";
        $out[] = "| игрок | напр. | игр | было | стало | σ | подтверждён игрой/организатором |\n|---|---|---|---|---|---|---|";
        foreach ($minors as $r) {
            $conf = ($r->direction === 'classic' ? $r->cc : $r->bc) ? 'да' : 'нет';
            $out[] = sprintf('| %s (#%d) | %s | %d | %s | %.2f | %.2f | %s |', $r->pname, $r->user_id, $r->direction, $r->games_counted,
                $r->rating_before === null ? '—' : number_format($r->rating_before, 2), $r->rating_after, $r->sigma, $conf);
        }

        $org = $rows->filter(fn ($r) => isset($anch[$r->direction . ':' . $r->user_id]));
        $out[] = "\n## С правками организатора: " . $org->count() . "\n";
        foreach ($org as $r) {
            $out[] = sprintf('- %s (#%d) %s: игр %d, было %s, стало %.2f, σ %.2f', $r->pname, $r->user_id, $r->direction, $r->games_counted,
                $r->rating_before === null ? '—' : number_format($r->rating_before, 2), $r->rating_after, $r->sigma);
        }

        $prov = $rows->where('provisional', true)->count();
        $out[] = "\n## «Предварительный» (σ > порога): $prov из " . $rows->count() . "\n";
        $out[] = 'Распределение игр: ' . collect([1, 2, 3, 5, 8, 12])->map(fn ($n) => "≥$n: " . $rows->where('games_counted', '>=', $n)->count())->implode(', ');

        return implode("\n", $out) . "\n";
    }
}
