<?php

declare(strict_types=1);

namespace App\Services\RatingBench;

/**
 * Чистый (без БД) расчёт рейтингов по истории матчей — повторяет TournamentOpenSkillService (V0) и добавляет варианты V1–V3, F1–F5,
 * Короля пляжа. Перед каждым матчем — прогноз (вероятность победы, ожидаемая доля очков), затем обновление.
 *
 * Формат матча: ['id','ts','dir','teamA','teamB' (игравшие), 'rosterA','rosterB' (заявленные), 'lineup_known','weight',
 *  'sets' => [[a,b,T],...]|null, 'winner' => 'A'|'B', 'kb' => bool, 'evening' => string|null].
 */
final class BenchEngine
{
    private array $p;
    /** @var array<string,array<int,array>> состояние игроков [dir][uid] */
    private array $st = [];
    private array $applied = [];
    private array $evening = [];
    private array $declared;
    private array $genders;
    private array $truth;
    public array $rows = [];
    public array $series = [];
    public array $jumps = [];
    /** @var array<int,array{0:float,1:int}> ошибка оценки (квадрат) по числу сыгранных игр игрока: [n] => [сумма, счётчик] */
    private array $errByN = [];
    private ?string $lastMonth = null;
    private static array $setTab = [];
    private const PLATFORM_FROM = [1.00, 1.50, 2.00, 2.50, 3.50, 4.00, 5.00, 6.00];
    private const RANK = ['organizer' => 4, 'test' => 3, 'self' => 2, 'migration' => 1];

    public function __construct(array $overrides, array $genders = [], array $declared = [], array $truth = [])
    {
        $this->p = array_merge(BenchParams::defaults(), $overrides);
        $this->genders = $genders;
        $this->declared = $declared;
        $this->truth = $truth;
    }

    public function params(): array { return $this->p; }

    // ───────────── шкала ─────────────
    public function toRating(float $mu): float { return round(max(1.0, min(7.0, $this->p['a'] + $this->p['b'] * $mu)), 2); }
    public function toMu(float $r): float { return round(($r - $this->p['a']) / $this->p['b'], 4); }

    public static function shiftDownOneLevel(float $rating): float
    {
        $r = round($rating, 2);
        $f = self::PLATFORM_FROM;
        $lvl = 1;
        foreach ($f as $i => $from) { if ($from <= $r + 1e-9) $lvl = $i + 1; }
        if ($lvl <= 1) return 1.00;
        $from = fn (int $l) => $f[$l - 1];
        $to = fn (int $l) => $f[$l] ?? 7.00;
        $rel = ($r - $from($lvl)) / max(0.01, $to($lvl) - $from($lvl));
        return round(max(1.0, $from($lvl - 1) + $rel * ($to($lvl - 1) - $from($lvl - 1))), 2);
    }

    // ───────────── нормальное распределение (как в проде) ─────────────
    public static function cdf(float $x): float
    {
        $t = 1.0 / (1.0 + 0.2316419 * abs($x));
        $d = 0.3989422820 * exp(-0.5 * $x * $x);
        $p = 1.0 - $d * $t * (0.3193815 + $t * (-0.3565638 + $t * (1.7814779 + $t * (-1.8212560 + $t * 1.3302744))));
        return $x >= 0 ? $p : 1.0 - $p;
    }
    public static function pdf(float $x): float { return exp(-0.5 * $x * $x) / sqrt(2.0 * M_PI); }
    public static function vF(float $t): float { $c = self::cdf($t); return $c < 1e-10 ? 10.0 : self::pdf($t) / $c; }
    public static function wF(float $t, float $v): float { return $v * ($v + $t); }

    /** Статистика одной партии до T очков при вероятности розыгрыша p у команды A: [P(A выиграла партию), E[(a−b)/(2T)]]. */
    public static function setStats(float $p, int $T): array
    {
        $p = max(0.01, min(0.99, round($p, 2)));
        $key = $p . ':' . $T;
        if (isset(self::$setTab[$key])) return self::$setTab[$key];
        $q = 1 - $p; $N = $T + 40;
        $dp = array_fill(0, $N + 1, array_fill(0, $N + 1, 0.0));
        $dp[0][0] = 1.0; $pw = 0.0; $em = 0.0; $mass = 0.0;
        for ($a = 0; $a <= $N; $a++) {
            for ($b = 0; $b <= $N; $b++) {
                $m = $dp[$a][$b];
                if ($m <= 0) continue;
                if (($a >= $T || $b >= $T) && abs($a - $b) >= 2) {
                    $mass += $m; if ($a > $b) $pw += $m; $em += $m * ($a - $b) / (2 * $T);
                    continue;
                }
                if ($a + 1 <= $N) $dp[$a + 1][$b] += $m * $p;
                if ($b + 1 <= $N) $dp[$a][$b + 1] += $m * $q;
            }
        }
        $mass = max($mass, 1e-12);
        return self::$setTab[$key] = [$pw / $mass, $em / $mass];
    }

