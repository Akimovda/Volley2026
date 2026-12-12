<?php

namespace App\Console\Commands;

use App\Services\RatingRecalcAnnouncer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Точный откат пересчёта по снимку партии: рейтинговые поля игроков + таблицы статистики (история матчей, карьера, пары,
 * соперники, сезоны) возвращаются в состояние «до», записи ленты «Пересчёт рейтинга» этой партии удаляются.
 * Уже отправленные уведомления не отзываются. После отката выключите RATING_FAST_CONVERGE и сделайте config:cache.
 */
class RatingsRecalcRollback extends Command
{
    protected $signature = 'ratings:recalc-rollback {--batch= : партия (по умолчанию — последняя)}';
    protected $description = 'Откат пересчёта рейтингов по снимку партии';

    public function handle(RatingRecalcAnnouncer $announcer): int
    {
        $batch = (string) ($this->option('batch') ?: DB::table('player_rating_snapshots')->max('batch'));
        if ($batch === '' || !DB::table('player_rating_snapshots')->where('batch', $batch)->exists()) {
            $this->error('Снимок партии не найден.');

            return self::FAILURE;
        }
        $res = $announcer->restore($batch);
        $this->info("Откат партии $batch: игроков восстановлено {$res['restored']}, таблиц статистики восстановлено {$res['tables']}, записей ленты удалено {$res['recalcs_deleted']}");
        if (config('rating.fast_converge_enabled')) {
            $this->warn('RATING_FAST_CONVERGE всё ещё включён — выключите его в .env и выполните config:cache, иначе новые матчи пойдут по новым правилам.');
        }

        return self::SUCCESS;
    }
}
