<?php

namespace App\Services;

/**
 * Допуск мероприятий по РЕЙТИНГУ игрока (этап 3): диапазон classic_/beach_rating_min..max (включительно, NULL — без границы).
 * Игрок сравнивается по PlayerRatingService::effectiveRating() (подросток без подтверждения — 3.49).
 * Игрок без рейтинга: статус NO_RATING — вызывающий решает (как раньше: допускается, но профиль просит указать уровень).
 */
class RatingRangeService
{
    public const OK = 'ok';
    public const NO_RATING = 'no_rating';
    public const TOO_LOW = 'too_low';
    public const TOO_HIGH = 'too_high';
    /** Не прошёл ТОЛЬКО из-за неподтверждённого уровня подростка (настоящий рейтинг в диапазон попадает). */
    public const PENDING = 'pending_confirmation';

    private static function cents($v): ?int
    {
        return ($v === null || $v === '') ? null : (int) round(((float) $v) * 100);
    }

    private static function dir(string $direction): string
    {
        return $direction === 'beach' ? 'beach' : 'classic';
    }

    /** Есть ли у диапазона хоть одна граница. */
    public static function hasLimit($min, $max): bool
    {
        return self::cents($min) !== null || self::cents($max) !== null;
    }

    /** Границы направления: occurrence ?? event, по каждой границе отдельно. @return array{0:?string,1:?string} */
    public static function bounds(?object $occurrence, ?object $event, string $direction): array
    {
        $d = self::dir($direction);
        $min = $occurrence->{$d . '_rating_min'} ?? ($event->{$d . '_rating_min'} ?? null);
        $max = $occurrence->{$d . '_rating_max'} ?? ($event->{$d . '_rating_max'} ?? null);

        return [self::norm($min), self::norm($max)];
    }

    private static function norm($v): ?string
    {
        return ($v === null || $v === '') ? null : number_format((float) $v, 2, '.', '');
    }

    /** Статус допуска игрока в диапазон (см. константы). */
    public static function check(object $user, string $direction, $min, $max): string
    {
        $lo = self::cents($min);
        $hi = self::cents($max);
        if ($lo === null && $hi === null) {
            return self::OK;
        }
        $d = self::dir($direction);
        $real = PlayerRatingService::rating($user, $d);
        if ($real === null) {
            return self::NO_RATING;
        }
        // нижняя граница — по «надёжной силе» (effective), верхняя — по заявленному рейтингу (потолок подростка сохранён)
        $eff = PlayerRatingService::effectiveRating($user, $d);
        $up = PlayerRatingService::upperRating($user, $d);
        if ($hi !== null && (int) round($up * 100) > $hi) {
            return self::TOO_HIGH;
        }
        if ($lo !== null && (int) round($eff * 100) < $lo) {
            // не прошёл только из-за ограничения (рейтинг в диапазон попадает) — ждёт подтверждения; иначе — слишком низкий
            return self::statusFor($real, $lo, $hi) === self::OK && PlayerRatingService::isLimited($user, $d) ? self::PENDING : self::TOO_LOW;
        }

        return self::OK;
    }

    private static function statusFor(float $r, ?int $lo, ?int $hi): string
    {
        $c = (int) round($r * 100);
        if ($lo !== null && $c < $lo) {
            return self::TOO_LOW;
        }
        if ($hi !== null && $c > $hi) {
            return self::TOO_HIGH;
        }

        return self::OK;
    }

    /** Попадание по НАСТОЯЩЕМУ рейтингу (без потолка подростка) — для запроса одобрения подростка. */
    public static function realFits(object $user, string $direction, $min, $max): bool
    {
        $real = PlayerRatingService::rating($user, self::dir($direction));
        if (self::cents($min) === null && self::cents($max) === null) {
            return true;
        }

        return $real !== null && self::statusFor($real, self::cents($min), self::cents($max)) === self::OK;
    }

    /** Пересечение диапазона мероприятия [min,max] с выбранным [from,to] (NULL — без границы с этой стороны). */
    public static function overlaps($min, $max, $from, $to): bool
    {
        $a = self::cents($min) ?? 100;
        $b = self::cents($max) ?? 700;
        $c = self::cents($from) ?? 100;
        $d = self::cents($to) ?? 700;

        return $a <= $d && $b >= $c;
    }

    /**
     * Сообщение при PENDING: подросток без подтверждения — «ждёт подтверждения организатором»; остальные (рейтинг ещё не
     * подтверждён играми) — с числом, которое учитывается для записи.
     */
    public static function pendingMessage(object $user, string $direction, $min = null, $max = null): string
    {
        $d = self::dir($direction);
        if (PlayerRatingService::needsConfirmation($user, $d)) {
            return __('levelscheme.err_level_pending');
        }
        $e = PlayerRatingService::effectiveRating($user, $d);

        return __('levelscheme.err_level_unreliable', [
            'range' => rating_range_text($min, $max),
            'value' => $e === null ? '' : number_format($e, 2, '.', ''),
        ]);
    }

