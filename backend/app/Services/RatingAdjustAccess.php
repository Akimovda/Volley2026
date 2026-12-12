<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Кто может править/подтверждать рейтинг, уровни и поля профиля другого игрока.
 *  - админ — без ограничений (в том числе себе);
 *  - организатор — только с флагом users.can_adjust_rating (выдаёт админ), любого игрока: связь с игроком не требуется;
 *  - помощник — только если флаг есть у его организатора (organizer_staff);
 *  - себя — нельзя никому, кроме админа;
 *  - своя «пустышка» — правит и без флага, но рейтинг при этом неподтверждённый (см. PlayerRatingService::guardOther).
 */
class RatingAdjustAccess
{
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

    /**
     * Право ПОДТВЕРЖДАТЬ/править рейтинг игрока «как организатор» (источник organizer, подтверждение):
     * админ; организатор/помощник с флагом can_adjust_rating — любого игрока.
     * Себя — только админу. Без цели ($target=null) — «есть ли право вообще» (для меню/кнопок).
     */
    public static function canConfirm(?User $actor, ?User $target = null): bool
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
        return (bool) self::organizerIds($actor);
    }

    /** Gate edit-player-levels: право confirm либо своя «пустышка» (её рейтинг организатор вносит и без флага, но как неподтверждённый). */
    public static function can(?User $actor, ?User $target = null): bool
    {
        if (self::canConfirm($actor, $target)) {
            return true;
        }

        return $actor && $target && (int) $target->id !== (int) $actor->id && $target->isPlaceholderManagedBy($actor);
    }
}
