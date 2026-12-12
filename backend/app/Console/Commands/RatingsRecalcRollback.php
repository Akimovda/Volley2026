<?php

namespace App\Console\Commands;

use App\Services\RatingRecalcAnnouncer;
use App\Services\TournamentOpenSkillService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Точечный откат пересчёта: возвращает рейтинговые поля игроков из снимка партии и удаляет записи ленты этой партии.
 * Историю матчей и статистику карьеры (mu/σ) пересобирает движком по СТАРЫМ правилам, поэтому RATING_FAST_CONVERGE должен быть выключен.
 */
class RatingsRecalcRollback extends Command
{
    protected $signature = 'ratings:recalc-rollback {--batch= : партия (по умолчанию — последняя)} {--no-rebuild : только снимок и записи ленты, без пересборки истории}';
    protected $description = 'Откат пересчёта рейтингов по снимку партии';

    public function handle(RatingRecalcAnnouncer $announcer, TournamentOpenSkillService $svc): int
    {
        $batch = (string) ($this->option('batch') ?: DB::table('player_rating_snapshots')->max('batch'));
        if ($batch === '' || !DB::table('player_rating_snapshots')->where('batch', $batch)->exists()) {
            $this->error('Снимок партии не найден.');

            return self::FAILURE;
        }
        if (!$this->option('no-rebuild')) {
            if (config('rating.fast_converge_enabled')) {
                $this->error('Сначала выключите RATING_FAST_CONVERGE (false), config:cache, затем повторите откат.');

                return self::FAILURE;
            }
            $svc->rebuildAll(false, null, true);
            $this->info('История и статистика пересобраны по прежним правилам.');
        }
        $res = $announcer->restore($batch);
        $this->info("Откат партии $batch: игроков восстановлено из снимка {$res['restored']}, записей ленты удалено {$res['recalcs_deleted']}");

        return self::SUCCESS;
    }
}
