<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * Рейтинг игрока 1.00–7.00 (классика и пляж отдельно) — единственная точка записи.
 * users.classic_level / beach_level — КЭШ: всегда = уровень шкалы платформы по рейтингу (LevelScaleService::platformLevelForRating).
 * Подростки (вариант Б, решение 11.12): рейтинг выше 3.49 без подтверждения для допуска и рассылок считается как 3.49.
 * Журнал правок — player_rating_adjustments (видят только организаторы и админ).
 */
class PlayerRatingService
{
    /** Для допуска и рассылок подросток без подтверждения считается игроком с этим рейтингом. */
    public const UNCONFIRMED_CAP = 3.49;

    /** Середина диапазона уровня шкалы платформы по умолчанию (самоопределение, миграция). */
    public const MID = [1 => 1.25, 2 => 1.75, 3 => 2.25, 4 => 3.00, 5 => 3.75, 6 => 4.50, 7 => 5.50, 8 => 6.50];

    public static function midForLevel(int $level): float
    {
        return self::MID[max(1, min(count(self::MID), $level))];
    }

    private static function dir(string $direction): string
    {
        return $direction === 'beach' ? 'beach' : 'classic';
    }

    private static function bad(string $m): never
    {
        throw new InvalidArgumentException($m);
    }

    // ───────────────────────── чтение ─────────────────────────

    /** Рейтинг игрока (для строк без рейтинга, но с уровнем — середина уровня). */
    public static function rating(object $user, string $direction): ?float
    {
        $d = self::dir($direction);
        $r = $user->{$d . '_rating'} ?? null;
        if ($r !== null && $r !== '') {
            return round((float) $r, 2);
        }
        $level = $user->{$d . '_level'} ?? null;

        return ($level === null || $level === '') ? null : self::midForLevel((int) $level);
    }

    /** Подросток, рейтинг выше 3.49, нет подтверждения. */
    public static function needsConfirmation(object $user, string $direction): bool
    {
        $r = self::rating($user, $direction);
        if ($r === null || $r <= self::UNCONFIRMED_CAP) {
            return false;
        }
        if (($user->{self::dir($direction) . '_rating_confirmed_at'} ?? null) !== null) {
            return false;
        }

        return LevelScaleService::isMinor($user);
    }

    /** Рейтинг для ДОПУСКА и РАССЫЛОК: до подтверждения — 3.49, иначе настоящий. Показ — всегда настоящий. */
    public static function effectiveRating(object $user, string $direction): ?float
    {
        $r = self::rating($user, $direction);
        if ($r === null) {
            return null;
        }

        return self::needsConfirmation($user, $direction) ? self::UNCONFIRMED_CAP : $r;
    }

    // ───────────────────────── запись ─────────────────────────

    private static function canAdjust(?User $actor, User $target): bool
    {
        return $actor && (int) $actor->id !== (int) $target->id
            && Gate::forUser($actor)->allows('edit-player-levels');
    }

    /**
     * Установить рейтинг (null — очистить): обновляет кэш уровня, подтверждение и журнал.
     * Правка организатором/админом (edit-player-levels) подтверждает; самоопределение подростка выше 3.49 — нет.
     * Возвращает id записи журнала или null, если ничего не изменилось.
     *
     * @param string $source self | test | organizer | games | migration
     */
    public static function set(User $user, string $direction, ?float $rating, string $source, ?User $actor = null): ?int
    {
        $d = self::dir($direction);
        if ($rating !== null) {
            if ($rating < 1.0 || $rating > 7.0 || abs($rating * 100 - round($rating * 100)) > 1e-6) {
                self::bad('Рейтинг — число от 1.00 до 7.00 с шагом 0.01.');
            }
            $rating = round($rating, 2);
        }
        $before = $user->{$d . '_rating'} !== null ? round((float) $user->{$d . '_rating'}, 2) : null;
        $byOther = self::canAdjust($actor, $user);
        $confBefore = [
            'at' => $user->{$d . '_rating_confirmed_at'} ? (string) $user->{$d . '_rating_confirmed_at'} : null,
            'by' => $user->{$d . '_rating_confirmed_by'},
        ];

        if ($before === $rating) {
            // обновим кэш, если он разошёлся с рейтингом, но в журнал ничего не пишем
            $lvl = $rating === null ? null : LevelScaleService::platformLevelForRating($rating);
            if ($user->{$d . '_level'} !== $lvl && ($user->{$d . '_level'} === null ? null : (int) $user->{$d . '_level'}) !== $lvl) {
                $user->{$d . '_level'} = $lvl;
                $user->save();
            }

            return null;
        }

        return DB::transaction(function () use ($user, $d, $rating, $source, $actor, $before, $byOther, $confBefore) {
            $user->{$d . '_rating'} = $rating;
            $user->{$d . '_rating_source'} = $rating === null ? null : $source;
            $user->{$d . '_rating_updated_at'} = $rating === null ? null : now();
            $user->{$d . '_level'} = $rating === null ? null : LevelScaleService::platformLevelForRating($rating);

            if ($rating === null) {
                $user->{$d . '_rating_confirmed_at'} = null;
                $user->{$d . '_rating_confirmed_by'} = null;
            } elseif ($byOther) {
                $user->{$d . '_rating_confirmed_at'} = now();
                $user->{$d . '_rating_confirmed_by'} = $actor->id;
            } elseif (LevelScaleService::isMinor($user) && $rating > self::UNCONFIRMED_CAP) {
                $user->{$d . '_rating_confirmed_at'} = null;
                $user->{$d . '_rating_confirmed_by'} = null;
            }
            $user->save();

            return self::log($user, $d, $before, $rating, $source, 'set', $actor?->id, [
                'confirmed_before' => $confBefore,
                'confirmed_after' => ['at' => $user->{$d . '_rating_confirmed_at'} ? 'yes' : null, 'by' => $user->{$d . '_rating_confirmed_by'}],
            ]);
        });
    }