    /**
     * SQL «рейтинг для допуска» по колонкам таблицы пользователей: надёжная сила (см. PlayerRatingService::reliableRating)
     * и потолок 3.49 у подростка без подтверждения — берётся меньшее.
     */
    public static function effectiveRatingSql(string $direction, string $table = 'users'): string
    {
        $d = self::dir($direction);
        $c = "{$table}.{$d}_rating";
        $cap = number_format(PlayerRatingService::UNCONFIRMED_CAP, 2, '.', '');
        $n = PlayerRatingService::reliableMatches();
        $g = "COALESCE({$table}.{$d}_rating_games, 0)";
        $cv = "COALESCE({$table}.{$d}_rating_confirmed_value, 1.00)";
        $base = number_format(PlayerRatingService::RELIABLE_BASE, 2, '.', '');
        $rel = "(CASE WHEN {$g} >= {$n} THEN {$c} ELSE LEAST({$c}, GREATEST({$cv}, {$base} + ({$c} - {$base}) * {$g} / {$n}.0)) END)";

        return "(CASE WHEN {$table}.birth_date IS NOT NULL AND {$table}.birth_date > (CURRENT_DATE - INTERVAL '18 years') "
            . "AND {$table}.{$d}_rating_confirmed_at IS NULL AND {$c} > {$cap} THEN LEAST({$rel}, {$cap}) ELSE {$rel} END)";
    }

    /** SQL «рейтинг для верхней границы»: заявленный, у подростка без подтверждения — не выше 3.49 (см. PlayerRatingService::upperRating). */
    public static function upperRatingSql(string $direction, string $table = 'users'): string
    {
        $d = self::dir($direction);
        $c = "{$table}.{$d}_rating";
        $cap = number_format(PlayerRatingService::UNCONFIRMED_CAP, 2, '.', '');

        return "(CASE WHEN {$c} > {$cap} AND {$table}.birth_date IS NOT NULL AND {$table}.birth_date > (CURRENT_DATE - INTERVAL '18 years') "
            . "AND {$table}.{$d}_rating_confirmed_at IS NULL THEN {$cap} ELSE {$c} END)";
    }

    /** Условие SQL «игрок попадает в диапазон»; игроки без рейтинга НЕ попадают, если граница есть. @return array{0:string,1:array} */
    public static function sqlCondition(string $direction, $min, $max, string $table = 'users'): array
    {
        $expr = self::effectiveRatingSql($direction, $table);
        $upper = self::upperRatingSql($direction, $table);
        $sql = [];
        $bind = [];
        if (self::cents($min) !== null) {
            $sql[] = "$expr >= ?";
            $bind[] = self::norm($min);
        }
        if (self::cents($max) !== null) {
            $sql[] = "$upper <= ?";
            $bind[] = self::norm($max);
        }

        return [$sql ? '(' . implode(' AND ', $sql) . ')' : 'TRUE', $bind];
    }

    /**
     * Подпись диапазона: «Средний+ · 3.50–3.99», «Средний — Сильный · 2.50–4.99»; открытая граница — край шкалы («Средний — Профи · 2.50–7.00»).
     * Названия — по шкале контекста ($ctx: scope, organizer_id, event_id, location_id, brand_id).
     */
    public static function label($min, $max, array $ctx = []): string
    {
        $lo = self::norm($min);
        $hi = self::norm($max);
        $scale = LevelScaleService::resolve($ctx);
        $en = app()->getLocale() === 'en';
        $name = function (string $r) use ($scale, $en) {
            $it = LevelScaleService::itemForRating($scale, $r);

            return (string) (($en ? ($it['name_en'] ?? null) : null) ?: $it['name_ru']);
        };
        // Диапазон показываем точно (решение владельца 12.12.2026): не заданная граница — край шкалы 1.00 / 7.00
        $lo ??= '1.00';
        $hi ??= '7.00';
        $a = $name($lo);
        $b = $name($hi);

        return ($a === $b ? $a : $a . ' — ' . $b) . ' · ' . $lo . '–' . $hi;
    }

    /** Нормализация ввода рейтинга из формы («3,5» → «3.50»; пусто → null; вне 1.00–7.00 → false). */
    public static function parseInput($v)
    {
        if ($v === null) {
            return null;
        }
        $s = trim(str_replace(',', '.', (string) $v));
        if ($s === '') {
            return null;
        }
        if (!preg_match('/^\d(\.\d{1,2})?$/', $s)) {
            return false;
        }
        $f = (float) $s;

        return ($f < 1.0 || $f > 7.0) ? false : number_format($f, 2, '.', '');
    }

    private const FIELDS = ['classic_rating_min', 'classic_rating_max', 'beach_rating_min', 'beach_rating_max'];

    /**
     * Приводит поля диапазона из формы к «3.50» (запятая → точка, пусто → null). Неверное значение оставляет как есть —
     * его отклонит валидатор. При min > max — ValidationException на поле min.
     */
    public static function normalizeRequest(\Illuminate\Http\Request $request): void
    {
        $vals = [];
        foreach (self::FIELDS as $f) {
            if (!$request->exists($f)) {
                continue;
            }
            $p = self::parseInput($request->input($f));
            if ($p !== false) {
                $request->merge([$f => $p]);
                $vals[$f] = $p;
            }
        }
        foreach (['classic', 'beach'] as $d) {
            $lo = $vals[$d . '_rating_min'] ?? null;
            $hi = $vals[$d . '_rating_max'] ?? null;
            if ($lo !== null && $hi !== null && (float) $lo > (float) $hi) {
                throw \Illuminate\Validation\ValidationException::withMessages([$d . '_rating_min' => [__('events.err_rating_order')]]);
            }
        }
    }
}
