<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * График рейтинга игрока по направлению для окна на дашборде /profile.
 * Линия: рейтинг после каждого матча (player_rating_history → шкала 1.00–7.00, как на /user/{id}) плюс точки из журнала
 * правок рейтинга (старт, корректировки, отмены). Вехи — точки с подписью по тапу. Имя организатора в вехах НЕ отдаём.
 */
class PlayerRatingChartService
{
    /** Осветлённые цвета уровней для тёмной темы (контраст на тёмном фоне; синхронно с .pdash-rnumber в style.css). */
    private const DARK_COLORS = [5 => '#CE93D8', 6 => '#BCAAA4', 8 => '#BDBDBD'];

    public function build(User $user, string $dir): array
    {
        $dir = $dir === 'beach' ? 'beach' : 'classic';
        $scope = level_terminology_scope_for_user($user);
        $tz = $user->timezone ?: 'Europe/Moscow';

        $series = [];   // ['ts'=>int(сек), 'r'=>float, 'ms'=>?string, 'ev'=>?string, 'seq'=>int]
        $seq = 0;

        $games = DB::table('player_rating_history as h')
            ->join('events as e', 'e.id', '=', 'h.event_id')
            ->leftJoin('tournament_matches as tm', 'tm.id', '=', 'h.match_id')
            ->where('h.user_id', $user->id)->where('e.direction', $dir)
            ->get(['h.mu_after', 'e.title', DB::raw('COALESCE(tm.scored_at, tm.scheduled_at, h.recorded_at) as at')]);
        foreach ($games as $g) {
            if (!$g->at) {
                continue;
            }
            $series[] = ['ts' => Carbon::parse($g->at, 'UTC')->timestamp, 'r' => RatingScale::toRating((float) $g->mu_after), 'ms' => null, 'ev' => (string) $g->title, 'seq' => $seq++, 'kind' => 'game'];
        }
        $gamesCount = count($games);

        $adj = DB::table('player_rating_adjustments')->where('user_id', $user->id)->where('direction', $dir)->orderBy('id')->get();
        $first = true;
        $last = null;
        foreach ($adj as $a) {
            $ts = Carbon::parse($a->created_at, 'UTC')->timestamp;
            $after = $a->rating_after !== null ? round((float) $a->rating_after, 2) : null;
            $before = $a->rating_before !== null ? number_format((float) $a->rating_before, 2, '.', '') : null;
            if ($a->action === 'confirm') {
                $series[] = ['ts' => $ts, 'r' => $after ?? $last, 'ms' => __('dashboard.ms_confirm'), 'ev' => null, 'seq' => $seq++, 'kind' => 'confirm'];
                continue;
            }
            if ($after === null) {
                continue;
            }
            $rt = number_format($after, 2, '.', '');
            if ($a->action === 'revert') {
                $label = __('dashboard.ms_revert');
            } elseif ($a->source === 'organizer') {
                $label = $before !== null ? __('dashboard.ms_adjust', ['a' => $before, 'b' => $rt]) : __('dashboard.ms_adjust_to', ['b' => $rt]);
            } elseif ($a->source === 'self') {
                $label = __('dashboard.ms_self', ['r' => $rt]);
            } elseif ($a->source === 'test') {
                $label = __('dashboard.ms_test', ['r' => $rt]);
            } else {
                $label = __('dashboard.ms_start', ['r' => $rt]);
            }
            $series[] = ['ts' => $ts, 'r' => $after, 'ms' => $label, 'ev' => null, 'seq' => $seq++, 'kind' => $first ? 'start' : ($a->action === 'revert' ? 'revert' : 'adjust')];
            $first = false;
            $last = $after;
        }

        foreach (DB::table('player_rating_recalcs')->where('user_id', $user->id)->where('direction', $dir)->orderBy('id')->get() as $rc) {
            $series[] = ['ts' => Carbon::parse($rc->applied_at, 'UTC')->timestamp, 'r' => round((float) $rc->rating_after, 2), 'seq' => $seq++, 'kind' => 'recalc', 'ev' => null,
                'ms' => __('dashboard.ms_recalc', ['a' => number_format((float) $rc->rating_before, 2, '.', ''), 'b' => number_format((float) $rc->rating_after, 2, '.', '')])];
        }

        usort($series, fn ($x, $y) => [$x['ts'], $x['seq']] <=> [$y['ts'], $y['seq']]);

        // «confirm» без собственного рейтинга берёт значение предыдущей точки
        $prevR = null;
        foreach ($series as &$p) {
            if ($p['r'] === null) {
                $p['r'] = $prevR;
            }
            $prevR = $p['r'];
        }
        unset($p);
        $series = array_values(array_filter($series, fn ($p) => $p['r'] !== null));

        // смена уровня — веха на точке, где уровень стал другим
        $prevLevel = null;
        foreach ($series as &$p) {
            $lvl = LevelScaleService::platformLevelForRating($p['r']);
            if ($prevLevel !== null && $lvl !== $prevLevel) {
                $when = Carbon::createFromTimestampUTC($p['ts'])->setTimezone($tz)->translatedFormat('j F');
                $ms = __('dashboard.ms_level', ['from' => level_name($prevLevel, $scope), 'to' => level_name($lvl, $scope), 'date' => $when]);
                $p['ms'] = $p['ms'] ? $p['ms'] . "\n" . $ms : $ms;
                $p['lv'] = $lvl;
                $p['lvl_label'] = '→ ' . level_name($lvl, $scope);
            }
            $prevLevel = $lvl;
        }
        unset($p);

        $points = array_map(fn ($p) => [
            'x'  => $p['ts'] * 1000,
            'y'  => $p['r'],
            'd'  => Carbon::createFromTimestampUTC($p['ts'])->setTimezone($tz)->format('d.m.Y'),
            'ms' => $p['ms'],
            'ev' => $p['ev'],
            'k'  => $p['kind'],
            'lv' => $p['lv'] ?? null,
            'lt' => $p['lvl_label'] ?? null,
            'lc' => isset($p['lv']) ? level_color($p['lv'], $scope) : null,
            'ld' => isset($p['lv']) ? (self::DARK_COLORS[$p['lv']] ?? level_color($p['lv'], $scope)) : null,
        ], $series);

        $max = LevelScaleService::PLATFORM_LEVELS;
        $bands = [];
        for ($l = 1; $l <= $max; $l++) {
            $bands[] = [
                'from'  => (float) LevelScaleService::platformRatingFrom($l),
                'to'    => $l < $max ? (float) LevelScaleService::platformRatingFrom($l + 1) : 7.0,
                'color' => level_color($l, $scope),
                'dark'  => self::DARK_COLORS[$l] ?? level_color($l, $scope),
                'name'  => level_name($l, $scope),
            ];
        }

        $rating = PlayerRatingService::rating($user, $dir);

        // «Рабочая зона» оси Y (кусочно-линейная ось в JS): min…max всех точек игрока (старт, вехи, матчи, текущий рейтинг) с запасом 0.2,
        // деления кратны 0.25 (шаг 0.5/1 — при большом размахе), высота не меньше 0.75, клип к 1.00–7.00. Остальные уровни рисуются
        // сжатыми полосками у краёв; зона пересчитывается по данным при каждой загрузке.
        $ys = array_column($points, 'y');
        if ($rating !== null) {
            $ys[] = $rating;
        }
        $yMin = 1.0;
        $yMax = 7.0;
        $yStep = 1.0;
        if ($ys) {
            $yMin = min($ys) - 0.2;
            $yMax = max($ys) + 0.2;
            if ($yMax - $yMin < 0.75) {
                $mid = ($yMax + $yMin) / 2;
                $yMin = $mid - 0.375;
                $yMax = $mid + 0.375;
            }
            $span = $yMax - $yMin;
            $yStep = $span <= 2.5 ? 0.25 : ($span <= 4.5 ? 0.5 : 1.0);
            $yMin = floor(round($yMin / $yStep, 6)) * $yStep;
            $yMax = ceil(round($yMax / $yStep, 6)) * $yStep;
            $yMin = round(max(1.0, $yMin), 2);
            $yMax = round(min(7.0, $yMax), 2);
            if ($yMax - $yMin < 0.75) {
                $yMin <= 1.0 ? $yMax = min(7.0, $yMin + 0.75) : $yMin = max(1.0, $yMax - 0.75);
            }
        }

        // Итог изменения: от первой точки истории до текущего рейтинга («+0.62»); нет истории / ноль — не показываем
        $delta = null;
        if (count($points) >= 2 && $rating !== null) {
            $d = round($rating - $points[0]['y'], 2);
            if (abs($d) >= 0.01) {
                $delta = [
                    'text'  => ($d > 0 ? '+' : '−') . number_format(abs($d), 2, '.', ''),
                    'up'    => $d > 0,
                ];
            }
        }

        return [
            'dir'         => $dir,
            'y_min'       => $yMin,
            'y_max'       => $yMax,
            'y_step'      => $yStep,
            'delta'       => $delta,
            'games'       => $gamesCount,
            'provisional' => $gamesCount > 0 && $gamesCount < (int) config('rating.preliminary_min_matches', 5),
            'rating'      => $rating,
            'points'      => $points,
            'bands'       => $bands,
        ];
    }