    /** Самоопределение/выбор уровня-плитки: рейтинг = середина диапазона уровня. */
    public static function setFromLevel(User $user, string $direction, int $level, string $source, ?User $actor = null): ?int
    {
        if ($level < 1 || $level > LevelScaleService::PLATFORM_LEVELS) {
            self::bad('Нет такого уровня.');
        }

        return self::set($user, $direction, self::midForLevel($level), $source, $actor);
    }

    /**
     * Входные данные формы профиля: classic_level/beach_level (плитки: пишут середину диапазона, только если уровень
     * изменился — повторное сохранение формы не затирает точный рейтинг) и classic_rating/beach_rating
     * (только если $allowRating — организатор/админ). $testLevels — рекомендации теста [classic=>N, beach=>N] (из сессии).
     */
    public static function applyInput(User $target, array $data, ?User $actor, bool $allowRating, bool $canClear = false, array $testLevels = []): void
    {
        $other = $actor && (int) $actor->id !== (int) $target->id;
        foreach (['classic', 'beach'] as $d) {
            $rk = $d . '_rating';
            $lk = $d . '_level';
            if ($allowRating && array_key_exists($rk, $data) && $data[$rk] !== null && $data[$rk] !== '') {
                self::set($target, $d, (float) $data[$rk], 'organizer', $actor);
                continue;
            }
            if (!array_key_exists($lk, $data)) {
                continue;
            }
            $lv = $data[$lk];
            if ($lv === null || $lv === '') {
                if ($canClear && $target->{$lk} !== null) {
                    self::set($target, $d, null, $other ? 'organizer' : 'self', $actor);
                }
                continue;
            }
            if ((int) $lv === (int) $target->{$lk}) {
                continue; // уровень не менялся — рейтинг не трогаем
            }
            // Выбран ровно тот уровень, который рекомендовал тест — source=test, иначе self (тест остаётся подсказкой)
            $src = $other ? 'organizer' : (((int) ($testLevels[$d] ?? 0)) === (int) $lv ? 'test' : 'self');
            self::setFromLevel($target, $d, (int) $lv, $src, $actor);
        }
    }

    /** Подтверждение уровня подростка (кнопка «Подтвердить уровень»). */
    public static function confirm(User $user, string $direction, User $actor): ?int
    {
        $d = self::dir($direction);
        if ($user->{$d . '_rating'} === null && ($user->{$d . '_level'} ?? null) === null) {
            return null;
        }
        $r = self::rating($user, $d);
        $confBefore = [
            'at' => $user->{$d . '_rating_confirmed_at'} ? (string) $user->{$d . '_rating_confirmed_at'} : null,
            'by' => $user->{$d . '_rating_confirmed_by'},
        ];

        return DB::transaction(function () use ($user, $d, $actor, $r, $confBefore) {
            $user->{$d . '_rating_confirmed_at'} = now();
            $user->{$d . '_rating_confirmed_by'} = $actor->id;
            $user->save();

            return self::log($user, $d, $r, $r, (string) ($user->{$d . '_rating_source'} ?: 'self'), 'confirm', $actor->id, [
                'confirmed_before' => $confBefore, 'confirmed_after' => ['at' => 'yes', 'by' => $actor->id],
            ]);
        });
    }

