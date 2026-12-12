<?php

/**
 * Рейтинг игрока из игр (этап 5): перевод OpenSkill μ ↔ рейтинг 1.00–7.00, старт, вес игр, порог «предварительного».
 * rating = clamp(1.00, 7.00, a + b·μ). Калибровка согласована владельцем 11.12.2026 (уточняется по dry-run).
 */
return [
    // Выключатель записи рейтингов из игр в users.*_rating (RATING_GAMES_ENABLED). false — пересчёт (RecalculateTournamentRatingsJob →
    // rebuildAll) обновляет только внутренние μ/σ/историю и НЕ трогает users.*_rating и player_rating_recalc. Включается после
    // `ratings:recalc-history --apply` (иначе первый же внесённый счёт сделает пересчёт без снимка «до/после»).
    'games_enabled' => (bool) env('RATING_GAMES_ENABLED', false),

    'a' => -2.0,
    'b' => 0.20,

    // старт игрока с заявленным рейтингом / без него
    'sigma_declared' => 3.5,
    'unknown_rating' => 3.00,
    'sigma_unknown' => 8.333,

    // ручная правка организатора — точка отсчёта: σ «умеренная»
    'sigma_manual' => 3.0,

    // рейтинг «предварительный», пока в направлении меньше N учтённых матчей (подросток подтверждается играми с N-го)
    'preliminary_min_matches' => 5,

    // матч без известного состава на площадке (нет match_set_lineups) весит меньше (рейтинговая игра — ещё ×friendly_weight)
    'unknown_lineup_weight' => 0.5,

    // «надёжная» сила игрока в оценке ожидаемого результата матча: у предварительного (n < preliminary_min_matches
    // учтённых матчей на момент матча) сила = 3.00 + (рейтинг − 3.00)·n/N; подросток без подтверждения — не выше 3.49.
    // Собственный μ игрока обновляется по настоящему μ. false — только для сравнения в dry-run.
    'reliability_enabled' => true,

    // изменение рейтинга за последнее мероприятие (<x-rating-delta>): показывать не дольше N дней с даты мероприятия
    'delta_show_days' => 10,

    // максимум изменения РЕЙТИНГА игрока за один матч (в единицах рейтинга, до ограничения на 1.00–7.00)
    'max_delta_per_match' => 0.20,

    // Быстрая сходимость первых матчей (решение владельца 12.12.2026, по dry-run): пока у игрока в направлении < fast_converge_matches
    // учтённых матчей, лимит изменения рейтинга за матч — max_delta_first_matches (дальше max_delta_per_match), а стартовая σ
    // заявленного рейтинга (не правки организатора) — sigma_declared_fast вместо sigma_declared.
    // ВЫКЛЮЧЕНО (RATING_FAST_CONVERGE=false) до пересчёта истории с уведомлениями игрокам: иначе в истории будут два разных
    // правила. Включать вместе с `ratings:recalc-history --apply` и рассылкой о пересчёте.
    'fast_converge_enabled' => (bool) env('RATING_FAST_CONVERGE', false),
    'fast_converge_matches' => 5,
    'max_delta_first_matches' => 0.40,
    'sigma_declared_fast' => 5.0,

    // рейтинговая игра (events.stats_rated) — вдвое слабее турнира: множитель к Δμ и к уменьшению σ
    'friendly_weight' => 0.5,
];