    /** Ближайшие турниры в городе игрока, подходящие по диапазону рейтинга (для пустого графика и «Как поднять рейтинг»). */
    public function nearbyTournaments(User $user, string $dir, int $limit = 3, bool $ratedGames = false): array
    {
        $dir = $dir === 'beach' ? 'beach' : 'classic';
        $rating = PlayerRatingService::rating($user, $dir);

        $q = DB::table('event_occurrences as eo')
            ->join('events as e', 'e.id', '=', 'eo.event_id')
            ->leftJoin('locations as l', 'l.id', '=', 'e.location_id')
            ->where('e.direction', $dir)->where('e.visibility', 'public')
            ->when($ratedGames, fn ($w) => $w->where('e.format', 'game')->where('e.stats_rated', true), fn ($w) => $w->where('e.format', 'tournament'))
            ->where('eo.starts_at', '>', now())->whereNull('eo.cancelled_at');
        if ($user->city_id) {
            $q->where('l.city_id', $user->city_id);
        }
        if ($rating !== null) {
            $q->where(fn ($w) => $w->whereNull("eo.{$dir}_rating_min")->orWhere("eo.{$dir}_rating_min", '<=', $rating))
              ->where(fn ($w) => $w->whereNull("eo.{$dir}_rating_max")->orWhere("eo.{$dir}_rating_max", '>=', $rating));
        }
        $tz = $user->timezone ?: 'Europe/Moscow';

        return $q->orderBy('eo.starts_at')->limit($limit)->get(['e.id as event_id', 'e.title', 'eo.id as occurrence_id', 'eo.starts_at'])
            ->map(fn ($r) => [
                'title' => (string) $r->title,
                'when'  => Carbon::parse($r->starts_at, 'UTC')->setTimezone($tz)->translatedFormat('j F, H:i'),
                'url'   => url('/events/' . $r->event_id . '?occurrence=' . $r->occurrence_id),
            ])->all();
    }

