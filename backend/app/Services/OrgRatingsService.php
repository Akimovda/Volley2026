<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * «Игроки без подтверждения» (/org/ratings): взрослые игроки, которые были (запись «записан», игра прошла) на мероприятиях
 * организатора за последние 12 месяцев и чей рейтинг в направлении мероприятия не подтверждён (единое определение —
 * PlayerRatingService::isConfirmed). Организатору с правом can_adjust_rating и его помощникам — по мероприятиям
 * организатора; админу — по всем. Подростки здесь не показываются (их разбирает «Подростки», MinorsAccessService).
 */
class OrgRatingsService
{
    public const MONTHS = 12;

    /**
     * @return Collection<int,object> {user, direction, rating, attended}, сначала те, кто чаще бывал на играх
     */
    public static function rows(User $actor, ?string $direction = null, ?string $search = null): Collection
    {
        $orgIds = $actor->isAdmin() ? null : RatingAdjustAccess::organizerIds($actor);
        if ($orgIds !== null && !$orgIds) {
            return collect();
        }
        $direction = in_array($direction, ['classic', 'beach'], true) ? $direction : null;

        $att = DB::table('event_registrations as er')
            ->join('events as e', 'e.id', '=', 'er.event_id')
            ->join('event_occurrences as o', 'o.id', '=', 'er.occurrence_id')
            ->where('er.status', 'confirmed')
            ->where('o.starts_at', '<=', now('UTC'))
            ->where('o.starts_at', '>=', now('UTC')->subMonths(self::MONTHS))
            ->whereIn('e.direction', ['classic', 'beach'])
            ->when($orgIds !== null, fn ($q) => $q->whereIn('e.organizer_id', $orgIds))
            ->when($direction, fn ($q) => $q->where('e.direction', $direction))
            ->groupBy('er.user_id', 'e.direction')
            ->selectRaw('er.user_id, e.direction as dir, count(distinct o.id) as attended')
            ->get();
        if ($att->isEmpty()) {
            return collect();
        }

        $users = User::query()->with('city')
            ->whereIn('id', $att->pluck('user_id')->unique()->all())
            ->whereNull('merged_into_user_id')
            ->where('id', '!=', $actor->id)
            ->where(fn ($w) => $w->whereNull('birth_date')->orWhereRaw("birth_date <= (CURRENT_DATE - INTERVAL '18 years')"))
            ->get()->keyBy('id');

        $needle = $search !== null ? mb_strtolower(trim($search)) : '';
        $rows = collect();
        foreach ($att as $a) {
            $u = $users->get($a->user_id);
            if (!$u) {
                continue;
            }
            if ($needle !== '' && !str_contains(mb_strtolower(trim($u->last_name . ' ' . $u->first_name)), $needle)
                && !str_contains(mb_strtolower(trim($u->first_name . ' ' . $u->last_name)), $needle)) {
                continue;
            }
            $rating = PlayerRatingService::rating($u, $a->dir);
            if ($rating === null || PlayerRatingService::isConfirmed($u, $a->dir)) {
                continue;
            }
            $rows->push((object) ['user' => $u, 'direction' => $a->dir, 'rating' => $rating, 'attended' => (int) $a->attended]);
        }

        return $rows->sortBy([['attended', 'desc'], fn ($x, $y) => strcmp($x->user->last_name . $x->user->first_name, $y->user->last_name . $y->user->first_name)])->values();
    }

    /** Число строк для бейджа меню (кэш на 10 минут). */
    public static function countCached(?User $actor): int
    {
        if (!$actor || !($actor->isOrganizer() || $actor->isAdmin() || $actor->isStaff())) {
            return 0;
        }
        if (!$actor->isAdmin() && !RatingAdjustAccess::organizerIds($actor)) {
            return 0;
        }

        return (int) Cache::remember('org_ratings_pending:' . $actor->id, 600, fn () => self::rows($actor)->count());
    }

    public static function forget(User $actor): void
    {
        Cache::forget('org_ratings_pending:' . $actor->id);
    }
}
