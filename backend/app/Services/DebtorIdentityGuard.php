<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\User;
use App\Models\UserRestriction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Защита от обхода бана/долга удалением аккаунта и регистрацией нового.
 *
 * При удалении аккаунта с активным баном или неоплаченными наличными (организатор отметил «не оплатил»)
 * сохраняются ТОЛЬКО хеши идентификаторов входа + снимок бана и id платежей. При появлении нового аккаунта
 * (или привязке идентификатора) с совпавшим хешем бан и долг переносятся на него, админ и организатор
 * получают уведомление. Хеши живут до погашения/истечения, но не дольше 12 месяцев (команда debtor-hashes:prune).
 */
class DebtorIdentityGuard
{
    public const TTL_MONTHS = 12;

    /** Поля users, изменение которых требует проверки на совпадение хеша. */
    public const WATCHED_COLUMNS = [
        'telegram_id', 'telegram_user_id', 'vk_id', 'max_user_id', 'yandex_id', 'google_id', 'apple_id',
        'phone', 'telegram_phone', 'vk_phone', 'yandex_phone', 'email', 'vk_email', 'yandex_email',
    ];

    /** Совпадение по этим типам — «тот же человек» (перенос автоматически); phone/email — только предложение админу. */
    public const PROVIDER_ID_TYPES = ['tg', 'vk', 'max', 'yandex', 'google', 'apple'];

    private const PROVIDER_TYPES = ['telegram' => 'tg', 'vk' => 'vk', 'max' => 'max', 'yandex' => 'yandex', 'google' => 'google', 'apple' => 'apple'];

    public static function hash(string $type, string $value): ?string
    {
        $v = trim($value);
        if ($type === 'email') {
            $v = mb_strtolower($v);
            // служебные адреса (tg_123@telegram.local и т.п.) — производные от id, отдельно не храним
            if ($v === '' || str_ends_with($v, '.local') || str_ends_with($v, '@deleted.volleyplay.club')) {
                return null;
            }
        } elseif ($type === 'phone') {
            $v = preg_replace('/\D+/', '', $v);
            if (strlen($v) === 11 && $v[0] === '8') {
                $v = '7' . substr($v, 1);
            }
            if (strlen($v) < 7) {
                return null;
            }
        }
        if ($v === '') {
            return null;
        }

        // отдельный ключ (не APP_KEY, чтобы ротация APP_KEY не обнуляла хеши); без ключа не хешируем вовсе
        $key = (string) config('app.debtor_hash_key');
        if ($key === '') {
            Log::error('DebtorIdentityGuard: DEBTOR_HASH_KEY не задан, хеширование отключено');

            return null;
        }

        return hash_hmac('sha256', $type . '|' . $v, $key);
    }

    /** @return array<string,string> hash => type */
    public static function hashesFor(User $user): array
    {
        $pairs = [
            ['tg', $user->telegram_id], ['tg', $user->telegram_user_id], ['vk', $user->vk_id], ['max', $user->max_user_id],
            ['yandex', $user->yandex_id], ['google', $user->google_id], ['apple', $user->apple_id],
            ['phone', $user->phone], ['phone', $user->telegram_phone], ['phone', $user->vk_phone], ['phone', $user->yandex_phone],
            ['email', $user->email], ['email', $user->vk_email], ['email', $user->yandex_email],
        ];
        foreach (DB::table('account_links')->where('user_id', $user->id)->get(['provider', 'provider_user_id', 'provider_email']) as $l) {
            if (isset(self::PROVIDER_TYPES[$l->provider])) {
                $pairs[] = [self::PROVIDER_TYPES[$l->provider], $l->provider_user_id];
            }
            $pairs[] = ['email', $l->provider_email];
        }

        $out = [];
        foreach ($pairs as [$type, $value]) {
            if ($value === null || $value === '') {
                continue;
            }
            $h = self::hash($type, (string) $value);
            if ($h) {
                $out[$h] = $type;
            }
        }

        return $out;
    }

    /** Вызывать ДО анонимизации/удаления. Возвращает число сохранённых хешей. */
    public static function captureOnDelete(User $user): int
    {
        try {
            $bans = DB::table('user_restrictions')->where('user_id', $user->id)
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->get(['id', 'scope', 'organizer_id', 'ends_at', 'event_ids', 'reason']);
            $pays = Payment::where('user_id', $user->id)->where('method', 'cash')->where('status', 'pending')
                ->whereNotNull('cash_ban_deadline_at')->get(['id', 'organizer_id']);

            if ($bans->isEmpty() && $pays->isEmpty()) {
                return 0;
            }
            $hashes = self::hashesFor($user);
            if (!$hashes) {
                return 0;
            }

            $key = (string) Str::uuid();
            $snapshot = json_encode($bans->map(fn ($b) => (array) $b)->all(), JSON_UNESCAPED_UNICODE);
            $orgIds = $bans->pluck('organizer_id')->merge($pays->pluck('organizer_id'))->filter()->unique()->values()->all();
            $rows = [];
            foreach ($hashes as $h => $type) {
                $rows[] = [
                    'capture_key' => $key, 'id_type' => $type, 'id_hash' => $h,
                    'restrictions' => $snapshot, 'payment_ids' => json_encode($pays->pluck('id')->all()),
                    'organizer_ids' => json_encode($orgIds),
                    'expires_at' => now()->addMonths(self::TTL_MONTHS), 'created_at' => now(),
                ];
            }
            DB::table('debtor_identity_hashes')->insert($rows);

            return count($rows);
        } catch (\Throwable $e) {
            Log::error('DebtorIdentityGuard::captureOnDelete: ' . $e->getMessage());

            return 0;
        }
    }

