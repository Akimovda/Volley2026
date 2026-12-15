<?php

use App\Jobs\QueueHeartbeatJob;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Heartbeat в Uptime Kuma (push-мониторы)
|--------------------------------------------------------------------------
| Пустой URL в конфиге (services.kuma.*) = пинг молча не отправляется, без
| ошибок и логов — на DEV эти env-переменные не заданы намеренно.
*/

// Жив ли scheduler вообще (каждую минуту, сам факт выполнения — сигнал).
Schedule::call(function () {
    $url = config('services.kuma.scheduler');

    if (empty($url)) {
        return;
    }

    try {
        Http::timeout(5)->retry(2, 1000, throw: false)->get($url);
    } catch (\Throwable $e) {
        // Мониторинг не должен ронять scheduler — любые сетевые ошибки глотаем.
    }
})->everyMinute()->name('heartbeat:scheduler');

// Жив ли воркер очереди — джоб в ту же очередь, что и основные задачи
// (supervisor слушает queue=default,broadcasts, джоб идёт без explicit
// onQueue() — как и остальные scheduled-джобы в этом файле — т.е. в default).
Schedule::job(new QueueHeartbeatJob())->everyFiveMinutes();

// Запуск запланированных рассылок админки (status=scheduled, scheduled_at наступил, не старше суток)
Schedule::command('broadcasts:launch-due')->everyMinute()->withoutOverlapping(10);

Schedule::command('premium:expire')->hourly();

// Premium: напоминания об окончании подписки (год/квартал — за 30 и 7 дней, месяц — за 7 и 1, пробный — за 1).
// Уведомление «закончился» шлёт сам premium:expire (см. PremiumService::expireAll).
Schedule::command('premium:notify-expiring')
    ->dailyAt('09:05')
    ->withoutOverlapping();

// Ежемесячный отчёт по аналитике клуба (Организатор Pro, по согласию владельца): 1-го числа за прошлый месяц
Schedule::command('club:send-monthly-report')
    ->monthlyOn(1, '09:30')
    ->withoutOverlapping();

// Прогноз погоды для мероприятий на улице (OpenWeather, кеш по локации, TTL 6ч)
Schedule::command('weather:refresh')->everyThreeHours()->withoutOverlapping();

Schedule::command('bot:assist')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('events:cancel-by-quorum')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground();

// Напоминания о регистрации (каждую минуту). Перенесено из bootstrap/app.php
// withSchedule() — расписание собрано в одном месте (routes/console.php).
Schedule::command('events:send-registration-reminders')
    ->everyMinute()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/cron-events-reminders.log'));

// Поиск дублей пользователей — только уведомляет в Telegram, ничего не меняет.
Schedule::command('users:check-duplicates')
    ->weeklyOn(1, '04:00')
    ->withoutOverlapping();

Schedule::command('events:expand-recurring --days=90 --chunk=200 --maxCreates=500')
    ->dailyAt('03:10')
    ->withoutOverlapping()
    ->pingOnSuccessIf((bool) config('services.kuma.expand_recurring'), (string) config('services.kuma.expand_recurring'));

Schedule::command('channels:verify-bots')
    ->dailyAt('06:00')
    ->withoutOverlapping()
    ->runInBackground();

// Освобождение просроченных резервов оплаты
Schedule::job(new \App\Jobs\ReleaseExpiredPaymentsJob())
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Проверка истёкших абонементов и купонов
Schedule::job(new \App\Jobs\CheckExpiredSubscriptions())
    ->dailyAt('01:00')
    ->withoutOverlapping();

// Автозапись и снятие неподтверждённых
Schedule::job(new \App\Jobs\AutoUnconfirmBookingJob())
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Автозапись по абонементам
Schedule::command('subscriptions:auto-booking')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Авто увеличение кворума: страховочный проход по будущим датам с включённой функцией (docs/auto-quorum.md)
Schedule::command('auto-quorum:sweep')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Ранняя запись для владельцев абонементов: уведомление об открытии окна
Schedule::command('subscriptions:notify-early-registration')
    ->everyMinute()
    ->withoutOverlapping();

