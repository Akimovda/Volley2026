<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\OrganizerMinorApproval as Approval;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Подростки (младше 18) на ВЗРОСЛЫХ мероприятиях (age_policy='adult'): по одобрению организатора.
 *  - events.minors_policy = 'strict' → отказ «только 18+»; 'approval' (по умолчанию) → запрос организатору;
 *  - одобрение действует на ВСЕ взрослые мероприятия ЭТОГО организатора (organizer_minor_approvals), у других — нет;
 *  - «Одобрить» подтверждает и уровень подростка по направлению запроса (PlayerRatingService::confirm);
 *  - решать могут владелец (organizer_id), его помощники (organizer_staff) и админ; уведомление получают они же.
 * Проверка диапазона до создания запроса идёт по НАСТОЯЩЕМУ рейтингу (RatingRangeService::realFits).
 */
class MinorsAccessService
{
    public const PASS = 'pass';
    public const STRICT = 'strict';
    public const REJECTED = 'rejected';
    public const PENDING = 'pending';
    public const REQUEST_NEEDED = 'request_needed';
    public const LEVEL = 'level';

    public const THROTTLE_HOURS = 24;

    public static function ageAt(User $user, ?Carbon $at = null): ?int
    {
        if (empty($user->birth_date)) {
            return null;
        }

        return Carbon::parse($user->birth_date)->diffInYears($at ?: now('UTC'));
    }

    public static function isMinorAt(User $user, ?Carbon $at = null): bool
    {
        $age = self::ageAt($user, $at);

        return $age !== null && $age < 18;
    }

    /** Подходит ли мероприятие под режим «подростки по одобрению» (только взрослое). */
    public static function policyOf(?object $event): string
    {
        return ((string) ($event->minors_policy ?? 'approval')) === 'strict' ? 'strict' : 'approval';
    }

    /**
     * Решение для подростка на взрослом мероприятии. Побочных эффектов нет, пока $create=false.
     *
     * @return array{status:string, message:?string, approval:?Approval, created:bool}
     */
    public function evaluate(User $user, Event $event, ?EventOccurrence $occurrence = null, bool $create = false): array
    {
        $out = ['status' => self::PASS, 'message' => null, 'approval' => null, 'created' => false];

        if (self::policyOf($event) === 'strict') {
            return ['status' => self::STRICT, 'message' => __('levelscheme.minor_strict')] + $out;
        }

        $organizerId = (int) $event->organizer_id;
        $approval = Approval::query()->where('organizer_id', $organizerId)->where('user_id', $user->id)->first();
        $out['approval'] = $approval;

        if ($approval && $approval->status === Approval::APPROVED) {
            return $out; // дальше — обычная проверка диапазона по effectiveRating (уровень уже подтверждён одобрением)
        }
        if ($approval && in_array($approval->status, [Approval::REJECTED, Approval::REVOKED], true)) {
            return ['status' => self::REJECTED, 'message' => __('levelscheme.minor_rejected')] + $out;
        }
        if ($approval && $approval->status === Approval::PENDING) {
            $out['status'] = self::PENDING;
            $out['message'] = __('levelscheme.minor_pending');
            if ($create) {
                $this->notifyOrganizer($approval, $event, $user, (string) ($event->direction ?? 'classic'));
            }

            return $out;
        }

        // одобрения нет: сначала диапазон по НАСТОЯЩЕМУ рейтингу
        $dir = ($event->direction ?? 'classic') === 'beach' ? 'beach' : 'classic';
        [$min, $max] = RatingRangeService::bounds($occurrence, $event, $dir);
        if (!RatingRangeService::realFits($user, $dir, $min, $max)) {
            $real = PlayerRatingService::rating($user, $dir);
            $msg = $real === null
                ? 'Для записи необходимо указать игровой уровень.'
                : ((int) round($real * 100) < (int) round(((float) $min) * 100)
                    ? __('😥 Вы ещё не готовы для этого мероприятия!')
                    : __('😎 Вы слишком крут(а) для этого мероприятия!'));

            return ['status' => self::LEVEL, 'message' => $msg] + $out;
        }

        $out['status'] = self::REQUEST_NEEDED;
        $out['message'] = __('levelscheme.minor_need_approval');
        if ($create) {
            $approval = $this->createRequest($user, $event, $dir);
            $out['approval'] = $approval;
            $out['created'] = true;
            $out['message'] = __('levelscheme.minor_request_sent');
        }

        return $out;
    }

