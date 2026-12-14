<?php

namespace App\Console\Commands;

use App\Services\MatchPlayedService;
use App\Services\MinorsAccessService;
use App\Services\UserNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * «Отметьте, кто играл»: после мероприятия — организатору и помощникам, если по матчам не отмечен состав; напоминание через 24 ч,
 * ещё одно через 3 дня, дальше не напоминаем. Запускается планировщиком каждые 10 минут.
 */
class MatchPlayedAsksRun extends Command
{
    protected $signature = 'matches:played-asks';
    protected $description = 'Уведомления «Отметьте, кто играл» (первое, +24 ч, +3 дня)';

    public function handle(): int
    {
        // мероприятия, закончившиеся не раньше 10 дней назад, у которых есть завершённые зачётные матчи
        $rows = DB::table('tournament_stages as s')
            ->join('events as e', 'e.id', '=', 's.event_id')
            ->leftJoin('event_occurrences as o', 'o.id', '=', 's.occurrence_id')
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('tournament_matches as m')->whereColumn('m.stage_id', 's.id')->where('m.status', 'completed'))
            ->groupBy('s.event_id', 's.occurrence_id', 'e.title', 'e.organizer_id', 'o.starts_at', 'o.duration_sec', 'e.duration_sec', 'e.starts_at')
            ->get(['s.event_id', 's.occurrence_id', 'e.title', 'e.organizer_id', DB::raw('COALESCE(o.starts_at, e.starts_at) as starts'),
                DB::raw('COALESCE(o.duration_sec, e.duration_sec, 14400) as dur')]);
        $sent = 0;
        foreach ($rows as $r) {
            if (!$r->starts) continue;
            $end = \Illuminate\Support\Carbon::parse($r->starts)->addSeconds((int) $r->dur);
            if ($end->isFuture() || $end->lt(now()->subDays(10)) || $end->lt(\Illuminate\Support\Carbon::parse((string) config('rating.played_asks_since', '2026-12-14 21:00:00'), 'UTC'))) continue;
            $occ = $r->occurrence_id ? (int) $r->occurrence_id : null;
            $ask = DB::table('match_played_asks')->where('event_id', $r->event_id)->where('occurrence_id', $occ)->first();
            if ($ask && $ask->done_at) continue;
            $pending = MatchPlayedService::pendingMatches((int) $r->event_id, $occ)->count();
            if ($pending === 0) {
                if ($ask) DB::table('match_played_asks')->where('id', $ask->id)->update(['done_at' => now(), 'updated_at' => now()]);
                continue;
            }
            $kind = null;
            if (!$ask) {
                DB::table('match_played_asks')->insert(['event_id' => $r->event_id, 'occurrence_id' => $occ, 'first_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                $kind = 'first';
            } elseif ($ask->remind24_at === null && \Illuminate\Support\Carbon::parse($ask->first_at)->addDay()->isPast()) {
                DB::table('match_played_asks')->where('id', $ask->id)->update(['remind24_at' => now(), 'updated_at' => now()]);
                $kind = 'remind';
            } elseif ($ask->remind24_at !== null && $ask->remind3d_at === null && \Illuminate\Support\Carbon::parse($ask->first_at)->addDays(3)->isPast()) {
                DB::table('match_played_asks')->where('id', $ask->id)->update(['remind3d_at' => now(), 'updated_at' => now()]);
                $kind = 'remind';
            }
            if (!$kind) continue;
            $this->notify($r, $occ, $pending, $kind);
            $sent++;
        }
        $this->info("Уведомлений «Кто играл»: $sent");

        return self::SUCCESS;
    }

    private function notify(object $r, ?int $occ, int $pending, string $kind): void
    {
        $svc = app(UserNotificationService::class);
        $v = ['title' => $r->title, 'n' => $pending];
        $url = route('tournament.played', ['event' => $r->event_id] + ($occ ? ['occurrence' => $occ] : []));
        foreach (MinorsAccessService::deciderIds((int) $r->organizer_id) as $uid) {
            try {
                $svc->create(
                    userId: $uid,
                    type: 'match_played_ask',
                    title: __('tournaments.played_ask_' . $kind . '_title', $v, 'ru'),
                    body: __('tournaments.played_ask_body', $v, 'ru'),
                    payload: ['event_id' => (int) $r->event_id, 'button_text' => __('tournaments.played_ask_button', [], 'ru'), 'button_url' => $url],
                    channels: ['in_app', 'telegram', 'vk', 'max']
                );
            } catch (\Throwable $e) {
                Log::warning('match played ask notification error: ' . $e->getMessage());
            }
        }
    }
}
