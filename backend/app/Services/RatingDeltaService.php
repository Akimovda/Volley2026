<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Изменение рейтинга игрока за ПОСЛЕДНЕЕ мероприятие с учтёнными матчами (турнир или рейтинговая игра), по направлению.
 * Источник — player_rating_history (по event_id): сумма изменений рейтинга по матчам мероприятия.
 * Пересчёт истории, ручные правки организатора и откаты сюда не попадают (в history их нет).
 * Показывается не дольше config('rating.delta_show_days') дней с даты мероприятия; меньше ±0.01 — не показывается.
 */
class RatingDeltaService
{
    /** @var array<string, ?array{delta:float, event:string, date:\Carbon\Carbon}> */
    private static array $cache = [];

    /** Загрузить изменения для списка игроков одним запросом на направление (для каталога и таблиц). */
    public static function preload(iterable $userIds, array $dirs = ['classic', 'beach']): void
    {
        $ids = collect($userIds)->map(fn ($v) => (int) $v)->unique()->values()->all();
        if (!$ids || !config('rating.games_enabled', false)) {
            foreach ($ids as $id) {
                foreach ($dirs as $d) {
                    self::$cache["$d:$id"] = null;
                }
            }
            return;
        }
        $since = now()->subDays((int) config('rating.delta_show_days', 10));
        foreach ($dirs as $d) {
            $todo = array_values(array_filter($ids, fn ($id) => !array_key_exists("$d:$id", self::$cache)));
            if (!$todo) continue;
            $rows = DB::table('player_rating_history as h')
                ->join('tournament_matches as tm', 'tm.id', '=', 'h.match_id')
                ->join('events as e', 'e.id', '=', 'h.event_id')
                ->whereIn('h.user_id', $todo)->where('e.direction', $d)
                ->whereRaw('COALESCE(tm.scored_at, tm.created_at) >= ?', [$since])
                ->get(['h.user_id', 'h.event_id', 'h.mu_before', 'h.mu_after', 'e.title', DB::raw('COALESCE(tm.scored_at, tm.created_at) as at')]);

            $byUser = [];
            foreach ($rows as $r) {
                $byUser[$r->user_id][$r->event_id][] = $r;
            }
            foreach ($todo as $id) {
                self::$cache["$d:$id"] = null;
                $events = $byUser[$id] ?? [];
                if (!$events) continue;
                // последнее мероприятие — по дате последнего матча
                $lastAt = null; $lastEv = null;
                foreach ($events as $eid => $list) {
                    $at = max(array_map(fn ($r) => (string) $r->at, $list));
                    if ($lastAt === null || $at > $lastAt) { $lastAt = $at; $lastEv = $eid; }
                }
                $delta = 0.0;
                foreach ($events[$lastEv] as $r) {
                    $delta += RatingScale::toRating((float) $r->mu_after) - RatingScale::toRating((float) $r->mu_before);
                }
                $delta = round($delta, 2);
                if (abs($delta) < 0.01 - 1e-9) continue;
                self::$cache["$d:$id"] = ['delta' => $delta, 'event' => (string) $events[$lastEv][0]->title, 'date' => \Illuminate\Support\Carbon::parse($lastAt)];
            }
        }
    }

    /** @return array{delta:float, event:string, date:\Carbon\Carbon}|null */
    public static function get(int $userId, string $direction): ?array
    {
        $d = $direction === 'beach' ? 'beach' : 'classic';
        if (!array_key_exists("$d:$userId", self::$cache)) {
            self::preload([$userId], [$d]);
        }

        return self::$cache["$d:$userId"] ?? null;
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
