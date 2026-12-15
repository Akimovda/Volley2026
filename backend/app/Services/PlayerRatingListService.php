<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Страница «Рейтинг игроков» (/players/rating): фильтры, выборка, место внутри отфильтрованного списка.
 * Один набор SQL для карьерного рейтинга и сезона; без N+1 (всё, что нужно строке, — в одном запросе).
 */
class PlayerRatingListService
{
    public const SORTS = ['rating', 'growth', 'wins', 'meetings', 'games'];
    public const SCHEMES = ['4x4', '4x2', '5x1', '5x1_libero'];

    /** Нормализованные фильтры из запроса. Город по умолчанию — город смотрящего (только если параметра city нет в адресе). */
    public static function filters(Request $r, ?User $viewer): array
    {
        $dir = in_array($r->input('direction'), ['classic', 'beach'], true) ? (string) $r->input('direction') : 'beach';
        $sort = in_array($r->input('sort'), self::SORTS, true) ? (string) $r->input('sort') : 'rating';
        $seasonId = (int) $r->input('season_id') ?: null;
        $num = fn ($v) => ($v === null || $v === '') ? null : max(1.0, min(7.0, round((float) str_replace(',', '.', (string) $v), 2)));
        $rmin = $num($r->input('rmin')); $rmax = $num($r->input('rmax'));
        if ($rmin !== null && $rmax !== null && $rmin > $rmax) { [$rmin, $rmax] = [$rmax, $rmin]; }
        if ($rmin !== null && $rmin <= 1.0) $rmin = null;
        if ($rmax !== null && $rmax >= 7.0) $rmax = null;

        $cityDefault = false;
        if ($r->has('city')) {
            $city = (int) $r->input('city') ?: null;
        } else {
            $city = $viewer?->city_id ? (int) $viewer->city_id : null;
            $cityDefault = $city !== null;
        }
        $scheme = (string) $r->input('scheme');

        return [
            'direction' => $dir,
            'season_id' => $seasonId,
            'search' => trim((string) $r->input('search')) ?: null,
            'sort' => $sort,
            'dir' => $r->input('dir') === 'asc' ? 'asc' : 'desc',
            'rmin' => $rmin, 'rmax' => $rmax,
            'city' => $city, 'city_default' => $cityDefault,
            'school' => (int) $r->input('school') ?: null,
            'scheme' => ($dir === 'classic' && in_array($scheme, self::SCHEMES, true)) ? $scheme : null,
            'gender' => in_array($r->input('gender'), ['m', 'f'], true) ? (string) $r->input('gender') : null,
            'partners' => $viewer && $r->boolean('partners'),
            'confirmed' => $r->boolean('confirmed'),
            'viewer_id' => $viewer?->id,
        ];
    }

    /** Сколько включённых фильтров (для значка на иконке «Фильтр»): город, школа, диапазон рейтинга, схема, пол, партнёры, подтверждённый, сезон. */
    public static function activeCount(array $f): int
    {
        return (int) ($f['city'] !== null) + (int) ($f['school'] !== null) + (int) ($f['rmin'] !== null || $f['rmax'] !== null)
            + (int) ($f['scheme'] !== null) + (int) ($f['gender'] !== null) + (int) $f['partners'] + (int) $f['confirmed'] + (int) ($f['season_id'] !== null);
    }

    /** Направление данных: у сезона — своё направление. */
    private static function dataDir(array $f, ?string $seasonDir): string
    {
        return $f['season_id'] ? ($seasonDir ?: 'classic') : $f['direction'];
    }

    public static function seasonDirection(?int $seasonId): ?string
    {
        if (!$seasonId) return null;
        $d = DB::table('tournament_seasons')->where('id', $seasonId)->value('direction');

        return in_array($d, ['classic', 'beach'], true) ? $d : 'classic';
    }

