<?php

declare(strict_types=1);

// =========================
// App settings
// =========================

if (! function_exists('getAppSetting')) {
    function getAppSetting(string $key, mixed $default = null): mixed
    {
        $row = \Illuminate\Support\Facades\DB::table('app_settings')->where('key', $key)->first();
        return $row ? $row->value : $default;
    }
}

// =========================
// Levels
// =========================

if (! function_exists('level_terminology_scope_for_region')) {
    /**
     * Единая точка определения терминологии уровней по сырой строке региона
     * (cities.region): 'spb' для Санкт-Петербурга и Ленинградской области,
     * иначе 'standard'. Используется и для Eloquent City, и для построчных
     * SQL-выборок (например виджет), где модели City нет.
     */
    function level_terminology_scope_for_region(?string $region, ?string $country = null): string
    {
        // Зарубежные города (вне RU/KZ/UZ) — нейтральные названия без российских разрядов (КМС/МС)
        if ($intl = \App\Support\CountryRules::levelScopeForCountry($country)) {
            return $intl;
        }

        $region = trim((string) $region);

        return in_array($region, ['Санкт-Петербург', 'Ленинградская область'], true)
            ? 'spb'
            : 'standard';
    }
}

if (! function_exists('level_terminology_scope_for_city')) {
    function level_terminology_scope_for_city(?\App\Models\City $city): string
    {
        if (!$city) {
            return 'standard';
        }

        return level_terminology_scope_for_region($city->region, $city->country_code);
    }
}

if (! function_exists('level_terminology_scope_for_user')) {
    function level_terminology_scope_for_user(?\App\Models\User $user): string
    {
        if (!$user) {
            return 'standard';
        }

        return level_terminology_scope_for_city($user->city);
    }
}

if (! function_exists('level_terminology_scope_for_event')) {
    function level_terminology_scope_for_event(?\App\Models\Event $event): string
    {
        if (!$event) {
            return 'standard';
        }

        return level_terminology_scope_for_city($event->location?->city);
    }
}

if (! function_exists('level_numbers')) {
    /** Номера уровней платформы: 1..8 (число уровней — LevelScaleService::PLATFORM_LEVELS). */
    function level_numbers(): array
    {
        return \App\Services\LevelScaleService::levelNumbers();
    }
}

if (! function_exists('level_pending_text')) {
    /** «ждёт подтверждения» для уровня подростка (показ — настоящий уровень; допуск — до подтверждения потолок), иначе ''. */
    function level_pending_text($user, string $direction = 'classic'): string
    {
        return ($user && \App\Services\LevelScaleService::needsConfirmation($user, $direction)) ? __('levelscheme.pending') : '';
    }
}

if (! function_exists('level_range_text')) {
    /** Диапазон рейтинга уровня платформы: «2.50–3.49». */
    function level_range_text($level): string
    {
        $r = \App\Services\LevelScaleService::platformRange((int) $level);

        return $r['from'] . '–' . $r['to'];
    }
}

if (! function_exists('rating_bound_level')) {
    /** Уровень платформы (1..8), в который попадает граница диапазона; null — границы нет. */
    function rating_bound_level($rating): ?int
    {
        if ($rating === null || $rating === '') {
            return null;
        }

        return \App\Services\LevelScaleService::platformLevelForRating((string) $rating);
    }
}

if (! function_exists('rating_range_text')) {
    /** Числа диапазона допуска: «3.50–4.99», «от 3.50», «до 4.99»; '' — без ограничений. Крайние значения: 1.00 снизу и 7.00 сверху не показываются («2.00–7.00» → «от 2.00»; 1.00–7.00 → ''). */
    function rating_range_text($min, $max): string
    {
        $f = fn ($v) => ($v === null || $v === '') ? null : number_format((float) $v, 2, '.', '');
        $a = $f($min);
        $b = $f($max);
        if ($a !== null && (float) $a <= 1.0) {
            $a = null;
        }
        if ($b !== null && (float) $b >= 7.0) {
            $b = null;
        }
        if ($a !== null && $b !== null) {
            return $a . '–' . $b;
        }
        if ($a !== null) {
            return __('events.rating_from') . ' ' . $a;
        }

        return $b !== null ? __('events.rating_to') . ' ' . $b : '';
    }
}

