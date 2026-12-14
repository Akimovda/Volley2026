<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\EventRegistration;
use App\Models\EventTeamMember;
use App\Models\MinorLevelHold;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Подросток (младше 18) с НЕПОДТВЕРЖДЁННЫМ уровнем выше «Средний» (>3.49) записывается на мероприятие организатора:
 * запись встаёт «на подтверждении организатора» (место держится), организатору и помощникам уходит запрос
 * «Разрешить / Отклонить». Уровень при этом НЕ подтверждается. «Разрешить» действует на все мероприятия этого организатора
 * по этому направлению, пока уровень не подтверждён (повторно не спрашиваем). «Отклонить» снимает запись.
 * Нет решения — запись остаётся с пометкой, автоматически не снимается; напоминания за 24 ч и 3 ч до начала.
 * ПОСЛЕ мероприятия организатору приходит «Вы видели игру … Подтвердите или скорректируйте уровень» (+ одно напоминание через 3 дня).
 * Включается RATING (config rating.minor_hold_enabled / MINOR_LEVEL_HOLD_ENABLED).
 */
class MinorLevelHoldService
{
    public const REVIEW_REMIND_DAYS = 3;

    public static function enabled(): bool
    {
        return (bool) config('rating.minor_hold_enabled', false);
    }

    // ───────────────────────── захват записи ─────────────────────────

