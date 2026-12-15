<?php

namespace App\Console\Commands;

use App\Services\RatingRecalcAnnouncer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Снимок «до» запуска модели v2: рейтинги и уровни игроков, таблицы статистики (μ/σ в player_career_stats, история, пары, соперники,
 * сезоны, player_rating_recalc) — в БД (player_rating_snapshots / player_rating_table_snapshots, партия --batch) и копией в файл
 * storage/app/rating-snapshots/<batch>.json.gz. Откат — ratings:launch-rollback.
 */
class RatingsSnapshot extends Command
{
    protected $signature = 'ratings:snapshot {--batch=pre_v2_launch : имя партии снимка}';
    protected $description = 'Снимок рейтингов «до» запуска (для отката)';

    public function handle(): int
    {
        $batch = (string) $this->option('batch');
        if (DB::table('player_rating_snapshots')->where('batch', $batch)->exists()) {
            $this->error("Снимок «{$batch}» уже есть — другое имя (--batch) или удалите старый вручную.");

            return self::FAILURE;
        }
        RatingRecalcAnnouncer::begin($batch);
        $dir = storage_path('app/rating-snapshots'); @mkdir($dir, 0775, true);
        $users = DB::table('player_rating_snapshots')->where('batch', $batch)->count();
        $tables = DB::table('player_rating_table_snapshots')->where('batch', $batch)->pluck('rows', 'table_name')->map(fn ($r) => json_decode($r, true))->all();
        $users_rows = DB::table('player_rating_snapshots')->where('batch', $batch)->get(['user_id', 'data'])->map(fn ($r) => ['user_id' => $r->user_id] + json_decode($r->data, true))->all();
        $file = "$dir/$batch.json.gz";
        file_put_contents($file, gzencode(json_encode(['batch' => $batch, 'at' => now()->toDateTimeString(), 'users' => $users_rows, 'tables' => $tables], JSON_UNESCAPED_UNICODE), 6));
        @chmod($file, 0600);
        $this->info("Снимок «{$batch}»: игроков $users, таблиц " . count($tables) . ", файл $file (" . round(filesize($file) / 1024) . ' КБ)');

        return self::SUCCESS;
    }
}