if (! function_exists('level_rating_text')) {
    /** Рейтинг игрока числом («3.12») для показа рядом с названием уровня; '' если рейтинга/уровня нет. */
    function level_rating_text($user, string $direction = 'classic', bool $mark = true): string
    {
        $r = $user ? \App\Services\PlayerRatingService::rating($user, $direction) : null;

        // «≈3.20» — рейтинг предварительный (мало игр, σ выше порога)
        return $r === null ? '' : ($mark && level_is_provisional($user, $direction) ? '≈' : '') . number_format($r, 2, '.', '');
    }
}

if (! function_exists('level_is_provisional')) {
    /** Рейтинг из игр ещё предварительный (users.*_rating_provisional, ставит пересчёт). */
    function level_is_provisional($user, string $direction = 'classic'): bool
    {
        return $user && (bool) ($user->{($direction === 'beach' ? 'beach' : 'classic') . '_rating_provisional'} ?? false);
    }
}

if (! function_exists('level_provisional_text')) {
    function level_provisional_text($user, string $direction = 'classic'): string
    {
        if (level_is_provisional($user, $direction)) {
            return __('levelscheme.provisional');
        }
        $d = $direction === 'beach' ? 'beach' : 'classic';

        // рейтинг есть, игр в рейтинге нет — заявленный уровень
        return ($user && ($user->{$d . '_rating'} ?? null) !== null && (int) ($user->{$d . '_rating_games'} ?? 0) === 0)
            ? __('levelscheme.declared') : '';
    }
}

if (! function_exists('level_name')) {
    /**
     * Название уровня (номер = уровень шкалы платформы 1..8) по шкале контекста:
     * организатор → регион ($scope: spb|intl) → бренд → платформа.
     */
    function level_name($level, string $scope = 'standard', ?int $organizerId = null): string
    {
        $level = (int) $level;
        if ($level < 1 || $level > \App\Services\LevelScaleService::PLATFORM_LEVELS) {
            return '—';
        }

        return \App\Services\LevelScaleService::name($level, ['scope' => $scope, 'organizer_id' => $organizerId]);
    }
}

if (! function_exists('level_name_short')) {
    function level_name_short($level, string $scope = 'standard', ?int $organizerId = null): string
    {
        $level = (int) $level;
        if ($level < 1 || $level > \App\Services\LevelScaleService::PLATFORM_LEVELS) {
            return (string) $level;
        }

        return \App\Services\LevelScaleService::name($level, ['scope' => $scope, 'organizer_id' => $organizerId], true);
    }
}

if (! function_exists('level_filter_label')) {
    /** Текст для выпадающего фильтра уровня (полное название по шкале контекста). */
    function level_filter_label($level, string $scope = 'standard'): string
    {
        return level_name($level, $scope);
    }
}

if (! function_exists('level_tooltip_description')) {
    /**
     * Краткое описание уровня для тултипа на карточке мероприятия и страницы /level_players.
     * Тексты привязаны к номеру платформенного уровня 1..8 (pages.lp_adult_{direction}_N);
     * spb — свои тексты по уровню питерской шкалы (level_spb_description); intl — pages.lp_intl_* для 5–7 (классика) / 5–7 (пляж).
     */
    function level_tooltip_description(int $level, string $direction, string $scope = 'standard'): ?string
    {
        if ($scope === 'spb') {
            return level_spb_description($level, $direction);
        }

        if ($scope === 'intl') {
            $key = 'pages.lp_intl_' . $direction . '_' . $level;
            $translated = __($key);
            if ($translated !== $key) {
                return $translated;
            }
        }

        $key = 'pages.lp_adult_' . $direction . '_' . $level;
        $translated = __($key);
        return $translated !== $key ? $translated : null;
    }
}

