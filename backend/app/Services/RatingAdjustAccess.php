<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Кто может править/подтверждать рейтинг (уровень) другого игрока.
 *  - админ — без ограничений (в том числе себе);
 *  - организатор — только с флагом users.can_adjust_rating (выдаёт админ);
 *  - помощник — только если флаг есть у его организатора (organizer_staff);
 *  - себя — нельзя никому, кроме админа;
 *  - цель — игрок, который за последние N месяцев был на мероприятиях этого организатора (запись не отменена),
 *    либо подросток, запросивший одобрение/попытавшийся записаться к нему, либо «пустышка», созданная им.
 */
class RatingAdjustAccess
{
    public const MONTHS = 6;

    /** Организаторы с правом, от имени которых actor может править: он сам (с флагом) + организаторы с флагом, у которых он помощник. */
    public static function organizerIds(User $actor): array
    {
        $ids = [];
        if ($actor->isOrganizer() && $actor->can_adjust_rating) {
            $ids[] = (int) $actor->id;
        }
        $staffOf = DB::table('organizer_staff as s')
            ->join('users as u', 'u.id', '=', 's.organizer_id')
            ->where('s.staff_user_id', $actor->id)
            ->where('u.can_adjust_rating', true)
            ->whereNull('u.deleted_at')
            ->pluck('s.organizer_id');
        foreach ($staffOf as $id) {
            $ids[] = (int) $id;
        }

        return array_values(array_unique($ids));
    }

    /** Есть ли у пользователя право вообще (для меню/кнопок без конкретной цели) или применительно к цели. */
    public static function can(?User $actor, ?User $target = null): bool
    {
        if (!$actor) {
            return false;
        }
        if ($actor->isAdmin()) {
            return true;
        }
        if ($target && (int) $target->id === (int) $actor->id) {
            return false;
        }
        // «пустышка» (аккаунт без входа), созданная самим организатором, — его собственный участник: правит как раньше
        if ($target && $target->isPlaceholderManagedBy($actor)) {
            return true;
        }
        $orgIds = self::organizerIds($actor);
        if (!$orgIds) {
            return false;
        }
        if (!$target) {
            return true;
        }

        return self::isConnected($orgIds, (int) $target->id);
    }

    public static function isConnected(array $orgIds, int $userId): bool
    {
        $since = now('UTC')->subMonths(self::MONTHS);

        $reg = DB::table('event_registrations as er')
            ->join('events as e', 'e.id', '=', 'er.event_id')
            ->leftJoin('event_occurrences as o', 'o.id', '=', 'er.occurrence_id')
            ->where('er.user_id', $userId)
            ->whereIn('e.organizer_id', $orgIds)
            ->where(fn ($w) => $w->whereNull('er.is_cancelled')->orWhere('er.is_cancelled', false))
            ->whereNull('er.cancelled_at')
            ->where(fn ($w) => $w->whereNull('er.status')->orWhere('er.status', '!=', 'cancelled'))
            ->whereRaw('COALESCE(o.starts_at, e.starts_at) >= ?', [$since])
            ->exists();
        if ($reg) {
            return true;
        }

        return DB::table('organizer_minor_approvals')->where('user_id', $userId)->whereIn('organizer_id', $orgIds)->exists()
            || DB::table('organizer_minor_level_asks')->where('user_id', $userId)->whereIn('organizer_id', $orgIds)->where('created_at', '>=', $since)->exists();
    }
}
