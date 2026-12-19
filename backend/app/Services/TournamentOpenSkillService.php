<?php

namespace App\Services;

use App\Models\PlayerCareerStats;
use App\Models\TournamentMatch;
use App\Models\TournamentStage;
use App\Models\TournamentSeasonStats;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TournamentOpenSkillService
{
    const INITIAL_MU    = 25.0;
    const INITIAL_SIGMA = 8.333;
    const BETA          = 4.1667;
    const TAU           = 0.0833;
    const MIN_SIGMA     = 0.5;

    // ---------------------------------------------------------------
    //  Public API
    // ---------------------------------------------------------------

    /**
     * Обновить рейтинги по итогам матча.
     */
    public function processMatchByIds(
        array $winnerIds,
        array $loserIds,
        string $direction,
        ?int $seasonId = null,
        ?int $leagueId = null,
        ?int $eventId  = null,
        ?int $matchId  = null,
        float $weight = 1.0,
        array $shiftIds = [],
        ?string $at = null,
        ?array $sets = null,
        ?string $eveningKey = null,
        ?array $setPlayers = null,
        ?array $seatWeight = null,
        ?array $deltaScale = null
    ): void {
        if (empty($winnerIds) || empty($loserIds)) return;

        $allIds    = array_unique(array_merge($winnerIds, $loserIds));
        $careerMap = PlayerCareerStats::whereIn('user_id', $allIds)
            ->where('direction', $direction)
            ->get()
            ->keyBy('user_id');

        foreach ($allIds as $uid) {
            if (!$careerMap->has($uid)) {
                $cs = PlayerCareerStats::firstOrCreate(
                    ['user_id' => $uid, 'direction' => $direction],
                    ['mu' => self::INITIAL_MU, 'sigma' => self::INITIAL_SIGMA, 'mu_peak' => self::INITIAL_MU]
                );
                $careerMap->put($uid, $cs);
            }
        }

        // --- Старт игрока и точки отсчёта (заявленный рейтинг, правки организатора) на момент матча ---
        $strength = [];
        $caps = [];
        $nBefore = null;   // учтённые матчи игроков в направлении до этого матча (для v2.2); null — не считается (нет даты матча)
        if ($at !== null) {
            foreach ($allIds as $uid) {
                $this->applyAnchors((int) $uid, $direction, $careerMap->get($uid), $at);
            }
            // «надёжная» сила игроков в этом матче — по состоянию НА МОМЕНТ матча (до учёта самого матча)
            $min = (int) config('rating.preliminary_min_matches', 5);
            $fastN = (int) config('rating.fast_converge_matches', 5);
            $capBase = (float) config('rating.max_delta_per_match', 0.20);
            $capFirst = config('rating.fast_converge_enabled', false) ? (float) config('rating.max_delta_first_matches', 0.40) : $capBase;
            $b = max(1e-9, (float) config('rating.b', 0.20));
            $neutral = (float) config('rating.unknown_rating', 3.00);
            $prelimLosers = 0;
            foreach ($allIds as $uid) {
                $n = (int) ($this->games[$direction][$uid] ?? 0);
                $nBefore[$uid] = $n;
                $caps[$uid] = ($n < $fastN ? max($capFirst, $capBase) : $capBase) / $b;   // в единицах μ
                if (in_array($uid, $loserIds, true) && $n < $min) $prelimLosers++;
                if (!config('rating.reliability_enabled', true)) continue;
                $raw = RatingScale::toRating((float) $careerMap->get($uid)->mu);
                $adj = $raw;
                if ($n < $min) {
                    $adj = $neutral + ($adj - $neutral) * ($n / $min);
                }
                if (abs($adj - $raw) > 1e-9) $strength[$uid] = $adj;
            }
            $this->stats['matches']++;
            if ($prelimLosers > 0) $this->stats['with_prelim_loser']++;
            if ($prelimLosers * 2 > count($loserIds)) $this->stats['majority_prelim_loser']++;
            foreach ($allIds as $uid) {
                $this->games[$direction][$uid] = ($this->games[$direction][$uid] ?? 0) + 1;
                $this->gamesSinceAnchor[$direction][$uid] = ($this->gamesSinceAnchor[$direction][$uid] ?? 0) + 1;
            }
        }

        // v2.2 «только вперёд»: матчи раньше rating.v22.since (UTC, 'Y-m-d H:i:s') считаются как в v2 — перерасчёт истории после включения воспроизводит прежние рейтинги
        if ($nBefore !== null && !RatingModel::v22AppliesAt($at)) $nBefore = null;

        // --- Вычисляем новые рейтинги ---
        $winnerRatings = $this->getRatings($winnerIds, $careerMap, 'mu', 'sigma');
        $loserRatings  = $this->getRatings($loserIds,  $careerMap, 'mu', 'sigma');

        if (RatingModel::v2()) {
            [$newWinner, $newLoser] = $this->computeUpdateV2($winnerRatings, $loserRatings, $weight, $shiftIds, $winnerIds, $loserIds, $strength, $sets, $eveningKey, $setPlayers, $direction, $nBefore, $seatWeight, $deltaScale);
        } else {
            [$newWinner, $newLoser] = $this->computeUpdate($winnerRatings, $loserRatings, $weight, $shiftIds, $winnerIds, $loserIds, $strength, $caps);
        }

        if ($this->trace) {
            foreach ([[$winnerIds, $winnerRatings, $newWinner, 'W'], [$loserIds, $loserRatings, $newLoser, 'L']] as [$ids, $before, $after, $side]) {
                foreach ($ids as $i => $uid) {
                    ($this->trace)(['match_id' => $matchId, 'user_id' => $uid, 'dir' => $direction, 'side' => $side, 'at' => $at, 'weight' => $weight,
                        'mu_before' => $before[$i]['mu'], 'mu_after' => $after[$i]['mu'], 'sigma_before' => $before[$i]['sigma'], 'sigma_after' => $after[$i]['sigma'],
                        'shifted' => in_array($uid, $shiftIds, true), 'strength' => $strength[$uid] ?? null, 'n_sets' => $sets ? count($sets) : 0,
                        'detail' => $this->traceDetail[$uid] ?? null, 'team_size' => count($ids), 'opp_size' => $side === 'W' ? count($loserIds) : count($winnerIds)]);
                }
            }
            $this->traceDetail = [];
        }

        // --- Записываем историю + обновляем пик (до save) ---
        $this->recordHistoryAndPeak($winnerIds, $winnerRatings, $newWinner, $careerMap, $eventId, $matchId);
        $this->recordHistoryAndPeak($loserIds,  $loserRatings,  $newLoser,  $careerMap, $eventId, $matchId);

        // --- Сохраняем career stats (mu, sigma, mu_peak, mu_peak_date) ---
        $this->saveCareerRatings($winnerIds, $newWinner, $careerMap);
        $this->saveCareerRatings($loserIds,  $newLoser,  $careerMap);

        // --- Статистика пар ---
        $gameScheme = $eventId
            ? DB::table('event_tournament_settings')->where('event_id', $eventId)->value('game_scheme')
            : null;
        $this->updatePairStats($winnerIds, true,  $direction, $gameScheme);
        $this->updatePairStats($loserIds,  false, $direction, $gameScheme);

        // --- Статистика соперников ---
        $this->updateOpponentStats($winnerIds, $loserIds);

        // --- Пересчёт производных метрик ---
        foreach ($allIds as $uid) {
            $this->recalcDerivedStats($uid, $direction, $careerMap->get($uid));
        }

        // --- Season stats ---
        if ($seasonId && $leagueId) {
            $seasonMap = TournamentSeasonStats::where('season_id', $seasonId)
                ->where('league_id', $leagueId)
                ->whereIn('user_id', $allIds)
                ->get()
                ->keyBy('user_id');

            foreach ($allIds as $uid) {
                if (!$seasonMap->has($uid)) {
                    $ss = TournamentSeasonStats::where('season_id', $seasonId)
                        ->where('league_id', $leagueId)
                        ->where('user_id', $uid)
                        ->first();
                    if ($ss) $seasonMap->put($uid, $ss);
                }
            }

            $winnerSeason = $this->getRatings($winnerIds, $seasonMap, 'mu_season', 'sigma_season');
            $loserSeason  = $this->getRatings($loserIds,  $seasonMap, 'mu_season', 'sigma_season');

            [$newWinnerSeason, $newLoserSeason] = $this->computeUpdate($winnerSeason, $loserSeason, $weight);

            $this->saveSeasonRatings($winnerIds, $newWinnerSeason, $seasonMap, $seasonId, $leagueId);
            $this->saveSeasonRatings($loserIds,  $newLoserSeason,  $seasonMap, $seasonId, $leagueId);
        }
    }

    public function conservativeRating(float $mu, float $sigma): float
    {
        return max(0.0, $mu - 3.0 * $sigma);
    }

    /**
     * Полный пересчёт с нуля по всей истории матчей (этап 5).
     *
     * Правила: матчи по порядку дат; старт игрока — заявленный рейтинг (якорь; нет — 3.00 и σ 8.33), правки
     * организатора — точки отсчёта на свою дату; учитываются только игроки на площадке (составы по сетам и
     * заменам, нет данных — все подтверждённые игроки команды); рейтинговая игра весит friendly_weight;
     * в смешанной команде (есть и мужчины, и женщины, женщин ≤ мужчин) вклад женщин в оценку силы — «минус уровень».
     * В конце users.*_rating = перевод μ (source=games), кэш уровня, «предварительный», подтверждение подростков.
     *
     * Нагрузка: проигрываются ВСЕ ratable-матчи платформы после каждого результата. Сейчас ~70 матчей — доли секунды;
     * при росте до нескольких тысяч матчей (порядка 3–5 тыс.) перейти на инкрементальный расчёт (docs/ratings-and-levels.md).
     *
     * @param bool|null $writeRatings писать ли users.*_rating (null — по config rating.games_enabled)
     * @param bool $dryRun посчитать и откатить транзакцию (ничего не сохраняется); $inspect вызывается перед откатом
     * @return array{matches:int, players:int, stats:array}
     */
    public function rebuildAll(bool $dryRun = false, ?callable $inspect = null, ?bool $writeRatings = null): array
    {
        // запись рейтингов в users — по выключателю RATING_GAMES_ENABLED, если явно не задано (команда ratings:recalc-history задаёт true)
        $writeRatings ??= (bool) config('rating.games_enabled', false);
        $result = ['matches' => 0, 'players' => 0, 'stats' => []];

        DB::beginTransaction();
        try {
            // Общий с TournamentEloService::LOCK_KEY ключ — Elo и OpenSkill full-rebuild
            // сериализуются друг с другом (и сами с собой при параллельном запуске),
            // тот же паттерн advisory lock, что в WaitlistService/EventRegistrationController.
            DB::select('SELECT pg_advisory_xact_lock(?)', [TournamentEloService::LOCK_KEY]);

            Log::info('[OpenSkill] Starting full rebuild...', ['dry_run' => $dryRun]);

            $this->games = $this->gamesSinceAnchor = $this->initDone = $this->appliedAt = $this->eveningCum = [];
            $this->stats = ['matches' => 0, 'with_prelim_loser' => 0, 'majority_prelim_loser' => 0];
            $this->loadAnchors();
            $prevGames = DB::table('player_rating_recalc')->where('games_counted', '>', 0)
                ->get(['user_id', 'direction'])->map(fn ($r) => $r->direction . ':' . $r->user_id)->flip()->all();

            // Сброс — все таблицы с нуля
            DB::table('player_rating_history')->delete();
            DB::table('player_pair_stats')->delete();
            DB::table('player_opponent_stats')->delete();

            PlayerCareerStats::query()->update([
                'mu'                => self::INITIAL_MU,
                'sigma'             => self::INITIAL_SIGMA,
                'mu_peak'           => self::INITIAL_MU,
                'mu_peak_date'      => null,
                'unique_opponents'  => 0,
                'unique_partners'   => 0,
                'main_partner_id'   => null,
                'main_partner_games'=> 0,
                'pair_stability'    => 0,
                'last_5_form'       => null,
                'last_10_form'      => null,
                'points_ratio'      => 1.0,
            ]);

            TournamentSeasonStats::query()->update([
                'mu_season'    => self::INITIAL_MU,
                'sigma_season' => self::INITIAL_SIGMA,
            ]);

            $matchesQuery = TournamentMatch::with('stage.event')
                ->ratable()
                ->where('status', TournamentMatch::STATUS_COMPLETED);
            if (RatingModel::v2()) {
                // Король пляжа: победителя-команды нет (пары — в meta), такие игры входят в рейтинг в модели v2
                $matchesQuery->where(fn ($w) => $w->whereNotNull('winner_team_id')
                    ->orWhereHas('stage', fn ($s) => $s->where('type', TournamentStage::TYPE_KING_BEACH)));
            } else {
                $matchesQuery->whereNotNull('winner_team_id');
            }
            $matches = $matchesQuery
                ->orderBy(DB::raw('COALESCE(scored_at, created_at)'))
                ->orderBy('id')
                ->get();

            $onCourt = $this->loadOnCourt($matches->pluck('id')->all());
            $genders = User::query()->pluck('gender', 'id')->all();

            $processed = 0;

            foreach ($matches as $match) {
                $event = $match->stage?->event;
                if (!$event) continue;

                $direction = $event->direction ?? 'beach';
                $isKb = $match->stage?->type === TournamentStage::TYPE_KING_BEACH;
                if ($isKb) {
                    // Король пляжа: пары и счёт игры — из самого матча (meta.home_players / away_players, одна партия)
                    $meta = $match->meta ?? [];
                    $hp = array_map('intval', (array) ($meta['home_players'] ?? []));
                    $ap = array_map('intval', (array) ($meta['away_players'] ?? []));
                    if (!$hp || !$ap || (int) $match->total_points_home === (int) $match->total_points_away) continue;
                    $homeWon = (int) $match->total_points_home > (int) $match->total_points_away;
                    $winnerTeamId = $loserTeamId = 0;
                    $winnerIds = $homeWon ? $hp : $ap;
                    $loserIds = $homeWon ? $ap : $hp;
                } else {
                    $homeWon   = $match->winner_team_id === $match->team_home_id;

                    $winnerTeamId = $homeWon ? $match->team_home_id : $match->team_away_id;
                    $loserTeamId  = $homeWon ? $match->team_away_id : $match->team_home_id;

                    $winnerIds = $this->teamIdsOnCourt($match->id, $winnerTeamId, $onCourt);
                    $loserIds  = $this->teamIdsOnCourt($match->id, $loserTeamId, $onCourt);
                }

                $seasonId = $event->season_id;
                $leagueId = null;
                if ($seasonId) {
                    $leagueId = DB::table('tournament_season_events')
                        ->where('event_id', $event->id)
                        ->value('league_id');
                    if (!$leagueId) {
                        $leagueId = DB::table('tournament_leagues')
                            ->where('season_id', $seasonId)
                            ->value('id');
                    }
                }

                $weight = $match->stage?->type === TournamentStage::TYPE_FRIENDLY ? (float) config('rating.friendly_weight', 0.5) : 1.0;
                $v2 = RatingModel::v2();
                $seat = null;
                $deltaScale = null;
                // Флаг: штраф неизвестного состава только у той стороны, у которой его нет. Иначе — как раньше, на весь матч.
                if ($v2 && !$isKb && config('rating.oncourt_from_stats', false)) {
                    $seat = [];
                    $deltaScale = [];
                    $half = (float) config('rating.unknown_lineup_weight', 0.5);
                    foreach ([[$winnerTeamId, $winnerIds], [$loserTeamId, $loserIds]] as [$tid, $ids]) {
                        $known = !empty($onCourt[$match->id][$tid]);
                        foreach ($ids as $uid) {
                            $seat[$uid] = $this->seatWeights[$match->id][$tid][$uid] ?? 1.0;
                            if (!$known) {
                                $deltaScale[$uid] = $half;
                            }
                        }
                    }
                } elseif (!$isKb && (empty($onCourt[$match->id][$winnerTeamId]) || empty($onCourt[$match->id][$loserTeamId]))) {
                    $weight *= (float) config('rating.unknown_lineup_weight', 0.5);
                }
                $shift  = $v2
                    ? $this->womenAnyShift($winnerIds, $loserIds, $genders)
                    : array_merge($this->womenToShift($winnerIds, $genders), $this->womenToShift($loserIds, $genders));
                $at     = ($match->scored_at ?? $match->created_at)->format('Y-m-d H:i:s');

                $sets = $v2 ? $this->setsForMatch($match, $homeWon) : null;
                $setPlayers = null;
                if ($sets && !$isKb && (isset($this->setMarks[$match->id][$winnerTeamId]) || isset($this->setMarks[$match->id][$loserTeamId]))
                    && empty($this->liveMatches[$match->id])) {
                    $setPlayers = [];
                    foreach (array_keys($sets) as $si) {
                        $setPlayers[$si] = ['w' => $this->setMarks[$match->id][$winnerTeamId][$si + 1] ?? null, 'l' => $this->setMarks[$match->id][$loserTeamId][$si + 1] ?? null];
                    }
                }
                $eveningKey = null;
                if ($isKb) {
                    $T = $sets[0][2] ?? 21;
                    $weight *= $T >= 21 ? (float) config('rating.kb_weight_21', 0.5) : (float) config('rating.kb_weight_15', 0.35);
                    $eveningKey = $match->stage_id . ':' . ($match->group_id ?? 0);
                }

                $this->processMatchByIds(
                    $winnerIds, $loserIds, $direction,
                    $seasonId, $leagueId, $event->id, $match->id,
                    $weight, $shift, $at, $sets, $eveningKey, $setPlayers, $seat, $deltaScale
                );
                $match->forceFill(['stats_processed_at' => now()])->saveQuietly();
                $processed++;
            }

            $result = ['matches' => $processed, 'players' => $writeRatings ? $this->finalizeRatings($prevGames) : 0, 'stats' => $this->stats];
            Log::info("[OpenSkill] Rebuilt {$processed} matches.", ['dry_run' => $dryRun]);

            if ($inspect) {
                $inspect($result);
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $result;
    }

    // ---------------------------------------------------------------
    //  Этап 5: якоря, составы на площадке, итоговые рейтинги
    // ---------------------------------------------------------------

    /** Диагностика (dry-run): вызывается для каждого игрока каждого матча: fn(array $info). Не влияет на расчёт. */
    public ?\Closure $trace = null;
    private array $traceDetail = [];

    /** @var array<string,array<int,int>> игры по [направление][игрок] */
    private array $games = [];
    private array $gamesSinceAnchor = [];
    private array $initDone = [];
    private array $appliedAt = [];
    /** @var array<string,array<int,array<int,object>>> якоря по [направление][игрок], по возрастанию даты */
    private array $anchors = [];
    /** Счётчики для отчёта dry-run. */
    public array $stats = ['matches' => 0, 'with_prelim_loser' => 0, 'majority_prelim_loser' => 0];

    private function loadAnchors(): void
    {
        $this->anchors = [];
        foreach (DB::table('player_rating_anchors')->orderBy('effective_from')->orderBy('id')->get() as $a) {
            $a->effective_from = \Illuminate\Support\Carbon::parse($a->effective_from)->format('Y-m-d H:i:s');
            $this->anchors[$a->direction][$a->user_id][] = $a;
        }
    }

    /**
     * Старт игрока при первой игре и ручные правки организатора, наступившие к моменту матча.
     * Старт: самый надёжный заявленный рейтинг до матча (organizer > test > self > migration, при равенстве — свежий);
     * нет — 3.00 и σ 8.33. Дальше сбрасывают μ только правки организатора (self/test после первой игры не якоря).
     */
    private function applyAnchors(int $uid, string $direction, PlayerCareerStats $cs, string $at): void
    {
        $list = $this->anchors[$direction][$uid] ?? [];

        if (!isset($this->initDone[$direction][$uid])) {
            $pick = null;
            foreach ($list as $a) {
                if ($a->effective_from > $at || $a->rating === null) continue;
                if ($pick === null || PlayerRatingService::sourceRank($a->source) >= PlayerRatingService::sourceRank($pick->source)) {
                    $pick = $a;
                }
            }
            if ($pick) {
                $mu = RatingScale::toMu((float) $pick->rating);
                $sigma = $pick->source === 'organizer'
                    ? (float) config('rating.sigma_manual')
                    : (float) config(config('rating.fast_converge_enabled', false) ? 'rating.sigma_declared_fast' : 'rating.sigma_declared');
            } else {
                $mu = RatingScale::toMu((float) config('rating.unknown_rating'));
                $sigma = (float) config('rating.sigma_unknown');
            }
            $cs->mu = $mu; $cs->sigma = $sigma; $cs->mu_peak = $mu; $cs->mu_peak_date = null;
            $this->initDone[$direction][$uid] = true;
            $this->appliedAt[$direction][$uid] = $at;
            return;
        }

        $from = $this->appliedAt[$direction][$uid];
        $last = null;
        foreach ($list as $a) {
            if ($a->source === 'organizer' && $a->rating !== null && $a->effective_from > $from && $a->effective_from <= $at) {
                $last = $a;
            }
        }
        $this->appliedAt[$direction][$uid] = $at;
        if ($last) {
            $cs->mu = RatingScale::toMu((float) $last->rating);
            $cs->sigma = (float) config('rating.sigma_manual');
            $this->gamesSinceAnchor[$direction][$uid] = 0;
        }
    }

    /** @var array<int,array<int,array<int,int[]>>> отметки «кто играл» по партиям: [match][team][партия] => user_id[] */
    private array $setMarks = [];
    /** @var array<int,bool> матчи с расстановкой из live-протокола (match_set_lineups) — отметки по партиям к ним не применяются */
    private array $liveMatches = [];

    /** Составы на площадке: [match][team] => [user_id…] (по сетам и заменам); нет записей — ключа нет. */
    private function loadOnCourt(array $matchIds): array
    {
        $out = [];
        $this->setMarks = []; $this->liveMatches = []; $this->seatWeights = [];
        if (!$matchIds) return $out;
        foreach (array_chunk($matchIds, 2000) as $chunk) {
            foreach (DB::table('match_set_lineups')->whereIn('match_id', $chunk)->get(['match_id', 'team_id', 'user_id']) as $r) {
                $out[$r->match_id][$r->team_id][$r->user_id] = true;
                $this->liveMatches[$r->match_id] = true;
            }
            foreach (DB::table('match_lineup_events')->whereIn('match_id', $chunk)->whereNotNull('in_user_id')->get(['match_id', 'team_id', 'in_user_id']) as $r) {
                if (isset($out[$r->match_id][$r->team_id])) {
                    $out[$r->match_id][$r->team_id][$r->in_user_id] = true;
                }
            }
            // отметки «Кто играл» (MatchPlayedService) — решение организатора: состав команды в матче = отмеченные
            $marks = [];
            foreach (DB::table('match_played_marks')->whereIn('match_id', $chunk)->get(['match_id', 'team_id', 'user_id', 'set_number']) as $r) {
                $marks[$r->match_id][$r->team_id][$r->user_id] = true;          // игрок играл в матче хотя бы в одной партии
                if ((int) $r->set_number > 0) $this->setMarks[$r->match_id][$r->team_id][(int) $r->set_number][] = (int) $r->user_id;
            }
            // точная расстановка по партиям и замены из live-протокола (match_set_lineups) важнее отметок «кто играл»
            foreach ($marks as $mid => $teams) {
                foreach ($teams as $tid => $users) {
                    if (empty($out[$mid][$tid])) {
                        $out[$mid][$tid] = $users;
                    }
                }
            }
            // состав команды «кто играет» по умолчанию (страница команды) — для матчей, где нет ни расстановки, ни отметок по матчу
            $defaults = DB::table('team_played_defaults')->get(['team_id', 'user_id'])->groupBy('team_id');
            if ($defaults->isNotEmpty()) {
                foreach (DB::table('tournament_matches')->whereIn('id', $chunk)->get(['id', 'team_home_id', 'team_away_id']) as $mm) {
                    foreach ([$mm->team_home_id, $mm->team_away_id] as $tid) {
                        if ($tid && empty($out[$mm->id][$tid]) && $defaults->has($tid)) {
                            foreach ($defaults->get($tid) as $d) $out[$mm->id][$tid][(int) $d->user_id] = true;
                        }
                    }
                }
            }
            // автосостав: в заявке команды не больше игроков, чем по формату (6 / 7 / 2…) — состав однозначен (все), как отмеченный организатором
            // только вместе с моделью v2 (решение 15.12: в боевом V0 автосостав в расчёте не применяем); напоминания и форма — всегда
            if (config('rating.auto_known_lineup', true) && RatingModel::v2()) {
                $this->fillAutoRoster($chunk, $out);
            }
            if (config('rating.oncourt_from_stats', false) && RatingModel::v2()) {
                $this->fillFromStats($chunk, $out);
            }
        }
        return $out;
    }

    /** @var array<int,array<int,array<int,float>>> [матч][команда][игрок] => вес места из статистики */
    private array $seatWeights = [];

    /** Команды с запасными без расстановки и отметок: веса мест из ненулевой статистики. k=0 — не трогаем. */
    private function fillFromStats(array $matchIds, array &$out): void
    {
        $rows = DB::table('tournament_matches as m')->join('tournament_stages as s', 's.id', '=', 'm.stage_id')
            ->whereIn('m.id', $matchIds)->where('s.type', '!=', 'king_beach')
            ->get(['m.id', 'm.team_home_id', 'm.team_away_id', 's.event_id', 's.type']);
        $teams = [];
        foreach ($rows as $r) {
            foreach ([$r->team_home_id, $r->team_away_id] as $t) {
                if ($t && empty($out[$r->id][$t])) {
                    $teams[$t] = true;
                }
            }
        }
        if (!$teams) {
            return;
        }
        $rosters = [];
        foreach (DB::table('event_team_members')->whereIn('event_team_id', array_keys($teams))->where('confirmation_status', 'confirmed')->get(['event_team_id', 'user_id']) as $x) {
            $rosters[$x->event_team_id][] = (int) $x->user_id;
        }
        $or = implode(' OR ', array_map(fn ($f) => "$f > 0", \App\Services\RatingBench\OnCourtFromStats::FIELDS));
        $active = [];
        foreach (DB::select('SELECT match_id, team_id, user_id FROM match_player_stats WHERE match_id = ANY(?) AND (' . $or . ') GROUP BY match_id, team_id, user_id', ['{' . implode(',', $matchIds) . '}']) as $r) {
            $active[$r->match_id][$r->team_id][] = (int) $r->user_id;
        }
        $events = \App\Models\Event::with(['tournamentSetting', 'gameSettings'])->whereIn('id', $rows->pluck('event_id')->unique())->get()->keyBy('id');
        $size = [];
        foreach ($rows as $r) {
            $ev = $events->get($r->event_id);
            if (!$ev) {
                continue;
            }
            $F = $size[$r->event_id . $r->type] ??= \App\Services\MatchSchemeProfile::rosterSize($ev, $r->type === 'friendly');
            foreach ([$r->team_home_id, $r->team_away_id] as $t) {
                if (!$t || !empty($out[$r->id][$t])) {
                    continue;
                }
                $ids = $rosters[$t] ?? [];
                $w = \App\Services\RatingBench\OnCourtFromStats::weights($ids, $active[$r->id][$t] ?? [], $F);
                if ($w === null) {
                    continue;
                }
                foreach ($w as $u => $share) {
                    $out[$r->id][$t][$u] = true;
                    $this->seatWeights[$r->id][$t][$u] = $share;
                }
            }
        }
    }

    /** Для команд без расстановки/отметок/состава по умолчанию, у которых заявка ≤ размера состава по формату, состав матча = вся заявка. */
    private function fillAutoRoster(array $matchIds, array &$out): void
    {
        $rows = DB::table('tournament_matches as m')->join('tournament_stages as s', 's.id', '=', 'm.stage_id')
            ->whereIn('m.id', $matchIds)->get(['m.id', 'm.team_home_id', 'm.team_away_id', 's.event_id', 's.type']);
        $teams = [];
        foreach ($rows as $r) foreach ([$r->team_home_id, $r->team_away_id] as $t) if ($t && empty($out[$r->id][$t])) $teams[$t] = true;
        if (!$teams) return;
        $rosters = [];
        foreach (DB::table('event_team_members')->whereIn('event_team_id', array_keys($teams))->where('confirmation_status', 'confirmed')->get(['event_team_id', 'user_id']) as $x) {
            $rosters[$x->event_team_id][] = (int) $x->user_id;
        }
        $events = \App\Models\Event::with(['tournamentSetting', 'gameSettings'])->whereIn('id', $rows->pluck('event_id')->unique())->get()->keyBy('id');
        $size = [];
        foreach ($rows as $r) {
            $ev = $events->get($r->event_id);
            if (!$ev) continue;
            $n = $size[$r->event_id . $r->type] ??= \App\Services\MatchSchemeProfile::rosterSize($ev, $r->type === 'friendly');
            foreach ([$r->team_home_id, $r->team_away_id] as $t) {
                $ids = $rosters[$t] ?? [];
                if ($t && empty($out[$r->id][$t]) && $ids && $n > 0 && count($ids) <= $n) {
                    foreach ($ids as $u) $out[$r->id][$t][$u] = true;
                }
            }
        }
    }

    private function teamIdsOnCourt(int $matchId, int $teamId, array $onCourt): array
    {
        if (!empty($onCourt[$matchId][$teamId])) {
            return array_map('intval', array_keys($onCourt[$matchId][$teamId]));
        }
        return array_map('intval', $this->getTeamPlayerIds($teamId));
    }

    /** Женщины смешанной команды (есть и мужчины и женщины, женщин ≤ мужчин) — им «минус один уровень» в оценке силы. */
    private function womenToShift(array $ids, array $genders): array
    {
        $women = array_values(array_filter($ids, fn ($id) => ($genders[$id] ?? null) === 'f'));
        $men = count(array_filter($ids, fn ($id) => ($genders[$id] ?? null) === 'm'));
        return ($men >= 1 && $women && count($women) <= $men) ? $women : [];
    }

    /** Записать итоговые рейтинги из μ в users (через PlayerRatingService) и итог пересчёта по игрокам. */
    private function finalizeRatings(array $prevGames): int
    {
        $now = now();
        $count = 0;
        $seen = [];

        foreach ($this->games as $direction => $byUser) {
            // правки организатора после последнего матча игрока
            foreach (array_keys($byUser) as $uid) {
                $cs = PlayerCareerStats::where('user_id', $uid)->where('direction', $direction)->first();
                if (!$cs) continue;
                $before = [$cs->mu, $cs->sigma];
                $this->applyAnchors((int) $uid, $direction, $cs, '9999-12-31 00:00:00');
                if ([$cs->mu, $cs->sigma] !== $before) $cs->save();

                $user = User::find($uid);
                if (!$user) continue;
                $seen[$direction . ':' . $uid] = true;
                $sigma = (float) $cs->sigma;
                $nGames = (int) $byUser[$uid];
                $prov = RatingScale::isProvisional($nGames);
                $rating = RatingScale::toRating((float) $cs->mu);
                $oldRating = $user->{$direction . '_rating'} !== null ? round((float) $user->{$direction . '_rating'}, 2) : null;
                $oldLevel = $user->{$direction . '_level'} !== null ? (int) $user->{$direction . '_level'} : null;

                if (($this->gamesSinceAnchor[$direction][$uid] ?? 0) > 0) {
                    $res = PlayerRatingService::applyFromGames($user, $direction, $rating, $nGames);
                } else {
                    // последняя точка — правка организатора: рейтинг уже равен ей, меняем только признак
                    $user->{$direction . '_rating_provisional'} = $prov;
                    $user->{$direction . '_rating_games'} = $nGames;
                    $user->save();
                    $res = ['after' => $oldRating, 'level_after' => $oldLevel];
                }

                DB::table('player_rating_recalc')->upsert([[
                    'user_id' => $uid, 'direction' => $direction,
                    'level_before' => $oldLevel, 'level_after' => $res['level_after'],
                    'rating_before' => $oldRating, 'rating_after' => $res['after'],
                    'games_counted' => $byUser[$uid], 'sigma' => round($sigma, 3), 'provisional' => $prov,
                    'calculated_at' => $now,
                ]], ['user_id', 'direction'], ['level_before', 'level_after', 'rating_before', 'rating_after', 'games_counted', 'sigma', 'provisional', 'calculated_at']);
                $count++;
            }
        }

        // у игрока были игры, а теперь нет (матч удалён/отменён) — вернуть рейтинг по заявленному/правке
        foreach (array_keys($prevGames) as $key) {
            if (isset($seen[$key])) continue;
            [$direction, $uid] = explode(':', $key);
            $user = User::find((int) $uid);
            if ($user) {
                $best = null;
                foreach ($this->anchors[$direction][(int) $uid] ?? [] as $a) {
                    if ($a->rating !== null) $best = $a; // последняя по дате
                }
                if ($best) {
                    $user->{$direction . '_rating'} = $best->rating;
                    $user->{$direction . '_rating_source'} = $best->source;
                    $user->{$direction . '_level'} = LevelScaleService::platformLevelForRating((float) $best->rating);
                }
                $user->{$direction . '_rating_provisional'} = false;
                $user->{$direction . '_rating_games'} = 0;
                $user->save();
            }
            DB::table('player_rating_recalc')->where('user_id', (int) $uid)->where('direction', $direction)->update(['games_counted' => 0, 'provisional' => false, 'calculated_at' => $now]);
        }

        return $count;
    }

    // ---------------------------------------------------------------
    //  Core algorithm
    // ---------------------------------------------------------------

    /**
     * @param float $weight   множитель к Δμ и к уменьшению σ (рейтинговая игра — 0.5)
     * @param int[] $shiftIds игроки, чей вклад в силу команды снижается на «минус один уровень» (смешанные игры);
     *                        влияет только на оценку силы команд, собственный μ обновляется как обычно
     */
    private function computeUpdate(array $winnerRatings, array $loserRatings, float $weight = 1.0, array $shiftIds = [], array $winnerIds = [], array $loserIds = [], array $strength = [], array $caps = []): array
    {
        // Сила игрока в ОЦЕНКЕ матча: «надёжная» (strength: предварительный/неподтверждённый подросток) и со сдвигом
        // «минус уровень» для женщин смешанной команды. Собственный μ обновляется ниже по настоящему μ.
        $eff = function (array $ratings, array $ids) use ($shiftIds, $strength): float {
            $sum = 0.0;
            foreach ($ratings as $i => $r) {
                $mu = $r['mu'];
                $uid = $ids[$i] ?? null;
                $rt = ($uid !== null && isset($strength[$uid])) ? (float) $strength[$uid] : null;
                if ($shiftIds && $uid !== null && in_array($uid, $shiftIds, true)) {
                    $rt = LevelScaleService::shiftDownOneLevel($rt ?? RatingScale::toRating($mu));
                }
                if ($rt !== null) {
                    $mu = RatingScale::toMu($rt);
                }
                $sum += $mu;
            }
            return $sum;
        };
        // Команды разного размера (старые матчи без состава: 6 против 9 «подтверждённых») сравниваем в пересчёте на
        // меньший состав k: суммы μ и σ² масштабируются k/n — иначе большая команда «сильнее» по числу игроков, а
        // победа меньшей даёт гигантский скачок μ и обвал σ (dry-run 11.12: +8 μ за один матч).
        $nW = max(1, count($winnerRatings)); $nL = max(1, count($loserRatings));
        $k  = min($nW, $nL);
        $sW = $k / $nW; $sL = $k / $nL;
        $muW      = $eff($winnerRatings, $winnerIds) * $sW;
        $muL      = $eff($loserRatings,  $loserIds) * $sL;
        $sigmaWsq = array_sum(array_map(fn($r) => $r['sigma'] ** 2, $winnerRatings)) * $sW;
        $sigmaLsq = array_sum(array_map(fn($r) => $r['sigma'] ** 2, $loserRatings)) * $sL;

        $cSq = 2 * self::BETA ** 2 + $sigmaWsq + $sigmaLsq;
        $c   = sqrt($cSq);
        $t   = ($muW - $muL) / $c;
        $v   = $this->vFunc($t);
        $w   = $this->wFunc($t, $v);

        // ограничение изменения рейтинга за один матч (в μ: max_delta_per_match / b)
        $capMu = (float) config('rating.max_delta_per_match', 0.20) / max(1e-9, (float) config('rating.b', 0.20));
        $upd = function (array $r, int $sign, $uid = null) use ($c, $cSq, $v, $w, $weight, $capMu, $caps): array {
            $capMu = ($uid !== null && isset($caps[$uid])) ? $caps[$uid] : $capMu;   // индивидуальный лимит (быстрая сходимость первых матчей)
            $rf  = $r['sigma'] ** 2 / $c;
            $vf  = ($r['sigma'] ** 2 / $cSq) * $w;
            $newSigma = sqrt(max(self::MIN_SIGMA ** 2, $r['sigma'] ** 2 * (1 - $vf) + self::TAU ** 2));
            $dMu = max(-$capMu, min($capMu, $weight * $sign * $rf * $v));
            return [
                'mu'    => round($r['mu'] + $dMu, 4),
                'sigma' => round($r['sigma'] - $weight * ($r['sigma'] - $newSigma), 4),
            ];
        };

        return [
            array_map(fn($r, $i) => $upd($r, 1, $winnerIds[$i] ?? null),  $winnerRatings, array_keys($winnerRatings)),
            array_map(fn($r, $i) => $upd($r, -1, $loserIds[$i] ?? null), $loserRatings, array_keys($loserRatings)),
        ];
    }

    /**
     * F2 привязана к МАТЧУ: если на площадке (у любой из двух команд) есть хотя бы один мужчина — все женщины матча
     * в обеих командах получают −gender_offset в оценке силы; матч без мужчин — без поправки.
     */
    private function womenAnyShift(array $winnerIds, array $loserIds, array $genders): array
    {
        $all = array_merge($winnerIds, $loserIds);
        $hasMan = count(array_filter($all, fn ($id) => ($genders[$id] ?? null) === 'm')) >= 1;
        return $hasMan ? array_values(array_filter($all, fn ($id) => ($genders[$id] ?? null) === 'f')) : [];
    }

    /**
     * Партии матча с точки зрения победителя матча: [[очки победителя, очки соперника, цель партии], …]; null — счёта нет
     * (тайбрейк, нет данных). Цель партии: решающая — deciding_set_points, остальные — set_points; Король пляжа — одна партия.
     */
    private function setsForMatch(TournamentMatch $match, bool $homeWon): ?array
    {
        if ($match->is_tiebreaker) return null;
        $sh = (array) $match->score_home; $sa = (array) $match->score_away;
        if (!$sh || count($sh) !== count($sa) || array_sum($sh) + array_sum($sa) <= 0) {
            return null;
        }
        $stage = $match->stage;
        $setPts = $stage ? $stage->setPoints() : 25; $decPts = $stage ? $stage->decidingSetPoints() : 15;
        $maxSets = match ($stage?->matchFormat()) { 'bo1' => 1, 'bo5' => 5, default => 3 };
        $setsToWin = intdiv($maxSets, 2) + 1;
        $isKb = $stage?->type === TournamentStage::TYPE_KING_BEACH;
        $out = []; $wa = 0; $wb = 0;
        foreach ($sh as $i => $h) {
            $a = (int) $sa[$i]; $h = (int) $h;
            $deciding = !$isKb && $maxSets > 1 && ($i + 1 === $maxSets || ($wa === $setsToWin - 1 && $wb === $setsToWin - 1));
            $T = $deciding ? $decPts : $setPts;
            $h > $a ? $wa++ : $wb++;
            $out[] = $homeWon ? [$h, $a, $T] : [$a, $h, $T];
        }
        return $out;
    }

    /** @var array<string,array<int,float>> накопленное за «вечер» (Король пляжа) изменение рейтинга игрока */
    private array $eveningCum = [];

    /**
     * Модель v2: V1 (каждая партия — мини-матч с весом 1/N), V3 (сдвиг по фактической доле очков против ожидаемой, победитель
     * не уходит в минус), F1 (потолок за матч от σ игрока), F2 (поправка по полу в оценке силы), Король пляжа (потолок за вечер).
     * Формулы те же, что в стенде ratings:bench (App\Services\RatingBench\BenchEngine) — сверяются тестом.
     *
     * @param array|null $sets партии с точки зрения победителя: [[очки победителя, очки соперника, цель партии], …]
     */
    private function computeUpdateV2(array $winnerRatings, array $loserRatings, float $weight, array $shiftIds, array $winnerIds, array $loserIds, array $strength, ?array $sets, ?string $eveningKey, ?array $setPlayers = null, ?string $direction = null, ?array $nBefore = null, ?array $seatWeight = null, ?array $deltaScale = null): array
    {
        $b = max(1e-9, (float) config('rating.b', 0.20));
        $v22 = $nBefore !== null && RatingModel::v22();
        $eff = function (array $ratings, array $ids) use ($shiftIds, $strength): float {
            $sum = 0.0;
            foreach ($ratings as $i => $r) {
                $mu = $r['mu']; $uid = $ids[$i] ?? null;
                $rt = ($uid !== null && isset($strength[$uid])) ? (float) $strength[$uid] : null;
                if ($shiftIds && $uid !== null && in_array($uid, $shiftIds, true)) {
                    $rt = RatingModel::womanAdjusted($rt ?? RatingScale::toRating($mu));
                }
                $sum += $rt !== null ? RatingScale::toMu($rt) : $mu;
            }
            return $sum;
        };
        // P2 (классика): рейтинг игрока в оценке силы (надёжная сила и поправка по полу) — для деления сдвига внутри команды
        $p2k = $direction === 'classic' ? (float) config('rating.p2_k', 0.10) : 0.0; $p2floor = (float) config('rating.p2_floor', 0.20);
        $rtOf = [];
        if ($p2k > 0) {
            foreach ([[$winnerRatings, $winnerIds], [$loserRatings, $loserIds]] as [$rs0, $ids0]) {
                foreach ($rs0 as $i0 => $r0) {
                    $u0 = $ids0[$i0]; $rt0 = isset($strength[$u0]) ? (float) $strength[$u0] : RatingScale::toRating($r0['mu']);
                    if ($shiftIds && in_array($u0, $shiftIds, true)) $rt0 = RatingModel::womanAdjusted($rt0);
                    $rtOf[$u0] = $rt0;
                }
            }
        }
        $nW = max(1, count($winnerRatings)); $nL = max(1, count($loserRatings));
        $seatOf = fn ($uid) => $seatWeight[$uid] ?? 1.0;
        if ($seatWeight === null) {
            $k = min($nW, $nL); $sW = $k / $nW; $sL = $k / $nL;
            $muW = $eff($winnerRatings, $winnerIds) * $sW; $muL = $eff($loserRatings, $loserIds) * $sL;
            $sigmaWsq = array_sum(array_map(fn ($r) => $r['sigma'] ** 2, $winnerRatings)) * $sW;
            $sigmaLsq = array_sum(array_map(fn ($r) => $r['sigma'] ** 2, $loserRatings)) * $sL;
        } else {
            $muOf = function (array $r, $uid) use ($shiftIds, $strength): float {
                $mu = $r['mu'];
                $rt = ($uid !== null && isset($strength[$uid])) ? (float) $strength[$uid] : null;
                if ($shiftIds && $uid !== null && in_array($uid, $shiftIds, true)) {
                    $rt = RatingModel::womanAdjusted($rt ?? RatingScale::toRating($mu));
                }
                return $rt !== null ? RatingScale::toMu($rt) : $mu;
            };
            $sumW = 0.0; $sumL = 0.0; $sgW = 0.0; $sgL = 0.0; $seatsW = 0.0; $seatsL = 0.0;
            foreach ($winnerRatings as $i => $r) {
                $uid = $winnerIds[$i]; $sw = $seatOf($uid);
                $sumW += $sw * $muOf($r, $uid); $sgW += $sw * $r['sigma'] ** 2; $seatsW += $sw;
            }
            foreach ($loserRatings as $i => $r) {
                $uid = $loserIds[$i]; $sw = $seatOf($uid);
                $sumL += $sw * $muOf($r, $uid); $sgL += $sw * $r['sigma'] ** 2; $seatsL += $sw;
            }
            $seatsW = max(1e-9, $seatsW); $seatsL = max(1e-9, $seatsL);
            $k = min($seatsW, $seatsL); $sW = $k / $seatsW; $sL = $k / $seatsL;
            $muW = $sumW * $sW; $muL = $sumL * $sL;
            $sigmaWsq = $sgW * $sW; $sigmaLsq = $sgL * $sL;
        }
        $cSq = 2 * self::BETA ** 2 + $sigmaWsq + $sigmaLsq; $c = sqrt($cSq);
        $t = ($muW - $muL) / $c;
        $pr = 1.0 / (1.0 + exp(-(float) config('rating.gamma', 0.90) * $b * (($muW - $muL) / $k)));   // вероятность розыгрыша у победителя
        $gain = (float) config('rating.v3_gain', 3.2);

        // единицы обновления: каждая партия (V1) или матч целиком
        $units = [];
        if ($sets) {
            $ns = count($sets);
            foreach ($sets as $si => $set) $units[] = ['win' => $set[0] > $set[1], 'w' => $weight / $ns, 'sets' => [$set], 'idx' => $si];
        } else {
            $units[] = ['win' => true, 'w' => $weight, 'sets' => []];
        }

        $dMu = []; $dSg = [];
        foreach ([[$winnerRatings, $winnerIds], [$loserRatings, $loserIds]] as [$rs, $ids]) {
            foreach ($rs as $i => $r) { $dMu[$ids[$i]] = 0.0; $dSg[$ids[$i]] = 0.0; }
        }
        foreach ($units as $un) {
            $tW = $un['win'] ? $t : -$t;
            $v = $this->vFunc($tW); $wv = $this->wFunc($tW, $v);
            $share = null;
            if ($un['sets']) {
                $num = 0.0; $exp = 0.0; $den = 0.0;
                foreach ($un['sets'] as [$a, $bb, $T]) {
                    $o = max(0.0, min(1.0, 0.5 + ($a - $bb) / (2 * $T)));
                    [, $em] = RatingModel::setStats($pr, (int) $T);
                    $num += $T * $o; $exp += $T * (0.5 + $em); $den += $T;
                }
                $share = ($num - $exp) / max(1, $den);   // наблюдаемая − ожидаемая доля с точки зрения победителя матча
            }
            foreach ([[$winnerRatings, $winnerIds, $un['win'], 1], [$loserRatings, $loserIds, !$un['win'], -1]] as [$rs, $ids, $isWinner, $side]) {
                $dd = []; $sgd = [];
                foreach ($rs as $i => $r) {
                    $uid = $ids[$i];
                    // состав по партиям (отметки «кто играл»): в партиях, где игрока не было, он не получает вклада
                    $allowed = $setPlayers[$un['idx'] ?? -1][$side === 1 ? 'w' : 'l'] ?? null;
                    if ($allowed !== null && !in_array($uid, $allowed, true)) continue;
                    $s2 = $r['sigma'] ** 2;
                    $rf = $s2 / $c; $vf = ($s2 / $cSq) * $wv;
                    $newSig = sqrt(max(self::MIN_SIGMA ** 2, $s2 * (1 - $vf) + self::TAU ** 2));
                    $sgPart = $un['w'] * ($r['sigma'] - $newSig);
                    if ($share !== null) {
                        $d = $un['w'] * $rf * $gain * $side * $share;
                        // allow_winner_loss = false: выигравший партию не теряет, проигравший не растёт; счёт влияет только на размер.
                        // Обрезан сдвиг — σ за эту партию не падает (пропорционально применённому, т.е. 0).
                        $dc = $isWinner ? max(0.0, $d) : min(0.0, $d);
                        if (abs($d) > 1e-12 && $dc !== $d) $sgPart = 0.0;
                        $d = $dc;
                    } else {
                        $d = $un['w'] * ($isWinner ? 1 : -1) * $rf * $v;
                    }
                    $dw = ($seatWeight[$uid] ?? 1.0) * ($deltaScale[$uid] ?? 1.0);
                    if ($seatWeight !== null || $deltaScale !== null) {
                        $d *= $dw;
                        $sgPart *= $dw;
                    }
                    $dd[$uid] = $d; $sgd[$uid] = $sgPart;
                }
                // P2 (классика, решение 15.12): сумма сдвигов команды сохраняется, делится по разнице рейтинга игрока со средним команды —
                // при росте команды сильнейший получает меньшую долю, при падении большую (k = rating.p2_k)
                if ($p2k > 0 && count($dd) > 1) {
                    $T = array_sum($dd);
                    if (abs($T) > 1e-12) {
                        $rm = array_sum(array_map(fn ($u) => $rtOf[$u], array_keys($dd))) / count($dd); $sg = $T > 0 ? 1.0 : -1.0;
                        $tilt = []; $sum = 0.0;
                        foreach ($dd as $u => $dv) { $tilt[$u] = $dv * max($p2floor, 1.0 - $p2k * $sg * ($rtOf[$u] - $rm)); $sum += $tilt[$u]; }
                        if (abs($sum) > 1e-12) foreach ($dd as $u => $dv) $dd[$u] = $tilt[$u] * $T / $sum;
                    }
                }
                foreach ($dd as $u => $dv) { $dMu[$u] += $dv; $dSg[$u] += $sgd[$u]; }
            }
        }

        if ($this->trace) {
            $this->traceDetail = [];
            foreach (array_merge($winnerIds, $loserIds) as $uid) $this->traceDetail[$uid] = ['raw_dmu' => round($dMu[$uid], 4), 'side' => in_array($uid, $winnerIds, true) ? 'W' : 'L'];
        }
        // итог по матчу: победитель матча не теряет рейтинг, проигравший не растёт (allow_winner_loss = false), даже если отдельную партию проиграл
        $dPre = $dMu;
        foreach ($winnerIds as $uid) $dMu[$uid] = max(0.0, $dMu[$uid]);
        foreach ($loserIds as $uid) $dMu[$uid] = min(0.0, $dMu[$uid]);

        $capHi = (float) config('rating.f1_cap_hi', 0.50); $capLo = (float) config('rating.f1_cap_lo', 0.20);
        $sHi = (float) config('rating.f1_sigma_hi', 5.0); $sLo = (float) config('rating.f1_sigma_lo', 2.0);
        $out = [[], []];
        foreach ([[$winnerRatings, $winnerIds, 0], [$loserRatings, $loserIds, 1]] as [$rs, $ids, $g]) {
            foreach ($rs as $i => $r) {
                $uid = $ids[$i];
                $x = ($r['sigma'] - $sLo) / max(1e-9, $sHi - $sLo);
                $capMu = ($capLo + ($capHi - $capLo) * max(0.0, min(1.0, $x))) / $b;
                // v2.2 (флаг): множитель шага от n и собственного рейтинга; потолок F1 масштабируется вместе с шагом
                $fac = $v22 && isset($nBefore[$uid]) ? RatingModel::v22Factor((int) $nBefore[$uid], RatingScale::toRating($r['mu'])) : 1.0;
                $capMu *= $fac;
                $tot = $dMu[$uid] * $fac; $ap = max(-$capMu, min($capMu, $tot));
                if ($eveningKey !== null) {
                    $capEv = (float) config('rating.kb_cap_event', 0.40) / $b;
                    $cum = $this->eveningCum[$eveningKey][$uid] ?? 0.0;
                    $ap = max(-$capEv - $cum, min($capEv - $cum, $ap));
                    $this->eveningCum[$eveningKey][$uid] = $cum + $ap;
                }
                $sg = $dSg[$uid];
                $t0 = ($dPre[$uid] ?? $dMu[$uid]) * $fac;   // σ множителем не меняется: сжимается только когда шаг обрезан потолком
                if (abs($t0) > 1e-12 && abs($ap) < abs($t0)) $sg *= abs($ap) / abs($t0);   // F1: обрезан сдвиг (потолок, зажим знака) — σ падает пропорционально применённому
                $out[$g][$i] = ['mu' => round($r['mu'] + $ap, 4), 'sigma' => round(max(self::MIN_SIGMA, $r['sigma'] - $sg), 4)];
            }
            ksort($out[$g]);
        }
        return [array_values($out[0]), array_values($out[1])];
    }

    private function vFunc(float $t): float
    {
        $cdf = $this->normalCdf($t);
        return $cdf < 1e-10 ? 10.0 : $this->normalPdf($t) / $cdf;
    }

    private function wFunc(float $t, float $v): float { return $v * ($v + $t); }

    private function normalPdf(float $x): float
    {
        return exp(-0.5 * $x * $x) / sqrt(2.0 * M_PI);
    }

    private function normalCdf(float $x): float
    {
        $t = 1.0 / (1.0 + 0.2316419 * abs($x));
        $d = 0.3989422820 * exp(-0.5 * $x * $x);
        $p = 1.0 - $d * $t * (0.3193815 + $t * (-0.3565638 + $t * (1.7814779 + $t * (-1.8212560 + $t * 1.3302744))));
        return $x >= 0 ? $p : 1.0 - $p;
    }

    // ---------------------------------------------------------------
    //  История и пик
    // ---------------------------------------------------------------

    private function recordHistoryAndPeak(
        array $userIds,
        array $oldRatings,
        array $newRatings,
        $careerMap,
        ?int $eventId,
        ?int $matchId
    ): void {
        $now = now();

        foreach ($userIds as $idx => $uid) {
            $old = $oldRatings[$idx];
            $new = $newRatings[$idx];

            DB::table('player_rating_history')->insert([
                'user_id'      => $uid,
                'event_id'     => $eventId,
                'match_id'     => $matchId,
                'mu_before'    => $old['mu'],
                'mu_after'     => $new['mu'],
                'sigma_before' => $old['sigma'],
                'sigma_after'  => $new['sigma'],
                'recorded_at'  => $now,
                'created_at'   => $now,
            ]);

            // Обновляем пик на объекте (сохранится в saveCareerRatings)
            $cs = $careerMap->get($uid);
            if ($cs && $new['mu'] > ($cs->mu_peak ?? self::INITIAL_MU)) {
                $cs->mu_peak      = $new['mu'];
                $cs->mu_peak_date = $now->toDateString();
            }
        }
    }

    // ---------------------------------------------------------------
    //  Статистика пар (внутри команды)
    // ---------------------------------------------------------------

    private function updatePairStats(array $userIds, bool $won, string $direction = 'beach', ?string $gameScheme = null): void
    {
        $n = count($userIds);
        if ($n < 2) return;

        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $p1 = min($userIds[$i], $userIds[$j]);
                $p2 = max($userIds[$i], $userIds[$j]);

                DB::statement("
                    INSERT INTO player_pair_stats
                        (player1_id, player2_id, direction, game_scheme, matches_together, wins_together, created_at, updated_at)
                    VALUES (?, ?, ?, ?, 1, ?, NOW(), NOW())
                    ON CONFLICT (player1_id, player2_id) DO UPDATE
                    SET matches_together = player_pair_stats.matches_together + 1,
                        wins_together    = player_pair_stats.wins_together + EXCLUDED.wins_together,
                        direction        = EXCLUDED.direction,
                        game_scheme      = COALESCE(EXCLUDED.game_scheme, player_pair_stats.game_scheme),
                        updated_at       = NOW()
                ", [$p1, $p2, $direction, $gameScheme, $won ? 1 : 0]);
            }
        }
    }

    // ---------------------------------------------------------------
    //  Статистика соперников (между командами)
    // ---------------------------------------------------------------

    private function updateOpponentStats(array $winnerIds, array $loserIds): void
    {
        foreach ($winnerIds as $wId) {
            foreach ($loserIds as $lId) {
                // победитель победил над проигравшим
                DB::statement("
                    INSERT INTO player_opponent_stats
                        (user_id, opponent_id, matches_against, wins_against, created_at, updated_at)
                    VALUES (?, ?, 1, 1, NOW(), NOW())
                    ON CONFLICT (user_id, opponent_id) DO UPDATE
                    SET matches_against = player_opponent_stats.matches_against + 1,
                        wins_against    = player_opponent_stats.wins_against + 1,
                        updated_at      = NOW()
                ", [$wId, $lId]);

                // проигравший проиграл победителю
                DB::statement("
                    INSERT INTO player_opponent_stats
                        (user_id, opponent_id, matches_against, wins_against, created_at, updated_at)
                    VALUES (?, ?, 1, 0, NOW(), NOW())
                    ON CONFLICT (user_id, opponent_id) DO UPDATE
                    SET matches_against = player_opponent_stats.matches_against + 1,
                        updated_at      = NOW()
                ", [$lId, $wId]);
            }
        }
    }

    // ---------------------------------------------------------------
    //  Производные метрики
    // ---------------------------------------------------------------

    private function recalcDerivedStats(int $userId, string $direction, ?PlayerCareerStats $cs = null): void
    {
        if (!$cs) {
            $cs = PlayerCareerStats::where('user_id', $userId)
                ->where('direction', $direction)
                ->first();
            if (!$cs) return;
        }

        // Форма — последние 10 матчей (новые первыми)
        $history = DB::table('player_rating_history')
            ->where('user_id', $userId)
            ->orderByDesc('recorded_at')
            ->limit(10)
            ->get(['mu_before', 'mu_after']);

        $results = $history->map(fn($h) => $h->mu_after > $h->mu_before ? 'В' : 'П')->values();
        $cs->last_5_form  = $results->take(5)->implode('');
        $cs->last_10_form = $results->take(10)->implode('');

        // Уникальные соперники
        $cs->unique_opponents = (int) DB::table('player_opponent_stats')
            ->where('user_id', $userId)
            ->count();

        // Уникальные партнёры + основной партнёр
        $pairs = DB::table('player_pair_stats')
            ->where('player1_id', $userId)
            ->orWhere('player2_id', $userId)
            ->orderByDesc('matches_together')
            ->get(['player1_id', 'player2_id', 'matches_together']);

        $cs->unique_partners = $pairs->count();

        $topPair = $pairs->first();
        if ($topPair) {
            $cs->main_partner_id    = ((int) $topPair->player1_id === $userId)
                ? (int) $topPair->player2_id
                : (int) $topPair->player1_id;
            $cs->main_partner_games = (int) $topPair->matches_together;
            // pair_stability — "какая доля МОИХ матчей (в этом направлении) сыграна с этим
            // партнёром" — по смыслу процент, не может законно превышать 100%. matches_together
            // в player_pair_stats считается ГЛОБАЛЬНО (без учёта direction — один ряд на пару
            // игроков на классику+пляжку вместе, см. updatePairStats()/ON CONFLICT (player1_id,
            // player2_id) без direction в ключе), а total_matches здесь — per-direction, поэтому
            // для пары, играющей в обоих направлениях, сырое отношение может формально превысить
            // 100% (переполняет DECIMAL(5,2), до 999.99) — это не "легитимный рост величины", а
            // рассинхронизация двух разных по объёму знаменателей, поэтому клампим к [0,100], а не
            // расширяем колонку (расширение спрятало бы бессмысленные >100% значения, а не решило
            // семантику).
            $cs->pair_stability     = ($cs->total_matches ?? 0) > 0
                ? min(100.0, max(0.0, round($topPair->matches_together / $cs->total_matches * 100, 2)))
                : 0.0;
        } else {
            $cs->main_partner_id    = null;
            $cs->main_partner_games = 0;
            $cs->pair_stability     = 0.0;
        }

        // Коэффициент очков
        $cs->points_ratio = ($cs->total_points_conceded ?? 0) > 0
            ? round(($cs->total_points_scored ?? 0) / $cs->total_points_conceded, 3)
            : 1.0;

        $cs->save();
    }

    // ---------------------------------------------------------------
    //  Helpers
    // ---------------------------------------------------------------

    private function getTeamPlayerIds(int $teamId): array
    {
        return DB::table('event_team_members')
            ->where('event_team_id', $teamId)
            ->where('confirmation_status', 'confirmed')
            ->pluck('user_id')
            ->toArray();
    }

    private function getRatings(array $userIds, $modelMap, string $muField, string $sigmaField): array
    {
        return array_map(fn($uid) => [
            'mu'    => (float) ($modelMap->get($uid)?->$muField    ?? self::INITIAL_MU),
            'sigma' => (float) ($modelMap->get($uid)?->$sigmaField ?? self::INITIAL_SIGMA),
        ], $userIds);
    }

    private function saveCareerRatings(array $userIds, array $newRatings, $careerMap): void
    {
        foreach ($userIds as $idx => $uid) {
            $cs = $careerMap->get($uid);
            if (!$cs) continue;
            $cs->mu    = $newRatings[$idx]['mu'];
            $cs->sigma = $newRatings[$idx]['sigma'];
            // mu_peak / mu_peak_date уже выставлены в recordHistoryAndPeak
            $cs->save();
        }
    }

    private function saveSeasonRatings(array $userIds, array $newRatings, $seasonMap, int $seasonId, int $leagueId): void
    {
        foreach ($userIds as $idx => $uid) {
            $ss = $seasonMap->get($uid);
            if (!$ss) continue;
            $ss->mu_season    = $newRatings[$idx]['mu'];
            $ss->sigma_season = $newRatings[$idx]['sigma'];
            $ss->save();
        }
    }
}