    // ───────────── состояние игрока ─────────────
    private function state(string $dir, int $uid, int $ts): array
    {
        if (!isset($this->st[$dir][$uid])) {
            $pick = null;
            foreach ($this->declared[$dir][$uid] ?? [] as $a) {
                if ($a['at'] > $ts || $a['rating'] === null) continue;
                if ($pick === null || (self::RANK[$a['source']] ?? 0) >= (self::RANK[$pick['source']] ?? 0)) $pick = $a;
            }
            if ($pick) {
                $mu = $this->toMu((float) $pick['rating']);
                $sg = $pick['source'] === 'organizer' ? $this->p['sigma_manual'] : ($this->p['fast'] ? $this->p['sigma_declared_fast'] : $this->p['sigma_declared']);
            } else {
                $mu = $this->toMu($this->p['unknown_rating']); $sg = $this->p['sigma_unknown'];
            }
            $this->st[$dir][$uid] = ['mu' => $mu, 'sigma' => $sg, 'n' => 0, 'last' => null, 'mu0' => $mu, 'maxj' => 0.0];
            $this->applied[$dir][$uid] = $ts;
            return $this->st[$dir][$uid];
        }
        // правка организатора после первой игры — новая точка отсчёта
        $from = $this->applied[$dir][$uid] ?? $ts; $last = null;
        foreach ($this->declared[$dir][$uid] ?? [] as $a) {
            if ($a['source'] === 'organizer' && $a['rating'] !== null && $a['at'] > $from && $a['at'] <= $ts) $last = $a;
        }
        $this->applied[$dir][$uid] = $ts;
        if ($last) { $this->st[$dir][$uid]['mu'] = $this->toMu((float) $last['rating']); $this->st[$dir][$uid]['sigma'] = $this->p['sigma_manual']; }
        return $this->st[$dir][$uid];
    }

    /** Завести игрока «со стажем»: рейтинг, σ и число учтённых игр (для сценариев с известным соперником). */
    public function seedPlayer(string $dir, int $uid, float $rating, float $sigma, int $games): void
    {
        $mu = $this->toMu($rating);
        $this->st[$dir][$uid] = ['mu' => $mu, 'sigma' => $sigma, 'n' => $games, 'last' => null, 'mu0' => $mu, 'maxj' => 0.0];
        $this->applied[$dir][$uid] = 0;
    }

    public function playerRating(string $dir, int $uid): ?float
    {
        return isset($this->st[$dir][$uid]) ? $this->toRating($this->st[$dir][$uid]['mu']) : null;
    }

    public function players(string $dir): array { return $this->st[$dir] ?? []; }

    // ───────────── сила команды в оценке матча ─────────────
    /** @return array<int,float> «эффективный» μ игроков стороны (надёжная сила, поправка по полу). */
    private function effMus(string $dir, array $ids, bool $matchHasMan = false): array
    {
        $men = 0; $women = [];
        foreach ($ids as $u) { $g = $this->genders[$u] ?? null; if ($g === 'm') $men++; elseif ($g === 'f') $women[] = $u; }
        // F2 — на уровне матча: мужчина есть у любой из команд → поправка всем женщинам обеих команд
        if ($this->p['f2']) $shift = ($men >= 1 || $matchHasMan) ? $women : [];
        else $shift = ($men >= 1 && $women && count($women) <= $men) ? $women : [];
        $out = [];
        foreach ($ids as $u) {
            $s = $this->st[$dir][$u]; $n = $s['n'];
            $mu = $s['mu']; $rt = null;
            if ($n < $this->p['prelim_min'] && $this->p['reliability'] > 0) {
                $raw = $this->toRating($mu);
                $k = 1 - $this->p['reliability'] * (1 - $n / $this->p['prelim_min']);
                $adj = $this->p['unknown_rating'] + ($raw - $this->p['unknown_rating']) * $k;
                if (abs($adj - $raw) > 1e-9) $rt = $adj;
            }
            if ($shift && in_array($u, $shift, true)) {
                $base = $rt ?? $this->toRating($mu);
                $rt = $this->p['f2'] ? max(1.0, $base - $this->p['f2_offset']) : self::shiftDownOneLevel($base);
            }
            $out[$u] = $rt !== null ? $this->toMu($rt) : $mu;
        }
        return $out;
    }

