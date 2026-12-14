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
        $genders = DB::table('users')->pluck('gender', 'id')->all();
        $roster = fn (int $t) => DB::table('event_team_members')->where('event_team_id', $t)->where('confirmation_status', 'confirmed')->pluck('user_id')->map(fn ($x) => (int) $x)->all();
        $matches = []; $rep = ['no_lineup' => 0, 'no_lineup_roster_players' => 0, 'sets_dist' => [], 'set_len' => [], 'with_scores' => 0];
        foreach ($rows as $r) {
            $A = !empty($onCourt[$r->id][$r->h]) ? array_map('intval', array_keys($onCourt[$r->id][$r->h])) : null;
            $B = !empty($onCourt[$r->id][$r->a]) ? array_map('intval', array_keys($onCourt[$r->id][$r->a])) : null;
            $known = $A !== null && $B !== null;
            $rA = $A ?? $roster((int) $r->h); $rB = $B ?? $roster((int) $r->a);
            if (!$known) { $rep['no_lineup']++; $rep['no_lineup_roster_players'] += count($rA) + count($rB); }
            $cfg = json_decode($r->sc, true) ?: [];
            $dir = $r->dir ?? 'beach';
            $setPts = (int) ($cfg['set_points'] ?? ($dir === 'beach' ? 21 : 25)); $decPts = (int) ($cfg['deciding_set_points'] ?? 15);
            $sh = json_decode($r->sh, true); $sa = json_decode($r->sa, true);
            $sets = null;
            if (is_array($sh) && is_array($sa) && count($sh) > 0 && count($sh) === count($sa) && array_sum($sh) + array_sum($sa) > 0) {
                $sets = []; $max = 3; $wa = 0; $wb = 0;
                foreach ($sh as $i => $a) {
                    $b = $sa[$i]; $deciding = ($i + 1 === $max) || ($wa === 1 && $wb === 1);
                    $T = $deciding ? $decPts : $setPts; $sets[] = [(int) $a, (int) $b, $T]; $a > $b ? $wa++ : $wb++;
                    $rep['set_len'][$T] = ($rep['set_len'][$T] ?? 0) + 1;
                }
                $rep['with_scores']++; $rep['sets_dist'][count($sets)] = ($rep['sets_dist'][count($sets)] ?? 0) + 1;
            }
            $matches[] = ['id' => (int) $r->id, 'ts' => strtotime($r->at . ' UTC'), 'dir' => $dir,
                'teamA' => $A ?? $rA, 'teamB' => $B ?? $rB, 'rosterA' => $rA, 'rosterB' => $rB, 'lineup_known' => $known,
                'weight' => $r->st === 'friendly' ? 0.5 : 1.0, 'sets' => $sets, 'winner' => (int) $r->w === (int) $r->h ? 'A' : 'B',
                'kb' => false, 'evening' => null];
        }
        $declared = [];
        foreach (DB::table('player_rating_anchors')->orderBy('effective_from')->orderBy('id')->get() as $a) {
            $declared[$a->direction][(int) $a->user_id][] = ['at' => strtotime($a->effective_from . ' UTC'), 'rating' => $a->rating === null ? null : (float) $a->rating, 'source' => $a->source];
        }
        $rep['matches'] = count($matches);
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
