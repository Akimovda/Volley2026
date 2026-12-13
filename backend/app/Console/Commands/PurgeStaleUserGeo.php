<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Удаляет геопозицию, которая не обновлялась geo.purge_days дней (политика: «если приложение/сайт не открывались 30 дней»). */
class PurgeStaleUserGeo extends Command
{
    protected $signature = 'geo:purge-stale';
    protected $description = 'Удаление устаревшей геопозиции игроков (user_geo)';

    public function handle(): int
    {
        $n = DB::table('user_geo')->where('updated_at', '<', now()->subDays((int) config('geo.purge_days', 30)))->delete();
        $this->info("Удалено строк: {$n}");

        return self::SUCCESS;
    }
}
