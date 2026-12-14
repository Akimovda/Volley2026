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

    /**
     * Рейтинг ПОДТВЕРЖДЁН — единое определение для всего сайта: синяя розетка (дашборд, профиль, пилюли), «Как подтвердить?»,
     * приглашения игрока. Подтверждено, если рейтинг есть, для допуска он учитывается ПОЛНОСТЬЮ (не isLimited: нет потолка
     * подростка и сжатия по надёжной силе) И есть основание: N+ учтённых матчей либо ручное подтверждение (организатор/помощник/админ).
     * Отметка «подтверждено при запуске» (confirmed_by пуст) подтверждением НЕ считается (решение владельца 13.12). По направлению независимо. Самоподтверждение (confirmed_by = сам игрок) и самооценка, поднятая выше
     * подтверждённого значения, не считаются. Самооценка до 3.00 без подтверждения и игр — НЕ подтверждена (хотя для допуска
     * учитывается как есть: эта осторожность допуска не меняется).
     */
    public static function isConfirmed(object $user, string $direction): bool
    {
        $d = self::dir($direction);
        $r = self::rating($user, $d);
        if ($r === null || self::isLimited($user, $d)) {
            return false;
        }
        if ((int) ($user->{$d . '_rating_games'} ?? 0) >= self::reliableMatches()) {
            return true;
        }
        $at = $user->{$d . '_rating_confirmed_at'} ?? null;
        $by = $user->{$d . '_rating_confirmed_by'} ?? null;
        // подтверждение — только ручное (организатор/помощник/админ): отметка запуска (confirmed_by пуст) подтверждением не считается
        if ($at === null || $by === null || (int) $by === (int) ($user->id ?? 0)) {
            return false;
        }
        $cv = $user->{$d . '_rating_confirmed_value'} ?? null;
        if ($cv !== null && (string) ($user->{$d . '_rating_source'} ?? '') === 'self' && (float) $r > (float) $cv + 0.004) {
            return false;
        }

        return true;
    }

    /** Дата подтверждения для подсказки розетки (если подтверждено подтверждением, а не только играми), иначе null. */
    public static function confirmedAt(object $user, string $direction): ?\Carbon\CarbonInterface
    {
        if (!self::isConfirmed($user, $direction)) {
            return null;
        }
        $at = $user->{self::dir($direction) . '_rating_confirmed_at'} ?? null;
        if ($at === null) {
            return null;
        }

        return $at instanceof \Carbon\CarbonInterface ? $at : \Illuminate\Support\Carbon::parse((string) $at);
    }

    /** Середина «нейтрального» рейтинга для надёжной силы (допуск по «надёжной силе»). */
    public const RELIABLE_BASE = 3.00;

    /** Число учтённых матчей, с которого рейтинг считается надёжным (как порог «предварительного»). */
    public static function reliableMatches(): int
    {
        return max(1, (int) config('rating.preliminary_min_matches', 5));
    }

    /**
     * «Надёжная сила» игрока для допуска: у игрока с n < N учтёнными матчами неподтверждённый рейтинг сжимается ТОЛЬКО вниз:
     * min(рейтинг, max(подтверждённое значение, 3.00 + (рейтинг − 3.00)·n/N)). Подтверждение (организатор с правом, админ,
     * миграция) задаёт подтверждённое значение; у заявивших ниже 3.00 и у игроков с N+ матчами — рейтинг как есть.
     * Без подтверждённого значения (новый игрок) сжатие идёт от 3.00.
     */
    public static function reliableRating(object $user, string $direction): ?float
    {
        $d = self::dir($direction);
        $r = self::rating($user, $d);
        if ($r === null) {
            return null;
        }
        $n = max(0, (int) ($user->{$d . '_rating_games'} ?? 0));
        $need = self::reliableMatches();
        if ($n >= $need) {
            return $r;
        }
        $shrunk = min($r, self::RELIABLE_BASE + ($r - self::RELIABLE_BASE) * $n / $need);
        $cv = $user->{$d . '_rating_confirmed_value'} ?? null;
        $limit = ($cv === null || $cv === '') ? $shrunk : max((float) $cv, $shrunk);

        return round(min($r, $limit), 2);
    }

    /** Рейтинг для ДОПУСКА и РАССЫЛОК: надёжная сила, у подростка без подтверждения — не выше 3.49 (берётся меньшее). Показ — всегда настоящий. */
    public static function effectiveRating(object $user, string $direction): ?float
    {
        $rel = self::reliableRating($user, $direction);
        if ($rel === null) {
            return null;
        }

        return self::needsConfirmation($user, $direction) ? min($rel, self::UNCONFIRMED_CAP) : $rel;
    }

    /**
     * Рейтинг для проверки ВЕРХНЕЙ границы диапазона: заявленный (настоящий) рейтинг; сжатие по надёжной силе его не занижает
     * (иначе заявивший 5.00 без матчей попал бы в игры «до 3.50»). Потолок подростка без подтверждения 3.49 — прежний.
     */
    public static function upperRating(object $user, string $direction): ?float
    {
        $r = self::rating($user, $direction);
        if ($r === null) {
            return null;
        }

        return self::needsConfirmation($user, $direction) ? min($r, self::UNCONFIRMED_CAP) : $r;
    }

    /** Для допуска учитывается меньше настоящего рейтинга (потолок подростка и/или сжатие по надёжной силе). */
    public static function isLimited(object $user, string $direction): bool
    {
        $r = self::rating($user, $direction);
        $e = self::effectiveRating($user, $direction);

        return $r !== null && $e !== null && $e < $r - 0.004;
    }

    // ───────────────────────── запись ─────────────────────────

    private static function canAdjust(?User $actor, User $target): bool
    {
        return $actor && (int) $actor->id !== (int) $target->id
            && \App\Services\RatingAdjustAccess::canConfirm($actor, $target);
    }

    /**
     * Жёсткая защита: правку/подтверждение чужого рейтинга делает только тот, у кого есть право (иначе 403).
     * Исключение — своя «пустышка» без флага: вносить можно, но источник не organizer, а self и без подтверждения
     * (чтобы при объединении учёток такая правка не перевешивала настоящую). Возвращает источник к записи.
     */
    private static function guardOther(?User $actor, User $target, string $source = 'organizer'): string
    {
        if ($actor && (int) $actor->id !== (int) $target->id && $source === 'organizer'
            && !\App\Services\RatingAdjustAccess::canConfirm($actor, $target)) {
            if ($target->isPlaceholderManagedBy($actor)) {
                return 'self';
            }
            abort(403, 'Нет права корректировать рейтинг этого игрока.');
        }

        return $source;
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
        $source = self::guardOther($actor, $user, $source);
        if ($rating !== null) {
            if ($rating < 1.0 || $rating > 7.0 || abs($rating * 100 - round($rating * 100)) > 1e-6) {
                self::bad('Рейтинг — число от 1.00 до 7.00 с шагом 0.01.');
            }
            $rating = round($rating, 2);
        }
        // Этап 5: после первой учтённой игры самоопределение и тест рейтинг не двигают — дальше его ведут игры
        // и правки организатора (решение владельца 11.12).
        if (in_array($source, ['self', 'test'], true) && self::hasGames($user, $d)) {
            return null;
        }
        $before = $user->{$d . '_rating'} !== null ? round((float) $user->{$d . '_rating'}, 2) : null;
        $byOther = self::canAdjust($actor, $user);
        $confBefore = [
            'at' => $user->{$d . '_rating_confirmed_at'} ? (string) $user->{$d . '_rating_confirmed_at'} : null,
            'by' => $user->{$d . '_rating_confirmed_by'},
            'value' => $user->{$d . '_rating_confirmed_value'} !== null ? (float) $user->{$d . '_rating_confirmed_value'} : null,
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
                $user->{$d . '_rating_confirmed_value'} = null;
            } elseif ($byOther) {
                $user->{$d . '_rating_confirmed_at'} = now();
                $user->{$d . '_rating_confirmed_by'} = $actor->id;
                $user->{$d . '_rating_confirmed_value'} = $rating;
            } elseif (LevelScaleService::isMinor($user) && $rating > self::UNCONFIRMED_CAP) {
                $user->{$d . '_rating_confirmed_at'} = null;
                $user->{$d . '_rating_confirmed_by'} = null;
            }
            // понижение самооценки подтверждение не снимает: подтверждённое значение не выше нового рейтинга;
            // повышение — неподтверждённый прирост (учитывается по надёжной силе, см. reliableRating)
            $cvNow = $user->{$d . '_rating_confirmed_value'};
            if (!$byOther && $rating !== null && $cvNow !== null && (float) $cvNow > $rating) {
                $user->{$d . '_rating_confirmed_value'} = $rating;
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
            // Без даты рождения игрок уровень не задаёт (возрастные правила и подтверждение подростков зависят от неё)
            if (!$other && empty($target->birth_date)) {
                continue;
            }
            if ((int) $lv === (int) $target->{$lk}) {
                continue; // уровень не менялся — рейтинг не трогаем
            }
            // После первого заполнения сам игрок уровень не меняет (ни предварительный, ни подтверждённый рейтинг):
            // меняют админ, организатор с правом корректировки и система по рейтинговым играм (решение владельца 14.12).
            // Своё первое заполнение (уровня по направлению ещё нет) и админ в своей анкете — разрешены.
            if (!$other && $target->{$lk} !== null && !($actor && $actor->isAdmin())) {
                continue;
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
        self::guardOther($actor, $user);
        abort_unless(\App\Services\RatingAdjustAccess::canConfirm($actor, $user) || (int) $actor->id === (int) $user->id, 403);
        if ($user->{$d . '_rating'} === null && ($user->{$d . '_level'} ?? null) === null) {
            return null;
        }
        $r = self::rating($user, $d);
        $confBefore = [
            'at' => $user->{$d . '_rating_confirmed_at'} ? (string) $user->{$d . '_rating_confirmed_at'} : null,
            'by' => $user->{$d . '_rating_confirmed_by'},
            'value' => $user->{$d . '_rating_confirmed_value'} !== null ? (float) $user->{$d . '_rating_confirmed_value'} : null,
        ];

        $logId = DB::transaction(function () use ($user, $d, $actor, $r, $confBefore) {
            $user->{$d . '_rating_confirmed_at'} = now();
            $user->{$d . '_rating_confirmed_by'} = $actor->id;
            $user->{$d . '_rating_confirmed_value'} = $r;
            $user->save();

            return self::log($user, $d, $r, $r, (string) ($user->{$d . '_rating_source'} ?: 'self'), 'confirm', $actor->id, [
                'confirmed_before' => $confBefore, 'confirmed_after' => ['at' => 'yes', 'by' => $actor->id],
            ]);
        });

        // игроку — только in-app, без мессенджеров и push (решение владельца 13.12); себе (админ) не шлём
        if ((int) $actor->id !== (int) $user->id) {
            self::notifyConfirmed($user, $d, $actor);
        }

        return $logId;
    }

    /** In-app уведомление «Организатор {имя} подтвердил ваш рейтинг ({направление})». */
    private static function notifyConfirmed(User $user, string $d, User $actor): void
    {
        try {
            $loc = $user->locale === 'en' ? 'en' : 'ru';
            $name = trim($actor->first_name . ' ' . $actor->last_name) ?: (string) $actor->name;
            app(UserNotificationService::class)->create(
                userId: (int) $user->id,
                type: 'rating_confirmed',
                title: __('levelscheme.confirm_notif_title', [], $loc),
                body: __('levelscheme.confirm_notif_body', ['name' => $name, 'direction' => __('levelscheme.dir_' . $d . '_adj', [], $loc), 'rating' => number_format((float) self::rating($user, $d), 2, '.', '')], $loc),
                payload: ['direction' => $d, 'actor_id' => (int) $actor->id],
                channels: ['in_app'],
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // ───────────────────────── объединение учёток ─────────────────────────

    /** Надёжность источника рейтинга при объединении: games > organizer > test > self > migration. */
    private const SOURCE_RANK = ['games' => 5, 'organizer' => 4, 'test' => 3, 'self' => 2, 'migration' => 1];

    public static function sourceRank(?string $source): int
    {
        return self::SOURCE_RANK[(string) $source] ?? 0;
    }

    /**
     * Какой рейтинг останется после объединения по одному направлению (чистая функция — и для окна объединения).
     * Берётся более надёжный источник; при равенстве — рейтинг primary.
     * Подтверждение едет вместе с выбранным рейтингом; если у выбранного его нет, а у второго рейтинг тот же и он
     * подтверждён — подтверждение сохраняется.
     *
     * @return array{rating:?float, source:?string, confirmed_at:mixed, confirmed_by:mixed, from:string}  from: primary|secondary|none
     */
    public static function planMerge(object $primary, object $secondary, string $direction): array
    {
        $d = self::dir($direction);
        $rp = self::rating($primary, $d);
        $rs = self::rating($secondary, $d);
        $sp = $primary->{$d . '_rating_source'} ?? ($rp !== null ? 'migration' : null);
        $ss = $secondary->{$d . '_rating_source'} ?? ($rs !== null ? 'migration' : null);

        $takeSecondary = $rs !== null && ($rp === null || self::sourceRank($ss) > self::sourceRank($sp));
        if ($takeSecondary) {
            $out = ['rating' => $rs, 'source' => $ss, 'confirmed_at' => $secondary->{$d . '_rating_confirmed_at'} ?? null,
                'confirmed_by' => $secondary->{$d . '_rating_confirmed_by'} ?? null, 'confirmed_value' => $secondary->{$d . '_rating_confirmed_value'} ?? null, 'from' => 'secondary', 'other' => $primary, 'other_rating' => $rp];
        } elseif ($rp !== null) {
            $out = ['rating' => $rp, 'source' => $sp, 'confirmed_at' => $primary->{$d . '_rating_confirmed_at'} ?? null,
                'confirmed_by' => $primary->{$d . '_rating_confirmed_by'} ?? null, 'confirmed_value' => $primary->{$d . '_rating_confirmed_value'} ?? null, 'from' => 'primary', 'other' => $secondary, 'other_rating' => $rs];
        } else {
            return ['rating' => null, 'source' => null, 'confirmed_at' => null, 'confirmed_by' => null, 'confirmed_value' => null, 'from' => 'none'];
        }
        // подтверждение не теряется, если тот же рейтинг подтверждён на другой учётке
        if ($out['confirmed_at'] === null && $out['other_rating'] !== null && abs($out['other_rating'] - $out['rating']) < 0.005
            && ($out['other']->{$d . '_rating_confirmed_at'} ?? null) !== null) {
            $out['confirmed_at'] = $out['other']->{$d . '_rating_confirmed_at'};
            $out['confirmed_by'] = $out['other']->{$d . '_rating_confirmed_by'} ?? null;
            $out['confirmed_value'] = $out['other']->{$d . '_rating_confirmed_value'} ?? $out['rating'];
        }
        unset($out['other'], $out['other_rating']);

        return $out;
    }

    /**
     * Применить результат объединения к primary (вызывать ДО переноса журнала secondary → primary не нужно: порядок любой).
     * Смена рейтинга пишется в журнал: action=set, source сохраняется, set_by = кто делал объединение, meta.merge=true.
     */
    public static function applyMerge(User $primary, User $secondary, ?User $actor): void
    {
        foreach (['classic', 'beach'] as $d) {
            $plan = self::planMerge($primary, $secondary, $d);
            if ($plan['from'] === 'none') {
                continue;
            }
            $before = $primary->{$d . '_rating'} !== null ? round((float) $primary->{$d . '_rating'}, 2) : null;
            $confBefore = ['at' => $primary->{$d . '_rating_confirmed_at'} ? (string) $primary->{$d . '_rating_confirmed_at'} : null, 'by' => $primary->{$d . '_rating_confirmed_by'}];
            $changed = $before !== $plan['rating'];
            $confChanged = ($plan['confirmed_at'] !== null) !== ($primary->{$d . '_rating_confirmed_at'} !== null);
            if (!$changed && !$confChanged && $before !== null) {
                continue;
            }
            $primary->{$d . '_rating'} = $plan['rating'];
            $primary->{$d . '_rating_source'} = $plan['source'];
            $primary->{$d . '_rating_updated_at'} = now();
            $primary->{$d . '_level'} = LevelScaleService::platformLevelForRating($plan['rating']);
            $primary->{$d . '_rating_confirmed_at'} = $plan['confirmed_at'];
            $primary->{$d . '_rating_confirmed_by'} = $plan['confirmed_by'];
            $primary->{$d . '_rating_confirmed_value'} = $plan['confirmed_at'] !== null ? ($plan['confirmed_value'] ?? $plan['rating']) : ($plan['confirmed_value'] ?? null);
            $primary->save();
            self::log($primary, $d, $before, $plan['rating'], (string) $plan['source'], $changed ? 'set' : 'confirm', $actor?->id, [
                'merge' => true, 'merged_from_user_id' => $secondary->id,
                'confirmed_before' => $confBefore,
                'confirmed_after' => ['at' => $plan['confirmed_at'] ? 'yes' : null, 'by' => $plan['confirmed_by']],
            ]);
        }
    }

    /** Журнал secondary → primary (user_id; set_by/reverted_by, где автором был secondary). */
    public static function transferJournal(User $primary, User $secondary): int
    {
        $n = DB::table('player_rating_adjustments')->where('user_id', $secondary->id)->update(['user_id' => $primary->id]);
        DB::table('player_rating_anchors')->where('user_id', $secondary->id)->update(['user_id' => $primary->id]);
        DB::table('player_rating_anchors')->where('set_by', $secondary->id)->update(['set_by' => $primary->id]);
        DB::table('player_rating_recalc')->where('user_id', $secondary->id)->delete();
        DB::table('player_rating_adjustments')->where('set_by', $secondary->id)->update(['set_by' => $primary->id]);
        DB::table('player_rating_adjustments')->where('reverted_by', $secondary->id)->update(['reverted_by' => $primary->id]);

        return $n;
    }

    // ───────────────────────── рейтинг из игр (этап 5) ─────────────────────────

    /** Есть ли у игрока по направлению учтённые рейтинговые игры (по итогу последнего пересчёта). */
    public static function hasGames(object $user, string $direction): bool
    {
        return DB::table('player_rating_recalc')->where('user_id', $user->id)
            ->where('direction', self::dir($direction))->where('games_counted', '>', 0)->exists();
    }

    /**
     * Записать рейтинг, посчитанный из игр (OpenSkill). Единственная точка, где source=games; в журнал ручных правок
     * НЕ пишется. Кэш уровня обновляется. Подросток подтверждается играми, когда рейтинг перестал быть
     * предварительным (от preliminary_min_matches матчей); пока предварительный — подтверждение не трогаем (ручное — в любой момент).
     *
     * @return array{before:?float, after:?float, level_before:?int, level_after:?int}
     */
    public static function applyFromGames(User $user, string $direction, float $rating, int $games): array
    {
        $d = self::dir($direction);
        $rating = round(max(1.0, min(7.0, $rating)), 2);
        $before = $user->{$d . '_rating'} !== null ? round((float) $user->{$d . '_rating'}, 2) : null;
        $lvBefore = ($user->{$d . '_level'} ?? null) === null ? null : (int) $user->{$d . '_level'};
        $lvAfter = LevelScaleService::platformLevelForRating($rating);

        $user->{$d . '_rating'} = $rating;
        $user->{$d . '_rating_source'} = 'games';
        $user->{$d . '_level'} = $lvAfter;
        $provisional = RatingScale::isProvisional($games);
        $user->{$d . '_rating_provisional'} = $provisional;
        $user->{$d . '_rating_games'} = $games;
        if ($before === null || abs($before - $rating) > 1e-9) {
            $user->{$d . '_rating_updated_at'} = now();
        }
        if (!$provisional && LevelScaleService::isMinor($user) && $user->{$d . '_rating_confirmed_at'} === null) {
            $user->{$d . '_rating_confirmed_at'} = now();
            $user->{$d . '_rating_confirmed_by'} = null; // системное подтверждение играми
        }
        $user->save();

        return ['before' => $before, 'after' => $rating, 'level_before' => $lvBefore, 'level_after' => $lvAfter];
    }

    // ───────────────────────── журнал и откат ─────────────────────────

    private static function log(User $user, string $d, ?float $before, ?float $after, string $source, string $action, ?int $by, array $meta = [], ?int $revertOf = null): int
    {
        // Якорь для пересчёта истории игр: любая запись в журнал со сменой рейтинга, кроме игр
        if (in_array($action, ['set', 'revert'], true) && $source !== 'games') {
            DB::table('player_rating_anchors')->insert([
                'user_id' => $user->id, 'direction' => $d, 'rating' => $after, 'source' => $source,
                'effective_from' => now(), 'set_by' => $by, 'created_at' => now(),
            ]);
        }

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

    /** Организатор может отменить своё подтверждение в течение 15 минут («Отменить» на /org/ratings). */
    private static function isOwnFreshConfirm(int $adjustmentId, User $actor): bool
    {
        $adj = DB::table('player_rating_adjustments')->where('id', $adjustmentId)->first();

        return $adj && $adj->action === 'confirm' && (int) $adj->set_by === (int) $actor->id
            && \Illuminate\Support\Carbon::parse($adj->created_at)->gte(now()->subMinutes(15));
    }

    /** Откат админом: возвращает рейтинг (и подтверждение) как было, пишет отдельную строку с revert_of_id. */
    public static function revert(int $adjustmentId, User $admin): int
    {
        if (!$admin->isAdmin() && !self::isOwnFreshConfirm($adjustmentId, $admin)) {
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
            if (array_key_exists('value', $cb)) {
                $user->{$d . '_rating_confirmed_value'} = $cb['value'];
            }
            $user->save();

            $id = self::log($user, $d, $cur, $target, (string) $adj->source, 'revert', $admin->id, ['reverts' => $adj->id], (int) $adj->id);
            DB::table('player_rating_adjustments')->where('id', $adj->id)->update(['reverted_by' => $admin->id, 'reverted_at' => now()]);

            return $id;
        });
    }
}
