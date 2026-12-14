<?php

namespace App\Console\Commands;

use App\Services\MinorLevelHoldService;
use Illuminate\Console\Command;

/** Напоминания организатору по записям подростков «на подтверждении» (24 ч / 3 ч) и запрос уровня после мероприятия. */
class MinorLevelHoldsRun extends Command
{
    protected $signature = 'minors:holds-run';

    protected $description = 'Подростки с неподтверждённым уровнем: напоминания о решении и запрос подтверждения уровня после мероприятия';

    public function handle(MinorLevelHoldService $svc): int
    {
        $r = $svc->remind();
        $v = $svc->reviews();
        $this->info("reminders: {$r}, reviews: {$v}");

        return self::SUCCESS;
    }
}
