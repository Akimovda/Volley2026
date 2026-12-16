<?php

declare(strict_types=1);

namespace App\Services\RatingBench;

/**
 * Параметры стенда ratings:bench. Значения по умолчанию = боевая модель (V0), флаги вариантов выключены.
 * Ничего из этого не читается из config/rating.php и не пишется в БД: стенд — чистый dry-run.
 */
final class BenchParams
{
    public static function defaults(): array
    {
        return [
            // шкала и модель (как в TournamentOpenSkillService / config/rating.php)
            'a' => -2.0, 'b' => 0.20, 'beta' => 4.1667, 'tau' => 0.0833, 'min_sigma' => 0.5,
            'sigma_unknown' => 8.333, 'sigma_declared' => 3.5, 'sigma_manual' => 3.0, 'unknown_rating' => 3.00,
            'cap' => 0.20, 'prelim_min' => 5, 'friendly_weight' => 0.5, 'unknown_lineup_weight' => 0.5,
            'reliability' => 1.0,                       // F3: 1 — как сейчас, 0 — «надёжная сила» выключена
            'fast' => false, 'fast_n' => 5, 'cap_first' => 0.40, 'sigma_declared_fast' => 5.0,
            // прогноз доли очков: вероятность выиграть розыгрыш = logistic(gamma · разница средних рейтингов команд)
            'gamma' => 0.90,
            // V1–V3
            'v1' => false,
            'v2' => false, 'mov_min' => 0.6, 'mov_max' => 1.4, 'mov_k' => 1.5, 'mov_ac' => 1.0,
            'v3' => false, 'v3_gain' => 3.2, 'allow_winner_loss' => false, 'loser_gain' => false, 's_prop' => true,
            // F1–F5
            'f1' => false, 'f1_hi' => 0.50, 'f1_lo' => 0.20, 'f1_sigma_hi' => 5.0, 'f1_sigma_lo' => 2.0,
            'f2' => false, 'f2_offset' => 0.50,
            'f4' => false, 'f4_per_month' => 0.15, 'f4_max' => 3.5,
            'f5' => false,
            // распределение сдвига внутри команды (решения 15.12): классика — гибрид P2 (параметр k, 0 = выкл);
            // пляж — личное ожидание P1 (рейтинг игрока против средней силы соперников) + защита от бустинга (партнёр сильнее на ≥ G → прирост слабого × m)
            'p2_k' => 0.0, 'p2_floor' => 0.2,
            'p1' => false, 'boost_G' => null, 'boost_m' => 1.0,
            // v2.1 (только стенд, 16.12): batch — все матчи тура (направление + день или 'tid') считаются от рейтингов ДО тура, сумма применяется в конце;
            // exp_scale — множитель шага для опытных (n ≥ exp_n0 учтённых матчей; линейно от 1 при exp_n0 до exp_scale при exp_n1, exp_n1 = exp_n0 — ступенька);
            // exp_len — поправка на длину матча: множитель = min(1, exp_scale·sqrt(N/exp_len_ref)), N — сумма очков обеих команд по партиям
            'batch' => false, 'batch_live_n' => false, 'exp_scale' => 1.0, 'exp_n0' => 5, 'exp_n1' => 5, 'exp_len' => false, 'exp_len_ref' => 21.0,
            // Король пляжа
            'kb' => false, 'kb_w21' => 0.50, 'kb_w15' => 0.35, 'kb_cap_event' => 0.40,
        ];
    }

    /** Готовые варианты: имя => переопределения. */
    public static function presets(): array
    {
        return [
            'V0' => [],
            'V1' => ['v1' => true],
            'V2' => ['v2' => true],
            'V3' => ['v3' => true],
            'V1+V2' => ['v1' => true, 'v2' => true],
            'V1+V3' => ['v1' => true, 'v3' => true],
            'F1' => ['f1' => true],
            'F2(0.25)' => ['f2' => true, 'f2_offset' => 0.25],
            'F2(0.50)' => ['f2' => true, 'f2_offset' => 0.50],
            'F2(0.75)' => ['f2' => true, 'f2_offset' => 0.75],
            'F2(1.00)' => ['f2' => true, 'f2_offset' => 1.00],
            'F3(0.5)' => ['reliability' => 0.5],
            'F3(0)' => ['reliability' => 0.0],
            'F4' => ['f4' => true],
            'F5' => ['f5' => true],
            'FAST' => ['fast' => true],
            'V2+F1' => ['v2' => true, 'f1' => true],
            'V3+F1' => ['v3' => true, 'f1' => true],
        ];
    }

    /** Флаги, из которых собирается «лучшая комбинация» (жадный прямой отбор на синтетике). */
    public static function addable(): array
    {
        return [
            'V1' => ['v1' => true],
            'V2' => ['v2' => true],
            'V3' => ['v3' => true],
            'F1' => ['f1' => true],
            'F2' => ['f2' => true],
            'F3' => ['reliability' => 0.5],
            'F4' => ['f4' => true],
            'F5' => ['f5' => true],
            'FAST' => ['fast' => true],
        ];
    }
}
