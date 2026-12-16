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
        $viewer = $request->user();
        $svc = new \App\Services\PlayerTeamListService();
        $f = \App\Services\PlayerTeamListService::filters($request, $viewer);
        $page = max(1, (int) $request->input('page', 1));
        $pairs = $svc->page($f, 30, $page);
        $few = $svc->few($f);
        // город по умолчанию (из профиля) ничего не дал — показываем всех, а не пустую страницу
        if ($f['city_default'] && $pairs->total() === 0 && $few->isEmpty()) {
            $f['city'] = null; $f['city_default'] = false;
            $pairs = $svc->page($f, 30, $page);
            $few = $svc->few($f);
        }
        $minMatches = max(1, (int) config('rating.teams_min_matches', 3));
        $dir = $f['direction'];
        $isTeam = $dir === 'classic';
        $levelScope = level_terminology_scope_for_city($viewer?->city_id ? \App\Models\City::find($viewer->city_id) : null);
        $positionNames = (array) __('events.positions');
        $posCodes = ['outside', 'opposite', 'middle', 'setter', 'libero', 'reserve'];
        $photo = function ($u) {
            if (!$u || !$u->avatar_media_id) return null;
            $url = (string) $u->profile_photo_url;
            return ($url === '' || str_starts_with($url, 'https://ui-avatars.com')) ? null : $url;
        };
        $player = function ($u, int $id) use ($photo, $dir, $levelScope) {
            $lv = $u ? (int) ($u->{$dir . '_level'} ?? 0) : 0;
            $ok = $lv >= 1 && $lv <= \App\Services\LevelScaleService::PLATFORM_LEVELS;
            $name = $u ? (trim(($u->last_name ?? '') . ' ' . ($u->first_name ?? '')) ?: '#' . $id) : '#' . $id;

            return ['id' => $id, 'name' => $name, 'short' => $u ? trim(($u->last_name ?? '') . ' ' . mb_substr((string) $u->first_name, 0, 1) . ($u->first_name ? '.' : '')) : '#' . $id,
                'ini' => $u ? mb_strtoupper(mb_substr((string) $u->last_name, 0, 1) . mb_substr((string) $u->first_name, 0, 1)) : '·',
                'ini1' => $u ? (mb_strtoupper(mb_substr((string) ($u->last_name ?: $u->first_name), 0, 1)) ?: '·') : '·',
                'avatar' => $photo($u), 'url' => route('users.show', $id),
                'rating' => ($u && $u->{$dir . '_rating'} !== null) ? number_format((float) $u->{$dir . '_rating'}, 2, '.', '') : null,
                'color' => $ok ? level_color($lv, $levelScope) : '#9e9e9e', 'level' => $ok ? level_name($lv, $levelScope) : ''];
        };

        $avg = function (array $pl) { $v = array_values(array_filter(array_map(fn ($p) => $p['rating'] !== null ? (float) $p['rating'] : null, $pl), fn ($x) => $x !== null)); return $v ? number_format(array_sum($v) / count($v), 2, '.', '') : null; };
        $rows = []; $modals = []; $gamesData = [];
        $coll = $pairs->getCollection()->concat($pairs->hasMorePages() ? collect() : $few)->values();
        $svcT = app(\App\Services\PlayerTournamentListService::class);
        if ($isTeam) {
            $teamIds = $coll->pluck('last_team_id')->all();
            $teamInfo = DB::table('event_teams')->whereIn('id', $teamIds)->get(['id', 'event_id', 'captain_user_id'])->keyBy('id');
            $members = \App\Models\EventTeamMember::query()->whereIn('event_team_id', $teamIds)->where('confirmation_status', 'confirmed')
                ->with('user.media')->orderBy('position_order')->orderBy('id')->get()->groupBy('event_team_id');
            $capUsers = \App\Models\User::whereIn('id', $teamInfo->pluck('captain_user_id')->filter()->unique()->values()->all())->with('media')->get()->keyBy('id');
            $allMatches = $svcT->forRosters($coll->pluck('rosters')->flatten()->map(fn ($v) => (string) $v)->unique()->values()->all());
            // «Совместные игры» объединённой команды — игры всех версий состава, новые сверху
            $matches = [];
            foreach ($coll as $r) {
                $list = [];
                foreach ($r->rosters as $ro) foreach ($allMatches[(string) $ro] ?? [] as $g) $list[] = $g;
                usort($list, fn ($a, $b) => strcmp(implode('', array_reverse(explode('.', (string) $b['date']))), implode('', array_reverse(explode('.', (string) $a['date'])))));
                $matches[(string) $r->roster] = $list;
            }
            foreach ($coll as $r) {
                $key = (string) $r->roster; $tid = (int) $r->last_team_id; $info = $teamInfo[$tid] ?? null;
                $cap = $info && $info->captain_user_id ? ($capUsers[$info->captain_user_id] ?? null) : null;
                $plist = [];
                foreach ($members->get($tid, collect()) as $mem) {
                    $code = $mem->position_code ?: (in_array($mem->role_code, $posCodes, true) ? $mem->role_code : null);
                    $pl = $player($mem->user, (int) $mem->user_id);
                    $pl['position'] = $code ? ($positionNames[$code] ?? null) : null;
                    $pl['captain'] = $mem->role_code === 'captain';
                    $plist[] = $pl;
                }
                $title = $r->team_name ?: (__('players.team_col') . ' #' . $tid);
                $rows[] = ['key' => $key, 'kind' => 'team', 'title' => $title, 'sub' => ($r->game_scheme ? volley_scheme_label($r->game_scheme) . ' · ' : '') . __('players.team_size', ['n' => (int) $r->size]),
                    'avatars' => [['url' => $photo($cap), 'ini' => $cap ? mb_strtoupper(mb_substr($title, 0, 1)) : mb_strtoupper(mb_substr($title, 0, 1))]],
                    'scheme' => $r->game_scheme, 'matches' => (int) $r->matches_together, 'wins' => (int) $r->wins_together, 'winrate' => (float) $r->winrate,
                    'city' => $r->city_name, 'last' => $matches[$key][0]['date'] ?? null, 'tournaments' => count($matches[$key] ?? []), 'few' => (int) $r->matches_together < $minMatches,
                    'mine' => $viewer && in_array((string) $viewer->id, explode(',', $key), true)];
                $modals[$key] = ['avg' => $avg($plist), 'title' => $title, 'avatar' => $photo($cap), 'size' => (int) $r->size, 'scheme' => $r->game_scheme, 'scheme_label' => $r->game_scheme ? volley_scheme_label($r->game_scheme) : '', 'players' => $plist,
                    'url' => $info ? route('tournament.public.team', [$info->event_id, $tid]) : null];
            }
        } else {
            $ids = $coll->pluck('player1_id')->merge($coll->pluck('player2_id'))->unique()->values()->all();
            $users = \App\Models\User::whereIn('id', $ids)->with('media')->get()->keyBy('id');
            $matches = $svcT->forPairs($coll->map(fn ($p) => [(int) $p->player1_id, (int) $p->player2_id])->all());
            foreach ($coll as $r) {
                $a = $player($users[$r->player1_id] ?? null, (int) $r->player1_id); $b = $player($users[$r->player2_id] ?? null, (int) $r->player2_id);
                $key = $r->player1_id . '-' . $r->player2_id;
                $rows[] = ['key' => $key, 'kind' => 'pair', 'title' => $a['short'] . ' + ' . $b['short'], 'sub' => $r->game_scheme ? volley_scheme_label($r->game_scheme) : '',
                    'avatars' => [['url' => $a['avatar'], 'ini' => $a['ini1']], ['url' => $b['avatar'], 'ini' => $b['ini1']]],
                    'scheme' => $r->game_scheme, 'matches' => (int) $r->matches_together, 'wins' => (int) $r->wins_together, 'winrate' => (float) $r->winrate,
                    'city' => $r->city_name, 'last' => $matches[$key][0]['date'] ?? null, 'tournaments' => count($matches[$key] ?? []), 'few' => (int) $r->matches_together < $minMatches,
                    'mine' => $viewer && in_array($viewer->id, [(int) $r->player1_id, (int) $r->player2_id], true)];
                $modals[$key] = ['avg' => $avg([$a, $b]), 'title' => $a['name'] . ' + ' . $b['name'], 'avatar' => null, 'size' => 2, 'scheme' => $r->game_scheme, 'scheme_label' => $r->game_scheme ? volley_scheme_label($r->game_scheme) : '', 'players' => [$a + ['position' => null, 'captain' => false], $b + ['position' => null, 'captain' => false]], 'url' => null];
            }
        }
        foreach ($rows as $row) $gamesData[$row['key']] = $matches[$row['key']] ?? [];

        $best = $svc->viewerBest($f, $viewer);
        $cities = $svc->cityOptions($dir);
        $schools = $svc->schoolOptions($dir, $f['city']);
        $selectedCity = collect($cities)->firstWhere('id', $f['city']);
        $selectedSchool = collect($schools)->firstWhere('id', $f['school']);
        $activeFilters = \App\Services\PlayerTeamListService::activeCount($f);
        $availableSchemes = \App\Services\PlayerTeamListService::SCHEMES[$dir];

        return view('players.teams', compact('f', 'pairs', 'rows', 'few', 'minMatches', 'modals', 'gamesData', 'best', 'cities', 'schools', 'selectedCity', 'selectedSchool', 'activeFilters', 'availableSchemes', 'levelScope'));
    }

    /** «Показать N» в фильтре связок. */
    public function teamsCount(Request $request)
    {
        $f = \App\Services\PlayerTeamListService::filters($request, $request->user());

        return response()->json(['n' => (new \App\Services\PlayerTeamListService())->count($f)]);
    }
}
