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
        ?string $at = null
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
                $caps[$uid] = ($n < $fastN ? max($capFirst, $capBase) : $capBase) / $b;   // в единицах μ
                if (in_array($uid, $loserIds, true) && $n < $min) $prelimLosers++;
                if (!config('rating.reliability_enabled', true)) continue;
                $raw = RatingScale::toRating((float) $careerMap->get($uid)->mu);
                $adj = $raw;
                if ($n < $min && $this->isUnconfirmedMinorAt((int) $uid, $direction, $at)) {
                    $adj = min($adj, PlayerRatingService::UNCONFIRMED_CAP);
                }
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

        // --- Вычисляем новые рейтинги ---
        $winnerRatings = $this->getRatings($winnerIds, $careerMap, 'mu', 'sigma');
        $loserRatings  = $this->getRatings($loserIds,  $careerMap, 'mu', 'sigma');

        [$newWinner, $newLoser] = $this->computeUpdate($winnerRatings, $loserRatings, $weight, $shiftIds, $winnerIds, $loserIds, $strength, $caps);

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

            $this->games = $this->gamesSinceAnchor = $this->initDone = $this->appliedAt = [];
            $this->stats = ['matches' => 0, 'with_prelim_loser' => 0, 'majority_prelim_loser' => 0];
            $this->loadAnchors();
            $this->minorInfo = [];
            foreach (User::query()->whereNotNull('birth_date')->where('birth_date', '>', now()->subYears(19)->toDateString())
                ->get(['id', 'birth_date', 'classic_rating_confirmed_at', 'beach_rating_confirmed_at']) as $u) {
                $fmt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('Y-m-d H:i:s') : null;
                $this->minorInfo[$u->id] = ['birth' => \Illuminate\Support\Carbon::parse($u->birth_date)->format('Y-m-d'),
                    'classic' => $fmt($u->classic_rating_confirmed_at), 'beach' => $fmt($u->beach_rating_confirmed_at)];
            }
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

            $matches = TournamentMatch::with('stage.event')
                ->ratable()
                ->where('status', TournamentMatch::STATUS_COMPLETED)
                ->whereNotNull('winner_team_id')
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
                $homeWon   = $match->winner_team_id === $match->team_home_id;

                $winnerTeamId = $homeWon ? $match->team_home_id : $match->team_away_id;
                $loserTeamId  = $homeWon ? $match->team_away_id : $match->team_home_id;

                $winnerIds = $this->teamIdsOnCourt($match->id, $winnerTeamId, $onCourt);
                $loserIds  = $this->teamIdsOnCourt($match->id, $loserTeamId, $onCourt);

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
                // состав на площадке неизвестен (нет match_set_lineups хотя бы у одной команды) — вес ниже
                if (empty($onCourt[$match->id][$winnerTeamId]) || empty($onCourt[$match->id][$loserTeamId])) {
                    $weight *= (float) config('rating.unknown_lineup_weight', 0.5);
                }
                $shift  = array_merge($this->womenToShift($winnerIds, $genders), $this->womenToShift($loserIds, $genders));
                $at     = ($match->scored_at ?? $match->created_at)->format('Y-m-d H:i:s');

                $this->processMatchByIds(
                    $winnerIds, $loserIds, $direction,
                    $seasonId, $leagueId, $event->id, $match->id,
                    $weight, $shift, $at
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

    /** @var array<string,array<int,int>> игры по [направление][игрок] */
    private array $games = [];
    private array $gamesSinceAnchor = [];
    private array $initDone = [];
    private array $appliedAt = [];
    /** @var array<string,array<int,array<int,object>>> якоря по [направление][игрок], по возрастанию даты */
    private array $anchors = [];
    /** Подростки (на дату матча): [user_id => ['birth'=>Y-m-d, 'classic'=>confirmed_at|null, 'beach'=>…]] */
    private array $minorInfo = [];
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

    /** Подросток (на дату матча) без подтверждения рейтинга на эту дату. */
    private function isUnconfirmedMinorAt(int $uid, string $direction, string $at): bool
    {
        $m = $this->minorInfo[$uid] ?? null;
        if (!$m) return false;
        if (\Illuminate\Support\Carbon::parse($m['birth'])->diffInYears($at) >= 18) return false;
        $conf = $m[$direction] ?? null;
        return $conf === null || $conf > $at;
    }

    /** Составы на площадке: [match][team] => [user_id…] (по сетам и заменам); нет записей — ключа нет. */
    private function loadOnCourt(array $matchIds): array
    {
        $out = [];
        if (!$matchIds) return $out;
        foreach (array_chunk($matchIds, 2000) as $chunk) {
            foreach (DB::table('match_set_lineups')->whereIn('match_id', $chunk)->get(['match_id', 'team_id', 'user_id']) as $r) {
                $out[$r->match_id][$r->team_id][$r->user_id] = true;
            }
            foreach (DB::table('match_lineup_events')->whereIn('match_id', $chunk)->whereNotNull('in_user_id')->get(['match_id', 'team_id', 'in_user_id']) as $r) {
                if (isset($out[$r->match_id][$r->team_id])) {
                    $out[$r->match_id][$r->team_id][$r->in_user_id] = true;
                }
            }
        }
        return $out;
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
                    if (!$prov && LevelScaleService::isMinor($user) && $user->{$direction . '_rating_confirmed_at'} === null) {
                        $user->{$direction . '_rating_confirmed_at'} = now();
                        $user->{$direction . '_rating_confirmed_by'} = null;
                    }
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
