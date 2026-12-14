<?php

namespace App\Services;

use App\Models\EventOccurrence;
use Illuminate\Support\Facades\DB;

class PlayerQualityService
{
    /**
     * Коэффициент состава = среднее effectiveRating игроков (этап 3; раньше — средний НОМЕР уровня).
     * Поправка по полу как раньше: если женщин <= мужчин, вклад каждой женщины — «минус один уровень»
     * (LevelScaleService::shiftDownOneLevel); иначе без понижения. Игроки без рейтинга в среднем не участвуют.
     *
     * @param array $players  массив ['rating' => float|null, 'is_female' => bool]
     * @return float|null     среднее, округлённое до 2 знаков; null если рейтингов нет
     */
    public function compute(array $players): ?float
    {
        $rated = array_values(array_filter($players, fn ($p) => isset($p['rating']) && $p['rating'] !== '' && $p['rating'] !== null));
        if (count($rated) === 0) {
            return null;
        }

        $women = count(array_filter($rated, fn ($p) => !empty($p['is_female'])));
        $men = count($rated) - $women;
        // модель v2 (F2): женщине в команде, где есть мужчина, −gender_offset (без порога «женщин ≤ мужчин»); иначе прежнее «минус уровень»
        $v2 = RatingModel::v2();
        $shift = $v2 ? ($women > 0 && $men >= 1) : ($women > 0 && $women <= $men);

        $ratings = array_map(
            fn ($p) => ($shift && !empty($p['is_female']))
                ? ($v2 ? RatingModel::womanAdjusted((float) $p['rating']) : LevelScaleService::shiftDownOneLevel($p['rating']))
                : (float) $p['rating'],
            $rated
        );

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
            ->addSelect('u.gender')
            ->get();

        if ($rows->isEmpty()) return null;

        $players = $rows->map(fn($r) => ['rating' => $r->rating, 'is_female' => $r->gender === 'f'])->all();

        return $this->compute($players);
    }
}