    /** Проверка нового/изменённого аккаунта. Ошибки не должны ломать регистрацию и вход. */
    public static function checkUser(User $user): int
    {
        try {
            if ($user->is_placeholder || $user->is_bot || $user->trashed() || $user->merged_into_user_id !== null
                || str_ends_with((string) $user->email, '@deleted.volleyplay.club')) {   // анонимизируемый аккаунт — не «новый»
                return 0;
            }
            if (!DB::table('debtor_identity_hashes')->where('expires_at', '>', now())->exists()) {
                return 0;
            }
            $hashes = self::hashesFor($user);
            if (!$hashes) {
                return 0;
            }
            $rows = DB::table('debtor_identity_hashes')->whereIn('id_hash', array_keys($hashes))
                ->where('expires_at', '>', now())->get(['capture_key', 'id_type']);

            $moved = 0;
            foreach ($rows->groupBy('capture_key') as $key => $matched) {
                $types = $matched->pluck('id_type')->unique()->values()->all();
                if (array_intersect($types, self::PROVIDER_ID_TYPES)) {
                    $moved += self::transfer($user, (string) $key) ? 1 : 0;
                } else {
                    self::suggest($user, (string) $key, $types);   // только телефон/email — решает админ
                }
            }

            return $moved;
        } catch (\Throwable $e) {
            Log::error('DebtorIdentityGuard::checkUser: ' . $e->getMessage());

            return 0;
        }
    }

    /** Совпали только телефон/email: ничего не переносим, один раз зовём админа (кнопка «Перенести»). */
    private static function suggest(User $user, string $key, array $types): void
    {
        $first = DB::table('debtor_identity_hashes')->where('capture_key', $key)->orderBy('id')->first();
        if (!$first) {
            return;
        }
        $seen = json_decode((string) ($first->suggested_user_ids ?? ''), true) ?: [];
        if (in_array($user->id, $seen, true)) {
            return;
        }
        DB::table('debtor_identity_hashes')->where('capture_key', $key)->update(['suggested_user_ids' => json_encode(array_merge($seen, [$user->id]))]);

        $name = trim(($user->last_name ?? '') . ' ' . ($user->first_name ?? '')) ?: ('#' . $user->id);
        $what = implode(' и ', array_map(fn ($t) => $t === 'phone' ? 'телефону' : 'email', array_unique($types)));
        try {
            app(UserNotificationService::class)->create(
                userId: 1, type: 'banned_user_returned', title: '⚠️ Возможно, вернулся игрок с блокировкой',
                body: 'Новый аккаунт ' . $name . ' (#' . $user->id . ') совпал с удалённым должником только по ' . $what
                    . ' (идентификатор входа не совпал). Блокировка и долг не переносились — решите вручную.',
                payload: ['user_id' => $user->id, 'button_text' => 'Перенести', 'button_url' => route('admin.debtor_matches.show', ['key' => $key, 'user' => $user->id])],
                channels: ['in_app', 'telegram', 'vk', 'max'],
            );
        } catch (\Throwable $e) {
            Log::warning('DebtorIdentityGuard suggest: ' . $e->getMessage());
        }
    }

    /** Данные для страницы подтверждения админом; null — группы уже нет. */
    public static function groupInfo(string $key): ?array
    {
        $rows = DB::table('debtor_identity_hashes')->where('capture_key', $key)->get();
        if ($rows->isEmpty()) {
            return null;
        }
        $f = $rows->first();

        return [
            'bans' => count(json_decode((string) $f->restrictions, true) ?: []),
            'payments' => count(json_decode((string) $f->payment_ids, true) ?: []),
            'expires_at' => $f->expires_at,
        ];
    }

    /** Ручной перенос по решению админа. */
    public static function transferManually(User $user, string $key): bool
    {
        return self::transfer($user, $key);
    }

