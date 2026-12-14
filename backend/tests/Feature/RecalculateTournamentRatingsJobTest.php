<?php

namespace Tests\Feature;

use App\Jobs\RecalculateTournamentRatingsJob;
use App\Services\TournamentEloService;
use App\Services\TournamentOpenSkillService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** Схлопывание одинаковых запусков полного пересчёта и «не терять результат, пришедший во время пересчёта». */
class RecalculateTournamentRatingsJobTest extends PgsqlTestCase
{
    private int $rebuilds = 0;

    protected function setUp(): void
    {
        parent::setUp();
        // базовый класс подменяет очередь на Queue::fake() — нужна настоящая database-очередь
        \Illuminate\Support\Facades\Queue::clearResolvedInstances();
        $this->app->forgetInstance('queue');
        config(['queue.default' => 'database', 'cache.default' => 'array']);
        DB::table('jobs')->delete();
        $this->rebuilds = 0;
    }

    private function pending(): int
    {
        return DB::table('jobs')->count();
    }

    private function fakeServices(?callable $onElo = null): void
    {
        $self = $this;
        $this->app->instance(TournamentEloService::class, new class($self, $onElo) extends TournamentEloService {
            public function __construct(private $t, private $cb) {}
            public function rebuildAll(): void { $this->t->bump(); if ($this->cb) { ($this->cb)(); } }
        });
        $this->app->instance(TournamentOpenSkillService::class, new class extends TournamentOpenSkillService {
            public function __construct() {}
            public function rebuildAll(bool $dryRun = false, ?callable $inspect = null, ?bool $writeRatings = null): array { return []; }
        });
    }

    public function bump(): void
    {
        $this->rebuilds++;
    }

    public function test_pending_duplicates_collapse_into_one(): void
    {
        foreach ([1, 2, 3, null, 5] as $id) {
            RecalculateTournamentRatingsJob::dispatch($id);
        }
        $this->assertSame(1, $this->pending());
    }

    public function test_dispatch_during_rebuild_is_not_lost(): void
    {
        RecalculateTournamentRatingsJob::dispatch(1);
        $this->assertSame(1, $this->pending());

        // во время пересчёта приходит новый результат → ещё один запуск
        $this->fakeServices(fn () => RecalculateTournamentRatingsJob::dispatch(2));
        Artisan::call('queue:work', ['--once' => true, '--queue' => 'default']);

        $this->assertSame(1, $this->rebuilds);
        $this->assertSame(1, $this->pending(), 'запуск, пришедший во время пересчёта, должен остаться в очереди');

        // и он проходит после первого
        $this->fakeServices();
        Artisan::call('queue:work', ['--once' => true, '--queue' => 'default']);
        $this->assertSame(2, $this->rebuilds);
        $this->assertSame(0, $this->pending());
    }
}