    /**
     * Базовый запрос списка. $mode: 'main' (с местами) | 'prelim' (1–4 учтённых матча; только для карьерного рейтинга).
     * Колонки: user_id, first_name, last_name, city_id, city_name, rating, provisional, level, games, wins, meetings, growth.
     */
    public function base(array $f, string $mode = 'main'): \Illuminate\Database\Query\Builder
    {
        $season = $f['season_id'] ? (int) $f['season_id'] : null;
        $d = self::dataDir($f, self::seasonDirection($season));
        $min = (int) config('rating.preliminary_min_matches', 5);
        $cutoff = now()->subDays(30);

        $growth = DB::table('player_rating_history as h')
            ->join('events as ge', 'ge.id', '=', 'h.event_id')
            ->where('ge.direction', $d)->where('h.recorded_at', '>=', $cutoff)
            ->selectRaw('DISTINCT ON (h.user_id) h.user_id, h.mu_before')
            ->orderBy('h.user_id')->orderBy('h.recorded_at')->orderBy('h.id');

        $q = DB::table('users as u')
            ->leftJoin('cities as c', 'c.id', '=', 'u.city_id')
            ->leftJoinSub($growth, 'g', 'g.user_id', '=', 'u.id')
            ->where('u.is_placeholder', false);

        if ($season) {
            $q->join('tournament_season_stats as s', fn ($j) => $j->on('s.user_id', '=', 'u.id')->where('s.season_id', '=', $season))
                ->where('s.matches_played', '>=', 1)
                ->selectRaw('s.matches_played as games, s.matches_won as wins, 0 as meetings, 0 as mu');
        } else {
            $q->join('player_career_stats as s', fn ($j) => $j->on('s.user_id', '=', 'u.id')->where('s.direction', '=', $d))
                ->where('s.total_matches', '>', 0)
                ->selectRaw('s.total_matches as games, s.total_wins as wins, s.unique_opponents as meetings, s.mu as mu');
            if ($mode === 'prelim') {
                $q->where("u.{$d}_rating_games", '>=', 1)->where("u.{$d}_rating_games", '<', $min);
            } else {
                $q->where("u.{$d}_rating_games", '>=', $min);
            }
        }
        $q->addSelect(['u.id as user_id', 'u.first_name', 'u.last_name', 'u.city_id', 'u.avatar_media_id', 'c.name as city_name',
            DB::raw("u.{$d}_rating as rating"), DB::raw("u.{$d}_rating_provisional as provisional"), DB::raw("u.{$d}_level as level"),
            DB::raw("CASE WHEN g.mu_before IS NULL OR u.{$d}_rating IS NULL THEN NULL ELSE ROUND((u.{$d}_rating - LEAST(7, GREATEST(1, ROUND(-2 + 0.2 * g.mu_before, 2))))::numeric, 2) END as growth")]);

        $this->applyFilters($q, $f, $d);

        return $q;
    }

    private function applyFilters(\Illuminate\Database\Query\Builder $q, array $f, string $d): void
    {
        if ($f['search']) {
            $like = \App\Support\NameSearch::text('%' . $f['search'] . '%');
            $q->where(fn ($w) => $w->whereRaw(\App\Support\NameSearch::ilike('u.first_name'), [$like])->orWhereRaw(\App\Support\NameSearch::ilike('u.last_name'), [$like]));
        }
        if ($f['rmin'] !== null) $q->where("u.{$d}_rating", '>=', $f['rmin']);
        if ($f['rmax'] !== null) $q->where("u.{$d}_rating", '<', $f['rmax'] + 0.005);
        if ($f['city'] !== null) $q->where('u.city_id', $f['city']);
        if ($f['gender'] !== null) $q->where('u.gender', $f['gender']);
        if ($f['confirmed']) $q->where(fn ($w) => $w->where("u.{$d}_rating_provisional", false)->orWhereNull("u.{$d}_rating_provisional"));
        if ($f['school'] !== null) {
            $org = (int) DB::table('volleyball_schools')->where('id', $f['school'])->where('is_published', true)->value('organizer_id');
            $since = now()->subMonths((int) config('rating.school_activity_months', 6));
            $q->whereExists(fn ($e) => $e->select(DB::raw(1))->from('player_rating_history as sh')->join('events as se', 'se.id', '=', 'sh.event_id')
                ->whereColumn('sh.user_id', 'u.id')->where('se.organizer_id', $org ?: 0)->where('se.direction', $d)->where('sh.recorded_at', '>=', $since));
        }
        if ($f['scheme'] !== null) {
            $q->whereExists(fn ($e) => $e->select(DB::raw(1))->from('player_rating_history as xh')->join('event_tournament_settings as xs', 'xs.event_id', '=', 'xh.event_id')
                ->whereColumn('xh.user_id', 'u.id')->where('xs.game_scheme', $f['scheme']));
        }
        if ($f['partners'] && $f['viewer_id']) {
            $me = (int) $f['viewer_id'];
            $q->whereExists(fn ($e) => $e->select(DB::raw(1))->from('event_team_members as pm1')->join('event_team_members as pm2', 'pm2.event_team_id', '=', 'pm1.event_team_id')
                ->where('pm1.user_id', $me)->where('pm1.confirmation_status', 'confirmed')->where('pm2.confirmation_status', 'confirmed')
                ->whereColumn('pm2.user_id', 'u.id')->where('pm2.user_id', '!=', $me));
        }
    }

    /** ORDER BY для списка (и для OVER при расчёте места). Рост без изменений — в конце. */
    private function orderSql(array $f): string
    {
        $d = self::dataDir($f, self::seasonDirection($f['season_id'] ? (int) $f['season_id'] : null));
        $dir = $f['dir'] === 'asc' ? 'ASC' : 'DESC';
        $byRating = "u.{$d}_rating DESC NULLS LAST, s.mu DESC, u.id";

        return match ($f['sort']) {
            'wins' => "wins {$dir}, {$byRating}",
            'games' => "games {$dir}, {$byRating}",
            'meetings' => $f['season_id'] ? $byRating : "meetings {$dir}, {$byRating}",
            'growth' => "(growth IS NULL OR growth = 0) ASC, growth {$dir} NULLS LAST, {$byRating}",
            default => $f['dir'] === 'asc' ? "u.{$d}_rating ASC NULLS LAST, s.mu ASC, u.id" : $byRating,
        };
    }