    private function capRating(array $s): float
    {
        if ($this->p['f1']) {
            $x = ($s['sigma'] - $this->p['f1_sigma_lo']) / max(1e-9, $this->p['f1_sigma_hi'] - $this->p['f1_sigma_lo']);
            return $this->p['f1_lo'] + ($this->p['f1_hi'] - $this->p['f1_lo']) * max(0.0, min(1.0, $x));
        }
        return ($this->p['fast'] && $s['n'] < $this->p['fast_n']) ? max($this->p['cap_first'], $this->p['cap']) : $this->p['cap'];
    }

    // ───────────── обработка матча ─────────────
    public function process(array $m): void
    {
        $dir = $m['dir']; $ts = (int) $m['ts'];
        $useRoster = !$m['lineup_known'] && !$this->p['f5'];
        $A = array_values($useRoster ? ($m['rosterA'] ?? $m['teamA']) : $m['teamA']);
        $B = array_values($useRoster ? ($m['rosterB'] ?? $m['teamB']) : $m['teamB']);
        if (!$A || !$B) return;
        foreach (array_merge($A, $B) as $u) {
            $this->state($dir, $u, $ts);
            $s = &$this->st[$dir][$u];
            if ($this->p['f4'] && $s['last'] !== null && $s['sigma'] < $this->p['f4_max']) {
                $months = max(0.0, ($ts - $s['last']) / (30 * 86400));
                $s['sigma'] = min($this->p['f4_max'], $s['sigma'] + $this->p['f4_per_month'] * $months);
            }
            unset($s);
        }
        $this->snapshot($dir, $ts);

        $hasMan = false; foreach (array_merge($A, $B) as $u) if (($this->genders[$u] ?? null) === 'm') { $hasMan = true; break; }
        $eA = $this->effMus($dir, $A, $hasMan); $eB = $this->effMus($dir, $B, $hasMan);
        $seat = $m['seat'] ?? null;
        $nA = count($A); $nB = count($B);
        if ($seat === null) {
            $k = min($nA, $nB); $sA = $k / $nA; $sB = $k / $nB;
            $muA = array_sum($eA) * $sA; $muB = array_sum($eB) * $sB;
            $sgA = 0.0; foreach ($A as $u) $sgA += $this->st[$dir][$u]['sigma'] ** 2; $sgA *= $sA;
            $sgB = 0.0; foreach ($B as $u) $sgB += $this->st[$dir][$u]['sigma'] ** 2; $sgB *= $sB;
        } else {
            $sumA = 0.0; $sumB = 0.0; $sgA = 0.0; $sgB = 0.0; $seatsA = 0.0; $seatsB = 0.0;
            foreach ($A as $u) { $sw = $seat[$u] ?? 1.0; $sumA += $sw * $eA[$u]; $sgA += $sw * $this->st[$dir][$u]['sigma'] ** 2; $seatsA += $sw; }
            foreach ($B as $u) { $sw = $seat[$u] ?? 1.0; $sumB += $sw * $eB[$u]; $sgB += $sw * $this->st[$dir][$u]['sigma'] ** 2; $seatsB += $sw; }
            $seatsA = max(1e-9, $seatsA); $seatsB = max(1e-9, $seatsB);
            $k = min($seatsA, $seatsB); $sA = $k / $seatsA; $sB = $k / $seatsB;
            $muA = $sumA * $sA; $muB = $sumB * $sB; $sgA *= $sA; $sgB *= $sB;
        }
        $cSq = 2 * $this->p['beta'] ** 2 + $sgA + $sgB; $c = sqrt($cSq);
        $tA = ($muA - $muB) / $c;
        $pA = self::cdf($tA);
        $pr = 1.0 / (1.0 + exp(-$this->p['gamma'] * $this->p['b'] * (($muA - $muB) / $k)));

        $sets = $m['sets'] ?? null;
        $winA = $m['winner'] === 'A';
        $shareRaw = null;
        if ($sets) {
            $ta = 0; $tb = 0; foreach ($sets as [$a, $b]) { $ta += $a; $tb += $b; }
            $shareRaw = ($ta + $tb) > 0 ? $ta / ($ta + $tb) : null;
        }
        $allUsers = array_merge($A, $B);
        $newbie = false; foreach ($allUsers as $u) if ($this->st[$dir][$u]['n'] < $this->p['prelim_min']) { $newbie = true; break; }
        $gm = array_map(fn ($u) => $this->genders[$u] ?? null, $allUsers);
        $rated = !$m['kb'] || $this->p['kb'];
        $this->rows[] = [
            'dir' => $dir, 'kb' => (bool) $m['kb'], 'rated' => $rated, 'newbie' => $newbie,
            'mixed' => in_array('f', $gm, true) && in_array('m', $gm, true),
            'pw' => $winA ? $pA : 1 - $pA, 'correct' => abs($pA - 0.5) < 1e-9 ? 0.5 : (($pA > 0.5) === $winA ? 1.0 : 0.0),
            'pr' => $pr, 'share' => $shareRaw, 'ts' => $ts,
        ];
        if (!$rated) return;

        // вес матча
        $w0 = (float) ($m['weight'] ?? 1.0);
        // delta_scale задан — штраф неизвестного состава уже разложен по игрокам, матч целиком не режем
        if (!$m['lineup_known'] && !isset($m['delta_scale'])) $w0 *= $this->p['unknown_lineup_weight'];
        if ($m['kb']) { $T = $sets[0][2] ?? 21; $w0 *= $T >= 21 ? $this->p['kb_w21'] : $this->p['kb_w15']; }

        // единицы обновления: матч целиком или каждая партия
        $units = [];
        if ($sets && $this->p['v1']) {
            $ns = count($sets);
            foreach ($sets as $set) $units[] = ['win' => $set[0] > $set[1], 'w' => $w0 / $ns, 'sets' => [$set]];
        } else {
            $units[] = ['win' => $winA, 'w' => $w0, 'sets' => $sets ?: []];
        }

        $dMu = []; $dSg = [];
        foreach (array_merge($A, $B) as $u) { $dMu[$u] = 0.0; $dSg[$u] = 0.0; }
        foreach ($units as $un) {
            $tW = $un['win'] ? $tA : -$tA;
            $v = self::vF($tW); $wv = self::wF($tW, $v);
            $mult = 1.0; $share = null;
            if ($un['sets'] && ($this->p['v2'] || $this->p['v3'])) {
                $num = 0.0; $exp = 0.0; $den = 0.0;
                foreach ($un['sets'] as [$a, $b, $T]) {
                    $o = max(0.0, min(1.0, 0.5 + ($a - $b) / (2 * $T)));
                    [, $em] = self::setStats($pr, (int) $T);
                    $num += $T * $o; $exp += $T * (0.5 + $em); $den += $T;
                }
                $share = ($num - $exp) / max(1, $den);   // Δ = наблюдаемая − ожидаемая (нормированная) доля, с точки зрения команды A
                if ($this->p['v2'] && !$this->p['v3']) {
                    $dW = $un['win'] ? $share : -$share;
                    $pW = $un['win'] ? $pA : 1 - $pA;
                    $ac = 1.0 / (1.0 + $this->p['mov_ac'] * max(0.0, 2 * $pW - 1));
                    $mult = max($this->p['mov_min'], min($this->p['mov_max'], 1.0 + $this->p['mov_k'] * $ac * $dW));
                }
            }
            $effAll = $eA + $eB;
            $persOn = $this->p['p1'] && $dir === 'beach' && $share !== null && $this->p['v3'];
            foreach ([[$A, $un['win'], 1], [$B, !$un['win'], -1]] as [$team, $isWinner, $side]) {
                $opp = $side === 1 ? $B : $A;
                $oppMean = 0.0; foreach ($opp as $x) $oppMean += $effAll[$x]; $oppMean /= max(1, count($opp));
                $dd = []; $sgd = [];
                foreach ($team as $u) {
                    $s2 = $this->st[$dir][$u]['sigma'] ** 2;
                    $rf = $s2 / $c; $vf = ($s2 / $cSq) * $wv;
                    $newSig = sqrt(max($this->p['min_sigma'] ** 2, $s2 * (1 - $vf) + $this->p['tau'] ** 2));
                    $sgPart = $un['w'] * ($this->st[$dir][$u]['sigma'] - $newSig);
                    if ($this->p['v3'] && $share !== null) {
                        $shU = $share;
                        if ($persOn) {   // P1: личное ожидание — свой рейтинг против средней силы соперников (доля с точки зрения A)
                            $prI = 1.0 / (1.0 + exp(-$this->p['gamma'] * $this->p['b'] * ($effAll[$u] - $oppMean)));
                            $prA = $side === 1 ? $prI : 1.0 - $prI;
                            $num = 0.0; $exp = 0.0; $den = 0.0;
                            foreach ($un['sets'] as [$a, $b, $T]) {
                                $o = max(0.0, min(1.0, 0.5 + ($a - $b) / (2 * $T)));
                                [, $em] = self::setStats($prA, (int) $T);
                                $num += $T * $o; $exp += $T * (0.5 + $em); $den += $T;
                            }
                            $shU = ($num - $exp) / max(1, $den);
                        }
                        $d = $un['w'] * $rf * $this->p['v3_gain'] * $side * $shU;
                        if ($this->p['boost_G'] !== null && $dir === 'beach' && $d > 0) {   // защита от бустинга
                            $own = $this->toRating($effAll[$u]); $best = $own;
                            foreach ($team as $x) if ($x !== $u) $best = max($best, $this->toRating($effAll[$x]));
                            if ($best - $own >= $this->p['boost_G'] - 1e-9) $d *= $this->p['boost_m'];
                        }
                        if (!$this->p['allow_winner_loss']) {
                            $dc = $isWinner ? max(0.0, $d) : ($this->p['loser_gain'] ? $d : min(0.0, $d));
                            if ($this->p['s_prop'] && abs($d) > 1e-12 && $dc !== $d) $sgPart = 0.0;
                            $d = $dc;
                        }
                    } else {
                        $d = $un['w'] * ($isWinner ? 1 : -1) * $rf * $v * $mult;
                    }
                    if (isset($m['seat']) || isset($m['delta_scale'])) {
                        $dw = ($m['seat'][$u] ?? 1.0) * ($m['delta_scale'][$u] ?? 1.0);
                        $d *= $dw; $sgPart *= $dw;
                    }
                    $dd[$u] = $d; $sgd[$u] = $sgPart;
                }
                // P2 (классика): сумма сдвигов команды сохраняется, делится по разнице рейтинга игрока со средним команды:
                // при росте команды сильнее получает меньшую долю, при падении — большую
                if ($this->p['p2_k'] > 0 && ($dir === 'classic' || $this->p['p2_beach']) && count($team) > 1) {
                    $T = array_sum($dd);
                    if (abs($T) > 1e-12) {
                        // Как в бою: рейтинг для P2 — сила до перевода в μ (надёжная сила, затем F2), не toRating(toMu(...)). Иначе двойное округление расходится на границе .xxx5.
                        $rs = [];
                        foreach ($team as $u) {
                            $raw = $this->toRating($this->st[$dir][$u]['mu']);
                            $rt = $raw;
                            if ($this->st[$dir][$u]['n'] < $this->p['prelim_min'] && $this->p['reliability'] > 0) {
                                $kk = 1 - $this->p['reliability'] * (1 - $this->st[$dir][$u]['n'] / $this->p['prelim_min']);
                                $rt = $this->p['unknown_rating'] + ($raw - $this->p['unknown_rating']) * $kk;
                            }
                            if ($this->p['f2'] && $hasMan && ($this->genders[$u] ?? null) === 'f') {
                                $rt = round(max(1.0, $rt - $this->p['f2_offset']), 2);
                            }
                            $rs[$u] = $rt;
                        }
                        $rm = array_sum($rs) / count($rs); $sg = $T > 0 ? 1.0 : -1.0;
                        $tilt = []; $sum = 0.0;
                        foreach ($team as $u) { $tilt[$u] = $dd[$u] * max($this->p['p2_floor'], 1.0 - $this->p['p2_k'] * $sg * ($rs[$u] - $rm)); $sum += $tilt[$u]; }
                        if (abs($sum) > 1e-12) foreach ($team as $u) $dd[$u] = $tilt[$u] * $T / $sum;
                    }
                }
                foreach ($team as $u) { $dSg[$u] += $sgd[$u]; $dMu[$u] += $dd[$u]; }
            }
        }

        // итог по матчу: победитель не теряет рейтинг (allow_winner_loss = false); проигравший может вырасти — и при V1, когда партия проиграна
        if ($this->p['v3'] && !$this->p['allow_winner_loss']) {
            $dPre = $dMu;
            foreach ($winA ? $A : $B as $u) $dMu[$u] = max(0.0, $dMu[$u]);
            if (!$this->p['loser_gain']) foreach ($winA ? $B : $A as $u) $dMu[$u] = min(0.0, $dMu[$u]);
        }

        $dPre = $dPre ?? $dMu;
        // потолок изменения за матч, потолок за вечер (Король пляжа), запись
        foreach (array_unique($allUsers) as $u) {
            $s = &$this->st[$dir][$u];
            $capMu = $this->capRating($s) / $this->p['b'];
            $tot = $dMu[$u]; $ap = max(-$capMu, min($capMu, $tot));
            if ($m['kb'] && $m['evening'] !== null) {
                $capEv = $this->p['kb_cap_event'] / $this->p['b'];
                $cum = $this->evening[$m['evening']][$u] ?? 0.0;
                $ap = max(-$capEv - $cum, min($capEv - $cum, $ap));
                $this->evening[$m['evening']][$u] = $cum + $ap;
            }
            $sg = $dSg[$u];
            $t0 = $this->p['s_prop'] ? ($dPre[$u] ?? $tot) : $tot;
            if (($this->p['f1'] || ($this->p['s_prop'] && $this->p['v3'])) && abs($t0) > 1e-12 && abs($ap) < abs($t0)) $sg *= abs($ap) / abs($t0);
            // Бой: computeUpdateV2 округляет до 4 знаков, колонка numeric(6,3) — ещё раз до 3. Следующий матч читает уже это. Один round(..., 3) на границе .xxx5 даёт другой старт.
            $s['mu'] = round(round($s['mu'] + $ap, 4), 3);
            $s['sigma'] = round(round(max($this->p['min_sigma'], $s['sigma'] - $sg), 4), 3);
            $s['n']++; $s['last'] = $ts;
            if (isset($this->truth[$dir][$u])) {
                $e = ($this->toRating($s['mu']) - $this->truth[$dir][$u]) ** 2;
                $this->errByN[$s['n']][0] = ($this->errByN[$s['n']][0] ?? 0.0) + $e;
                $this->errByN[$s['n']][1] = ($this->errByN[$s['n']][1] ?? 0) + 1;
            }
            $jr = abs($ap) * $this->p['b'];
            if ($jr > $s['maxj']) $s['maxj'] = $jr;
            if ($jr > 0.05) $this->jumps[] = [$jr, $u, $dir, $m['id'] ?? null, $ts];
            unset($s);
        }
    }

