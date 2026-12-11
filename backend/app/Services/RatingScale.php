<?php

declare(strict_types=1);

namespace App\Services;

/** Перевод OpenSkill μ ↔ рейтинг игрока 1.00–7.00 (config/rating.php). */
class RatingScale
{
    public static function toRating(float $mu): float
    {
        $r = (float) config('rating.a') + (float) config('rating.b') * $mu;

        return round(max(1.0, min(7.0, $r)), 2);
    }

    public static function toMu(float $rating): float
    {
        return round(($rating - (float) config('rating.a')) / (float) config('rating.b'), 4);
    }

    public static function isProvisional(float $sigma): bool
    {
        return $sigma > (float) config('rating.provisional_sigma') + 1e-9;
    }
}
