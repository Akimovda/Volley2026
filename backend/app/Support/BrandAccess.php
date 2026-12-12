<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * White label: функции организатора в приложении бренда — только владельцу бренда
 * (организатор с users.brand_id = brand.id), его помощникам и админу. Остальные организаторы
 * в приложении бренда — как обычные игроки. В основном приложении (is_default) — без изменений.
 */
class BrandAccess
{
    public static function currentBrand(): ?Brand
    {
        try {
            return app()->bound(Brand::class) ? app(Brand::class) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Основной бренд (или бренд не определён) — ограничений нет. */
    public static function isMainBrand(?Brand $brand = null): bool
    {
        $brand ??= self::currentBrand();

        return !$brand || (bool) $brand->is_default;
    }

    /** Может ли пользователь действовать как организатор/помощник в приложении этого бренда. */
    public static function actsAsOrganizer(?User $user, ?Brand $brand = null): bool
    {
        if (!$user) {
            return false;
        }
        $brand ??= self::currentBrand();
        if (self::isMainBrand($brand)) {
            return $user->isAdmin() || in_array((string) ($user->role ?? 'user'), ['organizer', 'staff'], true);
        }
        if ($user->isAdmin()) {
            return true;
        }
        $role = (string) ($user->role ?? 'user');
        if ($role === 'organizer' && (int) ($user->brand_id ?? 0) === (int) $brand->id) {
            return true;
        }
        if (in_array($role, ['organizer', 'staff'], true)) {
            // помощник владельца этого бренда
            return DB::table('organizer_staff as s')
                ->join('users as o', 'o.id', '=', 's.organizer_id')
                ->where('s.staff_user_id', (int) $user->id)
                ->where('o.brand_id', (int) $brand->id)
                ->exists();
        }

        return false;
    }

    /** Пути организаторских функций, закрытые в приложении бренда для чужих. */
    public static function isOrganizerPath(string $path): bool
    {
        $p = '/' . ltrim($path, '/');

        return (bool) preg_match('#^/(events/create(/|$)|org(/|$)|my/events(/|$)|organizer/(become|request|locations)(/|$))#', $p);
    }
}