    /** Страница списка. $order — сортировка пользователя (для блока предварительного рейтинга — всегда по рейтингу). */
    public function page(array $f, string $mode, int $perPage, int $page, string $pageName = 'page'): LengthAwarePaginator
    {
        $q = $this->base($f, $mode);
        $total = (clone $q)->count(DB::raw('1'));
        // "growth"/"wins"/... — алиасы select: в ORDER BY через подзапрос
        $order = $mode === 'prelim' ? $this->orderSql(['sort' => 'rating', 'dir' => 'desc'] + $f) : $this->orderSql($f);
        $rows = DB::query()->fromSub($q, 't')->orderByRaw($this->aliasOrder($order, $f))
            ->forPage($page, $perPage)->get();

        return new LengthAwarePaginator($rows, $total, $perPage, $page, ['path' => url()->current(), 'pageName' => $pageName]);
    }

    /** Внешний запрос ходит по алиасам подзапроса: «u.<dir>_rating» → rating, «s.mu» → mu. */
    private function aliasOrder(string $order, array $f): string
    {
        return preg_replace(['/u\.(classic|beach)_rating/', '/s\.mu/', '/u\.id/'], ['rating', 'mu', 'user_id'], $order);
    }

    /** Всего игроков по текущим фильтрам (с предварительными) — для «Показать N игроков». */
    public function count(array $f): array
    {
        $main = (clone $this->base($f, 'main'))->count(DB::raw('1'));
        $prelim = $f['season_id'] ? 0 : (clone $this->base($f, 'prelim'))->count(DB::raw('1'));

        return ['main' => $main, 'prelim' => $prelim, 'total' => $main + $prelim];
    }

    /**
     * Строка смотрящего: место внутри отфильтрованного списка (как в текущей сортировке) или причина отсутствия.
     * @return array{place:?int, rating:?float, provisional:bool, in_list:bool, level:?int}|null null — гость
     */
    public function viewerRow(array $f, ?User $viewer): ?array
    {
        if (!$viewer) return null;
        $d = self::dataDir($f, self::seasonDirection($f['season_id'] ? (int) $f['season_id'] : null));
        $rating = $viewer->{$d . '_rating'};
        $out = ['place' => null, 'rating' => $rating !== null ? (float) $rating : null, 'provisional' => (bool) $viewer->{$d . '_rating_provisional'}, 'in_list' => false,
            'level' => $viewer->{$d . '_level'} ? (int) $viewer->{$d . '_level'} : null];

        $ranked = DB::query()->fromSub($this->base($f, 'main'), 't')
            ->selectRaw('t.user_id, ROW_NUMBER() OVER (ORDER BY ' . $this->aliasOrder($this->orderSql($f), $f) . ') as rn');
        $row = DB::query()->fromSub($ranked, 'r')->where('user_id', $viewer->id)->first(['rn']);
        if ($row) { $out['place'] = (int) $row->rn; $out['in_list'] = true; }

        return $out;
    }

    /** Города для фильтра: где есть хотя бы один игрок с рейтингом в этом направлении. */
    public function cityOptions(string $direction): array
    {
        return DB::table('cities as c')
            ->whereExists(fn ($e) => $e->select(DB::raw(1))->from('users as u')->whereColumn('u.city_id', 'c.id')->where('u.is_placeholder', false)->where("u.{$direction}_rating_games", '>=', 1))
            ->orderBy('c.name')->get(['c.id', 'c.name'])->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name])->all();
    }

    /**
     * Школы для фильтра: опубликованные и с хотя бы одним игроком, игравшим за school_activity_months у организатора школы.
     * При выбранном городе — сначала школы этого города.
     */
    public function schoolOptions(string $direction, ?int $cityId): array
    {
        $since = now()->subMonths((int) config('rating.school_activity_months', 6));
        $rows = DB::table('volleyball_schools as s')->where('s.is_published', true)->whereNotNull('s.organizer_id')
            ->whereExists(fn ($e) => $e->select(DB::raw(1))->from('player_rating_history as h')->join('events as ev', 'ev.id', '=', 'h.event_id')->join('users as pu', 'pu.id', '=', 'h.user_id')
                ->whereColumn('ev.organizer_id', 's.organizer_id')->where('ev.direction', $direction)->where('h.recorded_at', '>=', $since)->where('pu.is_placeholder', false))
            ->orderBy('s.name')->get(['s.id', 's.name', 's.city_id']);
        $list = $rows->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name, 'city_id' => $r->city_id ? (int) $r->city_id : null])->all();
        if ($cityId) {
            usort($list, fn ($a, $b) => [(int) ($b['city_id'] === $cityId), $a['name']] <=> [(int) ($a['city_id'] === $cityId), $b['name']]);
        }

        return $list;
    }

    /** Когда пересчитывались данные рейтинга направления (для «Обновлено N мин назад»). */
    public function updatedAt(string $direction): ?\Illuminate\Support\Carbon
    {
        $t = DB::table('player_career_stats')->where('direction', $direction)->max('updated_at');

        return $t ? \Illuminate\Support\Carbon::parse($t) : null;
    }
}