    private function createRequest(User $user, Event $event, string $direction): Approval
    {
        $approval = Approval::query()->updateOrCreate(
            ['organizer_id' => (int) $event->organizer_id, 'user_id' => (int) $user->id],
            ['status' => Approval::PENDING, 'requested_event_id' => (int) $event->id, 'requested_direction' => $direction, 'decided_by' => null, 'decided_at' => null]
        );
        $this->notifyOrganizer($approval, $event, $user, $direction, true);

        return $approval;
    }

    /** Уведомление организатору и помощникам; повторно — не чаще раза в 24 ч (кроме первого запроса). */
    private function notifyOrganizer(Approval $approval, Event $event, User $user, string $direction, bool $force = false): void
    {
        if (!$force && $approval->last_notified_at && $approval->last_notified_at->gt(now()->subHours(self::THROTTLE_HOURS))) {
            return;
        }
        $approval->forceFill(['last_notified_at' => now()])->save();

        $svc = app(UserNotificationService::class);
        foreach (self::deciderIds((int) $approval->organizer_id) as $uid) {
            try {
                $svc->createMinorAccessRequestedNotification($uid, $user, $event, $direction);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('minor_access_requested notification error: ' . $e->getMessage());
            }
        }
    }

    // ───────────────────────── кто решает ─────────────────────────

    /** @return int[] владелец + помощники организатора */
    public static function deciderIds(int $organizerId): array
    {
        $staff = DB::table('organizer_staff')->where('organizer_id', $organizerId)->pluck('staff_user_id')->map(fn ($v) => (int) $v)->all();

        return array_values(array_unique(array_merge([$organizerId], $staff)));
    }

    public static function canDecide(?User $actor, int $organizerId): bool
    {
        if (!$actor) {
            return false;
        }

        return $actor->isAdmin() || in_array((int) $actor->id, self::deciderIds($organizerId), true);
    }

    /** Организатор, чей кабинет открыт у $actor: он сам, а для помощника — организаторы, где он в organizer_staff. @return int[] */
    public static function organizerIdsFor(User $actor): array
    {
        $ids = DB::table('organizer_staff')->where('staff_user_id', $actor->id)->pluck('organizer_id')->map(fn ($v) => (int) $v)->all();
        if ($actor->isOrganizer() || $actor->isAdmin()) {
            $ids[] = (int) $actor->id;
        }

        return array_values(array_unique($ids));
    }

    // ───────────────────────── решения ─────────────────────────

    /** «Одобрить»: статус approved + подтверждение уровня по направлению запроса (если не подтверждён). */
    public function approve(Approval $approval, User $actor): void
    {
        abort_unless(self::canDecide($actor, (int) $approval->organizer_id), 403);

        DB::transaction(function () use ($approval, $actor) {
            $approval->forceFill(['status' => Approval::APPROVED, 'decided_by' => $actor->id, 'decided_at' => now()])->save();
            $user = User::query()->find($approval->user_id);
            if ($user) {
                $dir = $approval->requested_direction === 'beach' ? 'beach' : 'classic';
                if (PlayerRatingService::needsConfirmation($user, $dir) && \Illuminate\Support\Facades\Gate::forUser($actor)->allows('edit-player-levels', $user)) {
                    // уровень подтверждается только при праве «Корректировать рейтинг»; без права — одобрение без подтверждения
                    PlayerRatingService::confirm($user, $dir, $actor);
                }
            }
        });

        $this->notifyUserDecision($approval, true);
    }

    /** «Отклонить»: только статус, уровень не трогаем. */
    public function reject(Approval $approval, User $actor): void
    {
        abort_unless(self::canDecide($actor, (int) $approval->organizer_id), 403);
        $approval->forceFill(['status' => Approval::REJECTED, 'decided_by' => $actor->id, 'decided_at' => now()])->save();
        $this->notifyUserDecision($approval, false);
    }

    /** «Отозвать»: новые записи закрываются, оформленные не трогаем. */
    public function revoke(Approval $approval, User $actor): void
    {
        abort_unless(self::canDecide($actor, (int) $approval->organizer_id), 403);
        $approval->forceFill(['status' => Approval::REVOKED, 'decided_by' => $actor->id, 'decided_at' => now()])->save();
    }

