<?php

namespace App\Services;

use App\Models\EventOccurrence;
use Illuminate\Support\Facades\DB;

class PlayerQualityService
{
    /**
     * Коэффициент состава = среднее effectiveRating игроков (этап 3; раньше — средний НОМЕР уровня с понижением женщин на 1).
     * Игроки без рейтинга в среднем не участвуют.
     *
     * @param array $players  массив ['rating' => float|null, ...]
     * @return float|null     среднее, округлённое до 2 знаков; null если рейтингов нет
     */
    public function compute(array $players): ?float
    {
        $ratings = array_values(array_filter(array_map(
            fn ($p) => isset($p['rating']) && $p['rating'] !== null && $p['rating'] !== '' ? (float) $p['rating'] : null,
            $players
        ), fn ($r) => $r !== null));

        if (count($ratings) === 0) {
            return null;
        }

        return round(array_sum($ratings) / count($ratings), 2);
    }

    public function forOccurrence(EventOccurrence $occurrence): ?float
    {
        $direction  = $occurrence->event?->direction ?? 'beach';
        $rows = DB::table('event_registrations as er')
            ->join('users as u', 'u.id', '=', 'er.user_id')
            ->where('er.occurrence_id', $occurrence->id)
            ->whereRaw('(er.is_cancelled IS NULL OR er.is_cancelled = false)')
            ->whereNull('er.cancelled_at')
            ->whereRaw("(er.status IS NULL OR er.status = 'confirmed')")
            ->where('er.position', '!=', 'reserve')
            ->selectRaw(\App\Services\RatingRangeService::effectiveRatingSql($direction === 'classic' ? 'classic' : 'beach', 'u') . ' as rating')
            ->get();

        if ($rows->isEmpty()) return null;

        $players = $rows->map(fn($r) => ['rating' => $r->rating])->all();

        return $this->compute($players);
    }
}