    // ───────────── здоровье во времени ─────────────
    private function snapshot(string $dir, int $ts): void
    {
        $mon = gmdate('Y-m', $ts);
        if ($mon === $this->lastMonth) return;
        $this->lastMonth = $mon;
        $this->series[] = ['month' => $mon] + $this->health();
    }

    public function health(): array
    {
        $out = [];
        foreach ($this->st as $dir => $pl) {
            $r = []; $sg = []; $err = [];
            foreach ($pl as $u => $s) {
                if ($s['n'] < 1) continue;
                $rt = $this->toRating($s['mu']); $r[] = $rt; $sg[] = $s['sigma'];
                if (isset($this->truth[$dir][$u])) $err[] = ($rt - $this->truth[$dir][$u]) ** 2;
            }
            $cnt = count($r);
            $mean = $cnt ? array_sum($r) / $cnt : null;
            $sd = $cnt > 1 ? sqrt(array_sum(array_map(fn ($x) => ($x - $mean) ** 2, $r)) / $cnt) : null;
            $out[$dir] = ['n' => $cnt, 'mean' => $mean, 'sd' => $sd, 'sigma' => $cnt ? array_sum($sg) / $cnt : null,
                'rmse' => $err ? sqrt(array_sum($err) / count($err)) : null];
        }
        return $out;
    }

    /** RMSE ошибки рейтинга относительно истинной силы после n-й игры игрока (скорость восстановления). */
    public function truthCurve(int $maxN = 40): array
    {
        $o = [];
        for ($n = 1; $n <= $maxN; $n++) if (!empty($this->errByN[$n][1])) $o[$n] = sqrt($this->errByN[$n][0] / $this->errByN[$n][1]);
        return $o;
    }

    /** «Застрявшие»: ≥8 игр, σ упала до ≤2, а μ ушёл от старта меньше чем на 0.25 рейтинга. */
    public function stuck(): array
    {
        $o = [];
        foreach ($this->st as $dir => $pl) foreach ($pl as $u => $s) {
            if ($s['n'] >= 8 && $s['sigma'] <= 2.0 && abs($s['mu'] - $s['mu0']) * $this->p['b'] < 0.25) $o[] = [$dir, $u];
        }
        return $o;
    }
}
