<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Фильтры аудитории рассылки (админка «Рассылки»): правила формы, нормализация в filters_json и применение к выборке пользователей.
 * Все фильтры необязательны и складываются через И. Пустые не сохраняются.
 */
class BroadcastAudienceFilters
{
    public const ROLES = ['organizer', 'staff', 'player', 'trainer'];
    public const GENDERS = ['m', 'f'];

    /** Правила валидации (ключи формы filter_*). */
    public static function rules(): array
    {
        // рейтинг игрока 1.00–7.00 (поля ползунка допускают запятую: «2,5»)
        $rat = ['nullable', 'regex:/^[1-7]([.,]\d{1,2})?$/'];

        return [
            'filter_city'          => ['nullable', 'string', 'max:255'],
            'filter_has_telegram'  => ['nullable', 'boolean'],
            'filter_has_vk'        => ['nullable', 'boolean'],
            'filter_has_max'       => ['nullable', 'boolean'],
            'filter_has_push'      => ['nullable', 'boolean'],
            'filter_role'          => ['nullable', 'string', 'in:' . implode(',', self::ROLES)],
            'filter_gender'        => ['nullable', 'string', 'in:' . implode(',', self::GENDERS)],
            'filter_age_min'       => ['nullable', 'integer', 'min:0', 'max:120'],
            'filter_age_max'       => ['nullable', 'integer', 'min:0', 'max:120'],
            'filter_classic_rating_min' => $rat,
            'filter_classic_rating_max' => $rat,
            'filter_beach_rating_min'   => $rat,
            'filter_beach_rating_max'   => $rat,
            'filter_premium'       => ['nullable', 'string', 'in:yes,no'],
            'filter_reg_within'    => ['nullable', 'integer', 'min:1', 'max:3650'],
            'filter_no_reg_days'   => ['nullable', 'integer', 'min:1', 'max:3650'],
            'filter_joined_from'   => ['nullable', 'date'],
            'filter_joined_to'     => ['nullable', 'date'],
            'filter_exclude_minors' => ['nullable', 'boolean'],
        ];
    }

    /** Из данных формы — в компактный массив для filters_json (пустые и false отбрасываются). */
    public static function normalize(array $data): array
    {
        $f = [
            'city'           => self::str($data['filter_city'] ?? null),
            'has_telegram'   => !empty($data['filter_has_telegram']) ? true : null,
            'has_vk'         => !empty($data['filter_has_vk']) ? true : null,
            'has_max'        => !empty($data['filter_has_max']) ? true : null,
            'has_push'       => !empty($data['filter_has_push']) ? true : null,
            'role'           => self::str($data['filter_role'] ?? null),
            'gender'         => self::str($data['filter_gender'] ?? null),
            'age_min'        => self::int($data['filter_age_min'] ?? null),
            'age_max'        => self::int($data['filter_age_max'] ?? null),
            'classic_rating_min' => self::rating($data['filter_classic_rating_min'] ?? null),
            'classic_rating_max' => self::rating($data['filter_classic_rating_max'] ?? null),
            'beach_rating_min'   => self::rating($data['filter_beach_rating_min'] ?? null),
            'beach_rating_max'   => self::rating($data['filter_beach_rating_max'] ?? null),
            'premium'        => self::str($data['filter_premium'] ?? null),
            'reg_within'     => self::int($data['filter_reg_within'] ?? null),
            'no_reg_days'    => self::int($data['filter_no_reg_days'] ?? null),
            'joined_from'    => self::str($data['filter_joined_from'] ?? null),
            'joined_to'      => self::str($data['filter_joined_to'] ?? null),
            'exclude_minors' => !empty($data['filter_exclude_minors']) ? true : null,
        ];

        return array_filter($f, fn ($v) => $v !== null && $v !== '');
    }