    private function notifyUserDecision(Approval $approval, bool $approved): void
    {
        try {
            app(UserNotificationService::class)->createMinorAccessDecisionNotification($approval, $approved);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('minor_access_decision notification error: ' . $e->getMessage());
        }
    }

    // ───────────────────────── списки кабинета ─────────────────────────

    /** Подростки, чьи неподтверждённые уровни выше «Средний» и которые записывались на мероприятия организатора. @return \Illuminate\Support\Collection<int,object> */
    public static function unconfirmedLevels(array $organizerIds): \Illuminate\Support\Collection
    {
        if (!$organizerIds) {
            return collect();
        }
        $users = User::query()
            ->where(function ($w) use ($organizerIds) {
                $w->whereIn('id', function ($q) use ($organizerIds) {
                    $q->select('er.user_id')->from('event_registrations as er')
                        ->join('events as e', 'e.id', '=', 'er.event_id')
                        ->whereIn('e.organizer_id', $organizerIds);
                })->orWhereIn('id', function ($q) use ($organizerIds) {
                    $q->select('a.user_id')->from('organizer_minor_level_asks as a')->whereIn('a.organizer_id', $organizerIds);
                })->orWhereIn('id', function ($q) use ($organizerIds) {
                    // записи «на подтверждении» (в т.ч. командные) и уже разрешённые организатором
                    $q->select('h.user_id')->from('minor_level_holds as h')->whereIn('h.organizer_id', $organizerIds)->whereIn('h.status', ['held', 'allowed', 'auto']);
                });
            })
            ->whereNotNull('birth_date')
            ->whereRaw("birth_date > (CURRENT_DATE - INTERVAL '18 years')")
            ->get();

        $rows = collect();
        foreach ($users as $u) {
            foreach (['classic', 'beach'] as $d) {
                if (PlayerRatingService::needsConfirmation($u, $d)) {
                    $rows->push((object) ['user' => $u, 'direction' => $d, 'rating' => PlayerRatingService::rating($u, $d)]);
                }
            }
        }

        return $rows;
    }

    /**
     * Взрослые игроки, чей рейтинг ещё не подтверждён играми или организатором (для допуска учитывается меньше заявленного,
     * см. PlayerRatingService::reliableRating) и которые записывались на РЕЙТИНГОВЫЕ мероприятия организатора (турнир или stats_rated) за последние 180 дней.
     * @return \Illuminate\Support\Collection<int,object> {user, direction, rating, effective}
     */
    public static function unconfirmedAdultLevels(array $organizerIds): \Illuminate\Support\Collection
    {
        if (!$organizerIds) {
            return collect();
        }
        $users = User::query()
            ->whereIn('id', function ($q) use ($organizerIds) {
                $q->select('er.user_id')->from('event_registrations as er')
                    ->join('events as e', 'e.id', '=', 'er.event_id')
                    ->whereIn('e.organizer_id', $organizerIds)
                    // только рейтинговые мероприятия: турнир или игра со stats_rated; на обычных играх запроса организатору нет
                    ->where(fn ($r) => $r->where('e.format', 'tournament')->orWhere('e.stats_rated', true))
                    // добавленные вручную организатором/админом в обход диапазона — решение уже принято, запроса нет
                    ->whereNotExists(fn ($l) => $l->select(DB::raw(1))->from('event_registration_logs as l')
                        ->whereColumn('l.registration_id', 'er.id')->where('l.action', 'manual_range_override'))
                    ->where('er.created_at', '>=', now()->subDays(180));
            })
            ->where(fn ($w) => $w->whereNull('birth_date')->orWhereRaw("birth_date <= (CURRENT_DATE - INTERVAL '18 years')"))
            ->get();

        $rows = collect();
        foreach ($users as $u) {
            foreach (['classic', 'beach'] as $d) {
                if (PlayerRatingService::isLimited($u, $d)) {
                    $rows->push((object) ['user' => $u, 'direction' => $d, 'rating' => PlayerRatingService::rating($u, $d), 'effective' => PlayerRatingService::effectiveRating($u, $d)]);
                }
            }
        }

        return $rows;
    }