    /**
     * Лента изменений рейтинга для /profile/rating (новые сверху): матчи (турнир / рейтинговая игра, дата, мероприятие, итог, Δ)
     * и события журнала: старт, корректировка организатором (БЕЗ имени), отмена, подтверждение уровня.
     *
     * @return array<int,array{ts:int,kind:string,date:string,title:string,sub:?string,delta:?string,up:?bool}>
     */
    public function timeline(User $user, string $dir): array
    {
        $dir = $dir === 'beach' ? 'beach' : 'classic';
        $tz = $user->timezone ?: 'Europe/Moscow';
        $fmtDate = fn (int $ts) => Carbon::createFromTimestampUTC($ts)->setTimezone($tz)->translatedFormat('j F Y');
        $rows = [];
        $seq = 0;

        $games = DB::table('player_rating_history as h')
            ->join('events as e', 'e.id', '=', 'h.event_id')
            ->leftJoin('tournament_matches as tm', 'tm.id', '=', 'h.match_id')
            ->leftJoin('tournament_stages as ts', 'ts.id', '=', 'tm.stage_id')
            ->where('h.user_id', $user->id)->where('e.direction', $dir)
            ->get(['h.mu_before', 'h.mu_after', 'e.id as event_id', 'e.title', 'ts.type as stage_type', DB::raw('COALESCE(tm.scored_at, tm.scheduled_at, h.recorded_at) as at')]);
        foreach ($games as $g) {
            if (!$g->at) {
                continue;
            }
            $ts = Carbon::parse($g->at, 'UTC')->timestamp;
            $d = round(RatingScale::toRating((float) $g->mu_after) - RatingScale::toRating((float) $g->mu_before), 2);
            $rows[] = [
                'ts' => $ts, 'seq' => $seq++, 'kind' => 'game', 'date' => $fmtDate($ts),
                'title' => (string) $g->title,
                'sub' => ($g->stage_type === 'friendly' ? __('dashboard.tl_rated_game') : __('dashboard.tl_tournament')) . ' · ' . ((float) $g->mu_after >= (float) $g->mu_before ? __('dashboard.tl_win') : __('dashboard.tl_loss')),
                'delta' => $d == 0 ? null : (($d > 0 ? '+' : '−') . number_format(abs($d), 2, '.', '')),
                'up' => $d == 0 ? null : $d > 0,
                'url' => url('/events/' . $g->event_id),
            ];
        }

        $adj = DB::table('player_rating_adjustments')->where('user_id', $user->id)->where('direction', $dir)->orderBy('id')->get();
        $first = true;
        foreach ($adj as $a) {
            $ts = Carbon::parse($a->created_at, 'UTC')->timestamp;
            $before = $a->rating_before !== null ? number_format((float) $a->rating_before, 2, '.', '') : null;
            $after = $a->rating_after !== null ? number_format((float) $a->rating_after, 2, '.', '') : null;
            if ($a->action === 'confirm') {
                $rows[] = ['ts' => $ts, 'seq' => $seq++, 'kind' => 'confirm', 'date' => $fmtDate($ts), 'title' => __('dashboard.tl_confirm'), 'sub' => null, 'delta' => null, 'up' => null];
                continue;
            }
            if ($a->action === 'revert') {
                $rows[] = ['ts' => $ts, 'seq' => $seq++, 'kind' => 'revert', 'date' => $fmtDate($ts), 'title' => __('dashboard.tl_revert'), 'sub' => null, 'delta' => null, 'up' => null];
                continue;
            }
            if ($after === null) {
                continue;
            }
            if ($first) {
                $title = $a->source === 'self' ? __('dashboard.tl_start_self', ['r' => $after])
                    : ($a->source === 'test' ? __('dashboard.tl_start_test', ['r' => $after]) : __('dashboard.tl_start', ['r' => $after]));
                $kind = 'start';
            } elseif ($a->source === 'organizer') {
                $title = $before !== null ? __('dashboard.tl_adjust', ['a' => $before, 'b' => $after]) : __('dashboard.tl_adjust_to', ['b' => $after]);
                $kind = 'adjust';
            } elseif ($a->source === 'test') {
                $title = __('dashboard.tl_test', ['r' => $after]);
                $kind = 'adjust';
            } else {
                $title = __('dashboard.tl_self', ['r' => $after]);
                $kind = 'adjust';
            }
            $first = false;
            $rows[] = ['ts' => $ts, 'seq' => $seq++, 'kind' => $kind, 'date' => $fmtDate($ts), 'title' => $title, 'sub' => null, 'delta' => null, 'up' => null];
        }

        foreach (DB::table('player_rating_recalcs')->where('user_id', $user->id)->where('direction', $dir)->orderBy('id')->get() as $rc) {
            $ts = Carbon::parse($rc->applied_at, 'UTC')->timestamp;
            $d = round((float) $rc->rating_after - (float) $rc->rating_before, 2);
            $rows[] = ['ts' => $ts, 'seq' => $seq++, 'kind' => 'recalc', 'date' => $fmtDate($ts),
                'title' => __('dashboard.tl_recalc', ['a' => number_format((float) $rc->rating_before, 2, '.', ''), 'b' => number_format((float) $rc->rating_after, 2, '.', '')]),
                'sub' => null, 'delta' => $d == 0 ? null : (($d > 0 ? '+' : '−') . number_format(abs($d), 2, '.', '')), 'up' => $d == 0 ? null : $d > 0];
        }

        usort($rows, fn ($x, $y) => [$y['ts'], $y['seq']] <=> [$x['ts'], $x['seq']]);

        return $rows;
    }

    /**
     * «Как поднять рейтинг»: ближайшие турниры и рейтинговые игры в городе игрока, подходящие по его рейтингу.
     *
     * @return array{tournaments:array,games:array}
     */
    public function raiseOptions(User $user, string $dir, int $limit = 3): array
    {
        $dir = $dir === 'beach' ? 'beach' : 'classic';

        return [
            'tournaments' => $this->nearbyTournaments($user, $dir, $limit),
            'games'       => $this->nearbyTournaments($user, $dir, $limit, true),
        ];
    }
}
