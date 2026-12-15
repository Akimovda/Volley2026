<?php

namespace App\Console\Commands;

use App\Services\RatingRecalcAnnouncer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Откат запуска модели v2. Порядок (вручную): 1) в .env RATING_MODEL_V2=false, RATING_AUTO_LEVEL_NOTIFY=false, RATING_CONTROL_REPORT=false;
 * 2) config:cache; 3) php artisan ratings:launch-rollback --batch=pre_v2_launch  (команда сама отказывается работать при включённых флагах):
 * восстанавливает снимок «до» (рейтинги, уровни, μ/σ и таблицы статистики) и сверяет dry-run боевой модели со снимком; 4) queue:restart.
 * Откат игроков НЕ уведомляет (никаких уведомлений команда не создаёт); уже отправленные уведомления не отзываются.
 */
class RatingsLaunchRollback extends Command
{
    protected $signature = 'ratings:launch-rollback {--batch=pre_v2_launch}';
    protected $description = 'Откат запуска v2: восстановление из снимка «до» (флаги v2 и auto_level_notify должны быть выключены)';

    public function handle(RatingRecalcAnnouncer $a): int
    {
        foreach (['model_v2' => 'RATING_MODEL_V2', 'auto_level_notify' => 'RATING_AUTO_LEVEL_NOTIFY'] as $k => $env) {
            if (config("rating.$k")) {
                $this->error("Сначала выключите $env=false в .env и выполните config:cache (откат не должен уведомлять игроков и считать по v2).");

                return self::FAILURE;
            }
        }
        $batch = (string) $this->option('batch');
        if (!DB::table('player_rating_snapshots')->where('batch', $batch)->exists()) {
            $this->error("Снимок «{$batch}» не найден.");

            return self::FAILURE;
        }
        $notes = DB::table('user_notifications')->count();
        $since = DB::table('player_rating_snapshots')->where('batch', $batch)->min('created_at');
        $res = $a->restore($batch);
        // записи ленты «Пересчёт рейтинга», созданные запуском (свой батч пересчёта и auto_*), и отметка «вводное сообщение отправлено» — убрать:
        // иначе в ленте остались бы записи отменённого пересчёта, а повторный запуск не показал бы вводный текст и считал бы игроков уже уведомленными.
        $res['recalcs_deleted'] += DB::table('player_rating_recalcs')->where('created_at', '>=', $since)->delete();
        DB::table('app_settings')->where('key', RatingRecalcAnnouncer::INTRO_KEY)->where('created_at', '>=', $since)->delete();
        $this->info("Восстановлено: игроков {$res['restored']}, таблиц {$res['tables']}, записей ленты удалено {$res['recalcs_deleted']}");
        $this->info('Новых уведомлений за откат: ' . (DB::table('user_notifications')->count() - $notes));
        $f = tempnam(sys_get_temp_dir(), 'rb');
        Artisan::call('ratings:recalc-history', ['--report' => $f]);
        $this->line(trim((string) preg_replace('/\s+/', ' ', (string) (preg_grep('/Сколько изменится|Смена уровня/u', file($f)) ? implode(' | ', array_map('trim', preg_grep('/Сколько изменится|Смена уровня/u', file($f)))) : ''))));
        @unlink($f);
        $this->warn('Теперь: php artisan queue:restart; проверьте профиль 3–5 игроков.');

        return self::SUCCESS;
    }
}