if (! function_exists('level_spb_description')) {
    /**
     * Описание уровня для питерского набора. Питерские тексты (events.spb_level_desc_N, N=2..6) привязаны к
     * уровню ПИТЕРСКОЙ шкалы (Lite … Hard); платформенный уровень сопоставляется ему по границе рейтинга.
     * Для крайних уровней питерской шкалы (1 и последнего) — стандартные тексты страницы.
     */
    function level_spb_description(int $level, string $direction): ?string
    {
        $scale = \App\Services\LevelScaleService::resolve(['scope' => 'spb']);
        $pos = \App\Services\LevelScaleService::itemForLevel($level, ['scope' => 'spb'])['position'];
        $last = count($scale['items']);
        if ($pos >= 2 && $pos < $last && $scale['owner_type'] === 'region') {
            $key = 'events.spb_level_desc_' . $pos;
            $translated = __($key);
            return $translated !== $key ? $translated : null;
        }

        $key = 'pages.lp_adult_' . $direction . '_' . $level;
        $translated = __($key);
        return $translated !== $key ? $translated : null;
    }
}

// =========================
// Arrays / Old helpers
// =========================

if (! function_exists('arr_int_unique')) {
    /** @return int[] */
    function arr_int_unique($value): array
    {
        if (is_string($value)) $value = [$value];
        if (! is_array($value)) $value = [];

        $out = [];
        foreach ($value as $v) {
            $i = (int) $v;
            if ($i > 0) $out[$i] = true;
        }

        return array_values(array_map('intval', array_keys($out)));
    }
}

if (! function_exists('old_or')) {
    /**
     * old_or('field', $prefill, 'default')
     * Берёт old() если есть (даже пустую строку), иначе $prefill['field'], иначе default.
     */
    function old_or(string $key, array $prefill = [], $default = null)
    {
        $all = request()->old(); // массив всех old значений
        if (is_array($all) && array_key_exists($key, $all)) {
            return old($key);
        }

        return $prefill[$key] ?? $default;
    }
}

// =========================
// Strings
// =========================

if (! function_exists('str_clip')) {
    function str_clip(?string $s, int $limit = 80): string
    {
        $s = trim((string) $s);
        if ($s === '') return '';
        if (mb_strlen($s) <= $limit) return $s;
        return mb_substr($s, 0, max(0, $limit - 1)) . '…';
    }
}

// =========================
// Volleyball Positions
// =========================
if (! function_exists('position_name')) {
    function position_name(?string $role): string
    {
        $map = [

            'outside'  => 'Доигровщик',
            'opposite' => 'Диагональный',
            'middle'   => 'ЦБ',
            'setter'   => 'Связующий',
            'libero'   => 'Либеро',
            'player'   => 'Игрок',
            'reserve'  => 'Запасной игрок',
            // пляжные амплуа (режим «По амплуа», 2×2)
            'blocker'  => 'Блокирующий',
            'defender' => 'Защитник',

        ];

        if (!$role) {
            return '';
        }

        $role = strtolower(trim($role));

        return $map[$role] ?? ucfirst($role);
    }
}
if (! function_exists('position_short')) {
    /** Короткая метка позиции для тесных мест (пульт, статистика): «Бл» / «Защ»; для остальных позиций — пустая строка. */
    function position_short(?string $role): string
    {
        $role = strtolower(trim((string) $role));

        return in_array($role, ['blocker', 'defender'], true) ? __('events.positions_short.' . $role) : '';
    }
}

// =========================
// Валюта
// =========================
if (!function_exists('money_human')) {
    function money_human(?int $minor, ?string $currency = 'RUB'): string
    {
        if ($minor === null) {
            return '—';
        }

        $currency = strtoupper((string)($currency ?: 'RUB'));

        $symbols = [
            'RUB' => '₽',
            'USD' => '$',
            'EUR' => '€',
            'KZT' => '₸',
            'KGS' => 'сом',
            'BYN' => 'Br',
            'UZS' => 'сум',
            'AMD' => '֏',
            'AZN' => '₼',
            'TJS' => 'сомони',
            'TMT' => 'манат',
            'GEL' => '₾',
            'MDL' => 'лей',
        ];

        $amount = $minor / 100;
        $formatted = number_format($amount, 2, ',', ' ');
        $symbol = $symbols[$currency] ?? $currency;

        return $formatted . ' ' . $symbol;
    }
}