    /** Число строк в «Ждут решения» (запросы pending + неподтверждённые уровни) — бейдж меню. */
    public static function pendingCount(User $actor): int
    {
        $ids = self::organizerIdsFor($actor);
        if (!$ids) {
            return 0;
        }
        $reqs = Approval::query()->whereIn('organizer_id', $ids)->where('status', Approval::PENDING)->count();

        return $reqs + self::unconfirmedLevels($ids)->count();
    }

    /**
     * Подросток не смог записаться ТОЛЬКО из-за неподтверждённого уровня: уведомляем организатора и помощников
     * (не чаще раза в 24 ч на пару организатор+игрок). Возвращает true, если уведомление ушло.
     */
    public function notifyLevelPending(User $teen, Event $event, ?EventOccurrence $occurrence = null): bool
    {
        $dir = ($event->direction ?? 'classic') === 'beach' ? 'beach' : 'classic';
        [$min, $max] = RatingRangeService::bounds($occurrence, $event, $dir);
        if (!self::isMinorAt($teen) || RatingRangeService::check($teen, $dir, $min, $max) !== RatingRangeService::PENDING) {
            return false;
        }
        // запоминаем попытку: подросток попадает в список «Подростки» организатора, даже если записи нет
        DB::table('organizer_minor_level_asks')->updateOrInsert(
            ['organizer_id' => (int) $event->organizer_id, 'user_id' => (int) $teen->id, 'direction' => $dir],
            ['event_id' => (int) $event->id, 'last_asked_at' => now(), 'updated_at' => now(), 'created_at' => now()]
        );
        $key = 'minor_level_pending:' . (int) $event->organizer_id . ':' . (int) $teen->id;
        if (!\Illuminate\Support\Facades\Cache::add($key, 1, now()->addHours(self::THROTTLE_HOURS))) {
            return false;
        }
        $svc = app(UserNotificationService::class);
        foreach (self::deciderIds((int) $event->organizer_id) as $uid) {
            try {
                $svc->createMinorLevelPendingNotification($uid, $teen, $event, $dir);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('minor_level_pending notification error: ' . $e->getMessage());
            }
        }

        return true;
    }

    /** Бейдж меню: то же число, кэш 60 с на пользователя; для не-организаторов — 0 без запросов. */
    public static function pendingCountCached(?User $actor): int
    {
        if (!$actor || !($actor->isOrganizer() || $actor->isAdmin() || $actor->isStaff())) {
            return 0;
        }

        return (int) \Illuminate\Support\Facades\Cache::remember('minors_pending:' . $actor->id, 60, fn () => self::pendingCount($actor));
    }

    // ───────────────────────── слияние учёток ─────────────────────────

    /** Сила статуса при слиянии: approved > pending > rejected > revoked. */
    private const RANK = [Approval::APPROVED => 4, Approval::PENDING => 3, Approval::REJECTED => 2, Approval::REVOKED => 1];

    public static function mergeUsers(int $primaryId, int $secondaryId): int
    {
        $moved = 0;
        // попытки записи: secondary → primary (дубликаты по организатору+направлению отбрасываем)
        foreach (DB::table('organizer_minor_level_asks')->where('user_id', $secondaryId)->get() as $ask) {
            $exists = DB::table('organizer_minor_level_asks')->where('organizer_id', $ask->organizer_id)
                ->where('user_id', $primaryId)->where('direction', $ask->direction)->exists();
            if ($exists) {
                DB::table('organizer_minor_level_asks')->where('id', $ask->id)->delete();
            } else {
                DB::table('organizer_minor_level_asks')->where('id', $ask->id)->update(['user_id' => $primaryId]);
            }
        }
        foreach (Approval::query()->where('user_id', $secondaryId)->get() as $sec) {
            $pri = Approval::query()->where('organizer_id', $sec->organizer_id)->where('user_id', $primaryId)->first();
            if (!$pri) {
                $sec->forceFill(['user_id' => $primaryId])->save();
            } else {
                if ((self::RANK[$sec->status] ?? 0) > (self::RANK[$pri->status] ?? 0)) {
                    $pri->forceFill([
                        'status' => $sec->status, 'decided_by' => $sec->decided_by, 'decided_at' => $sec->decided_at,
                        'requested_event_id' => $sec->requested_event_id, 'requested_direction' => $sec->requested_direction,
                    ])->save();
                }
                $sec->delete();
            }
            $moved++;
        }

        return $moved;
    }
}
