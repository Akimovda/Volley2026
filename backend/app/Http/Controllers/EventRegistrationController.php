<?php
// app/Http/Controllers/EventRegistrationController.php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\EventRegistration;
use App\Models\User;
use App\Services\EventCancellationGuard;
use App\Services\EventRegistrationGuard;
use App\Services\EventRegistrationGroupService;
use App\Services\EventRoleSlotService;
use App\Services\UserNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use App\Services\PaymentService;
use App\Services\PlayerFollowService;
use App\Services\SubscriptionService;
use App\Services\CouponService;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Coupon;
use Illuminate\Support\Facades\Schema;

class EventRegistrationController extends Controller
{
    public function __construct(
        private UserNotificationService $userNotificationService,
        private EventRegistrationGroupService $groupService
    ) {}

    /**
     * Legacy: POST /events/{event}/join
     * Чтобы не ломать старые кнопки — записываем в "первый occurrence" события.
     */
    public function store(Request $request, Event $event)
    {
        $occId = (int) ($request->query('occurrence', 0) ?: $request->input('occurrence_id', 0));

        $occ = null;

        if ($occId > 0 && \App\Support\SchemaCache::hasTable('event_occurrences')) {
            $occ = EventOccurrence::query()
                ->where('id', $occId)
                ->where('event_id', (int) $event->id)
                ->first();
        }

        if (!$occ) {
            $occ = $this->getOrCreateFirstOccurrenceForEvent($event);
        }

        if (!$occ) {
            return redirect()
                ->route('events.show', ['event' => (int) $event->id])
                ->with('error', __('Не удалось найти occurrence для события.'));
        }

        return $this->storeOccurrence($request, $occ);
    }
    private function dispatchAnnounceUpdate(EventOccurrence $occurrence): void
    {
        $hasChannels = \Illuminate\Support\Facades\DB::table('event_notification_channels')
            ->where('event_id', (int) $occurrence->event_id)
            ->exists();
    
        if (!$hasChannels) {
            return;
        }
    
        \App\Jobs\RefreshOccurrenceAnnouncementJob::dispatch((int) $occurrence->id)
            ->onQueue('default')
            ->afterCommit();
    }
    /**
     * Legacy: DELETE /events/{event}/leave
     * Отписка от "первого occurrence".
     */
    public function destroy(Request $request, Event $event)
    {
        $occId = (int) ($request->query('occurrence', 0) ?: $request->input('occurrence_id', 0));

        $occ = null;

        if ($occId > 0 && \App\Support\SchemaCache::hasTable('event_occurrences')) {
            $occ = EventOccurrence::query()
                ->where('id', $occId)
                ->where('event_id', (int) $event->id)
                ->first();
        }

        if (!$occ) {
            $occ = $this->getOrCreateFirstOccurrenceForEvent($event);
        }

        if (!$occ) {
            return redirect()
                ->route('events.show', ['event' => (int) $event->id])
                ->with('error', __('Не удалось найти occurrence для события.'));
        }

        return $this->destroyOccurrence($request, $occ);
    }