// =========================
// Dates
// =========================

if (! function_exists('dt_local_value')) {
    /**
     * Для input[type=datetime-local] -> "YYYY-MM-DDTHH:MM"
     */
    function dt_local_value($dt): string
    {
        if (empty($dt)) return '';

        try {
            if ($dt instanceof \DateTimeInterface) {
                return $dt->format('Y-m-d\TH:i');
            }

            return (new \DateTime((string) $dt))->format('Y-m-d\TH:i');
        } catch (\Throwable $e) {
            return '';
        }
    }
}

// =========================
// Subscription statuses
// =========================
if (!function_exists('subscription_status_name')) {
    function subscription_status_name(?string $status): string
    {
        $map = [
            'active'    => 'Активен',
            'frozen'    => 'Заморожен',
            'expired'   => 'Истёк',
            'exhausted' => 'Исчерпан',
            'cancelled' => 'Отменён',
        ];
        return $map[(string)($status ?? '')] ?? (string)($status ?? '—');
    }
}

// =========================
// Coupon statuses
// =========================
if (!function_exists('coupon_status_name')) {
    function coupon_status_name(?string $status): string
    {
        $map = [
            'active'      => 'Активен',
            'used'        => 'Использован',
            'expired'     => 'Истёк',
            'transferred' => 'Передан',
            'cancelled'   => 'Отменён',
        ];
        return $map[(string)($status ?? '')] ?? (string)($status ?? '—');
    }
}

// =========================
// Payment statuses
// =========================
if (!function_exists('payment_status_name')) {
    function payment_status_name(?string $status): string
    {
        $map = [
            'free'         => 'Бесплатно',
            'pending'      => 'Ожидает оплаты',
            'link_pending' => 'Ожидает оплаты по ссылке',
            'paid'         => 'Оплачено',
            'refunded'     => 'Возвращено',
            'expired'      => 'Истёкло',
            'cancelled'    => 'Отменено',
            'subscription' => 'По абонементу',
        ];
        return $map[(string)($status ?? '')] ?? (string)($status ?? '—');
    }
}

// =========================
// Event direction
// =========================
if (!function_exists('direction_name')) {
    function direction_name(?string $direction): string
    {
        $map = [
            'classic' => 'Классика',
            'beach'   => 'Пляжный',
        ];
        return $map[(string)($direction ?? '')] ?? (string)($direction ?? '—');
    }
}

// =========================
// Event format
// =========================
if (!function_exists('format_name')) {
    function format_name(?string $format): string
    {
        $map = [
            'game'           => 'Игра',
            'training'       => 'Тренировка',
            'training_game'  => 'Тренировка-игра',
            'master_class'   => 'Мастер-класс',
            'tournament'     => 'Турнир',
            'open'           => 'Открытая игра',
        ];
        return $map[(string)($format ?? '')] ?? (string)($format ?? '—');
    }
}

// =========================
// Registration mode
// =========================
if (!function_exists('reg_mode_name')) {
    function reg_mode_name(?string $mode): string
    {
        $map = [
            'single'       => 'Одиночная',
            'mixed_group'  => 'Смешанная группа',
            'team_beach'   => 'Пляжная пара',
            'team_classic' => 'Команда (классика)',
            'team'         => 'Команда',
        ];
        return $map[(string)($mode ?? '')] ?? (string)($mode ?? '—');
    }
}

if (! function_exists('level_pill_style')) {
    /** Inline-style своей схемы для пилюли уровня ('' — стандартные цвета style.css). */
    function level_pill_style($level, ?int $organizerId = null): string
    {
        return \App\Services\LevelLabelService::pillStyle((int) $level, $organizerId);
    }
}