// Автозапись Premium на выбранные мероприятия при открытии регистрации
Schedule::command('premium:auto-booking')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Снятие premium-автозаписей, не подтверждённых игроком за 12 часов
Schedule::command('premium:expire-auto-bookings')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Бан у организатора за неоплату наличными в течение 12 часов после отметки на /profile/transactions/{event}
// Игрок из листа ожидания на платном мероприятии не оплатил за отведённое время — выписываем
Schedule::command('payments:expire-waitlist-holds')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('debtor-hashes:prune')
    ->dailyAt('03:30')
    ->withoutOverlapping();

Schedule::command('payments:ban-unpaid-cash')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Через 24ч после окончания мероприятия: если организатор не проверял оплату
// наличными вообще — считаем всех оплатившими; если проверял частично — шлём
// напоминание неотмеченным (запускает тот же флоу дедлайна/бана выше).
Schedule::command('payments:process-unattended-cash')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Вскоре после начала мероприятия с включённым учётом наличных — напомнить
// организатору проставить отметки об оплате (ссылка на страницу учёта).
Schedule::command('payments:remind-cash-control')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Недельная сводка для Premium (каждый понедельник в 09:00)
Schedule::command('premium:weekly-digest')
    ->weeklyOn(1, '09:00')
    ->withoutOverlapping();

// Уведомления о предстоящих матчах турнира (каждые 5 минут)
Schedule::command('tournament:notify-upcoming --minutes=15')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Ежемесячная турнирная сводка (1-е число в 02:00)
Schedule::command('tournament:monthly-summary')
    ->monthlyOn(1, '02:00')
    ->withoutOverlapping();

// Генерация sitemap.xml (ежедневно в 04:00)
Schedule::command('sitemap:generate')
    ->dailyAt('04:00')
    ->withoutOverlapping();

// Публикация анонсов в каналы (registration_open) — каждую минуту:
// находит occurrences с открытой регистрацией без отправленного анонса и публикует.
Schedule::command('events:publish-pending-announcements --limit=100')
    ->everyMinute()
    ->withoutOverlapping();

// Метрики сервера (диск, память, нагрузка, очередь) → Uptime Kuma, каждые 5 минут
Schedule::command('ops:report-metrics')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Плановая чистка разрастающихся служебных таблиц (записи старше 45 дней), раз в сутки ночью
Schedule::command('maintenance:prune-old-records --days=45')
    ->dailyAt('03:40')
    ->withoutOverlapping();

// Повтор анонсов в каналы для кемпов, мастер-классов и турниров (настройка «Повторять анонс»: раз в 7 / 14 дней) — каждые 15 минут.
Schedule::command('events:repeat-announcements --limit=50')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Финализация анонсов в каналах (каждые 5 минут):
// находит occurrences, которые только что завершились (starts_at+duration_sec < now,
// в пределах config('channels.finalize_announcement_max_age_hours') — не будим
// редактированием старые посты), ещё не помечены announcement_finalized_at,
// и правит уже опубликованный пост: кнопка «Записаться!» -> «🏁 Мероприятие завершено».
Schedule::command('events:finalize-announcements --limit=100')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Просьба оценить тренера после завершения тура (каждые 5 минут):
// выключено по умолчанию config('trainers.rating_request_notify_enabled') — команда
// сама выходит без побочных эффектов, пока флаг не включён (тексты требуют согласования).
Schedule::command('trainers:notify-rating-request')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Автозапись из waitlist при открытии гендерного окна (каждые 5 минут):
// находит occurrences где gender_limited_reg_starts_days_before прошёл и
// запускает autoBookNext для ожидающих пользователей ограничиваемого пола.
Schedule::command('waitlist:process-gender-windows')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground();

