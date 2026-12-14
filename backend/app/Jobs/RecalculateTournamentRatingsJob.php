<?php

namespace App\Jobs;

use App\Services\RatingRecalcAnnouncer;
use App\Services\TournamentEloService;
use App\Services\TournamentOpenSkillService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Полный пересчёт Elo + OpenSkill по всей истории турнирных матчей платформы.
 *
 * Elo/OpenSkill — общекарьерные (across всех турниров игрока) и path-dependent
 * (порядок матчей важен) — единственный корректный способ пересчитать их после
 * любого исправления результата (счёт матча, откат стадии, удаление стадии) —
 * полная переигровка ВСЕЙ платформы от базового значения, не одного турнира.
 * См. report_recalc_implementation_plan_2026-08-03.md.
 *
 * $triggeredByEventId используется только для логирования — сам пересчёт глобальный,
 * не зависит от того, какое событие его спровоцировало.
 */
class RecalculateTournamentRatingsJob implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Два воркера default → два полных пересчёта одновременно давали deadlock
    // на player_rating_recalc (GlitchTip #137). Пересчёты идут строго по очереди;
    // ожидающий не теряется (release), а повторяется после освобождения замка.
    // Одинаковые ожидающие запуски схлопываются в один (замок снимается, когда джоб
    // НАЧАЛ выполняться): результат, пришедший во время пересчёта, ставит ещё один,
    // он дождётся замка WithoutOverlapping и пройдёт после текущего — обновление не теряется.
    public int $uniqueFor = 60;

    public function uniqueId(): string
    {
        return 'ratings-full-rebuild';
    }

    public int $tries         = 0;
    public int $maxExceptions = 3;
    public int $backoff       = 30;

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('ratings-full-rebuild'))->releaseAfter(20)->expireAfter(900)];
    }

    public function __construct(public ?int $triggeredByEventId = null)
    {
        $this->onQueue('default');
    }

    public function handle(TournamentEloService $elo, TournamentOpenSkillService $openSkill): void
    {
        Log::info('[Ratings] Full rebuild triggered', ['event_id' => $this->triggeredByEventId]);

        $notify = (bool) config('rating.auto_level_notify', false);
        $before = $notify ? RatingRecalcAnnouncer::snapshot() : [];

        $elo->rebuildAll();
        $openSkill->rebuildAll();

        if ($notify) {
            try {
                $r = app(RatingRecalcAnnouncer::class)->autoNotify($before);
                Log::info('[Ratings] Auto level notify', $r);
            } catch (\Throwable $e) {
                Log::warning('[Ratings] Auto level notify failed: ' . $e->getMessage());   // уведомления не должны валить пересчёт
            }
        }

        Log::info('[Ratings] Full rebuild finished', ['event_id' => $this->triggeredByEventId]);
    }
}
