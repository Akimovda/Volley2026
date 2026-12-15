<?php

namespace App\Services;

use App\Jobs\RecalculateTournamentRatingsJob;
use App\Models\TournamentMatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «Кто играл»: отметки состава команд в матче. Есть отметки — матч считается с полным весом и только по отмеченным (F5);
 * нет — как раньше (весь заявленный состав, вес ×0.5). Для турниров и рейтинговых игр (stats_rated) одинаково; Король пляжа — не нужно.
 */
class MatchPlayedService
{
    /** Заявленный состав команды: [user_id => ФИО]. */
    public static function roster(int $teamId): Collection
    {
        return DB::table('event_team_members as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.event_team_id', $teamId)->where('m.confirmation_status', 'confirmed')
            ->orderBy('u.last_name')->orderBy('u.first_name')
            ->get(['u.id', 'u.first_name', 'u.last_name', 'u.name'])
            ->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->last_name . ' ' . $u->first_name) ?: ($u->name ?: '#' . $u->id)]);
    }

    /** Отмеченные игравшие команды в матче; null — не отмечали. */
    public static function marked(int $matchId, int $teamId): ?array
    {
        $ids = DB::table('match_played_marks')->where('match_id', $matchId)->where('team_id', $teamId)->where('set_number', 0)->pluck('user_id')->map(fn ($v) => (int) $v)->all();

        return $ids ?: null;
    }

    /** Отметки по партиям: [номер партии => [user_id…]] (состав на весь матч в них не входит). */
    public static function markedSets(int $matchId, int $teamId): array
    {
        $out = [];
        foreach (DB::table('match_played_marks')->where('match_id', $matchId)->where('team_id', $teamId)->where('set_number', '>', 0)->orderBy('set_number')->get(['set_number', 'user_id']) as $r) {
            $out[(int) $r->set_number][] = (int) $r->user_id;
        }

        return $out;
    }

    /** Сколько партий максимум в формате матча (bo1/bo3/bo5). */
    public static function maxSets(TournamentMatch $m): int
    {
        return match ($m->stage?->matchFormat()) { 'bo1' => 1, 'bo5' => 5, default => 3 };
    }

    /** Состав команды «кто играет» по умолчанию (страница команды); null — не задан. */
    public static function teamDefault(int $teamId): ?array
    {
        $ids = DB::table('team_played_defaults')->where('team_id', $teamId)->pluck('user_id')->map(fn ($v) => (int) $v)->all();

        return $ids ?: null;
    }

    /** Сохранить состав команды по умолчанию (только заявленные, минимум один); пустой выбор снимает состав по умолчанию. */
    public function saveTeamDefault(int $teamId, array $userIds, ?int $by): void
    {
        $roster = self::roster($teamId);
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), fn ($u) => $roster->has($u))));
        DB::transaction(function () use ($teamId, $ids, $by) {
            DB::table('team_played_defaults')->where('team_id', $teamId)->delete();
            $now = now();
            if ($ids) {
                DB::table('team_played_defaults')->insert(array_map(fn ($u) => ['team_id' => $teamId, 'user_id' => $u, 'marked_by_user_id' => $by, 'created_at' => $now, 'updated_at' => $now], $ids));
            }
        });
        $eventId = (int) DB::table('event_teams')->where('id', $teamId)->value('event_id');
        RecalculateTournamentRatingsJob::dispatch($eventId ?: null)->afterCommit();
    }

    /** Матч подходит для отметки: завершён, две команды (не Король пляжа). */
    public static function eligible(TournamentMatch $m): bool
    {
        return $m->isCompleted() && $m->team_home_id && $m->team_away_id && ($m->stage?->type !== 'king_beach') && !$m->is_tiebreaker;
    }

    /** Размер заявки по формату мероприятия (с кэшем на запрос); 0 — не определён. */
    private static array $rosterSizeCache = [];

    public static function rosterSizeFor(\App\Models\Event $event, bool $friendly): int
    {
        return self::$rosterSizeCache[$event->id . ($friendly ? 'f' : 't')] ??= MatchSchemeProfile::rosterSize($event, $friendly);
    }

    /**
     * Автосостав: число подтверждённых игроков в заявке команды не больше размера состава по формату (6 / 7 / 2…) — состав однозначен,
     * считаем «играли все» (меньше — играли неполным). Больше — null: нужна отметка организатора. Выключатель rating.auto_known_lineup.
     * @return int[]|null user_id заявки
     */
    public static function autoRoster(TournamentMatch $m, int $teamId): ?array
    {
        if (!config('rating.auto_known_lineup', true)) return null;
        $stage = $m->relationLoaded('stage') ? $m->stage : $m->stage()->with('event')->first();
        $event = $stage?->event;
        if (!$event) return null;
        $n = self::rosterSizeFor($event, $stage->type === 'friendly');
        if ($n <= 0) return null;
        $ids = self::roster($teamId)->keys()->map(fn ($v) => (int) $v)->all();

        return ($ids && count($ids) <= $n) ? $ids : null;
    }

    /** Явные данные о составе команды в матче: отметки, состав по умолчанию или расстановка из live-протокола. */
    public static function hasExplicit(TournamentMatch $m, int $teamId): bool
    {
        return DB::table('match_played_marks')->where('match_id', $m->id)->where('team_id', $teamId)->exists()
            || DB::table('team_played_defaults')->where('team_id', $teamId)->exists()
            || DB::table('match_set_lineups')->where('match_id', $m->id)->where('team_id', $teamId)->exists();
    }

    /** Игроки команды из live-протокола матча (стартовая расстановка + вышедшие по замене); null — протокола нет. */
    public static function protocolRoster(int $matchId, int $teamId): ?array
    {
        $ids = DB::table('match_set_lineups')->where('match_id', $matchId)->where('team_id', $teamId)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        if (!$ids) return null;
        $in = DB::table('match_lineup_events')->where('match_id', $matchId)->where('team_id', $teamId)->whereNotNull('in_user_id')->pluck('in_user_id')->map(fn ($v) => (int) $v)->all();

        return array_values(array_unique(array_merge($ids, $in)));
    }

    /** Команды, у которых состав известен из протокола: [match_id][team_id] => N игроков. */
    public static function protocolKnownTeams(Collection $matches): array
    {
        $out = [];
        foreach ($matches as $m) {
            foreach ([$m->team_home_id, $m->team_away_id] as $t) {
                $r = self::protocolRoster($m->id, (int) $t);
                if ($r !== null) $out[$m->id][(int) $t] = count($r);
            }
        }

        return $out;
    }

    /** Состав команды в матче известен: явные данные или автосостав (заявка не больше размера состава). */
    public static function teamKnown(TournamentMatch $m, int $teamId): bool
    {
        return self::hasExplicit($m, $teamId) || self::autoRoster($m, $teamId) !== null;
    }

    /** Состав матча уже известен у обеих команд (отметки / по умолчанию / live-расстановка / автосостав). */
    public static function isKnown(TournamentMatch $m): bool
    {
        foreach ([$m->team_home_id, $m->team_away_id] as $t) {
            if (!self::teamKnown($m, (int) $t)) return false;
        }

        return true;
    }

    /** Команды матчей, у которых состав известен ТОЛЬКО по автосоставу (для надписи «Состав известен (все N)»): [match_id][team_id] => N. */
    public static function autoKnownTeams(Collection $matches): array
    {
        $out = [];
        foreach ($matches as $m) {
            foreach ([$m->team_home_id, $m->team_away_id] as $t) {
                if (self::hasExplicit($m, (int) $t)) continue;   // отметки, состав по умолчанию или протокол — не «автосостав»
                $r = self::autoRoster($m, (int) $t);
                if ($r !== null) $out[$m->id][(int) $t] = count($r);
            }
        }

        return $out;
    }

    /**
     * Сохранить отметки одной команды. Только игроки из заявленного состава; минимум один. Возвращает false, если нечего сохранять.
     * @param int[] $userIds
     */
    public function saveTeam(TournamentMatch $m, int $teamId, array $userIds, ?int $by, int $set = 0): bool
    {
        $roster = self::roster($teamId);
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), fn ($u) => $roster->has($u))));
        if (!$ids) return false;
        DB::transaction(function () use ($m, $teamId, $ids, $by, $set) {
            DB::table('match_played_marks')->where('match_id', $m->id)->where('team_id', $teamId)->where('set_number', $set)->delete();
            $now = now();
            DB::table('match_played_marks')->insert(array_map(fn ($u) => [
                'match_id' => $m->id, 'team_id' => $teamId, 'user_id' => $u, 'set_number' => $set, 'marked_by_user_id' => $by, 'created_at' => $now, 'updated_at' => $now,
            ], $ids));
        });

        return true;
    }

    /**
     * Состав по партиям одной команды: [номер партии => [user_id…]]. Заменяет все прежние отметки по партиям; пустой массив — убрать
     * (остаётся состав на весь матч). Партии нумеруются с 1, не больше максимума формата.
     */
    public function saveSets(TournamentMatch $m, int $teamId, array $bySet, ?int $by): bool
    {
        DB::table('match_played_marks')->where('match_id', $m->id)->where('team_id', $teamId)->where('set_number', '>', 0)->delete();
        $changed = false; $max = self::maxSets($m);
        foreach ($bySet as $n => $ids) {
            $n = (int) $n;
            if ($n < 1 || $n > $max) continue;
            $changed = $this->saveTeam($m, $teamId, (array) $ids, $by, $n) || $changed;
        }

        return $changed;
    }

    /**
     * Отметки из формы счёта: $played = ['home' => [user_id…], 'away' => [user_id…]]. Ключ не пришёл — команда не трогается.
     * Если отметили всех заявленных — тоже сохраняем (организатор подтвердил состав). После сохранения — пересчёт рейтингов.
     */
    public function saveFromScoreForm(TournamentMatch $m, ?array $played, ?int $by, ?array $playedSets = null, bool $bySet = false): void
    {
        if ((!$played && !$playedSets) || !self::eligible($m)) return;
        $changed = false;
        if (isset($played['home'])) $changed = $this->saveTeam($m, (int) $m->team_home_id, (array) $played['home'], $by) || $changed;
        if (isset($played['away'])) $changed = $this->saveTeam($m, (int) $m->team_away_id, (array) $played['away'], $by) || $changed;
        $changed = $this->applySets($m, $bySet ? (array) $playedSets : [], $by) || $changed;
        if ($changed) RecalculateTournamentRatingsJob::dispatch($m->stage?->event_id)->afterCommit();
    }

    /** Применить состав по партиям из формы: $sets = [партия => ['home' => […], 'away' => […]]]; пусто — убрать состав по партиям. */
    private function applySets(TournamentMatch $m, array $sets, ?int $by): bool
    {
        $home = []; $away = [];
        foreach ($sets as $n => $sides) {
            if (isset($sides['home'])) $home[(int) $n] = (array) $sides['home'];
            if (isset($sides['away'])) $away[(int) $n] = (array) $sides['away'];
        }
        $a = $this->saveSets($m, (int) $m->team_home_id, $home, $by);
        $b = $this->saveSets($m, (int) $m->team_away_id, $away, $by);

        return $a || $b;
    }

    /** Завершённые матчи мероприятия (occurrence), по которым состав ещё не известен. */
    public static function pendingMatches(int $eventId, ?int $occurrenceId): Collection
    {
        return self::matchesOf($eventId, $occurrenceId)->filter(fn ($m) => !self::isKnown($m))->values();
    }

    /** Все подходящие матчи мероприятия по порядку. */
    public static function matchesOf(int $eventId, ?int $occurrenceId): Collection
    {
        return TournamentMatch::with(['stage', 'teamHome', 'teamAway'])
            ->ratable()
            ->whereHas('stage', fn ($s) => $s->where('event_id', $eventId)->when($occurrenceId, fn ($q) => $q->where('occurrence_id', $occurrenceId)))
            ->where('status', TournamentMatch::STATUS_COMPLETED)
            ->orderBy('scheduled_at')->orderBy('id')->get()
            ->filter(fn ($m) => self::eligible($m))->values();
    }

    /** Состав всех матчей мероприятия: [match_id => ['home' => [uid…], 'away' => [uid…]]] (текущие отметки, иначе весь заявленный). */
    public static function formState(Collection $matches): array
    {
        $marks = DB::table('match_played_marks')->whereIn('match_id', $matches->pluck('id'))->get()->groupBy(fn ($r) => $r->match_id . ':' . $r->team_id);
        $out = [];
        foreach ($matches as $m) {
            foreach (['home' => $m->team_home_id, 'away' => $m->team_away_id] as $side => $tid) {
                $mk = $marks->get($m->id . ':' . $tid);
                $pr = self::protocolRoster($m->id, (int) $tid);   // протокол важнее отметок (как в расчёте рейтинга)
                $out[$m->id][$side] = $pr !== null ? array_values(array_intersect($pr, self::roster((int) $tid)->keys()->map(fn ($v) => (int) $v)->all())) : ($mk ? $mk->pluck('user_id')->map(fn ($v) => (int) $v)->all() : self::teamDefault((int) $tid) ?? self::roster((int) $tid)->keys()->all());
            }
        }

        return $out;
    }

    /** Состав по партиям для формы: [match_id => ['home' => [партия => [uid…]], 'away' => …]]; пусто — по партиям не задавали. */
    public static function formSetsState(Collection $matches): array
    {
        $out = [];
        foreach ($matches as $m) {
            foreach (['home' => $m->team_home_id, 'away' => $m->team_away_id] as $side => $tid) {
                $s = self::markedSets($m->id, (int) $tid);
                if ($s) $out[$m->id][$side] = $s;
            }
        }

        return $out;
    }

    /** Массовое сохранение со страницы «Кто играл»: $data = [match_id => ['home' => […], 'away' => […]]. Возвращает число сохранённых матчей. */
    public function saveMany(int $eventId, ?int $occurrenceId, array $data, ?int $by, array $setsData = [], array $bySetFlags = []): int
    {
        $matches = self::matchesOf($eventId, $occurrenceId)->keyBy('id');
        $n = 0;
        foreach ($data as $matchId => $sides) {
            $m = $matches->get((int) $matchId);
            if (!$m) continue;
            $ok = false;
            if (isset($sides['home'])) $ok = $this->saveTeam($m, (int) $m->team_home_id, (array) $sides['home'], $by) || $ok;
            if (isset($sides['away'])) $ok = $this->saveTeam($m, (int) $m->team_away_id, (array) $sides['away'], $by) || $ok;
            $ok = $this->applySets($m, !empty($bySetFlags[$matchId]) ? (array) ($setsData[$matchId] ?? []) : [], $by) || $ok;
            if ($ok) $n++;
        }
        if ($n) {
            RecalculateTournamentRatingsJob::dispatch($eventId)->afterCommit();
        }
        if (!self::pendingMatches($eventId, $occurrenceId)->count()) {
            DB::table('match_played_asks')->where('event_id', $eventId)->where('occurrence_id', $occurrenceId)->update(['done_at' => now()]);
        }

        return $n;
    }
}
