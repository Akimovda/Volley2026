<?php

namespace App\Console\Commands;

use App\Services\RatingRecalcAnnouncer;
use Illuminate\Console\Command;

/** Смены уровня, подавленные окном уведомлений (7 дней): по окончании окна — обычное уведомление, если итоговый уровень отличается от последнего, о котором игрок знает. */
class RatingsFlushDeferred extends Command
{
    protected $signature = 'ratings:flush-deferred';
    protected $description = 'Отправить отложенные уведомления о смене уровня по окончании окна';

    public function handle(RatingRecalcAnnouncer $a): int
    {
        $r = $a->flushDeferred();
        $this->info('Отложенные уведомления: ' . json_encode($r));

        return self::SUCCESS;
    }
}
