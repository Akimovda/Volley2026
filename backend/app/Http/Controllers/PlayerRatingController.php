<?php

namespace App\Http\Controllers;

use App\Models\PlayerCareerStats;
use App\Models\PlayerPairStats;
use App\Models\PlayerRatingHistory;
use App\Models\TournamentSeason;
use App\Models\TournamentSeasonStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlayerRatingController extends Controller
{
    /**
     * GET /players/rating — таблица рейтинга игроков.
     */
    public function index(Request $request)
    {
        $direction = in_array($request->input('direction'), ['classic', 'beach'], true) ? $request->input('direction') : 'beach';
        $sort      = $request->input('sort', 'rating');
        $dir       = $request->input('dir', 'desc');
        $search    = $request->input('search');
        $seasonId  = $request->input('season_id');
        $perPage   = 30;

        $seasons = TournamentSeason::where('status', '!=', 'draft')
            ->orderByDesc('starts_at')
            ->get(['id', 'name', 'direction', 'status']);

        if ($seasonId) {
            $seasonDir = $seasons->firstWhere('id', (int) $seasonId)?->direction;
            $seasonDir = in_array($seasonDir, ['classic', 'beach'], true) ? $seasonDir : 'classic';
            $players = $this->seasonRating($seasonId, $sort, $dir, $search, $perPage, $seasonDir);
            $isSeasonMode = true;
            $seasonDirection = $seasonDir;
        } else {
            $seasonDirection = null;
            $players = $this->careerRating($direction, $sort, $dir, $search, $perPage);
            $prelim = $this->preliminaryRating($direction, $search, $perPage);
            $isSeasonMode = false;
        }
        $prelim ??= null;

        // изменение рейтинга за последнее мероприятие (<x-rating-delta>) — одним запросом на страницу
        if (!$isSeasonMode) {
            \App\Services\RatingDeltaService::preload($players->pluck('user_id')->merge($prelim->pluck('user_id'))->all(), [$direction]);
        }
        $allRows = $players->getCollection()->merge($prelim?->getCollection() ?? collect());

        // Турниры игроков для всплывающего окна в колонке «Игры»
        $gamesData = app(\App\Services\PlayerTournamentListService::class)->forPlayers(
            $allRows->pluck('user_id')->map(fn ($v) => (int) $v)->all(),
            (string) $direction,
            $isSeasonMode ? (int) $seasonId : null
        );

        // Аватары игроков (в шапке всплывающего окна): один запрос + eager load media
        $ratingUsers = \App\Models\User::whereIn('id', $allRows->pluck('user_id')->all())->with('media')->get()->keyBy('id');

        return view('players.rating', compact(
            'players', 'prelim', 'gamesData', 'ratingUsers', 'direction', 'sort', 'dir', 'search',
            'seasons', 'seasonId', 'isSeasonMode', 'seasonDirection'
        ));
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

    // ---------------------------------------------------------------

    private function careerRating(string $direction, string $sort, string $dir, ?string $search, int $perPage)
    {
        $query = PlayerCareerStats::query()
            ->join('users', 'users.id', '=', 'player_career_stats.user_id')
            ->where('player_career_stats.direction', $direction)
            ->where('users.is_placeholder', false) // пустышки не показываем в публичных рейтингах
            ->where('player_career_stats.total_matches', '>', 0)
            // в таблице с местами — только игроки с 5+ учтёнными матчами в направлении (rating.preliminary_min_matches);
            // остальные — отдельным блоком (preliminaryRating), без мест и медалей
            ->where("users.{$direction}_rating_games", '>=', (int) config('rating.preliminary_min_matches', 5))
            ->selectRaw("player_career_stats.*, users.first_name, users.last_name, users.city_id,
                users.{$direction}_rating as player_rating, users.{$direction}_rating_provisional as player_provisional");

        if ($search) {
            $query->where(fn($q) => $q
                ->whereRaw(\App\Support\NameSearch::ilike('users.first_name'), [\App\Support\NameSearch::text("%$search%")])
                ->orWhereRaw(\App\Support\NameSearch::ilike('users.last_name'), [\App\Support\NameSearch::text("%$search%")]));
        }

        $dir = $dir === 'asc' ? 'asc' : 'desc';
        match ($sort) {
            'wins'    => $query->orderBy('total_wins', $dir),
            'games'   => $query->orderBy('total_matches', $dir),
            'meetings'=> $query->orderBy('unique_opponents', $dir),
            default   => $query->orderByRaw("users.{$direction}_rating {$dir} NULLS LAST")->orderByDesc('mu'), // рейтинг 1.00–7.00 (из μ), не CR
        };

        return $query->paginate($perPage)->withQueryString();
    }

    /** «Предварительный рейтинг — меньше 5 матчей»: 1–4 учтённых матча в направлении, по рейтингу, без мест. Без матчей — не показываем. */
    private function preliminaryRating(string $direction, ?string $search, int $perPage)
    {
        $min = (int) config('rating.preliminary_min_matches', 5);
        $query = PlayerCareerStats::query()
            ->join('users', 'users.id', '=', 'player_career_stats.user_id')
            ->where('player_career_stats.direction', $direction)
            ->where('users.is_placeholder', false)
            ->where('player_career_stats.total_matches', '>', 0)
            ->where("users.{$direction}_rating_games", '>=', 1)
            ->where("users.{$direction}_rating_games", '<', $min)
            ->selectRaw("player_career_stats.*, users.first_name, users.last_name, users.city_id,
                users.{$direction}_rating as player_rating, users.{$direction}_rating_provisional as player_provisional");

        if ($search) {
            $query->where(fn ($q) => $q
                ->whereRaw(\App\Support\NameSearch::ilike('users.first_name'), [\App\Support\NameSearch::text("%$search%")])
                ->orWhereRaw(\App\Support\NameSearch::ilike('users.last_name'), [\App\Support\NameSearch::text("%$search%")]));
        }

        return $query->orderByRaw("users.{$direction}_rating DESC NULLS LAST")->orderByDesc('mu')->orderBy('users.id')
            ->paginate($perPage, ['*'], 'prelim_page')->withQueryString();
    }

    private function seasonRating(int $seasonId, string $sort, string $dir, ?string $search, int $perPage, string $seasonDir = 'classic')
    {
        $query = TournamentSeasonStats::where('season_id', $seasonId)
            ->whereHas('user', fn ($q) => $q->where('is_placeholder', false)) // пустышки не показываем
            ->where('matches_played', '>=', 1)
            ->with(['user', 'league']);

        if ($search) {
            $query->whereHas('user', fn($q) => $q
                ->whereRaw(\App\Support\NameSearch::ilike('first_name'), [\App\Support\NameSearch::text("%$search%")])
                ->orWhereRaw(\App\Support\NameSearch::ilike('last_name'), [\App\Support\NameSearch::text("%$search%")]));
        }

        $dir = $dir === 'asc' ? 'asc' : 'desc';
        match ($sort) {
            'games'   => $query->orderBy('matches_played', $dir),
            'wins'    => $query->orderBy('matches_won', $dir),
            // рейтинг игрока 1.00–7.00 (общий, из игр), не сезонный CR и не Эло
            default   => $query->orderByRaw("(select u.{$seasonDir}_rating from users u where u.id = tournament_season_stats.user_id) {$dir} NULLS LAST")->orderByDesc('matches_won'),
        };

        return $query->paginate($perPage)->withQueryString();
    }
}
