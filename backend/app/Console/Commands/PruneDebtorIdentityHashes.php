<?php

namespace App\Console\Commands;

use App\Services\DebtorIdentityGuard;
use Illuminate\Console\Command;

class PruneDebtorIdentityHashes extends Command
{
    protected $signature = 'debtor-hashes:prune';

    protected $description = 'Удаляет хеши идентификаторов удалённых должников: бан истёк и долг закрыт, либо прошло 12 месяцев';

    public function handle(): int
    {
        $this->info('Удалено групп: ' . DebtorIdentityGuard::prune());

        return self::SUCCESS;
    }
}
