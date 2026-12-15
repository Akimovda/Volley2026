<?php

namespace App\Http\Controllers;

use App\Models\PlayerCareerStats;
use App\Services\PlayerRatingListService;
use App\Models\PlayerPairStats;
use App\Models\PlayerRatingHistory;
use App\Models\TournamentSeason;
use App\Models\TournamentSeasonStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlayerRatingController extends Controller
{
    /**
     * GET /players/rating — «Рейтинг игроков»: список с фильтрами (город, школа, рейтинг, период, схема, пол, партнёры, подтверждённый).
     * Все фильтры — в адресе (GET). Место считается внутри отфильтрованной выборки.
     */
    public function index(Request $request, PlayerRatingListService $svc)
    {
        $viewer = $request->user();
        $f = PlayerRatingListService::filters($request, $viewer);
        $perPage = 50;

        $seasons = TournamentSeason::where('status', '!=', 'draft')->orderByDesc('starts_at')->get(['id', 'name', 'direction', 'status']);
        if ($f['season_id'] && !$seasons->contains('id', $f['season_id'])) {
            $f['season_id'] = null;
        }
        $isSeasonMode = (bool) $f['season_id'];
        $seasonDirection = $isSeasonMode ? PlayerRatingListService::seasonDirection($f['season_id']) : null;
        $dataDir = $seasonDirection ?: $f['direction'];
        if ($isSeasonMode) $f['direction'] = $seasonDirection;

        $page = max(1, (int) $request->input('page', 1));
        $players = $svc->page($f, 'main', $perPage, $page);
        $prelim = null;
        if (!$isSeasonMode) {
            $prelim = $svc->page($f, 'prelim', $perPage, max(1, (int) $request->input('prelim_page', 1)), 'prelim_page');
        }
        // город по умолчанию (из профиля) не должен оставлять пустую страницу: если по нему никого нет — показываем всех
        if ($f['city_default'] && $players->total() === 0 && ($prelim?->total() ?? 0) === 0) {
            $f['city'] = null; $f['city_default'] = false;
            $players = $svc->page($f, 'main', $perPage, $page);
            if (!$isSeasonMode) $prelim = $svc->page($f, 'prelim', $perPage, 1, 'prelim_page');
        }

        $rows = $players->getCollection()->merge($prelim?->getCollection() ?? collect());
        $ids = $rows->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        \App\Services\RatingDeltaService::preload($ids, [$dataDir]);
        $ratingUsers = \App\Models\User::whereIn('id', $ids)->with('media')->get()->keyBy('id');
        $seasonExtra = [];
        if ($isSeasonMode && $ids) {
            foreach (TournamentSeasonStats::where('season_id', $f['season_id'])->whereIn('user_id', $ids)->with('league')->get() as $st) {
                $seasonExtra[(int) $st->user_id] = ['league' => $st->league?->name, 'rounds' => (int) $st->rounds_played];
            }
        }

        $viewerRow = $svc->viewerRow($f, $viewer);
        $cities = $svc->cityOptions($dataDir);
        $schools = $svc->schoolOptions($dataDir, $f['city']);
        $levelScope = level_terminology_scope_for_city($viewer?->city_id ? \App\Models\City::find($viewer->city_id) : null);
        $total = $players->total() + ($prelim?->total() ?? 0);
        $updatedAt = $svc->updatedAt($dataDir);
        $activeFilters = PlayerRatingListService::activeCount($f);
        $selectedCity = collect($cities)->firstWhere('id', $f['city']);
        $selectedSchool = collect($schools)->firstWhere('id', $f['school']);
        $seasonName = $isSeasonMode ? $seasons->firstWhere('id', $f['season_id'])?->name : null;

        return view('players.rating', compact(
            'f', 'players', 'prelim', 'ratingUsers', 'seasons', 'isSeasonMode', 'seasonDirection', 'dataDir', 'seasonExtra', 'viewerRow',
            'cities', 'schools', 'levelScope', 'total', 'updatedAt', 'activeFilters', 'selectedCity', 'selectedSchool', 'seasonName'
        ));
    }

    /** GET /players/rating/count — «Показать N игроков» для шторки фильтра (те же параметры, что у страницы). */
    public function count(Request $request, PlayerRatingListService $svc)
    {
        $f = PlayerRatingListService::filters($request, $request->user());
        if ($f['season_id']) $f['direction'] = PlayerRatingListService::seasonDirection($f['season_id']) ?: $f['direction'];

        return response()->json(['n' => $svc->count($f)['total']]);
    }

    /**
     * GET /players/teams — связки и команды.
     */
    public function teams(Request $request)
    {
        $direction = $request->input('direction', 'beach');
        $scheme    = $request->input('scheme');
        $sort      = $request->input('sort', 'winrate');
        $search    = $request->input('search');

        // Классика — игроков больше двух: считаем по командам (одинаковый состав), а не по парам
        if ($direction === 'classic') {
            return $this->teamsClassic($request, $scheme, $sort, $search);
        }

        $query = PlayerPairStats::query()
            ->join('users as u1', 'u1.id', '=', 'player_pair_stats.player1_id')
            ->join('users as u2', 'u2.id', '=', 'player_pair_stats.player2_id')
            ->where('u1.is_placeholder', false)->where('u2.is_placeholder', false) // пустышки не показываем
            ->where('player_pair_stats.direction', $direction)
            ->where('player_pair_stats.matches_together', '>', 0)
            ->selectRaw("player_pair_stats.*,
                u1.first_name as p1_first, u1.last_name as p1_last,
                u2.first_name as p2_first, u2.last_name as p2_last,
                CASE WHEN matches_together > 0
                    THEN ROUND(wins_together::decimal / matches_together * 100, 1)
                    ELSE 0 END as winrate");

        if ($scheme) {
            $query->where('player_pair_stats.game_scheme', $scheme);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereRaw(\App\Support\NameSearch::ilike('u1.first_name'), [\App\Support\NameSearch::text("%$search%")])
                  ->orWhereRaw(\App\Support\NameSearch::ilike('u1.last_name'), [\App\Support\NameSearch::text("%$search%")])
                  ->orWhereRaw(\App\Support\NameSearch::ilike('u2.first_name'), [\App\Support\NameSearch::text("%$search%")])
                  ->orWhereRaw(\App\Support\NameSearch::ilike('u2.last_name'), [\App\Support\NameSearch::text("%$search%")]);
            });
        }

        match ($sort) {
            'wins'    => $query->orderByDesc('wins_together'),
            'matches' => $query->orderByDesc('matches_together'),
            default   => $query->orderByDesc('winrate')->orderByDesc('matches_together'),
        };

        $pairs = $query->paginate(30)->withQueryString();

        // Аватары игроков пар: один запрос + eager load media (profile_photo_url иначе даёт N+1)
        $userIds = $pairs->getCollection()->pluck('player1_id')
            ->merge($pairs->getCollection()->pluck('player2_id'))->unique()->values();
        $pairUsers = \App\Models\User::whereIn('id', $userIds)->with('media')->get()->keyBy('id');

        $availableSchemes = $direction === 'beach'
            ? ['2x2', '3x3', '4x4']
            : ['4x4', '4x2', '5x1', '5x1_libero'];

        // Турниры пар для всплывающего окна в колонке «Игр вместе»
        $gamesData = app(\App\Services\PlayerTournamentListService::class)->forPairs(
            $pairs->getCollection()->map(fn ($p) => [(int) $p->player1_id, (int) $p->player2_id])->all()
        );

        return view('players.teams', compact(
            'pairs', 'pairUsers', 'gamesData', 'direction', 'sort', 'scheme', 'availableSchemes', 'search'
        ));
    }


    /**
     * Классика: «команда» = одинаковый набор подтверждённых игроков в разных турнирах.
     * Статистика — по завершённым зачётным матчам (как TournamentMatch::ratable()).
     */
    private function teamsClassic(Request $request, ?string $scheme, string $sort, ?string $search)
    {
        $rosters = DB::table('event_teams as t')
            ->join('event_team_members as m', function ($j) {
                $j->on('m.event_team_id', '=', 't.id')->where('m.confirmation_status', '=', 'confirmed');
            })
            ->where('t.team_kind', 'classic_team')
            ->groupBy('t.id', 't.name')
            ->havingRaw('COUNT(*) >= 2')
            ->selectRaw("t.id as team_id, t.name, string_agg(m.user_id::text, ',' ORDER BY m.user_id) as roster, COUNT(*) as size");

        $matchesBase = fn (string $col, string $won) => DB::table('tournament_matches as tm')
            ->join('tournament_stages as st', 'st.id', '=', 'tm.stage_id')
            ->join('events as ev', 'ev.id', '=', 'st.event_id')
            ->leftJoin('event_tournament_settings as ets', 'ets.event_id', '=', 'ev.id')
            ->where('tm.status', 'completed')
            ->whereNotNull("tm.$col")
            ->whereNotNull('tm.winner_team_id')
            ->whereRaw('(tm.is_tiebreaker IS NULL OR tm.is_tiebreaker = false)')
            ->whereRaw("(st.type <> 'friendly' OR ev.stats_rated = true)")
            ->selectRaw("tm.id as match_id, tm.$col as team_id, ($won) as won, ets.game_scheme as scheme");

        $sides = $matchesBase('team_home_id', 'tm.winner_team_id = tm.team_home_id')
            ->unionAll($matchesBase('team_away_id', 'tm.winner_team_id = tm.team_away_id'));

        $agg = DB::query()
            ->fromSub($rosters, 'r')
            ->joinSub($sides, 'sd', 'sd.team_id', '=', 'r.team_id')
            ->groupBy('r.roster')
            ->selectRaw("r.roster,
                COUNT(*) as matches_together,
                SUM(CASE WHEN sd.won THEN 1 ELSE 0 END) as wins_together,
                MAX(r.size) as size,
                (array_agg(r.team_id ORDER BY sd.match_id DESC))[1] as last_team_id,
                (array_agg(r.name ORDER BY sd.match_id DESC))[1] as team_name,
                (array_agg(sd.scheme ORDER BY sd.match_id DESC))[1] as game_scheme");

        $query = DB::query()->fromSub($agg, 'x')
            ->selectRaw("x.*, ROUND(wins_together::decimal / matches_together * 100, 1) as winrate");

        if ($scheme) {
            $query->where('x.game_scheme', $scheme);
        }
        if ($search) {
            $like = \App\Support\NameSearch::text('%' . $search . '%');
            $query->where(function ($q) use ($like) {
                $q->whereRaw(\App\Support\NameSearch::ilike('x.team_name'), [$like])
                  ->orWhereRaw("EXISTS (SELECT 1 FROM users u
                        WHERE u.id = ANY(string_to_array(x.roster, ',')::bigint[])
                          AND (" . \App\Support\NameSearch::ilike('u.first_name') . " OR " . \App\Support\NameSearch::ilike('u.last_name') . "))", [$like, $like]);
            });
        }

        match ($sort) {
            'wins'    => $query->orderByDesc('wins_together'),
            'matches' => $query->orderByDesc('matches_together'),
            default   => $query->orderByDesc('winrate')->orderByDesc('matches_together'),
        };

        $pairs = $query->paginate(30)->withQueryString();

        // Состав последней версии команды — для всплывающего окна
        $teamIds = $pairs->getCollection()->pluck('last_team_id')->all();
        $members = \App\Models\EventTeamMember::query()
            ->whereIn('event_team_id', $teamIds)
            ->where('confirmation_status', 'confirmed')
            ->with('user.media')
            ->orderBy('position_order')->orderBy('id')
            ->get()->groupBy('event_team_id');

        $positionNames = __('events.positions');
        $posCodes = ['outside', 'opposite', 'middle', 'setter', 'libero', 'reserve'];
        $teamRosters = [];
        foreach ($teamIds as $tid) {
            $list = [];
            foreach ($members->get($tid, collect()) as $mem) {
                $code = $mem->position_code ?: (in_array($mem->role_code, $posCodes, true) ? $mem->role_code : null);
                $u = $mem->user;
                $list[] = [
                    'id'       => $mem->user_id,
                    'name'     => $u ? (trim(($u->last_name ?? '') . ' ' . ($u->first_name ?? '')) ?: '#' . $mem->user_id) : '#' . $mem->user_id,
                    'avatar'   => $u?->profile_photo_url,
                    'url'      => route('users.show', $mem->user_id),
                    'position' => $code ? ($positionNames[$code] ?? null) : null,
                    'captain'  => $mem->role_code === 'captain',
                ];
            }
            $teamRosters[$tid] = $list;
        }

        $direction = 'classic';
        $pairUsers = collect();
        $availableSchemes = ['4x4', '4x2', '5x1', '5x1_libero'];

        // Турниры команд (по составу) для всплывающего окна в колонке «Игр вместе»
        $gamesData = app(\App\Services\PlayerTournamentListService::class)->forRosters(
            $pairs->getCollection()->pluck('roster')->map(fn ($v) => (string) $v)->all()
        );

        // Аватары капитанов (последняя версия состава) — рядом с названием команды
        $captainIds = DB::table('event_teams')->whereIn('id', $teamIds)->pluck('captain_user_id', 'id');
        $captainUsers = \App\Models\User::whereIn('id', $captainIds->filter()->unique()->values()->all())->with('media')->get()->keyBy('id');
        $captainAvatars = [];
        foreach ($captainIds as $tid => $uid) {
            $captainAvatars[$tid] = ($captainUsers[$uid] ?? null)?->profile_photo_url;
        }

        return view('players.teams', compact(
            'pairs', 'pairUsers', 'teamRosters', 'captainAvatars', 'gamesData', 'direction', 'sort', 'scheme', 'availableSchemes', 'search'
        ));
    }
}