if (! function_exists('level_color')) {
    /** Цвет уровня: по шкале контекста (если у уровня свой цвет), иначе цвет шкалы платформы. */
    function level_color(int $level, string $scope = 'standard', ?int $organizerId = null): string
    {
        if ($level < 1 || $level > \App\Services\LevelScaleService::PLATFORM_LEVELS) {
            return '#888';
        }

        return \App\Services\LevelScaleService::color($level, ['scope' => $scope, 'organizer_id' => $organizerId]);
    }
}

if (! function_exists('volley_scheme_label')) {
    /**
     * Обозначение схемы/формата игры: 4x2 → «4-2», 5x1 → «5-1»,
     * 5x1_libero (или 5x1 при $hasLibero) → «5-1 с либеро» (если $withLiberoWord).
     * Остальные схемы (2x2, 3x3, 4x4) — как есть, с «×».
     */
    function volley_scheme_label(?string $subtype, bool $hasLibero = false, bool $withLiberoWord = true): string
    {
        $subtype = trim((string) $subtype);
        if ($subtype === '') {
            return '';
        }
        $isLibero = $subtype === '5x1_libero' || ($subtype === '5x1' && $hasLibero);
        $base = match ($subtype) {
            '4x2' => '4-2',
            '5x1', '5x1_libero' => '5-1',
            default => str_replace('x', '×', $subtype),
        };

        return ($isLibero && $withLiberoWord) ? $base . ' ' . __('events.libero_word') : $base;
    }
}

// =========================
// Иконки вместо эмодзи в готовых строках (lang/БД): 🏖 → пляжный зонт, 🏐 → мяч (остальной текст экранируется)
// =========================
if (! function_exists('ico_text')) {
    function ico_text(?string $text): \Illuminate\Support\HtmlString
    {
        static $cache = [];
        $icon = function (string $name, string $size) use (&$cache): string {
            return $cache[$name] ??= \Illuminate\Support\Facades\Blade::render('<x-ico name="' . $name . '" size="' . $size . '" />');
        };
        $safe = e((string) $text);
        $safe = preg_replace('/\x{1F3D6}\x{FE0F}?/u', $icon('beach', '1.35em'), $safe);
        $safe = preg_replace('/\x{1F3D0}\x{FE0F}?/u', $icon('ball', '1.15em'), $safe);

        return new \Illuminate\Support\HtmlString((string) $safe);
    }
}

// Готовая SVG-иконка строкой (для JS-вставок: json_encode(ico_svg('sun')))
if (! function_exists('ico_svg')) {
    function ico_svg(string $name, string $size = '1.1em'): string
    {
        return \Illuminate\Support\Facades\Blade::render('<x-ico name="' . $name . '" size="' . $size . '" />');
    }
}

if (!function_exists('event_duration_label')) {
    /**
     * Длительность мероприятия в днях/часах/минутах: «5 дней 5 часов» (style=full) или «5 дн. 5 ч» (style=compact).
     * Нулевые части пропускаются. Для длинных мероприятий (кемпы) вместо «120ч».
     */
    function event_duration_label(int $seconds, string $style = 'full'): string
    {
        $mins = max(0, intdiv($seconds, 60));
        $d = intdiv($mins, 1440);
        $h = intdiv($mins % 1440, 60);
        $m = $mins % 60;
        $parts = [];
        if ($style === 'compact') {
            if ($d > 0) $parts[] = $d . ' ' . __('events.dur_d_short');
            if ($h > 0) $parts[] = $h . ' ' . __('events.dur_h_short');
            if ($m > 0) $parts[] = $m . ' ' . __('events.dur_m_short');
            return $parts ? implode(' ', $parts) : ('0 ' . __('events.dur_m_short'));
        }
        if ($d > 0) $parts[] = trans_choice('events.dur_days_full', $d, ['count' => $d]);
        if ($h > 0) $parts[] = trans_choice('events.dur_hours_full', $h, ['count' => $h]);
        if ($m > 0) $parts[] = trans_choice('events.dur_mins_full', $m, ['count' => $m]);
        return $parts ? implode(' ', $parts) : trans_choice('events.dur_mins_full', 0, ['count' => 0]);
    }
}

