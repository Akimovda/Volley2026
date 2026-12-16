<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PlayerPairStats;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Страница «Связки и команды» (/players/teams): пляжка — пары (player_pair_stats), классика — команды (версии состава с тем же названием объединяются, см. teamRows()).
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

    /** Базовый запрос пар (пляжка). Для команд (классика) — teamRows(). Колонки: matches_together, wins_together, winrate, game_scheme, city_name, player1_id/2_id… */
    public function base(array $f): \Illuminate\Database\Query\Builder
    {
        return $this->pairsBase($f);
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
                ROUND(pp.wins_together::decimal / pp.matches_together * 100, 1) as winrate");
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

    /**
     * Команды (классика) с объединением версий состава. Из БД — одна строка на команду-в-мероприятии (event_teams) с итогами матчей,
     * дальше в PHP: версии с одним названием (без регистра/пробелов; капитан не учитывается) и составами, пересекающимися не меньше
     * rating.teams_merge_overlap (от меньшего состава), — одна строка; одинаковые составы тоже склеиваются (как раньше).
     * Строка: последнее название/состав/схема, матчи и победы суммируются, rosters — все версии (для окна «Совместные игры»).
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function teamRows(array $f): \Illuminate\Support\Collection
    {
        $merged = $this->mergedTeams();

        $needUsers = $merged->pluck('ids')->flatten()->unique()->values()->all();
        $users = ($f['city'] || $f['search']) && $needUsers
            ? DB::table('users')->whereIn('id', $needUsers)->get(['id', 'city_id', 'first_name', 'last_name'])->keyBy('id') : collect();
        $schoolUsers = null;
        if ($f['school']) {
            $org = $this->schoolOrganizer((int) $f['school']);
            $since = now()->subMonths((int) config('rating.school_activity_months', 6));
            $schoolUsers = array_flip(DB::table('player_rating_history as sh')->join('events as se', 'se.id', '=', 'sh.event_id')
                ->where('se.organizer_id', $org ?: 0)->where('se.direction', 'classic')->where('sh.recorded_at', '>=', $since)->pluck('sh.user_id')->unique()->map(fn ($v) => (int) $v)->all());
        }
        $q = $f['search'] ? mb_strtolower(\App\Support\NameSearch::text($f['search'])) : null;

        return $merged->filter(function (object $r) use ($f, $users, $schoolUsers, $q) {
            if ($f['scheme'] && $r->game_scheme !== $f['scheme']) return false;
            if ($f['mine'] && $f['viewer_id'] && !in_array((int) $f['viewer_id'], $r->all_ids, true)) return false;
            if ($f['city'] && !collect($r->ids)->contains(fn ($id) => (int) ($users[$id]->city_id ?? 0) === (int) $f['city'])) return false;
            if ($schoolUsers !== null && !collect($r->ids)->contains(fn ($id) => isset($schoolUsers[$id]))) return false;
            if ($q !== null) {
                $hit = mb_strpos(mb_strtolower(\App\Support\NameSearch::text((string) $r->team_name)), $q) !== false
                    || collect($r->ids)->contains(fn ($id) => isset($users[$id]) && (mb_strpos(mb_strtolower(\App\Support\NameSearch::text((string) $users[$id]->first_name)), $q) !== false
                        || mb_strpos(mb_strtolower(\App\Support\NameSearch::text((string) $users[$id]->last_name)), $q) !== false));
                if (!$hit) return false;
            }
            return true;
        })->values();
    }

    /** Все команды классики с итогами матчей, версии состава объединены (без фильтров). */
    private ?\Illuminate\Support\Collection $mergedCache = null;

    private function mergedTeams(): \Illuminate\Support\Collection
    {
        return $this->mergedCache ??= $this->buildMergedTeams();
    }

    private function buildMergedTeams(): \Illuminate\Support\Collection
    {
        $rosters = DB::table('event_teams as t')
            ->join('event_team_members as m', fn ($j) => $j->on('m.event_team_id', '=', 't.id')->where('m.confirmation_status', '=', 'confirmed'))
            ->where('t.team_kind', 'classic_team')->groupBy('t.id', 't.name', 't.event_id', 't.occurrence_id', 't.captain_user_id')->havingRaw('COUNT(*) >= 2')
            ->selectRaw("t.id as team_id, t.name, t.captain_user_id, t.event_id, t.occurrence_id, string_agg(m.user_id::text, ',' ORDER BY m.user_id) as roster, COUNT(*) as size");

        $matchesBase = fn (string $col, string $won) => DB::table('tournament_matches as tm')
            ->join('tournament_stages as st', 'st.id', '=', 'tm.stage_id')->join('events as ev', 'ev.id', '=', 'st.event_id')
            ->leftJoin('event_tournament_settings as ets', 'ets.event_id', '=', 'ev.id')
            ->where('tm.status', 'completed')->whereNotNull("tm.$col")->whereNotNull('tm.winner_team_id')
            ->whereRaw('(tm.is_tiebreaker IS NULL OR tm.is_tiebreaker = false)')
            ->whereRaw("(st.type <> 'friendly' OR ev.stats_rated = true)")
            ->selectRaw("tm.id as match_id, tm.$col as team_id, ($won) as won, ets.game_scheme as scheme");
        $sides = $matchesBase('team_home_id', 'tm.winner_team_id = tm.team_home_id')->unionAll($matchesBase('team_away_id', 'tm.winner_team_id = tm.team_away_id'));

        $teams = DB::query()->fromSub($rosters, 'r')->joinSub($sides, 'sd', 'sd.team_id', '=', 'r.team_id')
            ->groupBy('r.team_id', 'r.name', 'r.captain_user_id', 'r.event_id', 'r.occurrence_id', 'r.roster', 'r.size')
            ->selectRaw("r.team_id, r.name, r.captain_user_id, r.event_id, r.occurrence_id, r.roster, r.size, COUNT(*) as matches, SUM(CASE WHEN sd.won THEN 1 ELSE 0 END) as wins,
                MAX(sd.match_id) as last_match, (array_agg(sd.scheme ORDER BY sd.match_id DESC))[1] as scheme")
            ->get();
        if ($teams->isEmpty()) return collect();

        $cities = DB::table('users as cu')->join('cities as c', 'c.id', '=', 'cu.city_id')->whereIn('cu.id', $teams->pluck('captain_user_id')->filter()->unique()->values()->all())->pluck('c.name', 'cu.id');

        // union-find по командам
        $n = $teams->count(); $parent = range(0, $n - 1);
        $find = function (int $i) use (&$parent, &$find) { while ($parent[$i] !== $i) { $parent[$i] = $parent[$parent[$i]]; $i = $parent[$i]; } return $i; };
        $union = function (int $a, int $b) use (&$parent, $find) { $ra = $find($a); $rb = $find($b); if ($ra !== $rb) $parent[max($ra, $rb)] = min($ra, $rb); };
        $ids = $teams->map(fn ($t) => array_map('intval', explode(',', (string) $t->roster)))->all();
        $thr = (float) config('rating.teams_merge_overlap', 0.67);
        $byRoster = []; $byKey = [];
        foreach ($teams as $i => $t) {
            if (isset($byRoster[$t->roster])) $union($byRoster[$t->roster], $i); else $byRoster[$t->roster] = $i;
            $name = preg_replace('/\s+/u', '', mb_strtolower((string) $t->name));
            if ($name !== '') $byKey[$name][] = $i;
        }
        foreach ($byKey as $list) {
            foreach ($list as $x => $i) {
                for ($y = $x + 1; $y < count($list); $y++) {
                    $j = $list[$y];
                    $min = min(count($ids[$i]), count($ids[$j]));
                    // 0.67 в конфиге — округлённые 2/3: допуск 0.005, чтобы 4 из 6 проходили
                    if ($min > 0 && count(array_intersect($ids[$i], $ids[$j])) / $min + 0.005 >= $thr) $union($i, $j);
                }
            }
        }

        $groups = [];
        foreach ($teams as $i => $t) $groups[$find($i)][] = $i;

        $out = [];
        foreach ($groups as $members) {
            $vers = collect($members)->map(fn ($i) => $teams[$i])->sortByDesc('last_match')->values();
            $last = $vers->first();
            $m = (int) $vers->sum('matches'); $w = (int) $vers->sum('wins');
            $out[] = (object) [
                'roster' => (string) $last->roster, 'rosters' => $vers->pluck('roster')->unique()->values()->all(),
                'ids' => $ids[collect($members)->first(fn ($i) => $teams[$i]->team_id === $last->team_id)],
                'all_ids' => collect($members)->flatMap(fn ($i) => $ids[$i])->unique()->values()->all(),
                'last_team_id' => (int) $last->team_id, 'team_name' => $last->name, 'size' => (int) $last->size, 'game_scheme' => $last->scheme,
                'matches_together' => $m, 'wins_together' => $w, 'winrate' => round($w / $m * 100, 1),
                'events_together' => $vers->unique(fn ($t) => $t->event_id . ':' . (int) $t->occurrence_id)->count(),
                'versions' => $vers->count(), 'last_match' => (int) $last->last_match,
                'parts' => $vers->map(fn ($t) => ['team_id' => (int) $t->team_id, 'name' => $t->name, 'captain' => $t->captain_user_id ? (int) $t->captain_user_id : null, 'event_id' => (int) $t->event_id,
                    'roster' => (string) $t->roster, 'matches' => (int) $t->matches, 'wins' => (int) $t->wins])->all(),
                'city_name' => $last->captain_user_id ? ($cities[$last->captain_user_id] ?? null) : null,
            ];
        }

        return collect($out);
    }

    /** Сортировка строк команд — те же ключи, что orderSql() для пар. */
    private function sortTeams(\Illuminate\Support\Collection $rows, array $f): \Illuminate\Support\Collection
    {
        $s = $f['dir'] === 'asc' ? 1 : -1;
        return $rows->sort(function ($x, $y) use ($f, $s) {
            $keys = match ($f['sort']) {
                'wins' => [['wins_together', $s], ['winrate', -1], ['matches_together', -1]],
                'matches' => [['matches_together', $s], ['winrate', -1], ['wins_together', -1]],
                default => [['winrate', $s], ['matches_together', $s]],
            };
            foreach ($keys as [$k, $dir]) {
                $c = ((float) $x->$k <=> (float) $y->$k) * $dir;
                if ($c !== 0) return $c;
            }
            return $y->last_team_id <=> $x->last_team_id;
        })->values();
    }

    private function schoolOrganizer(int $schoolId): int
    {
        return (int) DB::table('volleyball_schools')->where('id', $schoolId)->where('is_published', true)->value('organizer_id');
    }

    /** ORDER BY по алиасам подзапроса (t.*). */
    private function orderSql(array $f): string
    {
        $d = $f['dir'] === 'asc' ? 'ASC' : 'DESC';
        $tie = 'id DESC';

        return match ($f['sort']) {
            'wins' => "wins_together $d, winrate DESC, matches_together DESC, $tie",
            'matches' => "matches_together $d, winrate DESC, wins_together DESC, $tie",
            default => "winrate $d, matches_together $d, $tie",
        };
    }

    private function minMatches(): int
    {
        return max(1, (int) config('rating.teams_min_matches', 3));
    }

    /** Таблица с местами: связки/команды с числом совместных матчей ≥ rating.teams_min_matches. */
    public function page(array $f, int $perPage, int $page): LengthAwarePaginator
    {
        if ($f['direction'] === 'classic') {
            $all = $this->sortTeams($this->teamRows($f)->where('matches_together', '>=', $this->minMatches()), $f);

            return new LengthAwarePaginator($all->forPage($page, $perPage)->values(), $all->count(), $perPage, $page, ['path' => url()->current()]);
        }
        $main = fn () => DB::query()->fromSub($this->base($f), 't')->where('t.matches_together', '>=', $this->minMatches());
        $total = $main()->count();
        $rows = $main()->orderByRaw($this->orderSql($f))->forPage($page, $perPage)->get();

        return new LengthAwarePaginator($rows, $total, $perPage, $page, ['path' => url()->current()]);
    }

    /** Блок «Мало совместных игр»: меньше порога совместных матчей — без мест и медалей (не больше $limit). */
    public function few(array $f, int $limit = 50)
    {
        if ($f['direction'] === 'classic') {
            return $this->sortTeams($this->teamRows($f)->where('matches_together', '<', $this->minMatches()), $f)->take($limit)->values();
        }

        return DB::query()->fromSub($this->base($f), 't')->where('t.matches_together', '<', $this->minMatches())
            ->orderByRaw($this->orderSql($f))->limit($limit)->get();
    }

    /** «Показать N»: все подходящие под фильтры (и таблица, и блок «Мало совместных игр»). */
    public function count(array $f): int
    {
        if ($f['direction'] === 'classic') return $this->teamRows($f)->count();

        return (int) (clone $this->base($f))->count(DB::raw('1'));
    }

    /** Лучшая связка/команда смотрящего — только из таблицы с местами: место и показатели; null — нет в выборке. */
    public function viewerBest(array $f, ?User $viewer): ?array
    {
        if (!$viewer) return null;
        if ($f['direction'] === 'classic') {
            $ranked = $this->sortTeams($this->teamRows($f)->where('matches_together', '>=', $this->minMatches()), $f);
            foreach ($ranked as $i => $r) {
                if (in_array((int) $viewer->id, $r->all_ids, true)) return ['place' => $i + 1, 'row' => $r];
            }

            return null;
        }
        $main = DB::query()->fromSub($this->base($f), 't')->where('t.matches_together', '>=', $this->minMatches());
        $ranked = DB::query()->fromSub($main, 't')->selectRaw('t.*, ROW_NUMBER() OVER (ORDER BY ' . $this->orderSql($f) . ') as rn');
        $mine = DB::query()->fromSub($ranked, 'r')
            ->where(fn ($w) => $w->where('r.player1_id', $viewer->id)->orWhere('r.player2_id', $viewer->id));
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
