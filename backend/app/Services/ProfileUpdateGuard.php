<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Arr;
use Carbon\Carbon;

final class ProfileUpdateGuard
{
    // =========================================================
    // ROLE DEFINITIONS — SINGLE SOURCE OF TRUTH
    // =========================================================

public static function isAdmin(User $user): bool
{
    return in_array(
        strtolower((string) $user->role),
        ['admin', 'superadmin'],
        true
    );
}

public static function isOrganizer(User $user): bool
{
    return strtolower((string) $user->role) === 'organizer';
}

public static function isStaff(User $user): bool
{
    return strtolower((string) $user->role) === 'staff';
}

public static function isUser(User $user): bool
{
    return !self::isAdmin($user)
        && !self::isOrganizer($user)
        && !self::isStaff($user);
}

    // =========================================================
    // MAIN CHECK
    // =========================================================

    public static function check(User $actor, User $target, array $data): GuardResult
    {
        if (self::isAdmin($actor)) {
            return self::adminEdit($target, $data);
        }

        if (self::isOrganizer($actor)) {
            if ($actor->id === $target->id) {
                return self::adminEdit($target, $data);
            }
            if (!\App\Services\RatingAdjustAccess::can($actor, $target)) {
                return GuardResult::deny('Нет права редактировать профиль этого игрока.');
            }
            return self::organizerEdit($target, $data);
        }

        if ($actor->id === $target->id) {
            return self::selfEdit($target, $data);
        }

        return GuardResult::deny('Недостаточно прав для редактирования профиля.');
    }

    // =========================================================
    // ADMIN
    // =========================================================

    protected static function adminEdit(User $target, array $data): GuardResult
    {
        return self::validateAge($target, $data);
    }

    // =========================================================
    // ORGANIZER → OTHER USER
    // =========================================================

    protected static function organizerEdit(User $target, array $data): GuardResult
    {
        $allowedFields = [
            'birth_date',
            'classic_level',
            'beach_level',
            'classic_primary_position',
            'classic_extra_positions',
            'beach_mode',
        ];

        $filtered = Arr::only($data, $allowedFields);

        return self::validateAge($target, $filtered);
    }

    // =========================================================
    // USER → SELF
    // =========================================================

    protected static function selfEdit(User $target, array $data): GuardResult
    {
        // Если анкета ещё не была заполнена пользователем — все поля открыты для редактирования
        if (is_null($target->profile_completed_at)) {
            return self::validateAge($target, $data);
        }

        $protectedOnce = [
            'first_name',
            'last_name',
            'patronymic',
            'phone',
            'city_id',
            'birth_date',
            'gender',
            'classic_level',
            'beach_level',
        ];

        foreach ($protectedOnce as $field) {
            if (!empty($target->$field)) {
                unset($data[$field]);
            }
        }

        return self::validateAge($target, $data);
    }

    // =========================================================
    // AGE VALIDATION
    // =========================================================

    /**
     * Возрастного ограничения уровней нет (решение 11.12): подросток выбирает любой уровень,
     * выше «Средний» — «ждёт подтверждения» (PlayerRatingService::applyInput).
     */
    protected static function validateAge(User $target, array $data): GuardResult
    {
        return GuardResult::allow($data);
    }

    // =========================================================
    // VIEW MODE FOR BLADE
    // =========================================================

    public static function viewMode(User $actor, User $target): ?string
    {
        if (self::isAdmin($actor)) {
            return $actor->id === $target->id
                ? 'admin_self'
                : 'admin_other';
        }

        if (self::isOrganizer($actor)) {
            if ($actor->id !== $target->id && $target->isPlaceholderManagedBy($actor)) {
                return 'admin_other'; // своя пустышка — полный доступ к полям
            }
            if ($actor->id === $target->id) {
                return 'self';
            }
            // чужой игрок — только при праве «Корректировать рейтинг» и связи с мероприятиями организатора
            return \App\Services\RatingAdjustAccess::can($actor, $target) ? 'organizer_other' : null;
				}

        if ($actor->id === $target->id) {
            return 'self';
        }

        return null;
    }
}