    /**
     * NEW: POST /occurrences/{occurrence}/join
     */
    public function storeOccurrence(Request $request, EventOccurrence $occurrence)
    {
        $user = $request->user();
        if (!$user) {
            return redirect()->route('login');
        }

        $event = $occurrence->event;

        // Проверка незаполненных полей профиля до вызова Guard
        $missingFields = $user->getMissingFieldsForEvent($event, $occurrence);
        if (!empty($missingFields)) {
            $returnTo = route('events.show', ['event' => (int) $event->id, 'occurrence' => (int) $occurrence->id]);
            $profileUrl = route('profile.complete') . '?' . http_build_query([
                'missing'   => implode(',', $missingFields),
                'return_to' => $returnTo,
            ]);
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'ok'       => false,
                    'message'  => __('Для записи на мероприятие необходимо заполнить данные в профиле.'),
                    'redirect' => $profileUrl,
                ], 422);
            }
            return redirect($profileUrl);
        }

        $result = app(EventRegistrationGuard::class)->check(
            $user,
            $occurrence,
            ['position' => $request->input('position')]
        );

        if (!$result->allowed) {
            // Подросток на взрослом мероприятии (minors_policy='approval'): создаём/обновляем запрос организатору
            // (повторное уведомление — не чаще раза в 24 ч) и отвечаем подростку без «ошибки записи».
            $minorGate = $result->meta['minor_gate'] ?? null;
            if ($user && in_array($minorGate, [\App\Services\MinorsAccessService::REQUEST_NEEDED, \App\Services\MinorsAccessService::PENDING], true)) {
                $minor = app(\App\Services\MinorsAccessService::class)->evaluate($user, $event, $occurrence, true);
                $minorMsg = (string) ($minor['message'] ?? implode(' ', $result->errors));
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['ok' => false, 'message' => $minorMsg, 'minor_gate' => $minor['status']], 422);
                }
                return redirect()
                    ->route('events.show', ['event' => (int) $event->id, 'occurrence' => (int) $occurrence->id])
                    ->with('status', $minorMsg);
            }

            // Подросток, которого не пустил только неподтверждённый уровень: сообщаем организатору (не чаще раза в 24 ч)
            if ($user) {
                try {
                    app(\App\Services\MinorsAccessService::class)->notifyLevelPending($user, $event, $occurrence);
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            // Незаполненный профиль — редирект на страницу заполнения
            if ($result->meta['profile_required'] ?? false) {
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json([
                        'ok'       => false,
                        'message'  => __('Для записи на это мероприятие необходимо заполнить личные данные.'),
                        'redirect' => route('profile.complete'),
                    ], 422);
                }
                return redirect()->route('profile.complete')
                    ->with('warning', __('Для записи на «:title» необходимо заполнить личные данные.', ['title' => $event->title ?? __('мероприятие')]));
            }

            // Уведомляем пользователя об ошибке записи (inApp + мессенджеры)
            if ($user) {
                $eventTitle = (string)($occurrence->event->title ?? ('#' . $occurrence->event_id));
                $reason = implode(' ', $result->errors);
                try {
                    $this->userNotificationService->createRegistrationFailedNotification(
                        userId: (int)$user->id,
                        eventId: (int)$occurrence->event_id,
                        occurrenceId: (int)$occurrence->id,
                        eventTitle: $eventTitle,
                        reason: $reason
                    );
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('registration_failed notification error: ' . $e->getMessage());
                }
            }

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['ok' => false, 'message' => implode(' ', $result->errors)], 422);
            }

            return redirect()
                ->route('events.show', [
                    'event' => (int) $event->id,
                    'occurrence' => (int) $occurrence->id,
                ])
                ->with('error', implode(' ', $result->errors));
        }

        // Нельзя записаться в состав если уже в листе ожидания
        $inWaitlist = \App\Models\OccurrenceWaitlist::where('occurrence_id', $occurrence->id)
            ->where('user_id', $user->id)
            ->exists();
        if ($inWaitlist) {
            $msg = 'Вы уже в листе ожидания. Сначала покиньте резерв, чтобы записаться в состав.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }
            return redirect()->route('events.show', ['event' => (int)$event->id, 'occurrence' => (int)$occurrence->id])
                ->with('error', $msg);
        }

        $position       = $request->input('position');
        $subscriptionId = $request->input('subscription_id');

        // Организатор предлагает несколько способов оплаты: игрок обязан выбрать один из них
        // (способ мероприятия на время этого запроса подменяется выбранным, в БД не сохраняется).
        if ($event->is_paid && (int) $event->price_minor > 0 && !$subscriptionId && (int) $user->id !== (int) $event->organizer_id) {
            $offered = \App\Models\PaymentSetting::offeredFor((int) $event->organizer_id);
            if ($offered) {
                $chosen = (string) $request->input('payment_method');
                if (!in_array($chosen, $offered, true)) {
                    $msg = 'Выберите способ оплаты.';
                    if ($request->ajax() || $request->wantsJson()) {
                        return response()->json(['ok' => false, 'message' => $msg], 422);
                    }
                    return redirect()->route('events.show', ['event' => (int) $event->id, 'occurrence' => (int) $occurrence->id])->with('error', $msg);
                }
                $event->payment_method = $chosen;
            }
        }
        $couponCode     = $request->input('coupon_code');

        try {
            $response = $this->persistRegistration($user, $occurrence, $position, $subscriptionId, $couponCode);
            // Статистика приглашений: приглашённый записался
            try {
                \App\Services\InviteAdmissionService::auditRegistration($user, $occurrence);
            } catch (\Throwable $e) {
                report($e);
            }
            try {
                DB::table('event_invites')->where('occurrence_id', $occurrence->id)->where('to_user_id', $user->id)->where('status', 'sent')
                    ->update(['status' => 'registered', 'registered_at' => now(), 'updated_at' => now()]);
            } catch (\Throwable $e) {
                report($e);
            }
            // Авто увеличение кворума — после коммита записи (safe: ошибка не ломает запись)
            app(\App\Services\AutoQuorumService::class)->safeMaybeExpand($occurrence);

            return $response;
        } catch (\Exception $e) {
            $isNoSlots = in_array($e->getMessage(), [
                'Свободных мест на этой позиции больше нет.',
                'Все места для запасных игроков заняты.',
            ]);
            $friendlyMsg = $isNoSlots
                ? 'Ой, вы не успели занять место 🐌, кто-то был быстрее Вас!'
                : $e->getMessage();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'ok'       => false,
                    'message'  => $friendlyMsg,
                    'no_slots' => $isNoSlots,
                ], 422);
            }

            return redirect()->route('events.show', [
                'event'      => (int) $event->id,
                'occurrence' => (int) $occurrence->id,
            ])->with('error', $friendlyMsg);
        }
    }

    /** Строка «Подключите MAX или Telegram» после записи: не чаще раза в 7 дней, только без подключённого канала. */
    private function notifyLineHtml(): ?string
    {
        try {
            $u = auth()->user();
            if ($u && app(\App\Services\NotifyPromptService::class)->consumeLine($u)) {
                return view('notify.line')->render() . view('notify._script')->render() . view('notify._styles')->render();
            }
        } catch (\Throwable $e) {
            \Log::warning('notify line failed: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * NEW: DELETE /occurrences/{occurrence}/leave
     */
    public function destroyOccurrence(Request $request, EventOccurrence $occurrence)
    {
        $user = $request->user();
        if (!$user) {
            return redirect()->route('login');
        }

        $occurrence->load('event');
        $event = $occurrence->event;

        if (!$event) {
            return redirect()->route('events.index')
                ->with('error', __('Событие не найдено.'));
        }

        $guard = app(EventCancellationGuard::class);
        $result = $guard->check($user, $occurrence);

        if (!$result->allowed) {
            return redirect()
                ->route('events.show', [
                    'event'      => (int) $event->id,
                    'occurrence' => (int) $occurrence->id,
                ])
                ->with('error', implode(' ', $result->errors));
        }

        return $this->persistCancellation($user, $occurrence);
    }

    private function persistRegistration(
        User $user,
        EventOccurrence $occurrence,
        ?string $position = null,
        ?int $subscriptionId = null,
        ?string $couponCode = null
    ) {
        $created = false;

        DB::transaction(function () use ($user, $occurrence, $position, $subscriptionId, $couponCode, &$created) {
            $roleKey = $position ? (crc32($position) & 0x7fffffff) : 0;

            DB::select(
                'SELECT pg_advisory_xact_lock(?, ?)',
                [$occurrence->id, $roleKey]
            );

            $existing = EventRegistration::query()
                ->where('user_id', $user->id)
                ->where('occurrence_id', $occurrence->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (\App\Support\SchemaCache::hasColumn('event_registrations', 'status')) {
                    $existing->status = 'confirmed';
                }

                if (\App\Support\SchemaCache::hasColumn('event_registrations', 'is_cancelled')) {
                    $existing->is_cancelled = false;
                }

                if (\App\Support\SchemaCache::hasColumn('event_registrations', 'cancelled_at')) {
                    $existing->cancelled_at = null;
                }

                if (\App\Support\SchemaCache::hasColumn('event_registrations', 'position')) {
                    $existing->position = $position ?: null;
                }

                // Сбрасываем payment_status чтобы пересоздать платёж
                $existing->payment_status = null;
                $existing->payment_id = null;
                $existing->payment_expires_at = null;

                // Сбрасываем маркеры авто-записи (премиум/абонемент/купон) от предыдущей
                // жизни этой строки — иначе просроченный premium_auto_confirm_deadline_at
                // (или payment_status='subscription' + confirmed_at=null) от старой,
                // уже отменённой авто-записи тут же попадёт под premium:expire-auto-bookings /
                // AutoUnconfirmBookingJob и снова выпишет игрока, который только что записался сам.
                $existing->forceFill(EventRegistration::autoBookingResetAttributes());

                $existing->save();
                $created = true;

                // Абонемент / купон / оплата — та же логика, что и при создании новой строки
                // (иначе игрок, реактивирующий старую отменённую запись с выбором оплаты
                // абонементом/купоном, молча получал бы платёж на полную цену вместо
                // списания визита/применения скидки).
                $this->applySubscriptionCouponOrPayment($existing, $occurrence, $user, $subscriptionId, $couponCode);

                return;
            }

            if ($position) {
                if ($position === 'reserve') {
                    $occurrence->event->loadMissing('gameSettings');
                    $reserveMax = (int) ($occurrence->event->gameSettings?->reserve_players_max ?? 0);
                    if ($reserveMax <= 0) {
                        throw new \Exception('Запись запасных игроков не предусмотрена.');
                    }
                    $reserveCount = \DB::table('event_registrations')
                        ->where('occurrence_id', $occurrence->id)
                        ->where('position', 'reserve')
                        ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                        ->whereRaw("(status IS NULL OR status != 'cancelled')")
                        ->whereNull('cancelled_at')
                        ->count();
                    if ($reserveCount >= $reserveMax) {
                        throw new \Exception('Все места для запасных игроков заняты.');
                    }
                } else {
                    $slotService = app(EventRoleSlotService::class);
                    $ok = $slotService->tryTakeSlot($occurrence->event, $position, $occurrence->id);
                    if (!$ok) {
                        throw new \Exception('Свободных мест на этой позиции больше нет.');
                    }
                }
            } elseif ($occurrence->event->registersByBeachRoles() || app(EventRoleSlotService::class)->requiresPositionChoice($occurrence->event)) {
                // Пляжка «По амплуа» и любое событие с несколькими ролями-слотами (классика по амплуа):
                // без выбранной позиции слоты не посчитать — нужно выбрать амплуа.
                // Раньше классика пропускала пустую позицию: запись с position=NULL не занимала ни одного
                // ролевого слота, и следом проходила запись на «свободный» слот — перебор состава (13 из 12).
                // Веб-форма классики всегда шлёт позицию (модалка выбора), так что это закрывает прямые запросы/API.
                // Текст по факту: пара «По амплуа» — Блокирующий/Защитник; иначе перечисляем реальные позиции события
                $__roles = app(EventRoleSlotService::class)->mainRoles($occurrence->event);
                throw new \Exception(
                    $occurrence->event->registersByBeachRoles() || empty($__roles)
                        ? 'Выберите амплуа: Блокирующий или Защитник.'
                        : 'Выберите позицию: ' . implode(', ', array_map(fn ($r) => position_name($r), $__roles)) . '.'
                );
            } elseif ((string) ($occurrence->event->direction ?? 'classic') === 'beach') {
                // Defensive: реальная веб-форма для пляжки всегда шлёт position='player'
                // (у пляжки есть event_role_slots.role=player, и она идёт в ветку выше через
                // tryTakeSlot() под тем же advisory lock). Этот блок — страховка на случай,
                // если какой-то другой вызывающий код (API/мобильное приложение) отправит
                // join без position вообще. Живой COUNT под уже взятым advisory lock (roleKey=0
                // для пустой позиции — та же формула, что и в waitlist autoBookNext).
                $occurrence->event->loadMissing('gameSettings');
                // ёмкость даты (авто увеличение кворума, OccurrenceLimitService::maxPlayers)
                $maxPlayers = app(\App\Services\OccurrenceLimitService::class)->maxPlayers($occurrence);
                if ($maxPlayers > 0) {
                    $registered = \DB::table('event_registrations')
                        ->where('occurrence_id', $occurrence->id)
                        ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                        ->whereRaw("(status IS NULL OR status != 'cancelled')")
                        ->count();
                    if ($registered >= $maxPlayers) {
                        throw new \Exception('Свободных мест на этой позиции больше нет.');
                    }
                }
            }

            $created = true;

            $reg = new EventRegistration();
            $reg->user_id = $user->id;

            if (\App\Support\SchemaCache::hasColumn('event_registrations', 'event_id')) {
                $reg->event_id = $occurrence->event_id;
            }

            if (\App\Support\SchemaCache::hasColumn('event_registrations', 'occurrence_id')) {
                $reg->occurrence_id = $occurrence->id;
            }

            if (\App\Support\SchemaCache::hasColumn('event_registrations', 'status')) {
                $reg->status = 'confirmed';
            }

            if (\App\Support\SchemaCache::hasColumn('event_registrations', 'is_cancelled')) {
                $reg->is_cancelled = false;
            }

            if (\App\Support\SchemaCache::hasColumn('event_registrations', 'position')) {
                $reg->position = $position ?: null;
            }

            $reg->save();

            $this->applySubscriptionCouponOrPayment($reg, $occurrence, $user, $subscriptionId, $couponCode);
        });

        // Если есть свободные запасные места и кто-то в листе ожидания — авто-записываем в reserve.
        // Триггер нужен при новой регистрации (а не только при отмене), т.к. reserve-слоты
        // изначально пусты и onSpotFreed для них никогда не срабатывал.
        $isIndividualTournament = (string)($occurrence->event->format ?? '') === 'tournament'
            && Event::isIndividualRegistrationMode($occurrence->event->registration_mode ?? null);
        if ($created && ((string)($occurrence->event->format ?? '') !== 'tournament' || $isIndividualTournament)) {
            $reserveMax = (int)($occurrence->event->gameSettings?->reserve_players_max ?? 0);
            if ($reserveMax > 0) {
                $reserveTaken = \DB::table('event_registrations')
                    ->where('occurrence_id', $occurrence->id)
                    ->where('position', 'reserve')
                    ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                    ->whereNull('cancelled_at')
                    ->count();
                $hasWaitlist = \DB::table('occurrence_waitlist')
                    ->where('occurrence_id', $occurrence->id)
                    ->exists();
                if ($reserveTaken < $reserveMax && $hasWaitlist) {
                    app(\App\Services\WaitlistService::class)->autoBookNext($occurrence, 'reserve');
                }
            }
        }

        event(new \App\Events\PlayerJoinedOccurrence(
            $occurrence->id,
            $user->name,
            $position ?? 'player'
        ));

        if ($created) {
            $eventTitle = (string) ($occurrence->event->title ?? ('#' . $occurrence->event_id));

            $this->userNotificationService->createRegistrationCreatedNotification(
                userId: (int) $user->id,
                eventId: (int) $occurrence->event_id,
                occurrenceId: (int) $occurrence->id,
                eventTitle: $eventTitle
            );
        }
        $this->dispatchAnnounceUpdate($occurrence);

        \App\Jobs\NotifyOrganizerRegistrationJob::dispatch(
            (int) $occurrence->id,
            (int) $user->id,
            'registered'
        )->onQueue('default')->afterCommit();

        // Уведомляем друзей пользователя о его записи
        if ($created) {
            // Подписчикам (Premium) уходит «⭐ Подписка…» — им «знакомый записался» не дублируем
            $followersNotified = [];
            try {
                $followersNotified = app(PlayerFollowService::class)->notifyFollowers($user, $occurrence);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('follow notification error: ' . $e->getMessage());
            }

            try {
                $friends = \App\Models\Friendship::where('friend_id', $user->id)
                    ->whereNotIn('user_id', $followersNotified)
                    ->pluck('user_id');

                foreach ($friends as $friendUserId) {
                    $this->userNotificationService->createFriendJoinedNotification(
                        userId: (int)$friendUserId,
                        friendId: (int)$user->id,
                        friendName: $user->name,
                        eventId: (int)$occurrence->event_id,
                        occurrenceId: (int)$occurrence->id,
                        eventTitle: $eventTitle ?? ('#' . $occurrence->event_id)
                    );
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('friend_joined notification error: ' . $e->getMessage());
            }
        }

        // Редирект для платных мероприятий
        $eventModel = $occurrence->event;
        if ($eventModel && $eventModel->is_paid && $eventModel->payment_method === 'yoomoney') {
            $payment = Payment::where('user_id', $user->id)
                ->where('occurrence_id', $occurrence->id)
                ->where('status', 'pending')
                ->latest()
                ->first();

            if ($payment) {
                return redirect()->route('events.show', [
                    'event' => (int) $occurrence->event_id,
                    'occurrence' => (int) $occurrence->id,
                ])->with('payment_pending', $payment->id)
                  ->with('status', __('⏳ Место зарезервировано! Оплатите в течение :min мин.', ['min' => $eventModel->payment_hold_minutes ?? 15]));
            }
        }

        // Определяем платёжный статус
        $payment = null;
        $paymentStatus = null;
        $paymentLink = null;
        $paymentExpiresAt = null;

        if ($eventModel && $eventModel->is_paid) {
            $payment = Payment::where('user_id', $user->id)
                ->where('occurrence_id', $occurrence->id)
                ->whereIn('status', ['pending', 'paid'])
                ->latest()->first();

            if ($payment) {
                $paymentStatus = $payment->status === 'paid' ? 'paid'
                    : ($payment->method === 'yoomoney' ? 'yoomoney_pending'
                    : (in_array($payment->method, ['tbank_link', 'sber_link']) ? 'link_pending' : null));
                // Берём ссылку из payment_settings организатора
                $paymentLink = null;
                $ps = \Illuminate\Support\Facades\DB::table('payment_settings')
                    ->where('organizer_id', $eventModel->organizer_id)
                    ->first();
                if ($ps) {
                    if ($payment->method === 'tbank_link') {
                        $paymentLink = $ps->tbank_link ?? null;
                    } elseif ($payment->method === 'sber_link') {
                        $paymentLink = $ps->sber_link ?? null;
                    }
                }
                $paymentExpiresAt = $payment->expires_at?->format('H:i') ?? null;
            }
        }

        // AJAX-ответ
        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'ok'               => true,
                'message'          => $eventModel?->is_paid
                    ? (in_array($eventModel->payment_method, ['tbank_link', 'sber_link'])
                        ? '✅ Записались! Переведите оплату и нажмите «Я оплатил».'
                        : ($eventModel->payment_method === 'yoomoney'
                            ? __('⏳ Место зарезервировано! Оплатите в течение :min мин.', ['min' => $eventModel->payment_hold_minutes ?? 15])
                            : 'Записались ✅'))
                    : 'Записались ✅',
                'payment_status'   => $paymentStatus,
                'payment_id'       => $payment?->id,
                'payment_link'     => $paymentLink,
                'payment_expires_at' => $paymentExpiresAt,
                'yoomoney_url'     => $payment?->yoomoney_confirmation_url,
                'user_confirmed'   => $payment?->user_confirmed ?? false,
                'amount'           => $payment ? number_format($payment->amount_minor / 100, 2) : null,
                'notify_line_html' => $this->notifyLineHtml(),
            ]);
        }

        if ($eventModel && $eventModel->is_paid && in_array($eventModel->payment_method, ['tbank_link', 'sber_link'])) {
            return redirect()->route('events.show', [
                'event' => (int) $occurrence->event_id,
                'occurrence' => (int) $occurrence->id,
            ])->with('status', __('✅ Записались! Переведите оплату и нажмите «Я оплатил».'));
        }

        return redirect()->route('events.show', [
            'event' => (int) $occurrence->event_id,
            'occurrence' => (int) $occurrence->id,
        ])->with('status', __('Записались ✅'));
    }

    /**
     * Применяет абонемент/купон/обычную оплату к уже сохранённой регистрации —
     * общая логика и для новой строки, и для реактивации старой отменённой.
     */
    private function applySubscriptionCouponOrPayment(
        EventRegistration $reg,
        EventOccurrence $occurrence,
        User $user,
        ?int $subscriptionId,
        ?string $couponCode
    ): void {
        $event = $occurrence->event;

        // Приоритет 1: Абонемент
        if ($subscriptionId) {
            $subscription = Subscription::where('id', $subscriptionId)
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->first();

            if ($subscription && $subscription->isUsableForEvent($occurrence->event_id)) {
                $subService = app(SubscriptionService::class);
                $usage = $subService->useVisit($subscription, $occurrence, $reg->id);
                $reg->subscription_id       = $subscription->id;
                $reg->subscription_usage_id = $usage->id;
                $reg->payment_status        = 'subscription';
                $reg->save();
            }
        }
        // Приоритет 2: Купон
        elseif ($couponCode) {
            $coupon = app(CouponService::class)->findByCode($couponCode);
            if ($coupon && $coupon->user_id === $user->id && $coupon->isUsableForEvent($occurrence->event_id)) {
                $discountPct = app(CouponService::class)->apply($coupon, $occurrence, $reg->id);
                $reg->coupon_id           = $coupon->id;
                $reg->coupon_discount_pct = $discountPct;

                // Применяем скидку к оплате если мероприятие платное
                if ($event && $event->is_paid && $event->price_minor > 0) {
                    $discountedPrice = (int)round($event->price_minor * (1 - $discountPct / 100));
                    $paymentService = app(PaymentService::class);
                    $payment = $paymentService->createForRegistration($reg, $event, $occurrence, $discountedPrice);
                    $reg->payment_id = $payment->id;
                    $reg->payment_status = in_array($event->payment_method, ['tbank_link', 'sber_link']) ? 'link_pending' : 'pending';
                }
                $reg->save();
            }
        }
        // Приоритет 3: Обычная оплата
        elseif ($event && $event->is_paid && $event->price_minor > 0) {
            $paymentService = app(PaymentService::class);
            $payment = $paymentService->createForRegistration($reg, $event, $occurrence);

            if ($event->payment_method === 'yoomoney') {
                $reg->payment_status     = 'pending';
                $reg->payment_id         = $payment->id;
                $reg->payment_expires_at = $payment->expires_at;
                $reg->save();
            } elseif (in_array($event->payment_method, ['tbank_link', 'sber_link'])) {
                $reg->payment_status = 'link_pending';
                $reg->payment_id     = $payment->id;
                $reg->save();
            } else {
                $reg->payment_status = 'free';
                $reg->save();
            }
        }
    }

    private function persistCancellation(User $user, EventOccurrence $occurrence)
    {
        $event = $occurrence->event;

        $target = function (string $flashKey, string $flashMsg) use ($event, $occurrence) {
            return redirect()->route('events.show', [
                'event' => (int) $event->id,
                'occurrence' => (int) $occurrence->id,
            ])->with($flashKey, $flashMsg);
        };

        DB::beginTransaction();

        try {
            DB::select(
                'SELECT pg_advisory_xact_lock(?)',
                [(int) $occurrence->event_id]
            );

            $reg = EventRegistration::query()
                ->where('user_id', (int) $user->id)
                ->where('occurrence_id', (int) $occurrence->id)
                ->lockForUpdate()
                ->first();

            if (!$reg) {
                DB::commit();
                return $target('status', 'Вы не были записаны.');
            }

            if (\App\Support\SchemaCache::hasColumn('event_registrations', 'group_key') && !empty($reg->group_key)) {
                $this->groupService->leaveGroup(
                    (int) $occurrence->event_id,
                    (int) $user->id
                );

                $reg->refresh();
            }

            if (\App\Support\SchemaCache::hasColumn('event_registrations', 'status')) {
                $reg->status = 'cancelled';
            }

            if (\App\Support\SchemaCache::hasColumn('event_registrations', 'is_cancelled')) {
                $reg->is_cancelled = true;
            }

            if (\App\Support\SchemaCache::hasColumn('event_registrations', 'cancelled_at')) {
                $reg->cancelled_at = now();
            }

            // Сбрасываем платёж при отмене брони
            if (!empty($reg->payment_id)) {
                $existingPayment = \App\Models\Payment::find($reg->payment_id);
                if ($existingPayment) {
                    if ($existingPayment->status === 'paid') {
                        // Оплачено — возврат на виртуальный кошелёк
                        $refundAmount = app(\App\Services\PaymentService::class)
                            ->calculateRefundAmount($existingPayment, $event);
                        if ($refundAmount > 0) {
                            app(\App\Services\PaymentService::class)
                                ->refund($existingPayment, 'registration_cancelled', $refundAmount);
                        } else {
                            $existingPayment->update(['status' => 'cancelled', 'refund_reason' => 'registration_cancelled']);
                        }
                    } else {
                        // Ещё не оплачено — просто отменяем
                        $existingPayment->update(['status' => 'cancelled', 'refund_reason' => 'registration_cancelled']);
                    }
                }
            }

            // event_registrations.payment_id не заполняется для наличных (createForRegistration
            // пишет его через update() с полями вне $fillable — тихо игнорируется), поэтому блок
            // выше для cash-платежей не срабатывает. Гасим их отдельно по registration_id —
            // без этого отменённая регистрация оставляла pending cash-платёж висеть навсегда,
            // и его позже подхватывали payments:process-unattended-cash/ban-unpaid-cash.
            \App\Models\Payment::where('registration_id', $reg->id)
                ->where('status', 'pending')
                ->update(['status' => 'cancelled', 'refund_reason' => 'registration_cancelled']);

            $reg->payment_status    = null;
            $reg->payment_id        = null;
            $reg->payment_expires_at = null;

            $reg->save();

            if (\App\Support\SchemaCache::hasTable('event_registration_logs')) {
                DB::table('event_registration_logs')->insert([
                    'registration_id' => $reg->id,
                    'event_id'        => (int) $occurrence->event_id,
                    'occurrence_id'   => (int) $occurrence->id,
                    'user_id'         => (int) $user->id,
                    'actor_id'        => (int) $user->id,
                    'action'          => 'cancelled_self',
                    'created_at'      => now(),
                ]);
            }

            DB::commit();

            $eventTitle = (string) ($event->title ?? ('#' . $occurrence->event_id));

            $this->userNotificationService->createRegistrationCancelledNotification(
                userId: (int) $user->id,
                eventId: (int) $occurrence->event_id,
                occurrenceId: (int) $occurrence->id,
                eventTitle: $eventTitle
            );
            $this->dispatchAnnounceUpdate($occurrence);

            \App\Jobs\NotifyOrganizerRegistrationJob::dispatch(
                (int) $occurrence->id,
                (int) $user->id,
                'cancelled'
            )->onQueue('default')->afterCommit();

            return $target('status', 'Запись отменена ✅');
        } catch (\Throwable $e) {
            DB::rollBack();
            return $target('error', 'Ошибка отмены: ' . $e->getMessage());
        }
    }

    private function getOrCreateFirstOccurrenceForEvent(Event $event): ?EventOccurrence
    {
        if (!\App\Support\SchemaCache::hasTable('event_occurrences')) {
            return null;
        }

        $occ = EventOccurrence::query()
            ->where('event_id', (int) $event->id)
            ->orderBy('starts_at', 'asc')
            ->first();

        if ($occ) {
            return $occ;
        }

        if (!$event->starts_at) {
            return null;
        }

        $startUtc = Carbon::parse($event->starts_at, 'UTC');
        $uniq = "event:{$event->id}:{$startUtc->format('YmdHis')}";

        return EventOccurrence::query()->updateOrCreate(
            ['uniq_key' => $uniq],
            [
                'event_id' => (int) $event->id,
                'starts_at' => $startUtc,
                'ends_at' => $event->ends_at ? Carbon::parse($event->ends_at, 'UTC') : null,
                'timezone' => $event->timezone ?: 'UTC',
                'cancel_self_until' => $event->cancel_self_until ?? null,
                'registration_starts_at' => $event->registration_starts_at ?? null,
                'registration_ends_at' => $event->registration_ends_at ?? null,
                'age_policy' => $event->age_policy ?? 'any',
                'is_snow' => (bool) ($event->is_snow ?? false),
            ]
        );
    }
}