    public function onRegistration(EventRegistration $reg): void
    {
        try {
            if (!self::enabled() || $reg->is_cancelled || $reg->cancelled_at !== null || ($reg->status !== null && $reg->status !== 'confirmed')) {
                return;
            }
            $event = Event::query()->find($reg->event_id);
            $user = User::query()->find($reg->user_id);
            if (!$event || !$user) {
                return;
            }
            $this->capture($user, $event, $reg->occurrence_id ? (int) $reg->occurrence_id : null, ['registration_id' => (int) $reg->id]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function onRegistrationCancelled(EventRegistration $reg): void
    {
        MinorLevelHold::query()->where('registration_id', $reg->id)->where('status', MinorLevelHold::HELD)
            ->update(['status' => MinorLevelHold::WITHDRAWN, 'updated_at' => now()]);
    }

    public function onTeamMember(EventTeamMember $m): void
    {
        try {
            if (!self::enabled() || !in_array((string) $m->confirmation_status, ['confirmed', 'joined'], true)) {
                return;
            }
            $team = $m->team;
            $event = $team ? Event::query()->find($team->event_id) : null;
            $user = User::query()->find($m->user_id);
            if (!$event || !$user) {
                return;
            }
            $this->capture($user, $event, $team->occurrence_id ? (int) $team->occurrence_id : null, ['team_member_id' => (int) $m->id]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function onTeamMemberRemoved(EventTeamMember $m): void
    {
        MinorLevelHold::query()->where('team_member_id', $m->id)->where('status', MinorLevelHold::HELD)
            ->update(['status' => MinorLevelHold::WITHDRAWN, 'updated_at' => now()]);
    }

    /** Подростку с неподтверждённым уровнем >3.49 нужно решение организатора по направлению? */
    public static function needsHold(User $user, string $dir): bool
    {
        return MinorsAccessService::isMinorAt($user)
            && LevelScaleService::needsConfirmation($user, $dir)
            && !PlayerRatingService::isConfirmed($user, $dir);
    }

    private function capture(User $user, Event $event, ?int $occurrenceId, array $ref): ?MinorLevelHold
    {
        $dir = ($event->direction ?? 'classic') === 'beach' ? 'beach' : 'classic';
        $organizerId = (int) $event->organizer_id;
        if ($organizerId <= 0 || !self::needsHold($user, $dir)) {
            return null;
        }
        // организатор/помощник/админ записал игрока сам — решение уже принято
        $actor = auth()->user();
        if ($actor && (int) $actor->id !== (int) $user->id && MinorsAccessService::canDecide($actor, $organizerId)) {
            return null;
        }
        $q = MinorLevelHold::query();
        foreach ($ref as $k => $v) {
            $q->where($k, $v);
        }
        if ($q->whereIn('status', [MinorLevelHold::HELD, MinorLevelHold::ALLOWED, MinorLevelHold::AUTO])->exists()) {
            return null;
        }

        $permit = MinorLevelHold::query()->where('organizer_id', $organizerId)->where('user_id', $user->id)->where('direction', $dir)
            ->whereIn('status', [MinorLevelHold::ALLOWED, MinorLevelHold::AUTO])->exists();

        $occ = $occurrenceId ? EventOccurrence::query()->find($occurrenceId) : null;
        $hold = MinorLevelHold::query()->create($ref + [
            'organizer_id' => $organizerId,
            'user_id' => (int) $user->id,
            'direction' => $dir,
            'event_id' => (int) $event->id,
            'occurrence_id' => $occurrenceId,
            'status' => $permit ? MinorLevelHold::AUTO : MinorLevelHold::HELD,
            'starts_at' => $occ ? $occ->getRawOriginal('starts_at') : ($event->starts_at ?? null),
        ]);

        if (!$permit) {
            $this->notifyDeciders($hold, 'hold');
        }

        return $hold;
    }

    // ───────────────────────── решения ─────────────────────────

    public function allow(MinorLevelHold $hold, User $actor): void
    {
        $this->assertCanDecide($hold, $actor);
        MinorLevelHold::query()
            ->where('organizer_id', $hold->organizer_id)->where('user_id', $hold->user_id)->where('direction', $hold->direction)
            ->where('status', MinorLevelHold::HELD)
            ->update(['status' => MinorLevelHold::ALLOWED, 'decided_by' => $actor->id, 'decided_at' => now(), 'updated_at' => now()]);
        $this->notifyPlayer($hold->fresh(), 'allowed');
    }

    /** @throws DomainException если запись снять нельзя (капитан команды) */
    public function reject(MinorLevelHold $hold, User $actor): void
    {
        $this->assertCanDecide($hold, $actor);
        if (!$hold->isHeld()) {
            return;
        }
        DB::transaction(function () use ($hold, $actor) {
            if ($hold->registration_id) {
                $reg = EventRegistration::query()->find($hold->registration_id);
                if ($reg) {
                    if (!empty($reg->group_key)) {
                        try {
                            app(\App\Services\EventRegistrationGroupService::class)->leaveGroup((int) $reg->event_id, (int) $reg->user_id);
                        } catch (\Throwable $e) {
                            report($e);
                        }
                    }
                    $reg->delete(); // как «удалить участника» у организатора: освобождает место и запускает лист ожидания
                }
            } elseif ($hold->team_member_id) {
                $m = EventTeamMember::query()->find($hold->team_member_id);
                if ($m && $m->team) {
                    app(TournamentTeamService::class)->removeMember($m->team, (int) $m->id, $actor);
                }
            }
            $hold->forceFill(['status' => MinorLevelHold::REJECTED, 'decided_by' => $actor->id, 'decided_at' => now()])->save();
        });
        $this->notifyPlayer($hold->fresh(), 'rejected');
    }

    private function assertCanDecide(MinorLevelHold $hold, User $actor): void
    {
        if (!MinorsAccessService::canDecide($actor, (int) $hold->organizer_id)) {
            abort(403);
        }
    }

    // ───────────────────────── напоминания ─────────────────────────

    /** Запускается планировщиком: напоминания организатору за 24 ч и за 3 ч до начала (по записям без решения). */
    public function remind(?Carbon $now = null): int
    {
        if (!self::enabled()) {
            return 0;
        }
        $now = $now ?: now('UTC');
        $sent = 0;
        $rows = MinorLevelHold::query()->where('status', MinorLevelHold::HELD)->whereNotNull('starts_at')
            ->where('starts_at', '>', $now)->where('starts_at', '<=', $now->copy()->addHours(24))->get();
        foreach ($rows as $h) {
            if (!$this->stillRelevant($h)) {
                continue;
            }
            $left = $now->diffInMinutes(Carbon::parse($h->getRawOriginal('starts_at'), 'UTC'), false);
            if ($left <= 180 && $h->remind3_at === null) {
                $h->forceFill(['remind3_at' => $now, 'remind24_at' => $h->remind24_at ?: $now])->save();
                $this->notifyDeciders($h, 'remind3');
                $sent++;
            } elseif ($left > 180 && $h->remind24_at === null) {
                $h->forceFill(['remind24_at' => $now])->save();
                $this->notifyDeciders($h, 'remind24');
                $sent++;
            }
        }

        return $sent;
    }

    /** Запись ещё жива и уровень не подтверждён. */
    private function stillRelevant(MinorLevelHold $h): bool
    {
        if ($h->registration_id && !EventRegistration::query()->where('id', $h->registration_id)->where('is_cancelled', false)->whereNull('cancelled_at')->exists()) {
            return false;
        }
        if ($h->team_member_id && !EventTeamMember::query()->where('id', $h->team_member_id)->exists()) {
            return false;
        }
        $u = User::query()->find($h->user_id);

        return $u && !PlayerRatingService::isConfirmed($u, $h->direction);
    }

    // ───────────────────────── после мероприятия ─────────────────────────

    /**
     * Мероприятие завершено → организатору «Вы видели игру … Подтвердите или скорректируйте уровень» (один раз на пару
     * организатор+игрок+направление), через REVIEW_REMIND_DAYS дней — одно напоминание, если уровень всё ещё не подтверждён.
     */
    public function reviews(?Carbon $now = null): int
    {
        if (!self::enabled()) {
            return 0;
        }
        $now = $now ?: now('UTC');
        $sent = 0;

        $rows = MinorLevelHold::query()->whereIn('status', [MinorLevelHold::ALLOWED, MinorLevelHold::AUTO])
            ->whereNull('review_asked_at')->whereNotNull('starts_at')->where('starts_at', '<', $now)->get();
        foreach ($rows as $h) {
            if (!$this->eventFinished($h, $now) || !$this->stillRelevant($h)) {
                continue;
            }
            $asked = MinorLevelHold::query()->where('organizer_id', $h->organizer_id)->where('user_id', $h->user_id)
                ->where('direction', $h->direction)->whereNotNull('review_asked_at')->exists();
            if ($asked) {
                continue;
            }
            $h->forceFill(['review_asked_at' => $now])->save();
            $this->notifyDeciders($h, 'review');
            $sent++;
        }

        $again = MinorLevelHold::query()->whereNotNull('review_asked_at')->whereNull('review_reminded_at')->whereNull('review_done_at')
            ->where('review_asked_at', '<=', $now->copy()->subDays(self::REVIEW_REMIND_DAYS))->get();
        foreach ($again as $h) {
            $u = User::query()->find($h->user_id);
            if (!$u || PlayerRatingService::isConfirmed($u, $h->direction)) {
                $h->forceFill(['review_done_at' => $now])->save();
                continue;
            }
            $h->forceFill(['review_reminded_at' => $now])->save();
            $this->notifyDeciders($h, 'review_remind');
            $sent++;
        }

        return $sent;
    }

    private function eventFinished(MinorLevelHold $h, Carbon $now): bool
    {
        $occ = $h->occurrence_id ? EventOccurrence::query()->find($h->occurrence_id) : null;
        $start = Carbon::parse($h->getRawOriginal('starts_at'), 'UTC');
        $secs = (int) ($occ?->duration_sec ?: $h->event?->duration_sec ?: 7200);

        return $start->copy()->addSeconds($secs)->lte($now);
    }

    /** Организатор подтвердил/скорректировал уровень — запрос после мероприятия закрыт. */
    public static function markReviewDone(int $userId, string $direction): void
    {
        MinorLevelHold::query()->where('user_id', $userId)->where('direction', $direction)->whereNull('review_done_at')
            ->whereNotNull('review_asked_at')->update(['review_done_at' => now(), 'updated_at' => now()]);
    }

    // ───────────────────────── интерфейс ─────────────────────────

    /** id записей, ожидающих решения организатора (для пометки в списках). */
    public static function heldRegistrationIds(array $registrationIds): array
    {
        if (!$registrationIds) {
            return [];
        }

        return MinorLevelHold::query()->whereIn('registration_id', $registrationIds)->where('status', MinorLevelHold::HELD)
            ->pluck('registration_id')->map(fn ($v) => (int) $v)->all();
    }

    public static function heldTeamMemberIds(array $memberIds): array
    {
        if (!$memberIds) {
            return [];
        }

        return MinorLevelHold::query()->whereIn('team_member_id', $memberIds)->where('status', MinorLevelHold::HELD)
            ->pluck('team_member_id')->map(fn ($v) => (int) $v)->all();
    }

    /** Запись пользователя на мероприятие ждёт решения? */
    public static function isUserHeld(int $userId, int $eventId, ?int $occurrenceId = null): bool
    {
        $q = MinorLevelHold::query()->where('user_id', $userId)->where('event_id', $eventId)->where('status', MinorLevelHold::HELD);
        if ($occurrenceId) {
            $q->where(fn ($w) => $w->where('occurrence_id', $occurrenceId)->orWhereNull('occurrence_id'));
        }

        return $q->exists();
    }

    // ───────────────────────── уведомления ─────────────────────────

    private function vars(MinorLevelHold $h): array
    {
        $u = User::query()->find($h->user_id);
        $event = $h->event ?: Event::query()->find($h->event_id);
        $occ = $h->occurrence_id ? EventOccurrence::query()->find($h->occurrence_id) : null;
        $d = $h->direction === 'beach' ? 'beach' : 'classic';
        $age = $u ? (MinorsAccessService::ageAt($u) ?? 0) : 0;
        $lvl = $u ? (int) ($u->{$d . '_level'} ?? 0) : 0;
        $levelText = $lvl ? level_name($lvl, level_terminology_scope_for_user($u)) : '—';
        $r = $u ? level_rating_text($u, $d, false) : '';
        if ($r !== '') {
            $levelText .= ' · ' . $r;
        }
        $when = '';
        try {
            $s = $occ?->starts_at_local;
            $when = $s ? $s->format('d.m H:i') : '';
        } catch (\Throwable $e) {
        }

        return [
            'name' => $u ? (trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) ?: ($u->name ?? ('#' . $u->id))) : '—',
            'age' => trans_choice('levelscheme.minor_age', $age, ['n' => $age], 'ru'),
            'level' => $levelText,
            'title' => (string) ($event->title ?? ('#' . $h->event_id)),
            'when' => $when,
            'dir' => __('levelscheme.dir_' . $d . '_short', [], 'ru'),
        ];
    }

    /** @param 'hold'|'remind24'|'remind3'|'review'|'review_remind' $kind */
    private function notifyDeciders(MinorLevelHold $h, string $kind): void
    {
        $v = $this->vars($h);
        $svc = app(UserNotificationService::class);
        $type = $kind === 'hold' ? 'minor_hold_request' : (str_starts_with($kind, 'review') ? 'minor_level_review' : 'minor_hold_reminder');
        $url = route('org.minors') . ($kind === 'hold' || str_starts_with($kind, 'remind') ? '#holds' : '#levels');
        foreach (MinorsAccessService::deciderIds((int) $h->organizer_id) as $uid) {
            try {
                $svc->create(
                    userId: $uid,
                    type: $type,
                    title: __('levelscheme.mh_' . $kind . '_title', $v, 'ru'),
                    body: __('levelscheme.mh_' . $kind . '_body', $v, 'ru'),
                    payload: [
                        'event_id' => (int) $h->event_id,
                        'user_id' => (int) $h->user_id,
                        'hold_id' => (int) $h->id,
                        'button_text' => __('levelscheme.mh_' . $kind . '_button', [], 'ru'),
                        'button_url' => $url,
                    ],
                    channels: ['in_app', 'telegram', 'vk', 'max']
                );
            } catch (\Throwable $e) {
                Log::warning('minor hold notification error: ' . $e->getMessage());
            }
        }
    }

    /** @param 'allowed'|'rejected' $kind */
    private function notifyPlayer(?MinorLevelHold $h, string $kind): void
    {
        if (!$h) {
            return;
        }
        $v = $this->vars($h);
        $payload = ['event_id' => (int) $h->event_id, 'hold_id' => (int) $h->id];
        if ($kind === 'rejected') {
            $payload['button_text'] = __('levelscheme.mh_rejected_button', [], 'ru');
            $payload['button_url'] = url('/events') . '?direction=' . $h->direction;
        } else {
            $payload['button_text'] = __('levelscheme.mh_allowed_button', [], 'ru');
            $payload['button_url'] = route('events.show', ['event' => (int) $h->event_id]);
        }
        try {
            app(UserNotificationService::class)->create(
                userId: (int) $h->user_id,
                type: 'minor_hold_' . $kind,
                title: __('levelscheme.mh_' . $kind . '_title', $v, 'ru'),
                body: __('levelscheme.mh_' . $kind . '_body', $v, 'ru'),
                payload: $payload,
                channels: ['in_app', 'telegram', 'vk', 'max', 'push']
            );
        } catch (\Throwable $e) {
            Log::warning('minor hold player notification error: ' . $e->getMessage());
        }
    }
}
