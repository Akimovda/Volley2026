<?php

namespace App\Jobs;

use App\Models\EventOccurrence;
use App\Models\User;
use App\Services\UserNotificationService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotifyOrganizerRegistrationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 30;

    public ?int $bookedSnapshot = null;

    public function __construct(
        public readonly int $occurrenceId,
        public readonly int $playerId,
        public readonly string $type, // 'registered' | 'cancelled' | 'org_registered' | 'org_cancelled' | 'org_deleted'
        public readonly ?int $actorId = null,
        public readonly ?string $position = null,
    ) {
        // Снимок числа записанных на момент события (постановки в очередь): воркер может
        // выполнить джоб через несколько секунд, когда уже записался следующий игрок,
        // и тогда в двух подряд уведомлениях стояла бы одна и та же цифра.
        try {
            $this->bookedSnapshot = self::countBooked($occurrenceId);
        } catch (\Throwable $e) {
            $this->bookedSnapshot = null;
        }
    }

    public function handle(UserNotificationService $notificationService): void
    {
        $occurrence = EventOccurrence::with(['event.organizer', 'event.location.city', 'event.gameSettings'])->find($this->occurrenceId);

        if (!$occurrence) {
            return;
        }

        $player = User::find($this->playerId);

        if (!$player) {
            return;
        }

        $isOrgAction = str_starts_with($this->type, 'org_');

        if ($isOrgAction) {
            if (!$this->actorId) {
                return;
            }
            $actor = User::find($this->actorId);
            if (!$actor || !$actor->notify_player_registrations) {
                return;
            }
            [$notifyUserId, $notificationType, $fallbackTitle] = match ($this->type) {
                'org_registered' => [(int) $actor->id, 'organizer_registered_player', 'Вы записали'],
                'org_cancelled'  => [(int) $actor->id, 'organizer_cancelled_player',  'Вы отменили запись'],
                default          => [(int) $actor->id, 'organizer_deleted_player',    'Вы удалили запись'],
            };
        } else {
            $organizer = $occurrence->event?->organizer;
            if (!$organizer) {
                return;
            }
            [$notificationType, $fallbackTitle] = match ($this->type) {
                'registered'  => ['organizer_player_registered',  'Регистрация подтверждена'],
                'auto_booked' => ['organizer_player_auto_booked', 'Авто-запись из листа ожидания'],
                default       => ['organizer_player_cancelled',   'Бронь отменена'],
            };
        }

        $recipientIds = $isOrgAction
            ? [$notifyUserId]
            : self::organizerAndStaffRecipients((int) $organizer->id, (int) $player->id);

        if (!$recipientIds) {
            return;
        }

        $payload = array_merge(
            ['event_id' => (int) $occurrence->event->id, 'occurrence_id' => (int) $occurrence->id],
            $this->buildExtra($occurrence, $player)
        );

        foreach ($recipientIds as $recipientId) {
            try {
                $notificationService->create(
                    userId:   $recipientId,
                    type:     $notificationType,
                    title:    $fallbackTitle,
                    body:     null,
                    payload:  $payload,
                    channels: $notificationService->organizerRegistrationChannels($recipientId),
                );
            } catch (\Throwable $e) {
                Log::warning('NotifyOrganizerRegistrationJob: create failed', [
                    'occurrence_id' => $this->occurrenceId,
                    'player_id'     => $this->playerId,
                    'recipient_id'  => $recipientId,
                    'type'          => $this->type,
                    'error'         => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Организатор мероприятия + его помощники (organizer_staff); у каждого свой флаг notify_player_registrations.
     * Сам записавшийся игрок не получает уведомление о собственной записи.
     *
     * @return int[]
     */
    public static function organizerAndStaffRecipients(int $organizerId, int $playerId): array
    {
        $staffIds = DB::table('organizer_staff')
            ->where('organizer_id', $organizerId)
            ->pluck('staff_user_id')
            ->all();

        $ids = array_values(array_unique(array_map('intval', array_merge([$organizerId], $staffIds))));

        return User::whereIn('id', $ids)
            ->where('id', '!=', $playerId)
            ->where('notify_player_registrations', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private static function countBooked(int $occurrenceId): int
    {
        return (int) DB::table('event_registrations')
            ->where('occurrence_id', $occurrenceId)
            ->whereNull('cancelled_at')
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'confirmed'))
            ->count();
    }

    private function buildExtra(EventOccurrence $occurrence, User $player): array
    {
        $event = $occurrence->event;

        $playerName = trim(implode(' ', array_filter([
            $player->last_name,
            $player->first_name,
            $player->patronymic,
        ]))) ?: ((string) ($player->name ?? ''));

        $positionCode = $this->position ?? DB::table('event_registrations')
            ->where('user_id', $player->id)
            ->where('occurrence_id', $occurrence->id)
            ->whereNull('cancelled_at')
            ->value('position');
        $playerPosition = $this->registrationStatusLabel(is_string($positionCode) ? $positionCode : null);

        $booked = $this->bookedSnapshot ?? self::countBooked((int) $occurrence->id);
        // Ёмкость даты (с учётом авто увеличения кворума); не расширена — max_players даты ?? мероприятия, как раньше
        $maxPlayers = app(\App\Services\OccurrenceLimitService::class)->maxPlayers($occurrence);
        $reserveMax = (int) ($event->gameSettings?->reserve_players_max ?? 0);
        $totalMax   = $maxPlayers + $reserveMax;
        $available  = $totalMax > 0 ? max(0, $totalMax - $booked) : 0;

        $tz = $occurrence->timezone ?: ($event->timezone ?: 'UTC');
        $starts = Carbon::parse($occurrence->starts_at, 'UTC')->setTimezone($tz);
        $durationSec = $occurrence->duration_sec ?? $event->duration_sec ?? null;
        $ends = $durationSec ? $starts->copy()->addSeconds((int) $durationSec) : null;

        Carbon::setLocale('ru');
        $eventDate = mb_ucfirst($starts->translatedFormat('l')) . ', ' . $starts->translatedFormat('j F');
        $eventTime = $starts->format('H:i') . ($ends ? ' - ' . $ends->format('H:i') : '');

        $extra = [
            'player_name'     => $playerName,
            'player_phone'    => (string) ($player->phone ?? ''),
            'player_position' => $playerPosition,
            'booked_count'    => (string) $booked,
            'available_count' => (string) $available,
            'event_date'      => $eventDate,
            'event_time'      => $eventTime,
        ];
        // Кнопка «Профиль игрока» — только у «новой записи», не у отмены и не у действий организатора.
        if ($this->type === 'registered') {
            $extra['player_id'] = (int) $player->id;
            $extra['player_profile_url'] = $this->playerProfileUrl($player);
        }

        return $extra;
    }

    /** Статус записи по-русски. Неизвестное значение не подменяем — иначе пропадёт новый код. */
    private function registrationStatusLabel(?string $code): string
    {
        $code = strtolower(trim((string) $code));
        if ($code === '') {
            return '';
        }
        $key = 'notifications.reg_status.' . $code;
        $label = __($key, [], 'ru');

        return $label !== $key ? $label : $code;
    }

    private function playerProfileUrl(User $player): string
    {
        try {
            $url = route('users.show', ['user' => $player->id]);
        } catch (\Throwable) {
            $url = rtrim((string) config('app.url'), '/') . '/user/' . $player->id;
        }
        if (str_starts_with($url, 'http://') && str_contains($url, 'volleyplay.club')) {
            $url = 'https://' . substr($url, 7);
        }

        return $url;
    }
}