    // ───────────────────────── журнал и откат ─────────────────────────

    private static function log(User $user, string $d, ?float $before, ?float $after, string $source, string $action, ?int $by, array $meta = [], ?int $revertOf = null): int
    {
        return (int) DB::table('player_rating_adjustments')->insertGetId([
            'user_id' => $user->id, 'direction' => $d, 'rating_before' => $before, 'rating_after' => $after,
            'source' => $source, 'action' => $action, 'set_by' => $by, 'created_at' => now(),
            'revert_of_id' => $revertOf, 'meta' => json_encode($meta),
        ]);
    }

    /** Последняя правка по игроку и направлению (для блока в профиле). */
    public static function lastAdjustment(User $user, string $direction): ?object
    {
        return DB::table('player_rating_adjustments as a')->leftJoin('users as u', 'u.id', '=', 'a.set_by')
            ->where('a.user_id', $user->id)->where('a.direction', self::dir($direction))
            ->orderByDesc('a.id')->select('a.*', DB::raw("COALESCE(NULLIF(TRIM(CONCAT(u.last_name, ' ', u.first_name)), ''), u.name) as set_by_name"))->first();
    }

    /** Полная история (новые сверху). */
    public static function history(User $user, int $limit = 200)
    {
        return DB::table('player_rating_adjustments as a')->leftJoin('users as u', 'u.id', '=', 'a.set_by')
            ->where('a.user_id', $user->id)->orderByDesc('a.id')->limit($limit)
            ->select('a.*', DB::raw("COALESCE(NULLIF(TRIM(CONCAT(u.last_name, ' ', u.first_name)), ''), u.name) as set_by_name"))->get();
    }

    /** Можно ли откатить запись: set/confirm, не откатывалась, последняя неоткаченная по игроку и направлению. */
    public static function canRevert(object $adj): bool
    {
        if (!in_array($adj->action, ['set', 'confirm'], true) || $adj->reverted_at !== null) {
            return false;
        }
        $newer = DB::table('player_rating_adjustments')->where('user_id', $adj->user_id)->where('direction', $adj->direction)
            ->where('id', '>', $adj->id)->whereIn('action', ['set', 'confirm'])->whereNull('reverted_at')->exists();

        return !$newer;
    }

    /** Откат админом: возвращает рейтинг (и подтверждение) как было, пишет отдельную строку с revert_of_id. */
    public static function revert(int $adjustmentId, User $admin): int
    {
        if (!$admin->isAdmin()) {
            self::bad('Откатывать может только админ.');
        }

        return DB::transaction(function () use ($adjustmentId, $admin) {
            $adj = DB::table('player_rating_adjustments')->where('id', $adjustmentId)->lockForUpdate()->first();
            if (!$adj || !self::canRevert($adj)) {
                self::bad('Эту запись откатить нельзя (уже откатывалась или есть более новые правки).');
            }
            $user = User::query()->lockForUpdate()->findOrFail($adj->user_id);
            $d = $adj->direction;
            $meta = json_decode((string) $adj->meta, true) ?: [];
            $cur = $user->{$d . '_rating'} !== null ? round((float) $user->{$d . '_rating'}, 2) : null;

            if ($adj->action === 'set') {
                $target = $adj->rating_before !== null ? round((float) $adj->rating_before, 2) : null;
                $user->{$d . '_rating'} = $target;
                $user->{$d . '_level'} = $target === null ? null : LevelScaleService::platformLevelForRating($target);
                if ($target === null) {
                    $user->{$d . '_rating_source'} = null;
                    $user->{$d . '_rating_updated_at'} = null;
                } else {
                    $user->{$d . '_rating_updated_at'} = now();
                }
            } else {
                $target = $cur;
            }
            $cb = $meta['confirmed_before'] ?? ['at' => null, 'by' => null];
            $user->{$d . '_rating_confirmed_at'} = $cb['at'] ?? null;
            $user->{$d . '_rating_confirmed_by'} = $cb['by'] ?? null;
            $user->save();

            $id = self::log($user, $d, $cur, $target, (string) $adj->source, 'revert', $admin->id, ['reverts' => $adj->id], (int) $adj->id);
            DB::table('player_rating_adjustments')->where('id', $adj->id)->update(['reverted_by' => $admin->id, 'reverted_at' => now()]);

            return $id;
        });
    }
}