// Уборка устаревшего листа ожидания (ежедневно в 04:15):
// удаляет occurrence_waitlist для occurrences, прошедших более N дней назад
// (config('waitlist.cleanup_expired_days'), по умолчанию 7 — запас на случай
// разбора спорных ситуаций по прошедшему туру).
Schedule::command('waitlist:cleanup-expired')
    ->dailyAt('04:15')
    ->withoutOverlapping();

// Ретрай неудачных доставок уведомлений (каждые 5 минут):
// только транзиентные ошибки (is_retryable=true, cURL/сеть/5xx), не старше
// config('notifications.retry_max_age_hours') (по умолчанию 6ч) и не более
// 3 попыток (attempts<3) с backoff 1/5/30 минут между попытками.
Schedule::command('notifications:retry-failed')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->pingOnSuccessIf((bool) config('services.kuma.retry_failed'), (string) config('services.kuma.retry_failed'));

// Автоотклонение неполных заявок команд (каждые 30 минут):
// находит EventTeamApplication со статусом 'incomplete' у которых
// дедлайн ближайшего occurrence (registration_ends_at) уже наступил.
Schedule::command('tournaments:auto-reject-incomplete-applications')
    ->everyThirtyMinutes()
    ->withoutOverlapping();

// Авто-завершение сезонов по ends_at (ежедневно в 03:20):
// переводит active-сезоны в completed когда ends_at < сегодня.
Schedule::call(function () {
    $service = app(\App\Services\TournamentSeasonService::class);
    \App\Models\TournamentSeason::where('status', \App\Models\TournamentSeason::STATUS_ACTIVE)
        ->whereNotNull('ends_at')
        ->where('ends_at', '<', now()->startOfDay())
        ->each(fn ($season) => $service->complete($season));
})->dailyAt('03:20')->name('seasons:auto-complete');

// Перепривязка туров турниров к сезонам по датам (ежедневно в 03:30):
// проверяет все recurring-турниры с season_id и раскладывает
// occurrences по нужным сезонам лиги на основе дат.
Schedule::command('tournaments:sync-season-routing')
    ->dailyAt('03:30')
    ->withoutOverlapping();

// Пуш «Записать активность?» — через 5 мин после старта occurrence
Schedule::command('activity:prompt-recording')
    ->everyMinute()
    ->withoutOverlapping();

// Организатор Pro: напоминания об окончании подписки (год/квартал — за 30 и 7 дней, месяц — за 7 и 1,
// пробный — за 1) + уведомление «закончилась» и перевод просроченных в expired. Раз в сутки.
Schedule::command('organizer-pro:notify-expiring')
    ->dailyAt('09:00')
    ->withoutOverlapping();

// Зависшие status=live сессии (см. report_activity_ghost_duplicates_2026-07-21.md) — старше
// activity.sync_stale_hours данные с устройства уже не придут: пустые удаляются, частичные
// финализируются по последним реальным сэмплам/прыжкам.
Schedule::command('activity:cleanup-stale-sessions')
    ->hourly()
    ->withoutOverlapping();

// Club module: истечение неоплаченных броней кортов (TTL 30 минут, каждые 5 минут):
// pending-брони с payment_mode=prepaid, у которых наступил expires_at, переводятся
// в expired — освобождают слот, чтобы им мог воспользоваться другой организатор.
// Проходим по одной (не массовый update) — нужно уведомить арендатора о каждой.
Schedule::call(function () {
    $notificationService = app(\App\Services\UserNotificationService::class);

    \App\Models\CourtBooking::where('status', 'pending')
        ->whereNotNull('expires_at')
        ->where('expires_at', '<', now())
        ->with('court.direction.location')
        ->each(function (\App\Models\CourtBooking $booking) use ($notificationService) {
            $booking->status = 'expired';
            $booking->cancelled_by = 'system';
            $booking->save();

            if ($booking->user_id) {
                $notificationService->createCourtBookingExpiredNotification($booking->user_id, $booking);
            }
        });
})->everyFiveMinutes()->name('expire-court-bookings');

