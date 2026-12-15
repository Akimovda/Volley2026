<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PlayerPairStats;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Страница «Связки и команды» (/players/teams): пляжка — пары (player_pair_stats), классика — команды (одинаковый состав в разных турнирах).
 * Фильтры: город (хотя бы у одного из состава), школа (хотя бы один из состава сыграл учтённую игру у организатора школы за school_activity_months),
 * схема, «только с моим участием», поиск. Период (сезон) недоступен: статистика связок хранится агрегатом без привязки к сезону.
 */
class PlayerTeamListService
{
    public const SORTS = ['winrate', 'wins', 'matches'];
    public const SCHEMES = ['beach' => ['2x2', '3x3', '4x4'], 'classic' => ['4x4', '4x2', '5x1', '5x1_libero']];

    public static function filters(Request $r, ?User $viewer): array
    {
        $dir = in_array($r->input('direction'), ['classic', 'beach'], true) ? (string) $r->input('direction') : 'beach';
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
            'sort' => in_array($r->input('sort'), self::SORTS, true) ? (string) $r->input('sort') : 'winrate',
            'dir' => $r->input('dir') === 'asc' ? 'asc' : 'desc',
            'search' => trim((string) $r->input('search')) ?: null,
            'city' => $city, 'city_default' => $cityDefault,
            'school' => (int) $r->input('school') ?: null,
            'scheme' => in_array($scheme, self::SCHEMES[$dir], true) ? $scheme : null,
            'mine' => $viewer && $r->boolean('mine'),
            'viewer_id' => $viewer?->id,
        ];
    }

    public static function activeCount(array $f): int
    {
        return (int) ($f['city'] !== null) + (int) ($f['school'] !== null) + (int) ($f['scheme'] !== null) + (int) $f['mine'];
    }

    /** Базовый запрос. Общие колонки: matches_together, wins_together, winrate, game_scheme, city_name + специфичные (пара: player1_id/2_id…; команда: roster, last_team_id, team_name, size). */
    public function base(array $f): \Illuminate\Database\Query\Builder
    {
        return $f['direction'] === 'classic' ? $this->teamsBase($f) : $this->pairsBase($f);
    }

    private function pairsBase(array $f): \Illuminate\Database\Query\Builder
    {
        $q = DB::table('player_pair_stats as pp')
            ->join('users as u1', 'u1.id', '=', 'pp.player1_id')
            ->join('users as u2', 'u2.id', '=', 'pp.player2_id')
            ->leftJoin('cities as c1', 'c1.id', '=', 'u1.city_id')
            ->where('u1.is_placeholder', false)->where('u2.is_placeholder', false)
            ->where('pp.direction', 'beach')->where('pp.matches_together', '>', 0)
            ->selectRaw("pp.id, pp.player1_id, pp.player2_id, pp.matches_together, pp.wins_together, pp.game_scheme, pp.updated_at,
                u1.first_name as p1_first, u1.last_name as p1_last, u2.first_name as p2_first, u2.last_name as p2_last, c1.name as city_name,
                ROUND(pp.wins_together::decimal / pp.matches_together * 100, 1) as winrate,
                (SELECT COUNT(DISTINCT t.event_id::text || ':' || COALESCE(t.occurrence_id, 0)::text)
                   FROM event_team_members m1
                   JOIN event_team_members m2 ON m2.event_team_id = m1.event_team_id AND m2.confirmation_status = 'confirmed' AND m2.user_id = pp.player2_id
                   JOIN event_teams t ON t.id = m1.event_team_id AND t.team_kind = 'beach_pair'
                  WHERE m1.user_id = pp.player1_id AND m1.confirmation_status = 'confirmed'
                    AND EXISTS (SELECT 1 FROM tournament_matches tm WHERE (tm.team_home_id = t.id OR tm.team_away_id = t.id) AND tm.status = 'completed' AND tm.winner_team_id IS NOT NULL
                                AND (tm.is_tiebreaker IS NULL OR tm.is_tiebreaker = false))) as events_together");
        if ($f['scheme']) $q->where('pp.game_scheme', $f['scheme']);
        if ($f['city']) $q->where(fn ($w) => $w->where('u1.city_id', $f['city'])->orWhere('u2.city_id', $f['city']));
        if ($f['mine'] && $f['viewer_id']) $q->where(fn ($w) => $w->where('pp.player1_id', $f['viewer_id'])->orWhere('pp.player2_id', $f['viewer_id']));
        if ($f['school']) {
            $org = $this->schoolOrganizer((int) $f['school']);
            $since = now()->subMonths((int) config('rating.school_activity_months', 6));
            $q->whereExists(fn ($e) => $e->select(DB::raw(1))->from('player_rating_history as sh')->join('events as se', 'se.id', '=', 'sh.event_id')
                ->whereRaw('(sh.user_id = pp.player1_id OR sh.user_id = pp.player2_id)')->where('se.organizer_id', $org ?: 0)->where('se.direction', 'beach')->where('sh.recorded_at', '>=', $since));
        }
        if ($f['search']) {
            $like = \App\Support\NameSearch::text('%' . $f['search'] . '%');
            $q->where(function ($w) use ($like) {
                foreach (['u1.first_name', 'u1.last_name', 'u2.first_name', 'u2.last_name'] as $c) $w->orWhereRaw(\App\Support\NameSearch::ilike($c), [$like]);
            });
        }

        return $q;
    }

    private function teamsBase(array $f): \Illuminate\Database\Query\Builder
    {
        $rosters = DB::table('event_teams as t')
            ->join('event_team_members as m', fn ($j) => $j->on('m.event_team_id', '=', 't.id')->where('m.confirmation_status', '=', 'confirmed'))
            ->where('t.team_kind', 'classic_team')->groupBy('t.id', 't.name', 't.event_id', 't.occurrence_id')->havingRaw('COUNT(*) >= 2')
            ->selectRaw("t.id as team_id, t.name, t.event_id, t.occurrence_id, string_agg(m.user_id::text, ',' ORDER BY m.user_id) as roster, COUNT(*) as size");

        $matchesBase = fn (string $col, string $won) => DB::table('tournament_matches as tm')
            ->join('tournament_stages as st', 'st.id', '=', 'tm.stage_id')->join('events as ev', 'ev.id', '=', 'st.event_id')
            ->leftJoin('event_tournament_settings as ets', 'ets.event_id', '=', 'ev.id')
            ->where('tm.status', 'completed')->whereNotNull("tm.$col")->whereNotNull('tm.winner_team_id')
            ->whereRaw('(tm.is_tiebreaker IS NULL OR tm.is_tiebreaker = false)')
            ->whereRaw("(st.type <> 'friendly' OR ev.stats_rated = true)")
            ->selectRaw("tm.id as match_id, tm.$col as team_id, ($won) as won, ets.game_scheme as scheme");
        $sides = $matchesBase('team_home_id', 'tm.winner_team_id = tm.team_home_id')->unionAll($matchesBase('team_away_id', 'tm.winner_team_id = tm.team_away_id'));

        $agg = DB::query()->fromSub($rosters, 'r')->joinSub($sides, 'sd', 'sd.team_id', '=', 'r.team_id')->groupBy('r.roster')
            ->selectRaw("r.roster, COUNT(*) as matches_together, SUM(CASE WHEN sd.won THEN 1 ELSE 0 END) as wins_together, MAX(r.size) as size,
                COUNT(DISTINCT r.event_id::text || ':' || COALESCE(r.occurrence_id, 0)::text) as events_together,
                (array_agg(r.team_id ORDER BY sd.match_id DESC))[1] as last_team_id, (array_agg(r.name ORDER BY sd.match_id DESC))[1] as team_name,
                (array_agg(sd.scheme ORDER BY sd.match_id DESC))[1] as game_scheme");

        $q = DB::query()->fromSub($agg, 'x')
            ->selectRaw("x.*, ROUND(wins_together::decimal / matches_together * 100, 1) as winrate,
                (SELECT c.name FROM event_teams et JOIN users cu ON cu.id = et.captain_user_id JOIN cities c ON c.id = cu.city_id WHERE et.id = x.last_team_id) as city_name");
        $ids = "string_to_array(x.roster, ',')::bigint[]";
        if ($f['scheme']) $q->where('x.game_scheme', $f['scheme']);
        if ($f['city']) $q->whereRaw("EXISTS (SELECT 1 FROM users cu2 WHERE cu2.id = ANY($ids) AND cu2.city_id = ?)", [$f['city']]);
        if ($f['mine'] && $f['viewer_id']) $q->whereRaw("? = ANY($ids)", [$f['viewer_id']]);
        if ($f['school']) {
            $org = $this->schoolOrganizer((int) $f['school']);
            $since = now()->subMonths((int) config('rating.school_activity_months', 6));
            $q->whereRaw("EXISTS (SELECT 1 FROM player_rating_history sh JOIN events se ON se.id = sh.event_id WHERE sh.user_id = ANY($ids) AND se.organizer_id = ? AND se.direction = 'classic' AND sh.recorded_at >= ?)", [$org ?: 0, $since]);
        }
        if ($f['search']) {
            $like = \App\Support\NameSearch::text('%' . $f['search'] . '%');
            $q->where(fn ($w) => $w->whereRaw(\App\Support\NameSearch::ilike('x.team_name'), [$like])
                ->orWhereRaw("EXISTS (SELECT 1 FROM users su WHERE su.id = ANY($ids) AND (" . \App\Support\NameSearch::ilike('su.first_name') . " OR " . \App\Support\NameSearch::ilike('su.last_name') . "))", [$like, $like]));
        }

        return $q;
    }

    private function schoolOrganizer(int $schoolId): int
    {
        return (int) DB::table('volleyball_schools')->where('id', $schoolId)->where('is_published', true)->value('organizer_id');
    }

    /** ORDER BY по алиасам подзапроса (t.*). */
    private function orderSql(array $f): string
    {
        $d = $f['dir'] === 'asc' ? 'ASC' : 'DESC';
        $tie = $f['direction'] === 'classic' ? 'last_team_id DESC' : 'id DESC';

        return match ($f['sort']) {
            'wins' => "wins_together $d, winrate DESC, matches_together DESC, $tie",
            'matches' => "matches_together $d, winrate DESC, wins_together DESC, $tie",
            default => "winrate $d, matches_together $d, $tie",
        };
    }

    private function minEvents(): int
    {
        return max(0, (int) config('rating.teams_min_events', 2));
    }

    /** Таблица с местами: связки/команды с числом совместных мероприятий ≥ rating.teams_min_events. */
    public function page(array $f, int $perPage, int $page): LengthAwarePaginator
    {
        $q = $this->base($f);
        $main = fn () => DB::query()->fromSub($q, 't')->where('t.events_together', '>=', $this->minEvents());
        $total = $main()->count();
        $rows = $main()->orderByRaw($this->orderSql($f))->forPage($page, $perPage)->get();

        return new LengthAwarePaginator($rows, $total, $perPage, $page, ['path' => url()->current()]);
    }

    /** Блок «Мало совместных игр»: меньше порога мероприятий — без мест и медалей (не больше $limit). */
    public function few(array $f, int $limit = 50)
    {
        return DB::query()->fromSub($this->base($f), 't')->where('t.events_together', '<', $this->minEvents())
            ->orderByRaw($this->orderSql($f))->limit($limit)->get();
    }

    /** «Показать N»: все подходящие под фильтры (и таблица, и блок «Мало совместных игр»). */
    public function count(array $f): int
    {
        return (int) (clone $this->base($f))->count(DB::raw('1'));
    }

    /** Лучшая связка/команда смотрящего — только из таблицы с местами: место и показатели; null — нет в выборке. */
    public function viewerBest(array $f, ?User $viewer): ?array
    {
        if (!$viewer) return null;
        $main = DB::query()->fromSub($this->base($f), 't')->where('t.events_together', '>=', $this->minEvents());
        $ranked = DB::query()->fromSub($main, 't')->selectRaw('t.*, ROW_NUMBER() OVER (ORDER BY ' . $this->orderSql($f) . ') as rn');
        $mine = DB::query()->fromSub($ranked, 'r');
        if ($f['direction'] === 'classic') {
            $mine->whereRaw("? = ANY(string_to_array(r.roster, ',')::bigint[])", [$viewer->id]);
        } else {
            $mine->where(fn ($w) => $w->where('r.player1_id', $viewer->id)->orWhere('r.player2_id', $viewer->id));
        }
        $row = $mine->orderBy('rn')->first();

        return $row ? ['place' => (int) $row->rn, 'row' => $row] : null;
    }

    /** Города для фильтра: где есть хотя бы один игрок связок (пары — любой из пары; команды — любой из составов). */
    public function cityOptions(string $direction): array
    {
        return (new PlayerRatingListService())->cityOptions($direction);
    }

    public function schoolOptions(string $direction, ?int $cityId): array
    {
        return (new PlayerRatingListService())->schoolOptions($direction, $cityId);
    }
}
