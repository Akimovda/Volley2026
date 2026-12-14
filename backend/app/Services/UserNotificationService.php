<?php

namespace App\Services;

use App\Jobs\SendNotificationDeliveryJob;
use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\EventRegistration;
use App\Models\User;
use App\Models\UserNotification;
use DomainException;
use Illuminate\Support\Facades\DB;

final class UserNotificationService
{
    public function __construct(
        private NotificationTemplateService $templateService,
        private NotificationTemplateRenderer $templateRenderer,
        private NotificationTemplateDataBuilder $templateDataBuilder
    ) {}

    public function create(
        int $userId,
        string $type,
        string $title,
        ?string $body = null,
        ?array $payload = null,
        array $channels = ['in_app']
    ): UserNotification {
        return DB::transaction(function () use ($userId, $type, $title, $body, $payload, $channels) {
            $user = User::query()->find($userId);
            if (!$user) {
                throw new DomainException('Пользователь для уведомления не найден.');
            }

            $payload = $payload ?? [];

            $rendered = $this->resolveRenderedContent(
                type: $type,
                user: $user,
                payload: $payload,
                fallbackTitle: $title,
                fallbackBody: $body
            );

            // Базовый payload для хранения в БД (без template_data — он большой)
            $notificationPayload = array_merge($payload, [
                'title'         => $rendered['title'],
                'body'          => $rendered['body'],
                // в «Уведомлениях» картинка хранится только по https (веб, iOS и Android рисуют миниатюру)
                'image_url'     => (is_string($rendered['image_url'] ?? null) && preg_match('~^https://~i', $rendered['image_url'])) ? $rendered['image_url'] : null,
                'button_text'   => $rendered['button_text'],
                'button_url'    => $rendered['button_url'],
                'template_code' => $type,
            ]);

            $notification = UserNotification::query()->create([
                'user_id'  => $userId,
                'type'     => $type,
                'title'    => $rendered['title'],
                'body'     => $rendered['body'],
                'payload'  => $notificationPayload,
                'read_at'  => null,
            ]);

            // Push — ко ВСЕМ уведомлениям, где есть хоть один внешний канал (раньше каждый вызов перечислял
            // каналы вручную и ~70 мест забыли 'push', в т.ч. «Требуется оплата» и «Доступ ограничен»).
            // Списки строго ['in_app'] — намеренно «только внутри сайта», их не трогаем; рассылки (организатора/админа)
            // выбирают каналы галочками вручную и считают охват — им push не добавляем.
            // Игрокам без активного токена push отсеет normalizeChannels().
            $channels = array_values((array) $channels);
            // 'group' (канал/группа организатора) — не личный канал: сам по себе push не добавляет
            if (!in_array($type, ['organizer_broadcast', 'admin_broadcast', 'admin_broadcast_test'], true)
                && array_diff($channels, ['in_app', 'group']) !== []
                && !in_array('push', $channels, true)) {
                $channels[] = 'push';
            }

            $channels = $this->normalizeChannels($channels, $user);

            foreach ($channels as $channel) {
                // Для внешних каналов добавляем структурированные данные (дата, адрес и т.д.)
                // чтобы NotificationDeliverySender мог строить красивое сообщение
                $deliveryPayload = array_merge(
                    $channel !== 'in_app' ? ($rendered['template_data'] ?? []) : [],
                    $notificationPayload,
                    [
                        'user_notification_id' => $notification->id,
                        'channel'              => $channel,
                    ]
                );

                $deliveryId = (int) DB::table('notification_deliveries')->insertGetId([
                    'event_id'      => $payload['event_id'] ?? null,
                    'occurrence_id' => $payload['occurrence_id'] ?? null,
                    'user_id'       => $userId,
                    'type'          => $type,
                    'channel'       => $channel,
                    'status'        => $channel === 'in_app' ? 'sent' : 'pending',
                    'scheduled_at'  => now(),
                    'sent_at'       => $channel === 'in_app' ? now() : null,
                    'dedupe_key'    => $this->makeDedupeKey($notification->id, $channel, $type),
                    'payload'       => json_encode($deliveryPayload, JSON_UNESCAPED_UNICODE),
                    'error'         => null,
                    'created_at'    => now(),
                    'updated_at'    => now(),
                ]);

                if (in_array($channel, ['telegram', 'vk', 'max', 'push', 'group'], true)) {
                    SendNotificationDeliveryJob::dispatch($deliveryId)
                        ->onQueue('default')
                        ->afterCommit();
                }
            }

            return $notification;
        });
    }
    public function createWaitlistJoinedNotification(
        int $userId,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle,
        array $positions = []
    ): UserNotification {
        $posText = !empty($positions)
            ? implode(', ', array_map(fn($p) => position_name($p), $positions))
            : 'любое место';
    
        return $this->create(
            userId: $userId,
            type: 'waitlist_joined',
            title: 'Вы записаны в резерв',
            body: "ℹ️ Вы записаны в резерв на мероприятие «{$eventTitle}».\n"
                . "Ваша подписка на позиции: {$posText}.\n"
                . "✅ Когда освободится подходящее место — мы автоматически запишем вас в основной состав.",
            payload: [
                'event_id'      => $eventId,
                'occurrence_id' => $occurrenceId,
                'event_title'   => $eventTitle,
                'positions'     => $positions,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }
    
    public function createWaitlistSpotFreedNotification(
        int $userId,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle,
        string $position = ''
    ): UserNotification {
        $posLabel = $position ? position_name($position) : 'место';

        return $this->create(
            userId: $userId,
            type: 'waitlist_spot_freed',
            title: 'Освободилось место на мероприятии',
            body: "🔥❗️ На мероприятие «{$eventTitle}» освободилось место: {$posLabel}.\n"
                . "Запишитесь, пока оно свободно! У вас есть 15 минут.",
            payload: [
                'event_id'      => $eventId,
                'occurrence_id' => $occurrenceId,
                'event_title'   => $eventTitle,
                'position'      => $position,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    public function createWaitlistAutoBookedNotification(
        int $userId,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle,
        string $position = ''
    ): UserNotification {
        $user = User::query()->find($userId);
        $fullName = trim(($user?->last_name ?? '') . ' ' . ($user?->first_name ?? ''));
        if ($fullName === '') {
            $fullName = $user?->name ?: 'игрок';
        }

        $posLabel = $position ? position_name($position) : 'основной состав';

        return $this->create(
            userId: $userId,
            type: 'waitlist_auto_booked',
            title: '✅ Вы записаны из резерва в основной состав',
            body: "Уважаемый(ая), {$fullName}! Вы записаны из резерва в основной состав на мероприятие «{$eventTitle}».\n"
                . "На позицию: {$posLabel}.\n"
                . "Не опаздывайте и приходите заранее!",
            payload: [
                'event_id'      => $eventId,
                'occurrence_id' => $occurrenceId,
                'event_title'   => $eventTitle,
                'position'      => $position,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push']
        );
    }

    /** Автозапись из листа ожидания на платное мероприятие: нужно оплатить за N минут, иначе выпишут. */
    public function createWaitlistPaymentRequiredNotification(
        int $userId,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle,
        int $minutes,
        string $amountText,
        string $payUrl
    ): UserNotification {
        return $this->create(
            userId: $userId,
            type: 'waitlist_payment_required',
            title: '⏳ Оплатите место за ' . $minutes . ' минут',
            body: "Вы записаны из резерва на мероприятие «{$eventTitle}». Мероприятие платное — к оплате {$amountText}.\n"
                . "Оплатите в течение {$minutes} минут, иначе запись будет отменена и место получит следующий в очереди.",
            payload: [
                'event_id'      => $eventId,
                'occurrence_id' => $occurrenceId,
                'event_title'   => $eventTitle,
                'button_text'   => 'Перейти к оплате',
                'button_url'    => $payUrl,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push']
        );
    }

    public function createWaitlistPaymentExpiredNotification(
        int $userId,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle,
        int $minutes
    ): UserNotification {
        return $this->create(
            userId: $userId,
            type: 'waitlist_payment_expired',
            title: '❌ Запись отменена: не оплачено вовремя',
            body: "Вы не оплатили мероприятие «{$eventTitle}» в течение {$minutes} минут, поэтому запись из резерва отменена, место передано следующему игроку.\n"
                . "Вы можете снова записаться в лист ожидания.",
            payload: [
                'event_id'      => $eventId,
                'occurrence_id' => $occurrenceId,
                'event_title'   => $eventTitle,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push']
        );
    }

    public function createWaitlistRemovedByOrganizerNotification(
        int $userId,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle
    ): UserNotification {
        return $this->create(
            userId: $userId,
            type: 'waitlist_removed_by_organizer',
            title: 'Изменение в листе ожидания',
            body: "ℹ️ Вы больше не в листе ожидания на мероприятие «{$eventTitle}».",
            payload: [
                'event_id'      => $eventId,
                'occurrence_id' => $occurrenceId,
                'event_title'   => $eventTitle,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }
    public function createGroupInviteNotification(
        int $toUserId,
        int $fromUserId,
        int $eventId,
        int $inviteId,
        string $groupKey,
        bool $autoJoinAfterRegistration = false
    ): UserNotification {
        $fromUser  = User::query()->find($fromUserId);
        $fromLabel = $fromUser?->name ?: $fromUser?->email ?: ('#' . $fromUserId);

        $title = 'Приглашение в группу';
        $body  = $autoJoinAfterRegistration
            ? "Пользователь {$fromLabel} пригласил вас в пару на мероприятие. Сначала запишитесь на мероприятие, потом примите приглашение."
            : "Пользователь {$fromLabel} пригласил вас в пару на мероприятие.";

        return $this->create(
            userId: $toUserId,
            type: 'group_invite',
            title: $title,
            body: $body,
            payload: [
                'event_id'                   => $eventId,
                'invite_id'                  => $inviteId,
                'group_key'                  => $groupKey,
                'from_user_id'               => $fromUserId,
                'from_user_name'             => $fromLabel,
                'auto_join_after_registration' => $autoJoinAfterRegistration,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    public function createTournamentTeamInviteNotification(
        int $toUserId,
        int $fromUserId,
        int $eventId,
        int $teamId,
        int $inviteId,
        string $teamName,
        string $eventTitle,
        string $inviteUrl,
        string $teamRole,
        ?string $positionCode = null
    ): UserNotification {
        $fromUser = User::query()->find($fromUserId);

        $fromLabel = $fromUser?->name
            ?: $fromUser?->email
            ?: ('#' . $fromUserId);

        $roleLabel = match ($teamRole) {
            'player'  => 'основной игрок',
            'reserve' => 'запасной',
            default   => $teamRole,
        };

        $positionLabel = match ($positionCode) {
            'setter'   => 'связующий',
            'outside'  => 'доигровщик',
            'opposite' => 'диагональный',
            'middle'   => 'центральный блокирующий',
            'libero'   => 'либеро',
            'blocker'   => 'блокирующий',
            'defender'   => 'защитник',
            default    => null,
        };

        $body = $positionLabel
            ? "Капитан {$fromLabel} приглашает вас в команду «{$teamName}» на турнир «{$eventTitle}». Роль: {$roleLabel}, позиция: {$positionLabel}."
            : "Капитан {$fromLabel} приглашает вас в команду «{$teamName}» на турнир «{$eventTitle}». Роль: {$roleLabel}.";

        return $this->create(
            userId: $toUserId,
            type: 'tournament_team_invite',
            title: 'Приглашение в команду',
            body: $body,
            payload: [
                'event_id'      => $eventId,
                'team_id'       => $teamId,
                'invite_id'     => $inviteId,
                'invite_url'    => $inviteUrl,
                'team_name'     => $teamName,
                'event_title'   => $eventTitle,
                'team_role'     => $teamRole,
                'position_code' => $positionCode,
                'from_user_id'  => $fromUserId,
                'from_user_name'=> $fromLabel,
                'button_text'   => 'Открыть приглашение',
                'button_url'    => $inviteUrl,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    public function createRegistrationCreatedNotification(
        int $userId,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle
    ): UserNotification {
        return $this->create(
            userId: $userId,
            type: 'registration_created',
            title: 'Вы записаны на мероприятие',
            body: "Вы успешно записались на мероприятие «{$eventTitle}».",
            payload: [
                'event_id'      => $eventId,
                'occurrence_id' => $occurrenceId,
                'event_title'   => $eventTitle,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push']
        );
    }


    public function createRegistrationFailedNotification(
        int $userId,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle,
        string $reason
    ): UserNotification {
        return $this->create(
            userId: $userId,
            type: 'registration_failed',
            title: 'Запись на мероприятие не состоялась',
            body: "Не удалось записаться на «{$eventTitle}». Причина: {$reason}",
            payload: [
                'event_id'      => $eventId,
                'occurrence_id' => $occurrenceId,
                'event_title'   => $eventTitle,
                'reason'        => $reason,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    public function createFriendJoinedNotification(
        int $userId,
        int $friendId,
        string $friendName,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle
    ): UserNotification {
        return $this->create(
            userId: $userId,
            type: 'friend_joined_event',
            title: 'Друг записался на мероприятие',
            body: "«{$friendName}» записался(ась) на «{$eventTitle}».",
            payload: [
                'friend_id'     => $friendId,
                'friend_name'   => $friendName,
                'event_id'      => $eventId,
                'occurrence_id' => $occurrenceId,
                'event_title'   => $eventTitle,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push']
        );
    }
    public function createFollowedPlayerRegisteredNotification(
        int $userId,
        int $followedId,
        string $followedName,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle,
        bool $isPrivate,
    ): UserNotification {
        if ($isPrivate) {
            $body = "«{$followedName}» записался(ась) на приватное мероприятие. Хотите попасть — спросите у него ссылку для записи.";
        } else {
            $body = "«{$followedName}» записался(ась) на «{$eventTitle}».";
        }

        return $this->create(
            userId: $userId,
            type: 'followed_player_registered',
            title: '⭐ Подписка: запись на мероприятие',
            body: $body,
            payload: [
                'followed_id'   => $followedId,
                'followed_name' => $followedName,
                'event_id'      => $isPrivate ? null : $eventId,
                'occurrence_id' => $isPrivate ? null : $occurrenceId,
                'event_title'   => $isPrivate ? null : $eventTitle,
                'is_private'    => $isPrivate,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push']
        );
    }

    public function createTrainerAssignedNotification(
        int $userId,
        int $schoolId,
        string $schoolName,
    ): UserNotification {
        return $this->create(
            userId: $userId,
            type: 'trainer_assigned',
            title: 'Вас пригласили тренером',
            body: "Вас пригласили тренером в школу «{$schoolName}». Подтвердите приглашение в тренерском профиле.",
            payload: [
                'school_id'   => $schoolId,
                'school_name' => $schoolName,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push']
        );
    }

    /** Ведущего матчей площадки пригласили по токен-ссылке (открывается только под его аккаунтом). */
    public function createBroadcastScorerInvitedNotification(
        int $userId,
        int $eventId,
        string $eventTitle,
        string $courtName,
        string $url,
    ): UserNotification {
        return $this->create(
            userId: $userId,
            type: 'broadcast_scorer_invited',
            title: '🏐 ' . __('broadcast.scorer_invite_title'),
            body: __('broadcast.scorer_invite_body', ['court' => $courtName, 'event' => $eventTitle]),
            payload: [
                'event_id'    => $eventId,
                'event_title' => $eventTitle,
                'court_name'  => $courtName,
                'button_text' => __('broadcast.scorer_invite_button'),
                'button_url'  => $url,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push']
        );
    }

    public function createTrainerRatingRequestNotification(
        int $userId,
        int $eventId,
        int $occurrenceId,
        string $eventTitle,
        string $trainerName,
        string $eventUrl,
    ): UserNotification {
        return $this->create(
            userId: $userId,
            type: 'trainer_rating_request',
            title: '⭐ Оцените тренера',
            body: "Нам очень важно Ваше мнение! Как прошло занятие «{$eventTitle}»? Будем признательны за оценку тренера {$trainerName} — это займёт минуту. Оценка анонимна.",
            payload: [
                'event_id'      => $eventId,
                'occurrence_id' => $occurrenceId,
                'event_title'   => $eventTitle,
                'trainer_name'  => $trainerName,
                'button_text'   => 'Оценить тренера',
                'button_url'    => $eventUrl,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push']
        );
    }

    public function createRegistrationCancelledNotification(
        int $userId,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle
    ): UserNotification {
        return $this->create(
            userId: $userId,
            type: 'registration_cancelled',
            title: 'Запись на мероприятие отменена',
            body: "Вы отменили запись на мероприятие «{$eventTitle}».",
            payload: [
                'event_id'      => $eventId,
                'occurrence_id' => $occurrenceId,
                'event_title'   => $eventTitle,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    public function createRegistrationCancelledByOrganizerNotification(
        int $userId,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle,
        ?int $cancelledByUserId = null
    ): UserNotification {
        $cancelledByUser = $cancelledByUserId ? User::query()->find($cancelledByUserId) : null;

        return $this->create(
            userId: $userId,
            type: 'registration_cancelled_by_organizer',
            title: 'Ваша запись была отменена',
            body: "Организатор отменил вашу запись на мероприятие «{$eventTitle}».",
            payload: [
                'event_id'               => $eventId,
                'occurrence_id'          => $occurrenceId,
                'event_title'            => $eventTitle,
                'cancelled_by_user_id'   => $cancelledByUserId,
                'organizer_name'         => $cancelledByUser?->name,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    public function createEventReminderNotification(
        int $userId,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle,
        ?string $startsAtText = null
    ): UserNotification {
        $body = $startsAtText
            ? "Напоминание: мероприятие «{$eventTitle}» скоро начнётся ({$startsAtText})."
            : "Напоминание: мероприятие «{$eventTitle}» скоро начнётся.";

        return $this->create(
            userId: $userId,
            type: 'event_reminder',
            title: 'Скоро начало мероприятия',
            body: $body,
            payload: [
                'event_id'       => $eventId,
                'occurrence_id'  => $occurrenceId,
                'event_title'    => $eventTitle,
                'starts_at_text' => $startsAtText,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push']
        );
    }

    public function createEventCancelledNotification(
        int $userId,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle,
        ?string $reason = null
    ): UserNotification {
        $body = $reason
            ? "Мероприятие «{$eventTitle}» отменено. Причина: {$reason}."
            : "Мероприятие «{$eventTitle}» отменено организатором.";

        return $this->create(
            userId: $userId,
            type: 'event_cancelled',
            title: 'Мероприятие отменено',
            body: $body,
            payload: [
                'event_id'      => $eventId,
                'occurrence_id' => $occurrenceId,
                'event_title'   => $eventTitle,
                'cancel_reason' => $reason,
                'reason'        => $reason,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push']
        );
    }

    public function createCourtBookingChangedNotification(
        int $userId,
        \App\Models\CourtBooking $booking
    ): UserNotification {
        $courtName = $booking->court?->name ?? '';
        $label = $booking->title ?: $courtName;
        $tz = $booking->court?->direction?->location?->effectiveTimezone() ?? 'Europe/Moscow';
        $startsAtText = $booking->starts_at->copy()->setTimezone($tz)->format('d.m.Y H:i');

        return $this->create(
            userId: $userId,
            type: 'court_booking_changed',
            title: 'Бронь изменена',
            body: "Ваша бронь «{$label}» изменена: новое время {$startsAtText}, корт {$courtName}.",
            payload: [
                'court_booking_id' => $booking->id,
                'court_id'         => $booking->court_id,
                'starts_at'        => $booking->starts_at->toIso8601String(),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    public function createCourtBookingCancelledNotification(
        int $userId,
        \App\Models\CourtBooking $booking,
        ?string $reason = null
    ): UserNotification {
        $courtName = $booking->court?->name ?? '';
        $label = $booking->title ?: $courtName;
        $tz = $booking->court?->direction?->location?->effectiveTimezone() ?? 'Europe/Moscow';
        $startsAtText = $booking->starts_at->copy()->setTimezone($tz)->format('d.m.Y H:i');

        $body = $reason
            ? "Ваша бронь «{$label}» на {$startsAtText} отменена клубом. Причина: {$reason}."
            : "Ваша бронь «{$label}» на {$startsAtText} отменена клубом.";

        return $this->create(
            userId: $userId,
            type: 'court_booking_cancelled',
            title: 'Бронь отменена',
            body: $body,
            payload: [
                'court_booking_id' => $booking->id,
                'court_id'         => $booking->court_id,
                'starts_at'        => $booking->starts_at->toIso8601String(),
                'cancel_reason'    => $reason,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    public function createCourtBookingConfirmedNotification(
        int $userId,
        \App\Models\CourtBooking $booking
    ): UserNotification {
        $courtName = $booking->court?->name ?? '';
        $locationName = $booking->court?->direction?->location?->name ?? '';
        $tz = $booking->court?->direction?->location?->effectiveTimezone() ?? 'Europe/Moscow';
        $startsAtText = $booking->starts_at->copy()->setTimezone($tz)->format('d.m.Y H:i');

        return $this->create(
            userId: $userId,
            type: 'court_booking_confirmed',
            title: 'Бронь подтверждена',
            body: "Ваша бронь корта «{$courtName}» ({$locationName}) на {$startsAtText} подтверждена клубом.",
            payload: [
                'court_booking_id' => $booking->id,
                'court_id'         => $booking->court_id,
                'starts_at'        => $booking->starts_at->toIso8601String(),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    public function createCourtBookingRejectedNotification(
        int $userId,
        \App\Models\CourtBooking $booking,
        ?string $reason = null
    ): UserNotification {
        $courtName = $booking->court?->name ?? '';
        $locationName = $booking->court?->direction?->location?->name ?? '';
        $tz = $booking->court?->direction?->location?->effectiveTimezone() ?? 'Europe/Moscow';
        $startsAtText = $booking->starts_at->copy()->setTimezone($tz)->format('d.m.Y H:i');

        $body = $reason
            ? "Ваша заявка на бронь корта «{$courtName}» ({$locationName}) на {$startsAtText} отклонена клубом. Причина: {$reason}."
            : "Ваша заявка на бронь корта «{$courtName}» ({$locationName}) на {$startsAtText} отклонена клубом.";

        return $this->create(
            userId: $userId,
            type: 'court_booking_rejected',
            title: 'Заявка на бронь отклонена',
            body: $body,
            payload: [
                'court_booking_id' => $booking->id,
                'court_id'         => $booking->court_id,
                'starts_at'        => $booking->starts_at->toIso8601String(),
                'cancel_reason'    => $reason,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    /**
     * Фаза 6: новая заявка на бронь — владельцу локации (pending, ждёт подтверждения
     * или оплаты игроком).
     */
    public function createCourtBookingRequestedNotification(
        int $ownerId,
        \App\Models\CourtBooking $booking
    ): UserNotification {
        $courtName = $booking->court?->name ?? '';
        $locationName = $booking->court?->direction?->location?->name ?? '';
        $tz = $booking->court?->direction?->location?->effectiveTimezone() ?? 'Europe/Moscow';
        $startsAtText = $booking->starts_at->copy()->setTimezone($tz)->format('d.m.Y H:i');
        $bookerName = $booking->getBookerNameAttribute();

        return $this->create(
            userId: $ownerId,
            type: 'court_booking_requested',
            title: 'Новая заявка на бронь корта',
            body: "{$bookerName} хочет забронировать корт «{$courtName}» ({$locationName}) на {$startsAtText}.",
            payload: [
                'court_booking_id' => $booking->id,
                'court_id'         => $booking->court_id,
                'starts_at'        => $booking->starts_at->toIso8601String(),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    /**
     * Фаза 6: бронь оплачена онлайн — владельцу локации.
     */
    public function createCourtBookingPaidNotification(
        int $ownerId,
        \App\Models\CourtBooking $booking
    ): UserNotification {
        $courtName = $booking->court?->name ?? '';
        $locationName = $booking->court?->direction?->location?->name ?? '';
        $tz = $booking->court?->direction?->location?->effectiveTimezone() ?? 'Europe/Moscow';
        $startsAtText = $booking->starts_at->copy()->setTimezone($tz)->format('d.m.Y H:i');
        $bookerName = $booking->getBookerNameAttribute();
        $price = $booking->price_total !== null ? number_format((float) $booking->price_total, 0, ',', ' ') . ' ₽' : '';

        return $this->create(
            userId: $ownerId,
            type: 'court_booking_paid',
            title: '✅ Бронь оплачена онлайн',
            body: "{$bookerName} оплатил(а) бронь корта «{$courtName}» ({$locationName}) на {$startsAtText}" . ($price ? ": {$price}." : '.'),
            payload: [
                'court_booking_id' => $booking->id,
                'court_id'         => $booking->court_id,
                'starts_at'        => $booking->starts_at->toIso8601String(),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    /**
     * Фаза 6: бронь истекла (не оплачена за 30 минут) — арендатору.
     */
    public function createCourtBookingExpiredNotification(
        int $userId,
        \App\Models\CourtBooking $booking
    ): UserNotification {
        $courtName = $booking->court?->name ?? '';
        $locationName = $booking->court?->direction?->location?->name ?? '';
        $tz = $booking->court?->direction?->location?->effectiveTimezone() ?? 'Europe/Moscow';
        $startsAtText = $booking->starts_at->copy()->setTimezone($tz)->format('d.m.Y H:i');

        return $this->create(
            userId: $userId,
            type: 'court_booking_expired',
            title: 'Бронь истекла',
            body: "Время на оплату брони корта «{$courtName}» ({$locationName}) на {$startsAtText} истекло, бронь отменена.",
            payload: [
                'court_booking_id' => $booking->id,
                'court_id'         => $booking->court_id,
                'starts_at'        => $booking->starts_at->toIso8601String(),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    /**
     * Фаза 6: возврат по брони оформлен — арендатору.
     */
    public function createCourtBookingRefundedNotification(
        int $userId,
        \App\Models\CourtBooking $booking
    ): UserNotification {
        $courtName = $booking->court?->name ?? '';
        $locationName = $booking->court?->direction?->location?->name ?? '';
        $price = $booking->price_total !== null ? number_format((float) $booking->price_total, 0, ',', ' ') . ' ₽' : '';

        return $this->create(
            userId: $userId,
            type: 'court_booking_refunded',
            title: '↩️ Возврат оформлен',
            body: "Оформлен возврат" . ($price ? " {$price}" : '') . " за бронь корта «{$courtName}» ({$locationName}). Деньги вернутся на карту в течение нескольких дней.",
            payload: [
                'court_booking_id' => $booking->id,
                'court_id'         => $booking->court_id,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    /**
     * Фаза 6: напоминание за 24ч/2ч до брони — арендатору.
     */
    public function createCourtBookingReminderNotification(
        int $userId,
        \App\Models\CourtBooking $booking,
        int $hoursBefore
    ): UserNotification {
        $courtName = $booking->court?->name ?? '';
        $locationName = $booking->court?->direction?->location?->name ?? '';
        $tz = $booking->court?->direction?->location?->effectiveTimezone() ?? 'Europe/Moscow';
        $startsAtText = $booking->starts_at->copy()->setTimezone($tz)->format('d.m.Y H:i');
        $whenText = $hoursBefore >= 24 ? 'завтра' : 'через 2 часа';

        return $this->create(
            userId: $userId,
            type: 'court_booking_reminder',
            title: '⏰ Напоминание о брони',
            body: "Напоминаем: {$whenText} ({$startsAtText}) у вас бронь корта «{$courtName}» ({$locationName}).",
            payload: [
                'court_booking_id' => $booking->id,
                'court_id'         => $booking->court_id,
                'starts_at'        => $booking->starts_at->toIso8601String(),
                'hours_before'     => $hoursBefore,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    public function createEventCancelledByQuorumNotification(
        int $userId,
        int $eventId,
        ?int $occurrenceId,
        string $eventTitle,
        ?string $startsAtText = null,
        ?string $locationText = null,
        ?string $userName = null
    ): UserNotification {
        $userGreeting = $userName ? "Уважаем(ая)ый, {$userName}! " : '';
        $dateStr  = $startsAtText ? "📅 {$startsAtText}" : '';
        $locStr   = $locationText ? "📍 {$locationText}" : '';
        $body = "⚠️ {$userGreeting}Приносим свои извинения, но в связи с отсутствием кворума, мероприятие ℹ️ «{$eventTitle}»";
        if ($dateStr) $body .= " {$dateStr}";
        if ($locStr)  $body .= " {$locStr}";
        $body .= " не состоится! 💔 Будем Вас ждать в следующий раз!";

        return $this->create(
            userId: $userId,
            type: 'event_cancelled_quorum',
            title: 'Мероприятие отменено',
            body: $body,
            payload: [
                'event_id'      => $eventId,
                'occurrence_id' => $occurrenceId,
                'event_title'   => $eventTitle,
                'cancel_reason' => 'quorum_not_reached',
                'reason'        => 'quorum_not_reached',
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    public function createEventInviteNotification(
        int $toUserId,
        int $fromUserId,
        int $eventId,
        int $occurrenceId,
        string $eventTitle,
        string $eventUrl
    ): UserNotification {
        $fromUser  = User::query()->find($fromUserId);
        $fromName  = trim(($fromUser?->last_name ?? '') . ' ' . ($fromUser?->first_name ?? ''));
        if ($fromName === '') {
            $fromName = $fromUser?->name ?: $fromUser?->email ?: ('#' . $fromUserId);
        }

        return $this->create(
            userId: $toUserId,
            type: 'event_invite',
            title: "Приглашение на мероприятие «{$eventTitle}»",
            body: "Вас приглашает {$fromName} присоединиться к: {$eventTitle}.",
            payload: [
                'event_id'       => $eventId,
                'occurrence_id'  => $occurrenceId,
                'event_title'    => $eventTitle,
                'from_user_id'   => $fromUserId,
                'from_user_name' => $fromName,
                'button_text'    => 'Записаться',
                'button_url'     => $eventUrl,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push']
        );
    }

    /**
     * Новое публичное мероприятие появилось в городе жителя — рассылка через
     * NotifyCityAboutNewEventJob (чанкованная). Rate-limit (1/сутки на пользователя)
     * и city_id-фильтр применяются ДО вызова этого метода, на стороне job.
     */
    public function createNewEventInCityNotification(
        User $user,
        Event $event,
        EventOccurrence $occurrence,
        string $address,
        string $dateTimeStr
    ): UserNotification {
        $locale = (string) ($user->locale ?: 'ru');

        $eventUrl       = route('events.show', ['event' => $event->id, 'occurrence' => $occurrence->id]);
        $unsubscribeUrl = route('profile.settings', ['highlight' => 'city_notify']);

        $body = __('notifications.new_event_in_city_body', [
            'title'    => $event->title,
            'address'  => $address,
            'datetime' => $dateTimeStr,
        ], $locale)
            . "\n\n" . __('notifications.new_event_in_city_unsubscribe', ['url' => $unsubscribeUrl], $locale);

        return $this->create(
            userId: (int) $user->id,
            type: 'new_event_in_city',
            title: __('notifications.new_event_in_city_title', [], $locale),
            body: $body,
            payload: [
                'event_id'      => $event->id,
                'occurrence_id' => $occurrence->id,
                'button_text'   => __('notifications.btn_open_event', [], $locale),
                'button_url'    => $eventUrl,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    /**
     * Кэмп / мастер-класс — рассылка ВСЕМ пользователям с включённой настройкой «о новых мероприятиях в моём городе»,
     * независимо от города (на такие события едут из других городов). Свой тип — свой rate-limit (1/час) и шаблон.
     */
    public function createNewEventBroadcastNotification(
        User $user,
        Event $event,
        EventOccurrence $occurrence,
        string $address,
        string $dateTimeStr
    ): UserNotification {
        $locale = (string) ($user->locale ?: 'ru');
        $kind   = $event->format === 'master_class' ? 'master_class' : 'camp';

        $eventUrl       = route('events.show', ['event' => $event->id, 'occurrence' => $occurrence->id]);
        $unsubscribeUrl = route('profile.settings', ['highlight' => 'city_notify']);

        $body = __('notifications.new_event_broadcast_body', [
            'kind'     => __('notifications.new_event_broadcast_kind_' . $kind, [], $locale),
            'title'    => $event->title,
            'address'  => $address,
            'datetime' => $dateTimeStr,
        ], $locale)
            . "\n\n" . __('notifications.new_event_in_city_unsubscribe', ['url' => $unsubscribeUrl], $locale);

        return $this->create(
            userId: (int) $user->id,
            type: 'new_event_broadcast',
            title: __('notifications.new_event_broadcast_title_' . $kind, [], $locale),
            body: $body,
            payload: [
                'event_id'      => $event->id,
                'occurrence_id' => $occurrence->id,
                'button_text'   => __('notifications.btn_open_event', [], $locale),
                'button_url'    => $eventUrl,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    public function markAsRead(int $notificationId, int $userId): void
    {
        $notification = UserNotification::query()
            ->where('id', $notificationId)
            ->where('user_id', $userId)
            ->first();

        if (!$notification) {
            throw new DomainException('Уведомление не найдено.');
        }

        if (!$notification->read_at) {
            $notification->read_at = now();
            $notification->save();
        }
    }

    public function markGroupInviteNotificationsAsRead(int $userId, int $inviteId): int
    {
        return UserNotification::query()
            ->where('user_id', $userId)
            ->where('type', 'group_invite')
            ->whereRaw("(payload->>'invite_id')::int = ?", [$inviteId])
            ->whereNull('read_at')
            ->update([
                'read_at'    => now(),
                'updated_at' => now(),
            ]);
    }

    public function markAllAsRead(int $userId): int
    {
        return UserNotification::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->update([
                'read_at'    => now(),
                'updated_at' => now(),
            ]);
    }

    public function unreadCount(int $userId): int
    {
        return UserNotification::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->count();
    }

    public function delete(int $notificationId, int $userId): void
    {
        $notification = UserNotification::where('id', $notificationId)
            ->where('user_id', $userId)
            ->first();

        if (!$notification) {
            throw new DomainException('Уведомление не найдено.');
        }

        $notification->delete();
    }

    // -------------------------------------------------------------------------
    // Private
    // -------------------------------------------------------------------------

    /**
     * Выбранный организатором канал/группа для уведомлений о записях игроков (Telegram/MAX, подтверждённый, свой).
     * null — не выбран или устарел (канал удалён/не подтверждён) → работаем как раньше, личными сообщениями.
     */
    public function registrationChannelFor(User $user): ?\App\Models\UserNotificationChannel
    {
        $id = (int) ($user->registration_notify_channel_id ?? 0);
        if ($id <= 0) {
            return null;
        }
        return \App\Models\UserNotificationChannel::query()
            ->where('id', $id)
            ->where('user_id', $user->id)
            ->where('is_verified', true)
            ->whereIn('platform', ['telegram', 'max'])
            ->first();
    }

    /** Подросток хочет записаться на ВЗРОСЛОЕ мероприятие — организатору и помощникам (кнопка «Открыть список»). */
    public function createMinorAccessRequestedNotification(int $deciderId, User $teen, Event $event, string $direction): UserNotification
    {
        $age = \App\Services\MinorsAccessService::ageAt($teen, $event->starts_at ? \Illuminate\Support\Carbon::parse($event->starts_at, 'UTC') : null) ?? 0;
        $name = trim(($teen->first_name ?? '') . ' ' . ($teen->last_name ?? '')) ?: ($teen->name ?? ('#' . $teen->id));
        $lvl = (int) ($teen->{($direction === 'beach' ? 'beach' : 'classic') . '_level'} ?? 0);
        $levelText = $lvl ? level_name($lvl, level_terminology_scope_for_user($teen)) : '—';
        $levelRating = level_rating_text($teen, $direction === 'beach' ? 'beach' : 'classic', false);
        if ($levelRating !== '') {
            $levelText .= ' · ' . $levelRating;
        }

        return $this->create(
            userId: $deciderId,
            type: 'minor_access_requested',
            title: __('levelscheme.minor_notify_title', [], 'ru'),
            body: __('levelscheme.minor_notify_body', [
                'name' => $name,
                'age' => trans_choice('levelscheme.minor_age', $age, ['n' => $age], 'ru'),
                'title' => (string) $event->title,
                'level' => $levelText,
                'dir' => __('levelscheme.dir_' . ($direction === 'beach' ? 'beach' : 'classic') . '_short', [], 'ru'),
            ], 'ru'),
            payload: [
                'event_id' => (int) $event->id,
                'user_id' => (int) $teen->id,
                'button_text' => __('levelscheme.minor_notify_button', [], 'ru'),
                'button_url' => route('org.minors'),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    /** Организатору: подросток с неподтверждённым уровнем не смог записаться (отказ «ждёт подтверждения»). */
    public function createMinorLevelPendingNotification(int $deciderId, User $teen, Event $event, string $direction): UserNotification
    {
        $d = $direction === 'beach' ? 'beach' : 'classic';
        $age = \App\Services\MinorsAccessService::ageAt($teen) ?? 0;
        $name = trim(($teen->first_name ?? '') . ' ' . ($teen->last_name ?? '')) ?: ($teen->name ?? ('#' . $teen->id));
        $lvl = (int) ($teen->{$d . '_level'} ?? 0);
        $levelText = $lvl ? level_name($lvl, level_terminology_scope_for_user($teen)) : '—';
        $levelRating = level_rating_text($teen, $d, false);
        if ($levelRating !== '') {
            $levelText .= ' · ' . $levelRating;
        }

        return $this->create(
            userId: $deciderId,
            type: 'minor_level_pending',
            title: __('levelscheme.minor_level_notify_title', [], 'ru'),
            body: __('levelscheme.minor_level_notify_body', [
                'name' => $name,
                'age' => trans_choice('levelscheme.minor_age', $age, ['n' => $age], 'ru'),
                'title' => (string) $event->title,
                'level' => $levelText,
                'dir' => __('levelscheme.dir_' . $d . '_short', [], 'ru'),
            ], 'ru'),
            payload: [
                'event_id' => (int) $event->id,
                'user_id' => (int) $teen->id,
                'button_text' => __('levelscheme.minor_notify_button', [], 'ru'),
                'button_url' => route('org.minors'),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    /** Решение организатора — подростку: «одобрил — можете записываться» / «не одобрил». */
    public function createMinorAccessDecisionNotification(\App\Models\OrganizerMinorApproval $approval, bool $approved): UserNotification
    {
        $org = User::query()->find($approval->organizer_id);
        $orgName = trim(($org->first_name ?? '') . ' ' . ($org->last_name ?? '')) ?: ($org->name ?? 'Организатор');
        $event = $approval->requested_event_id ? Event::query()->find($approval->requested_event_id) : null;
        $key = $approved ? 'ok' : 'no';

        return $this->create(
            userId: (int) $approval->user_id,
            type: 'minor_access_decision',
            title: __('levelscheme.minor_decision_' . $key . '_title', [], 'ru'),
            body: __('levelscheme.minor_decision_' . $key . '_body', ['org' => $orgName], 'ru'),
            payload: array_filter([
                'event_id' => $event?->id,
                'button_text' => $approved && $event ? 'К мероприятию' : null,
                'button_url' => $approved && $event ? url('/events/' . $event->id) : null,
            ]),
            channels: ['in_app', 'telegram', 'vk', 'max']
        );
    }

    /** Каналы доставки уведомлений организатору о записях: канал/группа вместо личных (или вместе с ними). */
    public function organizerRegistrationChannels(int $userId): array
    {
        $personal = ['in_app', 'telegram', 'vk', 'max'];
        $user = User::query()->find($userId);
        if (!$user || !$this->registrationChannelFor($user)) {
            return $personal;
        }
        return $user->registration_notify_also_dm ? array_merge($personal, ['group']) : ['in_app', 'group'];
    }

    private function normalizeChannels(array $channels, User $user): array
    {
        $channels = collect($channels)
            ->map(fn ($v) => (string) $v)
            ->filter(fn ($v) => in_array($v, ['in_app', 'telegram', 'vk', 'max', 'push', 'group'], true))
            ->unique()
            ->values();

        $result = [];

        foreach ($channels as $channel) {
            // telegram_notify_chat_id — сохраняется только после /start notify_<token> у бота,
            // а не telegram_id (OAuth-логин). Раньше гейт проверял telegram_id — бот пытался
            // писать первым тем, кто никогда не открывал с ним чат, Telegram отвечал
            // "chat not found"/"bot can't initiate conversation" (баг, не отказ канала).
            if ($channel === 'telegram' && (empty($user->telegram_notify_chat_id) || !$user->telegram_notifications_enabled)) {
                continue;
            }
            // vk_notify_user_id — сохраняется при привязке VK-бота, а не vk_id (OAuth)
            if ($channel === 'vk' && (empty($user->vk_notify_user_id) || !$user->vk_notifications_enabled)) {
                continue;
            }
            // max_notifications_enabled существовал и раньше, но нигде не читался как гейт —
            // отправка шла независимо от флага. Теперь подключён по-настоящему.
            if ($channel === 'max' && (empty($user->max_chat_id) || !$user->max_notifications_enabled)) {
                continue;
            }
            if ($channel === 'group' && !$this->registrationChannelFor($user)) {
                continue;
            }
            if ($channel === 'push') {
                $hasPushTokens = \App\Models\DeviceToken::where('user_id', $user->id)
                    ->where('is_active', true)
                    ->whereIn('platform', ['ios', 'android'])
                    ->exists();
                if (!$hasPushTokens) {
                    continue;
                }
            }
            $result[] = $channel;
        }

        if (!in_array('in_app', $result, true)) {
            array_unshift($result, 'in_app');
        }

        return array_values(array_unique($result));
    }

    private function makeDedupeKey(int $notificationId, string $channel, string $type): string
    {
        return 'user_notification:' . $notificationId . ':' . $channel . ':' . $type;
    }

    private function resolveRenderedContent(
        string $type,
        User $user,
        array $payload,
        string $fallbackTitle,
        ?string $fallbackBody
    ): array {
        $event = !empty($payload['event_id'])
            ? Event::query()->with(['location.city', 'organizer'])->find((int) $payload['event_id'])
            : null;

        $occurrence = !empty($payload['occurrence_id'])
            ? EventOccurrence::query()->with(['event.location.city', 'event.organizer'])->find((int) $payload['occurrence_id'])
            : null;

        $registration = $this->findRegistration(
            userId: (int) $user->id,
            eventId: !empty($payload['event_id']) ? (int) $payload['event_id'] : null,
            occurrenceId: !empty($payload['occurrence_id']) ? (int) $payload['occurrence_id'] : null
        );

        $templateData = $this->templateDataBuilder->build(
            user: $user,
            event: $event,
            occurrence: $occurrence,
            registration: $registration,
            extra: $payload
        );

        $template = $this->templateService->findActiveTemplate($type, null);

        if (!$template) {
            return [
                'title'         => $this->templateRenderer->render($fallbackTitle, $templateData) ?? $fallbackTitle,
                'body'          => $this->buildEnrichedBody($type, $fallbackBody, $templateData),
                'image_url'     => $payload['image_url'] ?? null,
                'button_text'   => $payload['button_text'] ?? null,
                'button_url'    => $payload['button_url'] ?? null,
                'template_data' => $templateData,  // ← структурированные данные для Sender-а
            ];
        }

        return [
            'title'         => $this->templateRenderer->render($template->title_template ?: $fallbackTitle, $templateData) ?? $fallbackTitle,
            'body'          => $this->templateRenderer->render($template->body_template ?: $fallbackBody, $templateData),
            'image_url'     => $this->templateRenderer->render($template->image_url ?? ($payload['image_url'] ?? null), $templateData),
            'button_text'   => $this->templateRenderer->render($template->button_text ?? ($payload['button_text'] ?? null), $templateData),
            'button_url'    => $this->templateRenderer->render($template->button_url_template ?? ($payload['button_url'] ?? null), $templateData),
            'template_data' => $templateData,  // ← структурированные данные для Sender-а
        ];
    }

    private function buildEnrichedBody(string $type, ?string $fallbackBody, array $data): ?string
    {
        $base = $this->templateRenderer->render($fallbackBody, $data);

        $enrichedTypes = ['registration_created', 'event_reminder', 'event_cancelled', 'event_cancelled_quorum'];
        if (!in_array($type, $enrichedTypes, true)) {
            return $base;
        }

        $lines = ($base !== null && trim($base) !== '') ? [trim($base)] : [];

        $location = trim((string) ($data['location_full'] ?? $data['location_address'] ?? ''));
        if ($location !== '') {
            $lines[] = '📍 ' . $location;
        }

        if ($type === 'registration_created') {
            $positionName = trim((string) ($data['registration_position_name'] ?? ''));
            if ($positionName !== '') {
                $lines[] = '🏐 Позиция: ' . $positionName;
            }
        }

        return $lines ? implode("\n", $lines) : null;
    }

    private function findRegistration(int $userId, ?int $eventId = null, ?int $occurrenceId = null): ?EventRegistration
    {
        // Без event_id — не ищем: иначе вернётся случайная регистрация,
        // и её дата/адрес попадут в уведомления, не связанные с конкретным событием.
        if (!$eventId && !$occurrenceId) {
            return null;
        }

        $q = EventRegistration::query()->where('user_id', $userId);

        if ($eventId) {
            $q->where('event_id', $eventId);
        }

        if ($occurrenceId) {
            $q->where('occurrence_id', $occurrenceId);
        }

        return $q->latest('id')->first();
    }

    public function createUserLevelVotedNotification(int $userId, string $profileUrl): void
    {
        try {
            $this->create(
                userId: $userId,
                type: 'user_level_voted',
                title: 'Вам поставили оценку уровня!',
                body: null,
                payload: ['profile_url' => $profileUrl],
                channels: ['in_app', 'telegram', 'vk', 'max', 'push'],
            );
        } catch (\Throwable $e) {
            \Log::warning('user_level_voted notification failed: ' . $e->getMessage());
        }
    }

    public function createUserPlayLikedNotification(int $userId, string $profileUrl): void
    {
        try {
            $this->create(
                userId: $userId,
                type: 'user_play_liked',
                title: 'Кому-то нравится с вами играть!',
                body: null,
                payload: ['profile_url' => $profileUrl],
                channels: ['in_app', 'telegram', 'vk', 'max', 'push'],
            );
        } catch (\Throwable $e) {
            \Log::warning('user_play_liked notification failed: ' . $e->getMessage());
        }
    }

    // -------------------------------------------------------------------------
    // Локации: организатор создал новую локацию — админу дозаполнить
    // -------------------------------------------------------------------------
    public function createLocationCreatedByOrganizerNotification(User $admin, \App\Models\Location $location, User $creator): void
    {
        $editUrl = route('admin.locations.edit', $location);
        $city    = trim((string) ($location->city?->name ?? ''));
        $who     = trim(($creator->last_name ?? '') . ' ' . ($creator->first_name ?? '')) ?: ('#' . $creator->id);

        $body = "📍 «{$location->name}»" . ($city !== '' ? " ({$city})" : '') . "\n"
              . ($location->address ? "🏠 {$location->address}\n" : '')
              . ($location->lat !== null ? "🗺 {$location->lat}, {$location->lng}\n" : "🗺 координаты не указаны\n")
              . "👤 Создал организатор: {$who}\n"
              . "✏️ Дозаполнить: {$editUrl}";

        $this->create(
            userId:   $admin->id,
            type:     'location_created_by_organizer',
            title:    '📍 Новая локация от организатора',
            body:     $body,
            payload:  [
                'location_id' => $location->id,
                'button_text' => 'Открыть локацию',
                'button_url'  => $editUrl,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push'],
        );
    }

    // -------------------------------------------------------------------------
    // Рекламные мероприятия: уведомление администратору
    // -------------------------------------------------------------------------
    public function createAdPaymentPendingNotification(User $admin, Event $event, User $organizer): void
    {
        $eventUrl   = route('events.show', $event);
        $confirmUrl = route('admin.events.ad.confirm', $event);
        $rejectUrl  = route('admin.events.ad.reject', $event);

        $title = '💰 Запрос на подтверждение оплаты';
        $body  = "📌 «{$event->title}»\n"
               . "👤 {$organizer->last_name} {$organizer->first_name}\n"
               . "💵 {$event->ad_price_rub} ₽\n"
               . "✅ Подтвердить: {$confirmUrl}\n"
               . "❌ Отклонить: {$rejectUrl}";

        $this->create(
            userId:   $admin->id,
            type:     'ad_event_payment_pending',
            title:    $title,
            body:     $body,
            payload:  [
                'event_id'    => $event->id,
                'button_text' => 'Открыть мероприятие',
                'button_url'  => $eventUrl,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max'],
        );
    }

    // -------------------------------------------------------------------------
    // Premium / Организатор PRO: уведомление администратору о платеже
    // -------------------------------------------------------------------------
    public function createPremiumPaymentPendingNotification(User $admin, \App\Models\Payment $payment, User $player): void
    {
        $confirmUrl = route('admin.subscriptions.premium_confirm', $payment);
        $amount     = number_format($payment->amount_minor / 100, 0, '.', ' ');

        $title = '💳 Premium ожидает подтверждения';
        $body  = "👤 {$player->last_name} {$player->first_name}\n"
               . "💵 {$amount} ₽\n"
               . "✅ Подтвердить: {$confirmUrl}";

        $this->create(
            userId:   $admin->id,
            type:     'premium_payment_pending',
            title:    $title,
            body:     $body,
            payload:  [
                'payment_id'  => $payment->id,
                'button_text' => 'Подтвердить оплату',
                'button_url'  => $confirmUrl,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max'],
        );
    }

    public function createPremiumActivatedNotification(int $userId, \App\Models\PremiumSubscription $subscription): UserNotification
    {
        $expiresAtText = $subscription->expires_at->format('d.m.Y');

        return $this->create(
            userId: $userId,
            type:   'premium_activated',
            title:  '🎉 Premium активирован',
            body:   "Premium активирован до {$expiresAtText}.",
            payload: [
                'subscription_id' => $subscription->id,
                'expires_at'      => $subscription->expires_at->toIso8601String(),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max'],
        );
    }

    /** Игроку: Premium скоро закончится (за $days дней: 30 / 7 / 1). */
    public function createPremiumExpiringNotification(User $player, \App\Models\PremiumSubscription $subscription, int $days, int $followsCount = 0, int $autoBookingsCount = 0): void
    {
        $left = $days === 1 ? '1 день' : "{$days} дней";
        $date = $subscription->expires_at->format('d.m.Y');

        $body = "До окончания Premium осталось {$left} (до {$date}).";
        if ($followsCount > 0 || $autoBookingsCount > 0) {
            $body .= "\nПосле окончания будут сняты подписки на игроков и автозаписи на мероприятия.";
        }
        $body .= "\nПродлите подписку, чтобы сохранить возможности Premium и остаток дней.";

        $this->create(
            userId:   $player->id,
            type:     'premium_expiring',
            title:    '⭐ Premium скоро закончится',
            body:     $body,
            payload:  [
                'subscription_id' => $subscription->id,
                'days_left'       => $days,
                'button_text'     => 'Продлить Premium',
                'button_url'      => route('premium.index'),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max'],
        );
    }

    /** Игроку: Premium закончился; $followsRemoved/$autoBookingsRemoved — сколько подписок и автозаписей снято. */
    public function createPremiumExpiredNotification(User $player, \App\Models\PremiumSubscription $subscription, int $followsRemoved = 0, int $autoBookingsRemoved = 0): void
    {
        $body = 'Подписка Premium закончилась.';
        $removed = [];
        if ($followsRemoved > 0) {
            $removed[] = "подписки на игроков ({$followsRemoved})";
        }
        if ($autoBookingsRemoved > 0) {
            $removed[] = "автозаписи на мероприятия ({$autoBookingsRemoved})";
        }
        if ($removed) {
            $body .= "\nСняты: " . implode(' и ', $removed) . ' — эти возможности доступны только с активным Premium.';
        }
        $body .= "\nПродлите подписку — возможности Premium снова станут доступны (снятые подписки и автозаписи придётся создать заново).";

        $this->create(
            userId:   $player->id,
            type:     'premium_expired',
            title:    '⭐ Premium закончился',
            body:     $body,
            payload:  [
                'subscription_id' => $subscription->id,
                'button_text'     => 'Продлить Premium',
                'button_url'      => route('premium.index'),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max'],
        );
    }

    public function createSubscriptionLowVisitsNotification(\App\Models\Subscription $subscription): UserNotification
    {
        $templateName = $subscription->template->name ?? 'Абонемент';
        $school = \App\Models\VolleyballSchool::where('organizer_id', $subscription->organizer_id)->first();
        $schoolUrl = $school ? route('volleyball_school.show', $school->slug) : route('volleyball_school.index');

        return $this->create(
            userId:  $subscription->user_id,
            type:    'subscription_low_visits',
            title:   '⚠️ Абонемент скоро закончится',
            body:    "У абонемента «{$templateName}» остался последний визит.\n"
                   . "Перейдите на страницу школы и купите новый абонемент, чтобы продолжить заниматься без перерыва.",
            payload: [
                'subscription_id' => $subscription->id,
                'button_text'     => 'Страница школы',
                'button_url'      => $schoolUrl,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max'],
        );
    }

    /** Организатору: подписка Pro скоро закончится (за $days дней: 30 / 7 / 1). */
    public function createOrganizerProExpiringNotification(User $organizer, \App\Models\OrganizerSubscription $subscription, int $days): void
    {
        $left = match (true) {
            $days === 1 => '1 день',
            default     => "{$days} дней",
        };
        $date = $subscription->expires_at->format('d.m.Y');

        $this->create(
            userId:   $organizer->id,
            type:     'organizer_pro_expiring',
            title:    '⭐ Организатор Pro скоро закончится',
            body:     "До окончания подписки осталось {$left} (до {$date}).\n"
                    . "Продлите её, чтобы сохранить личного бота и виджет на сайте.",
            payload:  [
                'subscription_id' => $subscription->id,
                'days_left'       => $days,
                'button_text'     => 'Продлить Организатор Pro',
                'button_url'      => route('organizer_pro.index'),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max'],
        );
    }

    /** Организатору: подписка Pro закончилась. */
    public function createOrganizerProExpiredNotification(User $organizer, \App\Models\OrganizerSubscription $subscription): void
    {
        $this->create(
            userId:   $organizer->id,
            type:     'organizer_pro_expired',
            title:    '⭐ Организатор Pro закончился',
            body:     "Подписка закончилась. Анонсы теперь отправляет системный бот сервиса, "
                    . "а виджет на сайте показывает сообщение о неактивной подписке.\n"
                    . "Продлите подписку — личный бот и виджет заработают снова.",
            payload:  [
                'subscription_id' => $subscription->id,
                'button_text'     => 'Продлить Организатор Pro',
                'button_url'      => route('organizer_pro.index'),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max'],
        );
    }

    /** Админу: организатор отметил оплату Pro — нужна проверка и подтверждение. */
    public function createOrganizerProPaymentPendingNotification(User $admin, \App\Models\Payment $payment, User $organizer, \App\Models\OrganizerSubscription $subscription): void
    {
        $confirmUrl = route('admin.subscriptions.pro_confirm', $payment);
        $amount     = number_format($payment->amount_minor / 100, 0, '.', ' ');
        $plan       = \App\Models\OrganizerSubscription::planLabel($subscription->plan);

        $this->create(
            userId:   $admin->id,
            type:     'organizer_pro_payment_pending',
            title:    '💳 Организатор Pro ожидает подтверждения',
            body:     "👤 {$organizer->last_name} {$organizer->first_name}\n"
                    . "📦 {$plan}\n"
                    . "💵 {$amount} ₽\n"
                    . "✅ Подтвердить: {$confirmUrl}",
            payload:  [
                'payment_id'  => $payment->id,
                'button_text' => 'Подтвердить оплату',
                'button_url'  => $confirmUrl,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max'],
        );
    }

    /** Организатору: оплата подтверждена, Pro активен. */
    public function createOrganizerProPaidNotification(User $organizer, \App\Models\OrganizerSubscription $subscription): void
    {
        $date = $subscription->expires_at->format('d.m.Y');

        $this->create(
            userId:   $organizer->id,
            type:     'organizer_pro_paid_activated',
            title:    '⭐ Организатор Pro активирован',
            body:     "Оплата подтверждена. Организатор Pro действует до {$date}.",
            payload:  [
                'subscription_id' => $subscription->id,
                'expires_at'      => $subscription->expires_at->toIso8601String(),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max'],
        );
    }

    public function createOrganizerProActivatedNotification(User $admin, \App\Models\OrganizerSubscription $subscription, User $organizer): void
    {
        $amount = number_format((float) $subscription->amount_rub, 0, '.', ' ');
        $plan   = \App\Models\OrganizerSubscription::planLabel($subscription->plan);

        $title = '👑 PRO активирован';
        $body  = "👤 {$organizer->last_name} {$organizer->first_name}\n"
               . "📦 {$plan}\n"
               . "💵 {$amount} ₽";

        $this->create(
            userId:   $admin->id,
            type:     'organizer_pro_activated',
            title:    $title,
            body:     $body,
            payload:  [
                'subscription_id' => $subscription->id,
            ],
            channels: ['in_app', 'telegram', 'vk', 'max'],
        );
    }

}