// Club module: напоминания о брони корта за 24ч и за 2ч до начала (каждые 15 минут).
// Окно ±7.5 мин вокруг целевого момента — половина шага расписания, чтобы каждая
// бронь попала ровно в один прогон. reminded_24h_at/reminded_2h_at — защита от дублей.
Schedule::call(function () {
    $notificationService = app(\App\Services\UserNotificationService::class);

    $remind = function (int $hoursBefore, string $flagColumn) use ($notificationService) {
        $target = now()->addHours($hoursBefore);
        \App\Models\CourtBooking::whereIn('status', \App\Models\CourtBooking::ACTIVE_STATUSES)
            ->whereNull($flagColumn)
            ->whereBetween('starts_at', [$target->copy()->subMinutes(7.5), $target->copy()->addMinutes(7.5)])
            ->with('court.direction.location')
            ->each(function (\App\Models\CourtBooking $booking) use ($notificationService, $hoursBefore, $flagColumn) {
                if ($booking->user_id) {
                    $notificationService->createCourtBookingReminderNotification($booking->user_id, $booking, $hoursBefore);
                }
                $booking->update([$flagColumn => now()]);
            });
    };

    $remind(24, 'reminded_24h_at');
    $remind(2, 'reminded_2h_at');
})->everyFifteenMinutes()->name('remind-court-bookings');

// Геопозиция игроков: удаляем позиции, не обновлявшиеся 30 дней
Schedule::command('geo:purge-stale')->dailyAt('04:20')->withoutOverlapping();

// «Отметьте, кто играл»: уведомление после мероприятия, +24 ч, +3 дня (MatchPlayedAsksRun)
Schedule::command('matches:played-asks')->everyTenMinutes()->withoutOverlapping(10);

// Контрольный отчёт рейтинга по 5 критериям (владельцу в Telegram). Ежемесячный — ВЫКЛ, включаем вместе с model_v2 (RATING_CONTROL_REPORT=true).
Schedule::command('ratings:control-report --mode=monthly')->monthlyOn(1, '10:00')->timezone('Europe/Moscow')
    ->when(fn () => (bool) config('rating.control_report_enabled', false))->withoutOverlapping(60);
// Однократный финальный dry-run v2 (после отметок «Кто играл»), 21.12.2026 10:00 МСК — только считает и присылает отчёт, ничего не применяет
Schedule::command('ratings:control-report --mode=preview --no-snapshot')->dailyAt('10:00')->timezone('Europe/Moscow')
    ->when(fn () => now('Europe/Moscow')->format('Y-m-d') === '2026-12-21')->withoutOverlapping(60);

// Уведомления организаторам мероприятий с запасными («Отметьте, кто играл»): 16.12 10:00 МСК и напоминание 20.12 10:00 МСК —
// только при RATING_RESERVE_ANNOUNCE=true (включаем после «ок» владельца)
Schedule::command('matches:played-reserve-announce --send')->dailyAt('10:00')->timezone('Europe/Moscow')
    ->when(fn () => config('rating.reserve_announce_enabled', false) && now('Europe/Moscow')->format('Y-m-d') === '2026-12-16');
Schedule::command('matches:played-reserve-announce --send --remind')->dailyAt('10:00')->timezone('Europe/Moscow')
    ->when(fn () => config('rating.reserve_announce_enabled', false) && now('Europe/Moscow')->format('Y-m-d') === '2026-12-20');

// Отложенные (подавленные окном 7 дней) уведомления о смене уровня — только при включённом auto_level_notify
Schedule::command('ratings:flush-deferred')->dailyAt('11:00')->timezone('Europe/Moscow')
    ->when(fn () => (bool) config('rating.auto_level_notify', false))->withoutOverlapping(30);