    /** Применить фильтры к выборке пользователей. */
    public static function apply(Builder $q, array $f): Builder
    {
        if (!empty($f['has_telegram'])) {
            $q->whereNotNull('telegram_id')->where('telegram_id', '!=', '');
        }
        if (!empty($f['has_vk'])) {
            $q->whereNotNull('vk_id')->where('vk_id', '!=', '');
        }
        if (!empty($f['has_max'])) {
            $q->whereNotNull('max_chat_id')->where('max_chat_id', '!=', '');
        }
        if (!empty($f['has_push'])) {
            $q->whereExists(fn ($s) => $s->select(DB::raw(1))->from('device_tokens')->whereColumn('device_tokens.user_id', 'users.id')->where('device_tokens.is_active', true));
        }

        // Город: по названию (часть слова) — через справочник городов (у пользователя city_id)
        if (!empty($f['city'])) {
            $name = str_replace(['%', '_'], ['\\%', '\\_'], (string) $f['city']);
            $q->whereIn('users.city_id', DB::table('cities')->select('id')->where('name', 'ilike', '%' . $name . '%'));
        }

        if (!empty($f['role'])) {
            match ($f['role']) {
                'organizer' => $q->where('users.role', 'organizer'),
                'staff'     => $q->where('users.role', 'staff'),
                'player'    => $q->where('users.role', 'user'),
                'trainer'   => $q->whereExists(fn ($s) => $s->select(DB::raw(1))->from('trainer_profiles')->whereColumn('trainer_profiles.user_id', 'users.id')),
                default     => null,
            };
        }

        if (!empty($f['gender'])) {
            $q->where('users.gender', $f['gender']);
        }

        // Возраст: по дате рождения (у кого даты нет — не попадают, если задан возраст)
        $now = Carbon::now();
        if (isset($f['age_min'])) {
            $q->whereNotNull('users.birth_date')->where('users.birth_date', '<=', $now->copy()->subYears((int) $f['age_min'])->toDateString());
        }
        if (isset($f['age_max'])) {
            $q->whereNotNull('users.birth_date')->where('users.birth_date', '>', $now->copy()->subYears((int) $f['age_max'] + 1)->toDateString());
        }
        if (!empty($f['exclude_minors'])) {
            $q->where(fn ($w) => $w->whereNull('users.birth_date')->orWhere('users.birth_date', '<=', $now->copy()->subYears(18)->toDateString()));
        }

        foreach (['classic', 'beach'] as $dir) {
            // диапазон рейтинга 1.00–7.00 (как ползунок допуска на мероприятиях); у игрока без рейтинга в этом направлении — не попадает
            if (isset($f[$dir . '_rating_min'])) {
                $q->where('users.' . $dir . '_rating', '>=', (float) $f[$dir . '_rating_min']);
            }
            if (isset($f[$dir . '_rating_max'])) {
                $q->where('users.' . $dir . '_rating', '<=', (float) $f[$dir . '_rating_max']);
            }
        }

        if (!empty($f['premium'])) {
            $exists = fn ($s) => $s->select(DB::raw(1))->from('premium_subscriptions')
                ->whereColumn('premium_subscriptions.user_id', 'users.id')
                ->where('premium_subscriptions.status', 'active')->where('premium_subscriptions.expires_at', '>', $now);
            $f['premium'] === 'yes' ? $q->whereExists($exists) : $q->whereNotExists($exists);
        }

        // Активность по записям на мероприятия (не отменённые)
        if (isset($f['reg_within'])) {
            $since = $now->copy()->subDays((int) $f['reg_within']);
            $q->whereExists(fn ($s) => $s->select(DB::raw(1))->from('event_registrations')->whereColumn('event_registrations.user_id', 'users.id')
                ->where('event_registrations.created_at', '>=', $since)->whereRaw('(event_registrations.is_cancelled IS NULL OR event_registrations.is_cancelled = false)'));
        }
        if (isset($f['no_reg_days'])) {
            $since = $now->copy()->subDays((int) $f['no_reg_days']);
            $q->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('event_registrations')->whereColumn('event_registrations.user_id', 'users.id')
                ->where('event_registrations.created_at', '>=', $since)->whereRaw('(event_registrations.is_cancelled IS NULL OR event_registrations.is_cancelled = false)'));
        }

        if (!empty($f['joined_from'])) {
            $q->where('users.created_at', '>=', Carbon::parse($f['joined_from'])->startOfDay());
        }
        if (!empty($f['joined_to'])) {
            $q->where('users.created_at', '<=', Carbon::parse($f['joined_to'])->endOfDay());
        }

        return $q;
    }

    private static function str(mixed $v): ?string
    {
        $v = is_string($v) ? trim($v) : null;

        return $v === '' ? null : $v;
    }

    /** Рейтинг 1.00–7.00 из поля формы («2,5» → 2.5); пусто/мусор — null. */
    private static function rating(mixed $v): ?float
    {
        $v = is_string($v) || is_numeric($v) ? str_replace(',', '.', trim((string) $v)) : '';
        if ($v === '' || !is_numeric($v)) {
            return null;
        }

        return round(min(7.0, max(1.0, (float) $v)), 2);
    }

    private static function int(mixed $v): ?int
    {
        return ($v === null || $v === '' || !is_numeric($v)) ? null : (int) $v;
    }
}
