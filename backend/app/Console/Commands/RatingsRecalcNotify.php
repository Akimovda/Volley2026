<?php

namespace App\Console\Commands;

use App\Services\RatingRecalcAnnouncer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Отправка уведомлений о пересчёте рейтинга по партии (после ratings:recalc-history --apply --no-notify). */
class RatingsRecalcNotify extends Command
{
    protected $signature = 'ratings:recalc-notify {--batch= : партия (по умолчанию — последняя)} {--dry-run : только посчитать, ничего не отправлять}';
    protected $description = 'Уведомления о пересчёте рейтинга: смена уровня по шкале игрока, по снимку партии';

    public function handle(RatingRecalcAnnouncer $announcer): int
    {
        $batch = (string) ($this->option('batch') ?: DB::table('player_rating_recalcs')->max('batch'));
        if ($batch === '') {
            $this->error('Нет партий пересчёта.');

            return self::FAILURE;
        }
        $res = $announcer->notifyBatch($batch, (bool) $this->option('dry-run'));
        $this->info(($this->option('dry-run') ? 'DRY-RUN' : 'ОТПРАВЛЕНО') . " (партия $batch): кандидатов {$res['candidates']}, уведомлений {$res['notified']}, повышение {$res['up']}, понижение {$res['down']}, без смены уровня {$res['skipped']}");

        return self::SUCCESS;
    }
}
