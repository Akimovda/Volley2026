<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BroadcastService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Запуск запланированных рассылок админки: status=scheduled и scheduled_at уже наступил (не больше суток назад —
 * старые «забытые» не запускаем). Раньше scheduled_at сохранялся, но ничто его не исполняло.
 */
class LaunchDueBroadcasts extends Command
{
    protected $signature = 'broadcasts:launch-due {--dry-run}';

    protected $description = 'Запускает запланированные рассылки, время которых наступило (не старше суток)';

    public function handle(BroadcastService $service): int
    {
        $ids = DB::table('broadcasts')
            ->where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->where('scheduled_at', '>', now()->subDay())
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            if ($this->option('dry-run')) {
                $this->line("due: #{$id}");
                continue;
            }
            try {
                $count = $service->launch((int) $id);
                Log::info("[broadcasts:launch-due] #{$id}: получателей {$count}");
                $this->line("#{$id}: {$count}");
            } catch (\Throwable $e) {
                // не повторяем автоматически: статус остаётся processing/как есть, администратор увидит в админке
                report($e);
                $this->error("#{$id}: " . $e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
