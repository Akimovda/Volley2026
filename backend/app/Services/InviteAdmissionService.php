<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Допуск по приглашению: приглашение организатора/помощника/тренера с grants_admission даёт игроку право записаться
 * в обход диапазона рейтинга — только ему, только на эту occurrence и только до её начала.
 * Пол, возраст, личные данные, отсутствие рейтинга и правила подростков (MinorsAccess) не обходятся.
 */
class InviteAdmissionService
{
    /** @var array<string,bool> */
    private static array $cache = [];

    public static function has(?User $user, ?EventOccurrence $occ): bool
    {
        if (!$user || !$occ || !$occ->starts_at || $occ->starts_at->isPast()) {
            return false;
        }
        $key = $user->id . ':' . $occ->id;
        if (!array_key_exists($key, self::$cache)) {
            self::$cache[$key] = DB::table('event_invites')->where('occurrence_id', $occ->id)->where('to_user_id', $user->id)
                ->where('grants_admission', true)->exists();
        }

        return self::$cache[$key];
    }

    /** Есть допуск хотя бы на одну будущую игру этого мероприятия (профиль/требования на уровне мероприятия). */
    public static function hasForEvent(?User $user, ?Event $event): bool
    {
        if (!$user || !$event) {
            return false;
        }

        return DB::table('event_invites as i')->join('event_occurrences as o', 'o.id', '=', 'i.occurrence_id')
            ->where('i.event_id', $event->id)->where('i.to_user_id', $user->id)->where('i.grants_admission', true)
            ->where('o.starts_at', '>', now())->exists();
    }

    /** Сбросить кэш (тесты, долгоживущие процессы). */
    public static function flush(): void
    {
        self::$cache = [];
    }

    /**
     * Запись игрока прошла по допуску приглашения — отметка в журнале (как ручное добавление в обход диапазона,
     * источник invite): игрок не попадает в «Ждут решения», рейтинг не подтверждается.
     */
    public static function auditRegistration(User $user, EventOccurrence $occ, ?int $registrationId = null): void
    {
        if (!self::has($user, $occ) || !\App\Support\SchemaCache::hasTable('event_registration_logs')) {
            return;
        }
        $invite = DB::table('event_invites')->where('occurrence_id', $occ->id)->where('to_user_id', $user->id)->where('grants_admission', true)->first();
        $regId = $registrationId ?: DB::table('event_registrations')->where('occurrence_id', $occ->id)->where('user_id', $user->id)->whereNull('cancelled_at')->orderByDesc('id')->value('id');
        if (!$invite || !$regId) {
            return;
        }
        $exists = DB::table('event_registration_logs')->where('registration_id', $regId)->where('action', 'manual_range_override')->exists();
        if ($exists) {
            return;
        }
        DB::table('event_registration_logs')->insert([
            'registration_id' => (int) $regId, 'event_id' => (int) $occ->event_id, 'occurrence_id' => (int) $occ->id,
            'user_id' => (int) $user->id, 'actor_id' => (int) $invite->from_user_id, 'action' => 'manual_range_override', 'created_at' => now(),
            'meta' => json_encode(['source' => 'invite', 'invite_id' => (int) $invite->id, 'inviter_id' => (int) $invite->from_user_id]),
        ]);
    }
}
