<?php

namespace App\Console\Commands;

use App\Models\PremiumSubscription;
use App\Models\User;
use App\Services\UserNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PremiumWeeklyDigest extends Command
{
    protected $signature   = 'premium:weekly-digest {--user= : только этому пользователю (проверка рассылки: без Premium и фильтров, город — из профиля)}';
    protected $description = 'Отправить Premium-пользователям недельную сводку игр';

    public function handle(UserNotificationService $notificationService): void
    {
        // Берём всех активных Premium с включённой сводкой
        $only = (int) $this->option('user');
        if ($only > 0) {
            $u = User::query()->find($only);
            $subscriptions = collect($u ? [tap(new PremiumSubscription(), fn ($s) => $s->setRelation('user', $u))] : []);
        } else {
            $subscriptions = PremiumSubscription::query()
                ->where('status', 'active')
                ->where('expires_at', '>', now())
                ->where('weekly_digest', true)
                ->with('user')
                ->get();
        }

        $this->info("Найдено подписок: {$subscriptions->count()}");

        foreach ($subscriptions as $sub) {
            $user = $sub->user;
            if (!$user) continue;

            // Определяем город пользователя
            $cityId = $sub->notify_city_id ?? $user->city_id ?? null;

            if (!$cityId) {
                $this->line("  Skip user #{$user->id} — нет города");
                continue;
            }

            // Неделя считается по часовому поясу города (а не UTC): от понедельника 00:00 до воскресенья 23:59 по местному времени
            $cityTz = DB::table('cities')->where('id', $cityId)->value('timezone') ?: 'Europe/Moscow';
            $from   = now($cityTz)->startOfWeek();
            $to     = now($cityTz)->endOfWeek();

            // Запрос игр на неделю с учётом фильтра уровня
            $query = DB::table('event_occurrences as eo')
                ->join('events as e', 'e.id', '=', 'eo.event_id')
                ->join('locations as l', 'l.id', '=', 'e.location_id')
                ->where('l.city_id', $cityId)
                ->where('eo.starts_at', '>=', $from->copy()->utc())
                ->where('eo.starts_at', '<=', $to->copy()->utc())
                ->where('e.visibility', 'public')
                ->select('e.id', 'e.title', 'eo.id as occurrence_id', 'eo.starts_at', 'eo.timezone as occurrence_tz', 'l.name as location_name');

            // Фильтр по рейтингу: по каждому направлению свои границы подписки; диапазон мероприятия (по его направлению)
            // должен пересекаться с ними; мероприятие без ограничений подходит всем
            foreach (['classic', 'beach'] as $d) {
                $lo0 = $sub->{'notify_' . $d . '_rating_min'};
                $hi0 = $sub->{'notify_' . $d . '_rating_max'};
                if ($lo0 === null && $hi0 === null) {
                    continue;
                }
                $lo = $lo0 !== null ? number_format((float) $lo0, 2, '.', '') : '1.00';
                $hi = $hi0 !== null ? number_format((float) $hi0, 2, '.', '') : '7.00';
                $query->whereRaw(
                    "(e.direction <> ? OR (COALESCE(e.{$d}_rating_min, 1) <= ? AND COALESCE(e.{$d}_rating_max, 7) >= ?))",
                    [$d, $hi, $lo]
                );
            }

            $events = $query->orderBy('eo.starts_at')->limit(10)->get();

            if ($events->isEmpty()) {
                $this->line("  Skip user #{$user->id} — нет игр на неделю");
                continue;
            }

            $count    = $events->count();
            $cityName = DB::table('cities')->where('id', $cityId)->value('name');

            // Текст сводки: название мероприятия — ссылка на его страницу (разметка [текст](url); каждый канал рисует по-своему),
            // время — по часовому поясу мероприятия (starts_at хранится в UTC)
            $lines = $events->map(function ($ev) use ($cityTz) {
                $tz   = $ev->occurrence_tz && $ev->occurrence_tz !== 'UTC' ? $ev->occurrence_tz : $cityTz;
                $date = \App\Support\DateTime::formatLocal($ev->starts_at, $tz, 'd.m H:i');
                $url  = route('events.show', ['event' => $ev->id]) . '?occurrence=' . $ev->occurrence_id;

                return "• {$date} — " . \App\Support\NotifLinks::link((string) $ev->title, $url) . " ({$ev->location_name})";
            })->join("\n");

            $body = 'На этой неделе ' . \App\Support\RuCityCase::in($cityName) . " {$count} " . $this->pluralGames($count) . ":\n\n{$lines}";

            try {
                $notificationService->create(
                    userId: $user->id,
                    type: 'weekly_digest',
                    title: "🏐 На этой неделе {$count} " . $this->pluralGames($count) . " рядом с вами",
                    body: $body,
                    payload: [
                        'event_ids' => $events->pluck('id')->toArray(),
                        'city_id'   => $cityId,
                        'week_from' => $from->toDateString(),
                        'week_to'   => $to->toDateString(),
                    ],
                    channels: ['in_app', 'telegram', 'vk', 'max']
                );
                $this->line("  ✅ Отправлено user #{$user->id}");
            } catch (\Throwable $e) {
                $this->error("  ❌ user #{$user->id}: " . $e->getMessage());
            }
        }

        $this->info('Готово!');
    }

    private function pluralGames(int $n): string
    {
        if ($n % 100 >= 11 && $n % 100 <= 19) return 'игр';
        return match($n % 10) {
            1       => 'игра',
            2, 3, 4 => 'игры',
            default => 'игр',
        };
    }
}
