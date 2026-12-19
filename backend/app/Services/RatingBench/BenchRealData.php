<?php

declare(strict_types=1);

namespace App\Services\RatingBench;

use Illuminate\Support\Facades\DB;

/** Реальная история из БД — только SELECT. Формат матчей как у BenchSynthetic. */
final class BenchRealData
{
    /** @return array{matches:array,genders:array,declared:array,report:array} */
    public function load(): array
    {
        $rows = DB::select("select m.id, m.team_home_id h, m.team_away_id a, m.winner_team_id w, m.score_home sh, m.score_away sa,
                coalesce(m.scored_at, m.created_at) at, s.type st, s.config sc, e.direction dir, e.id eid
            from tournament_matches m join tournament_stages s on s.id = m.stage_id join events e on e.id = s.event_id
            where m.status = 'completed' and m.winner_team_id is not null and (s.type != 'friendly' or e.stats_rated = true)
            order by coalesce(m.scored_at, m.created_at), m.id");
        $ids = array_map(fn ($r) => $r->id, $rows);
        $onCourt = [];
        foreach (array_chunk($ids, 2000) as $ch) {
            foreach (DB::table('match_set_lineups')->whereIn('match_id', $ch)->get(['match_id', 'team_id', 'user_id']) as $r) $onCourt[$r->match_id][$r->team_id][$r->user_id] = true;
            foreach (DB::table('match_lineup_events')->whereIn('match_id', $ch)->whereNotNull('in_user_id')->get(['match_id', 'team_id', 'in_user_id']) as $r) {
                if (isset($onCourt[$r->match_id][$r->team_id])) $onCourt[$r->match_id][$r->team_id][$r->in_user_id] = true;
            }
        }
        // отметки «Кто играл» и состав команды по умолчанию — как в боевом пересчёте
        $defaults = DB::table('team_played_defaults')->get(['team_id', 'user_id'])->groupBy('team_id');
        foreach (array_chunk($ids, 2000) as $ch) {
            foreach (DB::table('match_played_marks')->whereIn('match_id', $ch)->get(['match_id', 'team_id', 'user_id']) as $r) {
                if (empty($onCourt[$r->match_id][$r->team_id])) $onCourt[$r->match_id][$r->team_id][$r->user_id] = true;
            }
        }
        foreach ($rows as $r) foreach ([$r->h, $r->a] as $t) {
            if (empty($onCourt[$r->id][$t]) && $defaults->has($t)) foreach ($defaults->get($t) as $d) $onCourt[$r->id][$t][(int) $d->user_id] = true;
        }
        // автосостав (15.12): заявка не больше размера состава по формату — состав известен (все)
        $autoOn = (bool) config('rating.auto_known_lineup', true); $autoN = 0; $events = [];
        $genders = DB::table('users')->pluck('gender', 'id')->all();
        $roster = fn (int $t) => DB::table('event_team_members')->where('event_team_id', $t)->where('confirmation_status', 'confirmed')->pluck('user_id')->map(fn ($x) => (int) $x)->all();
        $fromStats = (bool) config('rating.oncourt_from_stats', false);
        $splitUnknown = $fromStats || (bool) config('rating.oncourt_split_unknown', false);
        $active = [];
        if ($fromStats && $ids) {
            $or = implode(' OR ', array_map(fn ($f) => "$f > 0", OnCourtFromStats::FIELDS));
            foreach (DB::select('SELECT match_id, team_id, user_id FROM match_player_stats WHERE match_id = ANY(?) AND (' . $or . ') GROUP BY match_id, team_id, user_id', ['{' . implode(',', $ids) . '}']) as $ar) {
                $active[$ar->match_id][$ar->team_id][] = (int) $ar->user_id;
            }
        }
        $seatByMatch = [];
        $matches = []; $rep = ['no_lineup' => 0, 'no_lineup_roster_players' => 0, 'sets_dist' => [], 'set_len' => [], 'with_scores' => 0];
        foreach ($rows as $r) {
            if ($autoOn) {
                $ev = $events[$r->eid] ??= \App\Models\Event::with(['tournamentSetting', 'gameSettings'])->find($r->eid);
                $n = $ev ? \App\Services\MatchSchemeProfile::rosterSize($ev, $r->st === 'friendly') : 0;
                foreach ([$r->h, $r->a] as $t) {
                    if (empty($onCourt[$r->id][$t]) && $n > 0) {
                        $ids0 = $roster((int) $t);
                        if ($ids0 && count($ids0) <= $n) { foreach ($ids0 as $u) $onCourt[$r->id][$t][$u] = true; $autoN++; }
                    }
                }
            }
            if ($fromStats && ($r->st ?? '') !== 'king_beach') {
                $ev = $events[$r->eid] ??= \App\Models\Event::with(['tournamentSetting', 'gameSettings'])->find($r->eid);
                $n = $ev ? \App\Services\MatchSchemeProfile::rosterSize($ev, $r->st === 'friendly') : 0;
                foreach ([$r->h, $r->a] as $t) {
                    if (!empty($onCourt[$r->id][$t]) || $n <= 0) continue;
                    $ids0 = $roster((int) $t);
                    $w = OnCourtFromStats::weights($ids0, $active[$r->id][$t] ?? [], $n);
                    if ($w === null) continue;
                    foreach ($w as $u => $share) {
                        $onCourt[$r->id][$t][$u] = true;
                        $seatByMatch[$r->id][$u] = $share;
                    }
                }
            }
            $A = !empty($onCourt[$r->id][$r->h]) ? array_map('intval', array_keys($onCourt[$r->id][$r->h])) : null;
            $B = !empty($onCourt[$r->id][$r->a]) ? array_map('intval', array_keys($onCourt[$r->id][$r->a])) : null;
            $known = $A !== null && $B !== null;
            $rA = $A ?? $roster((int) $r->h); $rB = $B ?? $roster((int) $r->a);
            if (!$known) { $rep['no_lineup']++; $rep['no_lineup_roster_players'] += count($rA) + count($rB); }
            $cfg = is_string($r->sc) ? (json_decode($r->sc, true) ?: []) : (array) ($r->sc ?? []);
            $dir = $r->dir ?? 'beach';
            // Цель партии — как TournamentStage::setPoints/decidingSetPoints и setsForMatch: bo1/bo5 из конфига, не всегда bo3.
            $setPts = (int) ($cfg['set_points'] ?? ($dir === 'beach' ? 21 : 25)); $decPts = (int) ($cfg['deciding_set_points'] ?? 15);
            $maxSets = match ($cfg['match_format'] ?? 'bo3') { 'bo1' => 1, 'bo5' => 5, default => 3 };
            $setsToWin = intdiv($maxSets, 2) + 1;
            $sh = is_string($r->sh) ? json_decode($r->sh, true) : $r->sh; $sa = is_string($r->sa) ? json_decode($r->sa, true) : $r->sa;
            $sets = null;
            if (is_array($sh) && is_array($sa) && count($sh) > 0 && count($sh) === count($sa) && array_sum($sh) + array_sum($sa) > 0) {
                $sets = []; $wa = 0; $wb = 0;
                foreach ($sh as $i => $a) {
                    $b = $sa[$i];
                    $deciding = $maxSets > 1 && ($i + 1 === $maxSets || ($wa === $setsToWin - 1 && $wb === $setsToWin - 1));
                    $T = $deciding ? $decPts : $setPts; $sets[] = [(int) $a, (int) $b, $T]; $a > $b ? $wa++ : $wb++;
                    $rep['set_len'][$T] = ($rep['set_len'][$T] ?? 0) + 1;
                }
                $rep['with_scores']++; $rep['sets_dist'][count($sets)] = ($rep['sets_dist'][count($sets)] ?? 0) + 1;
            }
            $match = ['id' => (int) $r->id, 'ts' => strtotime($r->at . ' UTC'), 'dir' => $dir,
                'teamA' => $A ?? $rA, 'teamB' => $B ?? $rB, 'rosterA' => $rA, 'rosterB' => $rB, 'lineup_known' => $known,
                'weight' => $r->st === 'friendly' ? 0.5 : 1.0, 'sets' => $sets, 'winner' => (int) $r->w === (int) $r->h ? 'A' : 'B',
                'kb' => false, 'evening' => null];
            if ($splitUnknown) {
                $scale = [];
                $half = (float) config('rating.unknown_lineup_weight', 0.5);
                if ($A === null) foreach ($match['teamA'] as $u) $scale[$u] = $half;
                if ($B === null) foreach ($match['teamB'] as $u) $scale[$u] = $half;
                $match['delta_scale'] = $scale;
                if (!empty($seatByMatch[$r->id])) $match['seat'] = $seatByMatch[$r->id];
            }
            $matches[] = $match;
        }
        $declared = [];
        foreach (DB::table('player_rating_anchors')->orderBy('effective_from')->orderBy('id')->get() as $a) {
            $declared[$a->direction][(int) $a->user_id][] = ['at' => strtotime($a->effective_from . ' UTC'), 'rating' => $a->rating === null ? null : (float) $a->rating, 'source' => $a->source];
        }
        $rep['matches'] = count($matches); $rep['auto_known_teams'] = $autoN; $rep['lineup_known_matches'] = count(array_filter($matches, fn ($m) => $m['lineup_known']));
        foreach (['classic', 'beach'] as $d) {
            $pl = []; $mixed = 0; $n = 0;
            foreach ($matches as $m) if ($m['dir'] === $d) {
                $n++; foreach (array_merge($m['teamA'], $m['teamB']) as $u) $pl[$u] = true;
                $g = array_map(fn ($u) => $genders[$u] ?? null, array_merge($m['teamA'], $m['teamB']));
                if (in_array('f', $g, true) && in_array('m', $g, true)) $mixed++;
            }
            $rep['by_dir'][$d] = ['matches' => $n, 'players' => count($pl), 'mixed_matches' => $mixed];
        }
        $rep['king_beach'] = [
            'stages' => (int) DB::table('tournament_stages')->where('type', 'king_beach')->count(),
            'matches' => (int) DB::selectOne("select count(*) c from tournament_matches m join tournament_stages s on s.id = m.stage_id where s.type = 'king_beach'")->c,
            'completed' => (int) DB::selectOne("select count(*) c from tournament_matches m join tournament_stages s on s.id = m.stage_id where s.type = 'king_beach' and m.status = 'completed'")->c,
        ];
        $rep['king_of_court'] = (int) DB::selectOne("select count(*) c from tournament_matches m join tournament_stages s on s.id = m.stage_id where s.type = 'king_of_court'")->c;
        return ['matches' => $matches, 'genders' => $genders, 'declared' => $declared, 'report' => $rep];
    }
}