    private static function transfer(User $user, string $key): bool
    {
        $rows = DB::table('debtor_identity_hashes')->where('capture_key', $key)->get();
        if ($rows->isEmpty()) {
            return false;
        }
        $first = $rows->first();
        $snap = json_decode((string) $first->restrictions, true) ?: [];
        $payIds = json_decode((string) $first->payment_ids, true) ?: [];
        $orgIds = json_decode((string) $first->organizer_ids, true) ?: [];

        $eventTitle = null;
        DB::transaction(function () use ($user, $snap, $payIds, &$eventTitle) {
            foreach ($snap as $b) {
                $endsAt = $b['ends_at'] ?? null;
                if ($endsAt && \Illuminate\Support\Carbon::parse($endsAt)->isPast()) {
                    continue;
                }
                $dup = UserRestriction::where('user_id', $user->id)->where('scope', $b['scope'])->where('organizer_id', $b['organizer_id'])
                    ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->exists();
                if ($dup) {
                    continue;
                }
                $existing = DB::table('user_restrictions')->where('id', $b['id'])->first();
                if ($existing) {
                    DB::table('user_restrictions')->where('id', $b['id'])->update(['user_id' => $user->id]);
                } else {
                    DB::table('user_restrictions')->insert([
                        'user_id' => $user->id, 'scope' => $b['scope'], 'organizer_id' => $b['organizer_id'], 'ends_at' => $endsAt,
                        'event_ids' => is_array($b['event_ids'] ?? null) ? json_encode($b['event_ids']) : ($b['event_ids'] ?? null),
                        'reason' => $b['reason'] ?? 'Перенесено с удалённого аккаунта', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
            if ($payIds) {
                Payment::whereIn('id', $payIds)->where('status', 'pending')->update(['user_id' => $user->id]);
                $eventTitle = Payment::whereIn('payments.id', $payIds)->join('events', 'events.id', '=', 'payments.event_id')->value('events.title');
            }
        });
        DB::table('debtor_identity_hashes')->where('capture_key', $key)->delete();

        self::notify($user, $orgIds, $eventTitle);

        return true;
    }

    private static function notify(User $user, array $orgIds, ?string $eventTitle): void
    {
        $svc = app(UserNotificationService::class);
        $name = trim(($user->last_name ?? '') . ' ' . ($user->first_name ?? '')) ?: ('#' . $user->id);
        $ch = ['in_app', 'telegram', 'vk', 'max'];
        try {
            $svc->create(
                userId: $user->id, type: 'cash_payment_banned', title: '⛔ Доступ ограничен',
                body: $eventTitle
                    ? 'Вы не оплатили участие в «' . $eventTitle . '». Доступ к записи на мероприятия этого организатора ограничен до подтверждения оплаты.'
                    : 'Доступ к записи на мероприятия организатора ограничен. Обратитесь к организатору.',
                payload: [], channels: $ch,
            );
        } catch (\Throwable $e) {
            Log::warning('DebtorIdentityGuard notify player: ' . $e->getMessage());
        }
        $text = 'Игрок с активной блокировкой/неоплаченным долгом удалил аккаунт и зарегистрировал новый: ' . $name
            . ' (#' . $user->id . '). Блокировка и долг перенесены на новый аккаунт.';
        foreach (array_unique(array_merge($orgIds, [1])) as $uid) {
            try {
                $svc->create(
                    userId: (int) $uid, type: 'banned_user_returned', title: '⚠️ Игрок с блокировкой вернулся', body: $text,
                    payload: ['user_id' => $user->id, 'button_text' => 'Открыть профиль', 'button_url' => url('/user/' . $user->id)],
                    channels: $ch,
                );
            } catch (\Throwable $e) {
                Log::warning('DebtorIdentityGuard notify #' . $uid . ': ' . $e->getMessage());
            }
        }
    }

    /** Удаляет хеши: срок вышел ИЛИ бан истёк и долг закрыт. Возвращает число удалённых групп. */
    public static function prune(): int
    {
        $n = 0;
        $groups = DB::table('debtor_identity_hashes')->select('capture_key')->distinct()->pluck('capture_key');
        foreach ($groups as $key) {
            $r = DB::table('debtor_identity_hashes')->where('capture_key', $key)->first();
            $done = false;
            if ($r->expires_at <= now()->toDateTimeString()) {
                $done = true;
            } else {
                $snap = json_decode((string) $r->restrictions, true) ?: [];
                $banActive = collect($snap)->contains(function ($b) {
                    return empty($b['ends_at']) || \Illuminate\Support\Carbon::parse($b['ends_at'])->isFuture();
                });
                // бан мог быть снят досрочно (оплата/админ): смотрим живую строку, если она есть
                if ($banActive) {
                    $banActive = collect($snap)->contains(function ($b) {
                        $row = DB::table('user_restrictions')->where('id', $b['id'])->first();
                        // строки нет (жёсткое удаление админом) — верим снимку
                        return $row ? ($row->ends_at === null || $row->ends_at > now()->toDateTimeString()) : true;
                    });
                }
                $payIds = json_decode((string) $r->payment_ids, true) ?: [];
                $debt = $payIds ? Payment::whereIn('id', $payIds)->where('status', 'pending')->exists() : false;
                $done = !$banActive && !$debt;
            }
            if ($done) {
                DB::table('debtor_identity_hashes')->where('capture_key', $key)->delete();
                $n++;
            }
        }

        return $n;
    }
}
