<?php

namespace App\Http\Controllers;

use App\Jobs\BroadcastToRegistrantsJob;
use App\Models\Event;
use App\Models\User;
use App\Services\EventRegistrationGroupService;
use App\Services\UserNotificationService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\StaffLogService;

class EventRegistrationsManagementController extends Controller
{
    public function __construct(
        private EventRegistrationGroupService $groupService,
        private UserNotificationService $userNotificationService
    ) {}

    /**
     * Обновление анонса в каналах (Telegram/VK/MAX) после изменения состава организатором.
     * Тот же паттерн, что и в EventRegistrationController/TournamentTeamController/EventManagementController —
     * addPlayer/updatePosition/cancel/destroy пишут напрямую через DB::table(), без него анонс
     * не узнаёт об изменениях состава, сделанных со страницы «Управление регистрациями».
     */
    private function dispatchAnnounceUpdate(int $eventId, ?int $occurrenceId): void
    {
        if (!$occurrenceId) {
            return;
        }

        $hasChannels = DB::table('event_notification_channels')
            ->where('event_id', $eventId)
            ->exists();

        if (!$hasChannels) {
            return;
        }

        \App\Jobs\RefreshOccurrenceAnnouncementJob::dispatch($occurrenceId)
            ->onQueue('default')
            ->afterCommit();
    }

    /**
     * GET /events/{event}/registrations
     */
    public function index(Request $request, Event $event)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');

        $this->ensureCanCreateEvents($user);
        $this->ensureCanManageEvent($user, $event);

        if (!\App\Support\SchemaCache::hasColumn('event_registrations', 'cancelled_at')) {
            return back()->with('error', __('Нет колонки cancelled_at в event_registrations.'));
        }

        $hasPosition    = \App\Support\SchemaCache::hasColumn('event_registrations', 'position');
        $hasGroupKey    = \App\Support\SchemaCache::hasColumn('event_registrations', 'group_key');
        $hasCancelledAt = true; // уже проверили выше
        $hasIsCancelled = \App\Support\SchemaCache::hasColumn('event_registrations', 'is_cancelled');
        $hasStatus      = \App\Support\SchemaCache::hasColumn('event_registrations', 'status');
        $hasOrgNote     = \App\Support\SchemaCache::hasColumn('event_registrations', 'organizer_note');
 
        // Game context для позиций и группировки
        $event->loadMissing('gameSettings');
        $direction          = (string) ($event->direction ?? 'classic');
        $gameSubtype        = (string) ($event->gameSettings?->subtype ?? '');
        $liberoMode         = (string) ($event->gameSettings?->libero_mode ?? 'with_libero');
        $availablePositions = app(\App\Services\EventRoleSlotService::class)->resolvePositionsForEvent($event);

        $occurrenceId = (int) $request->query('occurrence', 0);
        $occurrence   = null;
        if ($occurrenceId) {
            $occurrence = DB::table('event_occurrences')
                ->where('id', $occurrenceId)
                ->where('event_id', (int) $event->id)
                ->first(['id', 'max_players', 'starts_at', 'timezone']);
        }

        // Если occurrence не задан — автоматически выбираем ближайшую предстоящую дату,
        // а если все прошли — самую последнюю прошедшую
        if (!$occurrenceId) {
            $autoOcc = DB::table('event_occurrences')
                ->where('event_id', (int) $event->id)
                ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                ->whereNull('cancelled_at')
                ->where('starts_at', '>=', now('UTC'))
                ->orderBy('starts_at')
                ->value('id');
            if (!$autoOcc) {
                $autoOcc = DB::table('event_occurrences')
                    ->where('event_id', (int) $event->id)
                    ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                    ->whereNull('cancelled_at')
                    ->orderByDesc('starts_at')
                    ->value('id');
            }
            if ($autoOcc) {
                return redirect()->route('events.registrations.index', [
                    'event' => $event->id,
                    'occurrence' => $autoOcc,
                ] + $request->except('occurrence'));
            }
        }

        // Свободные слоты по позициям (только для классики с конкретной датой)
        $freePositionSlots = []; // role => free_count
        $eventSlots = null;
        if ($event->registrationDirection() === 'classic') {
            $eventSlots = app(\App\Services\EventRoleSlotService::class)->getSlots($event);
            if ($occurrenceId && $eventSlots->isNotEmpty()) {
                $takenByRole = DB::table('event_registrations')
                    ->where('occurrence_id', $occurrenceId)
                    ->whereNull('cancelled_at')
                    ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                    ->whereIn('position', $eventSlots->pluck('role')->all())
                    ->selectRaw('position, count(*) as cnt')
                    ->groupBy('position')
                    ->pluck('cnt', 'position')
                    ->toArray();
                foreach ($eventSlots as $slot) {
                    $taken = (int) ($takenByRole[$slot->role] ?? 0);
                    // лимит слота для ДАТЫ (авто увеличение кворума); не расширена — max_slots
                    $freePositionSlots[$slot->role] = max(0, app(\App\Services\EventRoleSlotService::class)->slotLimitForOccurrence((int) $occurrenceId, $slot, $eventSlots) - $taken);
                }
            }
        }

        // Запасные игроки: добавляем позицию 'reserve' если настроена или уже используется
        $reserveMax = 0; // используется ниже для корректного расчёта вместимости
        if ($event->registrationDirection() === 'classic') {
            $reserveSlot = $eventSlots?->firstWhere('role', 'reserve');
            $reserveMax  = $reserveSlot
                ? (int) $reserveSlot->max_slots
                : (int) ($event->gameSettings?->reserve_players_max ?? 0);

            // Есть ли уже записанные запасные (для корректного отображения legacy-данных)
            $hasReserveRegs = $occurrenceId && DB::table('event_registrations')
                ->where('occurrence_id', $occurrenceId)
                ->whereNull('cancelled_at')
                ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                ->where('position', 'reserve')
                ->exists();

            if ($reserveMax > 0 || $hasReserveRegs) {
                $availablePositions['reserve'] = __('events.positions.reserve');

                if ($occurrenceId && !array_key_exists('reserve', $freePositionSlots)) {
                    $takenReserve = (int) DB::table('event_registrations')
                        ->where('occurrence_id', $occurrenceId)
                        ->whereNull('cancelled_at')
                        ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                        ->where('position', 'reserve')
                        ->count();
                    if ($reserveMax > 0) {
                        $freePositionSlots['reserve'] = max(0, $reserveMax - $takenReserve);
                    }
                    // reserveMax=0 но regs есть → не добавляем в freeSlots → показ без ограничения
                }
            }
        }

        // max_players: из occurrence если открыта конкретная дата, иначе из event_game_settings
        // $occurrence здесь — строка DB::table (stdClass); сервису ёмкости нужна модель даты
        $occModel = $occurrence ? \App\Models\EventOccurrence::with('event.gameSettings')->find((int) $occurrence->id) : null;
        // Авто увеличение кворума: «Расширено до N команд (дата/время)» у расширенной даты
        $quorumBadge = null;
        if ($occModel && $occModel->quorum_teams_count !== null) {
            $qTz = $occModel->timezone ?: ($event->timezone ?: 'Europe/Moscow');
            $quorumBadge = __('events.auto_quorum_expanded_badge', [
                'teams'    => (int) $occModel->quorum_teams_count,
                'unit'     => ($event->direction ?? 'classic') === 'beach' ? __('events.auto_quorum_unit_pairs') : __('events.auto_quorum_unit_teams'),
                'datetime' => $occModel->quorum_expanded_at ? $occModel->quorum_expanded_at->copy()->setTimezone($qTz)->format('d.m.Y H:i') : '—',
            ]);
        }
        if ($occModel && app(\App\Services\OccurrenceLimitService::class)->isExpanded($occModel)) {
            // расширенная дата (авто увеличение кворума) — ёмкость даты
            $maxPlayers = app(\App\Services\OccurrenceLimitService::class)->maxPlayers($occModel);
        } elseif ($occurrence && $occurrence->max_players > 0) {
            $maxPlayers = (int) $occurrence->max_players;
        } else {
            $maxPlayers = (int) DB::table('event_game_settings')
                ->where('event_id', (int) $event->id)
                ->value('max_players');
        }

        // Включаем вместимость резерва в общий счётчик мест —
        // иначе activeRegs > maxPlayers и показывается «0 свободных» при наличии запасных
        if ($maxPlayers > 0 && $reserveMax > 0) {
            $maxPlayers += $reserveMax;
        }

        $activeRegsQuery = DB::table('event_registrations')
            ->where('event_id', (int) $event->id)
            ->whereNull('cancelled_at')
            ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)');
        if ($occurrenceId) {
            $activeRegsQuery->where('occurrence_id', $occurrenceId);
        }
        $activeRegs = (int) $activeRegsQuery->count();

        $freeSeats = null;
        if ($maxPlayers > 0) {
            $freeSeats = max(0, $maxPlayers - $activeRegs);
        }

        $registrations = DB::table('event_registrations as er')
            ->join('users as u', 'u.id', '=', 'er.user_id')
            ->where('er.event_id', (int) $event->id)
            ->when($occurrenceId, fn ($q) => $q->where('er.occurrence_id', $occurrenceId))
            ->select([
                'er.id',
                'er.user_id',
                $hasGroupKey    ? 'er.group_key'    : DB::raw('NULL::text as group_key'),
                $hasPosition    ? 'er.position'     : DB::raw('NULL::text as position'),
                'er.cancelled_at',
                $hasIsCancelled ? 'er.is_cancelled' : DB::raw('NULL::boolean as is_cancelled'),
                $hasStatus      ? 'er.status'       : DB::raw('NULL::text as status'),
                'er.created_at',
                $hasOrgNote ? 'er.organizer_note' : DB::raw("NULL::text as organizer_note"),
                'u.first_name',
                'u.last_name',
                'u.patronymic',
                'u.name',
                'u.email',
                'u.phone',
                'u.is_bot',
                'u.birth_date',
                'u.classic_level', 'u.beach_level',
                'u.classic_rating', 'u.beach_rating',
                'u.classic_rating_confirmed_at', 'u.beach_rating_confirmed_at',
            ])
            ->orderByRaw('CASE WHEN er.cancelled_at IS NULL THEN 0 ELSE 1 END ASC')
            ->orderByDesc('er.id')
            ->get();

        $location = null;
        if (!empty($event->location_id) && \App\Support\SchemaCache::hasTable('locations')) {
            $location = DB::table('locations')
                ->where('id', (int) $event->location_id)
                ->first(['id', 'name', 'address', 'city_id']);
        }

        $q     = trim((string) $request->query('q', ''));
        $users = collect();
 
        if ($q !== '') {
            $isBotKeyword = in_array(mb_strtolower($q), ['bot', 'бот', 'боты', 'bots'], true);
 
            if ($isBotKeyword) {
                $users = User::query()
                    ->select(['id', 'name', 'email', 'is_bot'])
                    ->where('is_bot', true)
                    ->orderBy('name')
                    ->limit(40)
                    ->get();
            } else {
                $like  = "%{$q}%";
                $users = User::query()
                    ->select(['id', 'name', 'email', 'is_bot'])
                    ->where(fn ($w) => $w
                        ->whereRaw(\App\Support\NameSearch::ilike('name'), [\App\Support\NameSearch::text($like)])
                        ->orWhere('email', 'ilike', $like)
                        ->orWhereRaw(\App\Support\NameSearch::ilike('first_name'), [\App\Support\NameSearch::text($like)])
                        ->orWhereRaw(\App\Support\NameSearch::ilike('last_name'), [\App\Support\NameSearch::text($like)]))
                    ->orderBy('name')
                    ->limit(30)
                    ->get();
            }
        }

        $groupInvites = collect();
        if ($direction === 'beach' && \App\Support\SchemaCache::hasTable('event_registration_group_invites')) {
            $groupInvites = DB::table('event_registration_group_invites as i')
                ->join('users as fu', 'fu.id', '=', 'i.from_user_id')
                ->join('users as tu', 'tu.id', '=', 'i.to_user_id')
                ->where('i.event_id', (int) $event->id)
                ->orderByDesc('i.id')
                ->get([
                    'i.id',
                    'i.group_key',
                    'i.from_user_id',
                    'i.to_user_id',
                    'i.status',
                    'i.auto_join_after_registration',
                    'i.created_at',
                    'fu.name as from_user_name',
                    'fu.email as from_user_email',
                    'tu.name as to_user_name',
                    'tu.email as to_user_email',
                ]);
        }

        // Дата: если открыта конкретная occurrence — берём её дату, иначе дату события
        $tz = (string) ($occurrence->timezone ?? $event->timezone ?: 'UTC');
        $startsLocal = null;
        $endsLocal   = null;

        $startsAt = $occurrence->starts_at ?? $event->starts_at ?? null;
        if (!empty($startsAt)) {
            $startsLocal = Carbon::parse($startsAt, 'UTC')->setTimezone($tz);
        }
        if (!$occurrence && !empty($event->ends_at)) {
            $endsLocal = Carbon::parse($event->ends_at, 'UTC')->setTimezone($tz);
        }

        // История действий по occurrence (или всему event если occurrence не выбран)
        $registrationLogs = collect();
        if (\App\Support\SchemaCache::hasTable('event_registration_logs')) {
            $logsQuery = DB::table('event_registration_logs as rl')
                ->join('users as u', 'u.id', '=', 'rl.user_id')
                ->leftJoin('users as a', 'a.id', '=', 'rl.actor_id')
                ->where('rl.event_id', (int) $event->id)
                ->select([
                    'rl.id',
                    'rl.registration_id',
                    'rl.user_id',
                    'rl.actor_id',
                    'rl.action',
                    'rl.meta',
                    'rl.created_at',
                    DB::raw("COALESCE(NULLIF(TRIM(CONCAT_WS(' ', u.last_name, u.first_name)), ''), u.name) as user_name"),
                    DB::raw("COALESCE(NULLIF(TRIM(CONCAT_WS(' ', a.last_name, a.first_name)), ''), a.name) as actor_name"),
                ])
                ->orderByDesc('rl.created_at')
                ->orderByDesc('rl.id');

            if ($occurrenceId) {
                $logsQuery->where('rl.occurrence_id', $occurrenceId);
            }

            $registrationLogs = $logsQuery->limit(200)->get();
        }

        // Лист ожидания для текущей occurrence (с данными пользователя)
        $waitlistEntries = collect();
        if ($occurrenceId) {
            $waitlistEntries = DB::table('occurrence_waitlist as ow')
                ->join('users as u', 'u.id', '=', 'ow.user_id')
                ->where('ow.occurrence_id', $occurrenceId)
                ->orderBy('ow.sort_order')
                ->orderBy('ow.created_at')
                ->select([
                    'ow.id',
                    'ow.user_id',
                    'ow.positions',
                    'ow.sort_order',
                    'ow.created_at',
                    DB::raw("COALESCE(NULLIF(TRIM(CONCAT_WS(' ', u.last_name, u.first_name)), ''), u.name, u.email) as full_name"),
                ])
                ->get();
        }

        return view('events.registrations.index', [
                    'event'              => $event,
                    'location'           => $location,
                    'registrations'      => $registrations,
                    'groupInvites'       => $groupInvites,
                    'maxPlayers'         => $maxPlayers,
                    'activeRegs'         => $activeRegs,
                    'freeSeats'          => $freeSeats,
                    'tz'                 => $tz,
                    'startsLocal'        => $startsLocal,
                    'endsLocal'          => $endsLocal,
                    'freeCount'          => is_null($freeSeats) ? 0 : (int) $freeSeats,
                    'activeCount'        => (int) $activeRegs,
                    'hasPosition'        => $hasPosition,
                    'hasCancelledAt'     => $hasCancelledAt,
                    'hasIsCancelled'     => $hasIsCancelled,
                    'hasStatus'          => $hasStatus,
                    'q'                  => $q,
                    'users'              => $users,
                    'occurrenceId'       => $occurrenceId ?: null,
                    // game context
                    'direction'          => $direction,
                    'gameSubtype'        => $gameSubtype,
                    'availablePositions' => $availablePositions,
                    'freePositionSlots'  => $freePositionSlots,
                    'hasOrgNote'         => $hasOrgNote,
                    'registrationLogs'   => $registrationLogs,
                    'waitlistEntries'    => $waitlistEntries,
                    'quorumBadge'        => $quorumBadge,
                ]);
    }

    /**
     * POST /events/{event}/registrations/add
     */
    public function addPlayer(Request $request, Event $event)
    {
        $authUser = $request->user();
        if (!$authUser) return redirect()->route('login');

        $this->ensureCanCreateEvents($authUser);
        $this->ensureCanManageEvent($authUser, $event);

        if (!\App\Support\SchemaCache::hasColumn('event_registrations', 'cancelled_at')) {
            return back()->with('error', __('Нет колонки cancelled_at в event_registrations.'));
        }

        $event->loadMissing('gameSettings');
        $addDirection = $event->registrationDirection();
        $addPositions = app(\App\Services\EventRoleSlotService::class)->resolvePositionsForEvent($event);

        // Добавляем 'reserve' если настроено
        $addSlots      = null;
        $addReserveMax = 0;
        if ($addDirection === 'classic') {
            $addSlots        = app(\App\Services\EventRoleSlotService::class)->getSlots($event);
            $addReserveSlot  = $addSlots->firstWhere('role', 'reserve');
            $addReserveMax   = $addReserveSlot
                ? (int) $addReserveSlot->max_slots
                : (int) ($event->gameSettings?->reserve_players_max ?? 0);
            if ($addReserveMax > 0) {
                $addPositions['reserve'] = __('events.positions.reserve');
            }
        }
        // Без амплуа (единственная роль player, резерва нет) выбор позиции не показывается и не требуется.
        $noPosAdd = $event->registersWithoutPositions() && !isset($addPositions['reserve']);
        $positionRequired = $addDirection === 'classic' && count($addPositions) > 0 && !$noPosAdd;

        $data = $request->validate([
            'user_id' => ['required_without:user_team_id', 'nullable', 'integer', 'exists:users,id'],
            'user_team_id' => ['nullable', 'integer', 'exists:user_teams,id'],
            'position' => $positionRequired
                ? ['required', 'string', 'max:255', 'in:' . implode(',', array_keys($addPositions))]
                : ['nullable', 'string', 'max:255'],
        ]);

        $pos = trim((string) ($data['position'] ?? ''));

        // Для не-classic направлений (пляжка/king_beach и т.п.) форма не показывает
        // выбор позиции — $pos приходил пустой строкой, хотя event_role_slots всё
        // равно хранит единственную роль (обычно 'player') для учёта вместимости.
        // Без явного position='player' на регистрации она выпадала из live-подсчёта
        // (EventRoleSlotService::countActive(), EventRegistrationGuard::calculatePositions())
        // — карточка позиции расходилась со счётчиком мест (баг найден на событии 401,
        // First Summer Club, 26.07.2026). Проставляем автоматически, если позиций
        // на выбор нет и роль на событие всего одна (иначе не трогаем — двусмысленно).
        if ($pos === '' && ($addDirection !== 'classic' || $event->registersWithoutPositions())) {
            $addNonClassicSlots = $addSlots ?? app(\App\Services\EventRoleSlotService::class)->getSlots($event);
            $addMainSlots = $addNonClassicSlots->where('role', '!=', 'reserve');
            if ($addMainSlots->count() === 1) {
                $pos = (string) $addMainSlots->first()->role;
            }
        }

        // Определяем occurrence_id из запроса или ближайший
        $occurrenceId = (int) $request->input('occurrence_id', $request->query('occurrence', 0));
        if (!$occurrenceId) {
            $occurrenceId = \App\Models\EventOccurrence::where('event_id', $event->id)
                ->whereNull('cancelled_at')
                ->where(function ($q) {
                    $q->whereNull('is_cancelled')->orWhere('is_cancelled', false);
                })
                ->orderBy('starts_at')
                ->value('id');
        }

        $teamId = (int) ($data['user_team_id'] ?? 0);
        if ($teamId > 0) {
            $team = \App\Models\UserTeam::find($teamId);
            // Участники, чьи аккаунты объединены с другими, резолвятся в основной аккаунт
            $memberIds = \App\Models\UserTeamMember::where('user_team_id', $teamId)
                ->join('users as u', 'u.id', '=', 'user_team_members.user_id')
                ->selectRaw('coalesce(u.merged_into_user_id, u.id) as uid, u.deleted_at, u.merged_into_user_id')
                ->get()
                ->filter(fn ($r) => $r->merged_into_user_id !== null || $r->deleted_at === null)
                ->pluck('uid')->unique()->values()->all();
            if (!$memberIds) {
                return back()->with('error', __('В команде нет участников.'));
            }
            // Предупреждение по каждому игроку вне диапазона / с неподтверждённым рейтингом; «Да, добавить» — в обход
            $elig = app(\App\Services\MemberEligibilityService::class);
            $warnItems = [];
            $warnByUser = [];
            foreach ($memberIds as $mid) {
                $mu = \App\Models\User::find((int) $mid);
                $w = $mu ? $elig->manualRangeWarning($mu, $event) : null;
                if ($w) {
                    $warnByUser[(int) $mid] = $w;
                    $warnItems[] = [
                        'message'       => $w['message'],
                        'user_id'       => (int) $mid,
                        'confirm_value' => \App\Services\RatingAdjustAccess::canConfirm($authUser, $mu) ? $w['confirm_value'] : null,
                    ];
                }
            }
            if ($warnItems && !$request->boolean('range_ok')) {
                return back()->with('range_confirm', [
                    'items'  => $warnItems,
                    'action' => route('events.registrations.add', ['event' => $event->id]),
                    'fields' => array_filter(['user_team_id' => $teamId, 'position' => $pos, 'occurrence_id' => $occurrenceId ?: null], fn ($v) => $v !== null && $v !== ''),
                ]);
            }
            $confirmUsers = array_map('intval', (array) $request->input('confirm_rating_users', []));
            $added = 0;
            $skipped = [];
            foreach ($memberIds as $mid) {
                $res = $this->addOnePlayer($event, $authUser, (int) $mid, $pos, (int) $occurrenceId, $addDirection, $addSlots, $addPositions, $addReserveMax);
                if ($res['ok']) {
                    $added++;
                    $mu = \App\Models\User::find((int) $mid);
                    if ($mu && isset($warnByUser[(int) $mid])) {
                        $this->markManualRangeOverride($event, $authUser, (int) $mid, (int) $occurrenceId);
                        if (in_array((int) $mid, $confirmUsers, true) && \App\Services\RatingAdjustAccess::canConfirm($authUser, $mu)) {
                            \App\Services\PlayerRatingService::confirm($mu, $warnByUser[(int) $mid]['direction'], $authUser);
                        }
                    }
                } else {
                    $u = \App\Models\User::find($mid);
                    $nm = trim(($u->last_name ?? '') . ' ' . ($u->first_name ?? '')) ?: ('#' . $mid);
                    $skipped[] = $nm . ' — ' . $res['msg'];
                }
            }
            if ($added > 0) {
                // Авто увеличение кворума — после записи (safe)
                app(\App\Services\AutoQuorumService::class)->safeMaybeExpand(\App\Models\EventOccurrence::find((int) $occurrenceId));
            }
            $msg = "Команда «{$team->name}»: добавлено {$added} из " . count($memberIds) . '.';
            $back = back()->with($added > 0 ? 'status' : 'error', $msg);
            return $skipped ? $back->with('error', $msg . ' ' . __('Не добавлены:') . ' ' . implode('; ', $skipped)) : $back;
        }

        // Ручное добавление — в обход диапазона и «надёжной силы», но с предупреждением и подтверждением
        $addTarget = \App\Models\User::find((int) $data['user_id']);
        $rangeWarn = $addTarget ? app(\App\Services\MemberEligibilityService::class)->manualRangeWarning($addTarget, $event) : null;
        if ($rangeWarn && !$request->boolean('range_ok')) {
            return back()->with('range_confirm', [
                'message'       => $rangeWarn['message'],
                'action'        => route('events.registrations.add', ['event' => $event->id]),
                'fields'        => array_filter(['user_id' => (int) $data['user_id'], 'position' => $pos, 'occurrence_id' => $occurrenceId ?: null], fn ($v) => $v !== null && $v !== ''),
                'confirm_value' => \App\Services\RatingAdjustAccess::canConfirm($authUser, $addTarget) ? $rangeWarn['confirm_value'] : null,
            ]);
        }

        $res = $this->addOnePlayer($event, $authUser, (int) $data['user_id'], $pos, (int) $occurrenceId, $addDirection, $addSlots, $addPositions, $addReserveMax);
        if ($res['ok'] && $rangeWarn) {
            $this->markManualRangeOverride($event, $authUser, (int) $data['user_id'], (int) $occurrenceId);
            if ($request->boolean('confirm_rating') && \App\Services\RatingAdjustAccess::canConfirm($authUser, $addTarget)) {
                \App\Services\PlayerRatingService::confirm($addTarget, $rangeWarn['direction'], $authUser);
            }
        }
        if ($res['ok']) {
            // Авто увеличение кворума — после записи (safe)
            app(\App\Services\AutoQuorumService::class)->safeMaybeExpand(\App\Models\EventOccurrence::find((int) $occurrenceId));
        }
        return back()->with($res['ok'] ? 'status' : 'error', $res['msg']);
    }

    /**
     * Метка «добавлен вручную в обход диапазона»: такой игрок не попадает в «Ждут решения» (решение принято вручную).
     */
    private function markManualRangeOverride(Event $event, $actor, int $userId, int $occurrenceId): void
    {
        if (!\App\Support\SchemaCache::hasTable('event_registration_logs')) {
            return;
        }
        $regId = DB::table('event_registrations')
            ->where('event_id', (int) $event->id)->where('user_id', $userId)
            ->when($occurrenceId, fn ($q) => $q->where('occurrence_id', $occurrenceId))
            ->whereNull('cancelled_at')->orderByDesc('id')->value('id');
        if (!$regId) {
            return;
        }
        DB::table('event_registration_logs')->insert([
            'registration_id' => (int) $regId, 'event_id' => (int) $event->id, 'occurrence_id' => $occurrenceId ?: null,
            'user_id' => $userId, 'actor_id' => (int) $actor->id, 'action' => 'manual_range_override', 'created_at' => now(),
        ]);
    }

    /**
     * GET /events/{event}/registrations/teams-search?q=
     * Поиск сохранённых команд сайта (user_teams) по названию или капитану.
     */
    public function searchTeams(Request $request, Event $event)
    {
        $authUser = $request->user();
        if (!$authUser) return response()->json(['ok' => false, 'items' => []], 401);
        $this->ensureCanCreateEvents($authUser);
        $this->ensureCanManageEvent($authUser, $event);

        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) return response()->json(['ok' => true, 'items' => []]);
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';

        $rows = DB::table('user_teams as t')
            ->leftJoin('user_team_members as cm', function ($j) {
                $j->on('cm.user_team_id', '=', 't.id')->where('cm.role_code', '=', 'captain');
            })
            ->leftJoin('users as cu', 'cu.id', '=', 'cm.user_id')
            ->where(function ($w) use ($like) {
                $w->whereRaw(\App\Support\NameSearch::ilike('t.name'), [\App\Support\NameSearch::text($like)])
                    ->orWhereRaw(\App\Support\NameSearch::ilike("(coalesce(cu.last_name,'') || ' ' || coalesce(cu.first_name,''))"), [\App\Support\NameSearch::text($like)])
                    ->orWhereRaw(\App\Support\NameSearch::ilike("(coalesce(cu.first_name,'') || ' ' || coalesce(cu.last_name,''))"), [\App\Support\NameSearch::text($like)]);
            })
            ->select('t.id', 't.name', 't.direction', 't.subtype', 'cu.first_name', 'cu.last_name',
                DB::raw('(select count(*) from user_team_members m where m.user_team_id = t.id) as members_count'))
            ->orderBy('t.name')
            ->limit(8)
            ->get();

        $items = $rows->map(function ($t) {
            $captain = trim(($t->last_name ?? '') . ' ' . ($t->first_name ?? ''));
            $dir = $t->direction === 'beach' ? __('events.regs_team_beach') : ($t->direction === 'classic' ? __('events.regs_team_classic') : '');
            $meta = array_filter([
                $captain !== '' ? __('events.regs_team_captain', ['name' => $captain]) : null,
                $dir !== '' ? $dir . ($t->subtype ? ' ' . $t->subtype : '') : null,
                __('events.regs_team_members', ['n' => (int) $t->members_count]),
            ]);
            return [
                'id'      => (int) $t->id,
                'label'   => (string) $t->name,
                'meta'    => implode(' • ', $meta),
                'members' => (int) $t->members_count,
            ];
        })->values()->all();

        return response()->json(['ok' => true, 'items' => $items]);
    }


    /**
     * Добавляет одного игрока на occurrence (общая часть addPlayer для одиночного и командного добавления).
     * @return array{ok:bool,msg:string}
     */
    private function addOnePlayer(Event $event, $authUser, int $userId, string $pos, int $occurrenceId, string $addDirection, $addSlots, array $addPositions, int $addReserveMax): array
    {
        // Проверяем лимит слота позиции
        if ($pos !== '' && $occurrenceId && $addDirection === 'classic') {
            $checkSlots = $addSlots ?? app(\App\Services\EventRoleSlotService::class)->getSlots($event);
            $slot       = $checkSlots->firstWhere('role', $pos);
            $maxForPos  = $slot ? app(\App\Services\EventRoleSlotService::class)->slotLimitForOccurrence($occurrenceId, $slot, $checkSlots) : ($pos === 'reserve' ? $addReserveMax : 0);

            if ($maxForPos > 0) {
                $taken = (int) DB::table('event_registrations')
                    ->where('occurrence_id', $occurrenceId)
                    ->whereNull('cancelled_at')
                    ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                    ->where('position', $pos)
                    ->count();
                if ($taken >= $maxForPos) {
                    $lbl = $addPositions[$pos] ?? $pos;
                    return ['ok' => false, 'msg' => __('Позиция «:pos» заполнена (:taken/:max).', ['pos' => $lbl, 'taken' => $taken, 'max' => $maxForPos])];
                }
            }
        }

        // Гендерная квота (only_male/only_female/mixed_5050/mixed_limited) — независимо от лимита слотов
        if ($pos !== '' && $occurrenceId) {
            $genderError = $this->checkGenderQuota($userId, $occurrenceId);
            if ($genderError) {
                return ['ok' => false, 'msg' => $genderError];
            }
        }

        $existing = DB::table('event_registrations')
            ->where('event_id', (int) $event->id)
            ->where('user_id', $userId)
            ->when($occurrenceId, fn($q) => $q->where('occurrence_id', $occurrenceId))
            ->first(['id', 'cancelled_at', 'is_cancelled', 'status']);

        if ($existing) {
            // Проверяем все три поля — если хоть одно говорит «отменена», считаем отменённой
            $isCancelledReg = !empty($existing->cancelled_at) || !empty($existing->is_cancelled) || ($existing->status ?? null) === 'cancelled';
            if ($isCancelledReg) {
                $upd = [
                    'cancelled_at' => null,
                    'is_cancelled' => false,
                    'status' => 'confirmed',
                    'occurrence_id' => $occurrenceId ?: null,
                    'updated_at' => now(),
                ] + \App\Models\EventRegistration::autoBookingResetAttributes();

                if (\App\Support\SchemaCache::hasColumn('event_registrations', 'position')) {
                    $upd['position'] = $pos;
                }

                DB::table('event_registrations')
                    ->where('id', (int) $existing->id)
                    ->update($upd);

                if (\App\Support\SchemaCache::hasTable('event_registration_logs')) {
                    DB::table('event_registration_logs')->insert([
                        'registration_id' => (int) $existing->id,
                        'event_id'        => (int) $event->id,
                        'occurrence_id'   => $occurrenceId ?: null,
                        'user_id'         => $userId,
                        'actor_id'        => (int) $authUser->id,
                        'action'          => 'restored',
                        'created_at'      => now(),
                    ]);
                }

                $this->userNotificationService->createRegistrationCreatedNotification(
                    userId: $userId,
                    eventId: (int) $event->id,
                    occurrenceId: $occurrenceId ?: null,
                    eventTitle: (string) ($event->title ?? ('Мероприятие #' . $event->id))
                );

                if ($occurrenceId) {
                    \App\Jobs\NotifyOrganizerRegistrationJob::dispatch(
                        $occurrenceId,
                        $userId,
                        'org_registered',
                        (int) $authUser->id,
                        $pos ?: null
                    )->onQueue('default')->afterCommit();
                }

                $this->dispatchAnnounceUpdate((int) $event->id, $occurrenceId ?: null);

                return ['ok' => true, 'msg' => 'Игрок восстановлен ✅'];
            }

            return ['ok' => false, 'msg' => 'Этот игрок уже зарегистрирован на мероприятие.'];
        }

        $insert = [
            'event_id' => (int) $event->id,
            'occurrence_id' => $occurrenceId ?: null,
            'user_id' => $userId,
            'status' => 'confirmed',
            'cancelled_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (\App\Support\SchemaCache::hasColumn('event_registrations', 'position')) {
            $insert['position'] = $pos;
        }

        $newRegId = DB::table('event_registrations')->insertGetId($insert);

        if (\App\Support\SchemaCache::hasTable('event_registration_logs')) {
            DB::table('event_registration_logs')->insert([
                'registration_id' => $newRegId,
                'event_id'        => (int) $event->id,
                'occurrence_id'   => $occurrenceId ?: null,
                'user_id'         => $userId,
                'actor_id'        => (int) $authUser->id,
                'action'          => 'registered',
                'created_at'      => now(),
            ]);
        }

        $this->userNotificationService->createRegistrationCreatedNotification(
            userId: $userId,
            eventId: (int) $event->id,
            occurrenceId: $occurrenceId ?: null,
            eventTitle: (string) ($event->title ?? ('Мероприятие #' . $event->id))
        );

        if ($occurrenceId) {
            \App\Jobs\NotifyOrganizerRegistrationJob::dispatch(
                $occurrenceId,
                $userId,
                'org_registered',
                (int) $authUser->id,
                $pos ?: null
            )->onQueue('default')->afterCommit();
        }

        $this->dispatchAnnounceUpdate((int) $event->id, $occurrenceId ?: null);

        // Лог Staff
        if ($authUser->isStaff()) {
            $orgId = $authUser->getOrganizerIdForStaff();
            if ($orgId) app(StaffLogService::class)->log($authUser, $orgId, 'add_participant', 'event', $event->id, "Добавил участника # в мероприятие: {$event->title}");
        }

        return ['ok' => true, 'msg' => 'Игрок добавлен ✅'];
    }


    /**
     * PATCH /events/{event}/registrations/{registration}/position
     */
    public function updatePosition(Request $request, Event $event, int $registration)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');

        $this->ensureCanCreateEvents($user);
        $this->ensureCanManageEvent($user, $event);

        if (!\App\Support\SchemaCache::hasColumn('event_registrations', 'position')) {
            return back()->with('error', __('В таблице event_registrations нет колонки position (место).'));
        }

        $event->loadMissing('gameSettings');
        $updDirection = $event->registrationDirection();
        $updPositions = app(\App\Services\EventRoleSlotService::class)->resolvePositionsForEvent($event);

        // Добавляем 'reserve' если настроено
        $updSlots      = null;
        $updReserveMax = 0;
        if ($updDirection === 'classic') {
            $updSlots       = app(\App\Services\EventRoleSlotService::class)->getSlots($event);
            $updReserveSlot = $updSlots->firstWhere('role', 'reserve');
            $updReserveMax  = $updReserveSlot
                ? (int) $updReserveSlot->max_slots
                : (int) ($event->gameSettings?->reserve_players_max ?? 0);
            if ($updReserveMax > 0) {
                $updPositions['reserve'] = __('events.positions.reserve');
            }
        }
        $posRequired = $updDirection === 'classic' && count($updPositions) > 0;

        $data = $request->validate([
            'position' => $posRequired
                ? ['required', 'string', 'max:255', 'in:' . implode(',', array_keys($updPositions))]
                : ['nullable', 'string', 'max:255'],
        ]);

        $row = DB::table('event_registrations')
            ->where('id', $registration)
            ->where('event_id', (int) $event->id)
            ->first(['id', 'position', 'occurrence_id', 'user_id']);

        if (!$row) {
            return back()->with('error', __('Регистрация не найдена.'));
        }

        $newPos     = trim((string) ($data['position'] ?? ''));
        $currentPos = (string) ($row->position ?? '');
        $occId      = (int) ($row->occurrence_id ?? 0);

        // Проверяем лимит только если позиция меняется
        if ($newPos !== '' && $newPos !== $currentPos && $occId && $updDirection === 'classic') {
            $checkSlots = $updSlots ?? app(\App\Services\EventRoleSlotService::class)->getSlots($event);
            $slot       = $checkSlots->firstWhere('role', $newPos);
            $maxForPos  = $slot ? app(\App\Services\EventRoleSlotService::class)->slotLimitForOccurrence($occId, $slot, $checkSlots) : ($newPos === 'reserve' ? $updReserveMax : 0);

            if ($maxForPos > 0) {
                $taken = (int) DB::table('event_registrations')
                    ->where('occurrence_id', $occId)
                    ->whereNull('cancelled_at')
                    ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                    ->where('position', $newPos)
                    ->count();
                if ($taken >= $maxForPos) {
                    $lbl = $updPositions[$newPos] ?? $newPos;
                    return back()->with('error', __('Позиция «:pos» заполнена (:taken/:max).', ['pos' => $lbl, 'taken' => $taken, 'max' => $maxForPos]));
                }
            }
        }

        // Гендерная квота (only_male/only_female/mixed_5050/mixed_limited) — независимо от лимита слотов
        if ($newPos !== '' && $newPos !== $currentPos && $occId) {
            $genderError = $this->checkGenderQuota((int) $row->user_id, $occId, $registration);
            if ($genderError) {
                return back()->with('error', $genderError);
            }
        }

        DB::table('event_registrations')
            ->where('id', $registration)
            ->update([
                'position' => $newPos,
                'updated_at' => now(),
            ]);

        $this->dispatchAnnounceUpdate((int) $event->id, $occId ?: null);

        return back()->with('status', __('Место обновлено ✅'));
    }

    /**
     * POST /events/{event}/registrations/swap
     * Меняет местами позиции (амплуа) двух уже записанных на один и тот же occurrence
     * игроков — кнопка 🔄 в блоке действий на странице «Управление регистрациями».
     * Регистрации не создаются/не удаляются, только поле position у обеих строк.
     */
    public function swapPositions(Request $request, Event $event)
    {
        $authUser = $request->user();
        if (!$authUser) return redirect()->route('login');

        $this->ensureCanCreateEvents($authUser);
        $this->ensureCanManageEvent($authUser, $event);

        if (!\App\Support\SchemaCache::hasColumn('event_registrations', 'position')) {
            return back()->with('error', __('В таблице event_registrations нет колонки position (место).'));
        }

        $data = $request->validate([
            'registration_id_a' => ['required', 'integer'],
            'registration_id_b' => ['required', 'integer', 'different:registration_id_a'],
        ]);

        $rows = DB::table('event_registrations')
            ->where('event_id', (int) $event->id)
            ->whereIn('id', [(int) $data['registration_id_a'], (int) $data['registration_id_b']])
            ->whereNull('cancelled_at')
            ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
            ->whereRaw("(status IS NULL OR status != 'cancelled')")
            ->get(['id', 'position', 'occurrence_id', 'user_id'])
            ->keyBy('id');

        $regA = $rows->get((int) $data['registration_id_a']);
        $regB = $rows->get((int) $data['registration_id_b']);

        if (!$regA || !$regB) {
            return back()->with('error', __('Одна из регистраций не найдена или отменена.'));
        }

        if ((int) $regA->occurrence_id !== (int) $regB->occurrence_id) {
            return back()->with('error', __('Игроки должны быть записаны на один и тот же тур.'));
        }

        $userA = User::find((int) $regA->user_id);
        $userB = User::find((int) $regB->user_id);
        if (!$userA || !$userB) {
            return back()->with('error', __('Не удалось найти игроков для обмена.'));
        }

        $occId = (int) $regA->occurrence_id;
        $posA  = (string) ($regA->position ?? '');
        $posB  = (string) ($regB->position ?? '');

        if ($posA === $posB) {
            return back()->with('error', __('У выбранных игроков уже одинаковая позиция.'));
        }

        // Гендерная квота — проверяем каждого игрока на позицию, в которую он переходит.
        // Исключаем ОБЕ регистрации свопа из подсчёта (не только "свою") — иначе ещё
        // не освобождённая позиция партнёра по обмену ложно считается занятой.
        // Лимит слотов (max_slots) не проверяем: это парный своп между двумя уже
        // занятыми позициями, суммарная занятость каждой роли после обмена не меняется.
        $occurrence = $occId ? \App\Models\EventOccurrence::find($occId) : null;
        if ($occurrence) {
            $guard      = app(\App\Services\EventRegistrationGuard::class);
            $excludeIds = [(int) $regA->id, (int) $regB->id];

            if ($posB !== '') {
                $err = $guard->checkGenderQuotaForUser($userA, $occurrence, $excludeIds, $posB)->errors[0] ?? null;
                if ($err) return back()->with('error', $err);
            }
            if ($posA !== '') {
                $err = $guard->checkGenderQuotaForUser($userB, $occurrence, $excludeIds, $posA)->errors[0] ?? null;
                if ($err) return back()->with('error', $err);
            }
        }

        $event->loadMissing('gameSettings');
        $swapPositions = app(\App\Services\EventRoleSlotService::class)->resolvePositionsForEvent($event);
        $swapPositions['reserve'] ??= __('events.positions.reserve');
        $labelA = $posA !== '' ? ($swapPositions[$posA] ?? $posA) : '—';
        $labelB = $posB !== '' ? ($swapPositions[$posB] ?? $posB) : '—';

        $nameOf = fn (User $u) => trim(implode(' ', array_filter([$u->last_name, $u->first_name, $u->patronymic])))
            ?: ($u->name ?: ('User_' . $u->id));

        DB::transaction(function () use ($regA, $regB, $posA, $posB, $event, $occId, $authUser, $nameOf, $userA, $userB) {
            DB::table('event_registrations')->where('id', $regA->id)->update(['position' => $posB, 'updated_at' => now()]);
            DB::table('event_registrations')->where('id', $regB->id)->update(['position' => $posA, 'updated_at' => now()]);

            if (\App\Support\SchemaCache::hasTable('event_registration_logs')) {
                DB::table('event_registration_logs')->insert([
                    [
                        'registration_id' => (int) $regA->id,
                        'event_id'        => (int) $event->id,
                        'occurrence_id'   => $occId ?: null,
                        'user_id'         => (int) $regA->user_id,
                        'actor_id'        => (int) $authUser->id,
                        'action'          => 'position_swapped',
                        'meta'            => json_encode([
                            'position'          => $posB,
                            'old_position'      => $posA,
                            'swap_with_user_id' => (int) $regB->user_id,
                            'swap_with_reg_id'  => (int) $regB->id,
                            'swap_with_name'    => $nameOf($userB),
                        ]),
                        'created_at'      => now(),
                    ],
                    [
                        'registration_id' => (int) $regB->id,
                        'event_id'        => (int) $event->id,
                        'occurrence_id'   => $occId ?: null,
                        'user_id'         => (int) $regB->user_id,
                        'actor_id'        => (int) $authUser->id,
                        'action'          => 'position_swapped',
                        'meta'            => json_encode([
                            'position'          => $posA,
                            'old_position'      => $posB,
                            'swap_with_user_id' => (int) $regA->user_id,
                            'swap_with_reg_id'  => (int) $regA->id,
                            'swap_with_name'    => $nameOf($userA),
                        ]),
                        'created_at'      => now(),
                    ],
                ]);
            }
        });

        $this->dispatchAnnounceUpdate((int) $event->id, $occId ?: null);

        if ($authUser->isStaff()) {
            $orgId = $authUser->getOrganizerIdForStaff();
            if ($orgId) app(StaffLogService::class)->log($authUser, $orgId, 'swap_position', 'event', $event->id, "Поменял местами позиции игроков в мероприятии: {$event->title}");
        }

        return back()->with('status', __('Позиции обменены: «:a» ↔ «:b» ✅', ['a' => $labelA, 'b' => $labelB]));
    }

    /**
     * PATCH /events/{event}/registrations/{registration}/cancel
     * toggle:
     * - если активна -> отменяем (cancelled_at = now)
     * - если отменена -> восстанавливаем (cancelled_at = null)
     */
    public function cancel(Request $request, Event $event, int $registration)
    {
        $authUser = $request->user();
        if (!$authUser) return redirect()->route('login');

        $this->ensureCanCreateEvents($authUser);
        $this->ensureCanManageEvent($authUser, $event);

        if (!\App\Support\SchemaCache::hasColumn('event_registrations', 'cancelled_at')) {
            return back()->with('error', __('Нет колонки cancelled_at в event_registrations.'));
        }

        $row = DB::table('event_registrations')
            ->where('id', $registration)
            ->where('event_id', (int) $event->id)
            ->first(['id', 'user_id', 'group_key', 'cancelled_at', 'is_cancelled', 'status', 'occurrence_id', 'position']);

        if (!$row) {
            return back()->with('error', __('Регистрация не найдена.'));
        }

        // Проверяем все три поля — если хоть одно говорит «отменена», считаем отменённой
        $isCancelled = !empty($row->cancelled_at) || !empty($row->is_cancelled) || $row->status === 'cancelled';

        if (!$isCancelled && !empty($row->group_key)) {
            try {
                $this->groupService->leaveGroup((int) $event->id, (int) $row->user_id);
            } catch (DomainException $e) {
                return back()->with('error', $e->getMessage());
            }
        }

        $cancelledAt = $isCancelled ? null : now();

        // При восстановлении принимаем новую позицию из формы (если передана и отличается)
        $newPosition = null;
        if ($isCancelled) {
            $requestedPos = trim((string) $request->input('position', ''));
            if ($requestedPos !== '' && $requestedPos !== (string)($row->position ?? '')) {
                // Проверяем что позиция доступна и слот не полон
                $occId = (int) ($row->occurrence_id ?? 0);
                if ($occId) {
                    $event->loadMissing('gameSettings');
                    $direction    = $event->registrationDirection();
                    $resMax       = (int)($event->gameSettings?->reserve_players_max ?? 0);
                    $isReservePos = $requestedPos === 'reserve';

                    if ($direction === 'classic') {
                        if ($isReservePos) {
                            $takenReserve = (int) DB::table('event_registrations')
                                ->where('occurrence_id', $occId)
                                ->whereNull('cancelled_at')
                                ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                                ->where('position', 'reserve')
                                ->count();
                            if ($resMax > 0 && $takenReserve >= $resMax) {
                                return back()->with('error', __('Позиция «Резерв» заполнена.'));
                            }
                        } else {
                            $slots = app(\App\Services\EventRoleSlotService::class)->getSlots($event);
                            $slot  = $slots->firstWhere('role', $requestedPos);
                            if ($slot) {
                                $taken = (int) DB::table('event_registrations')
                                    ->where('occurrence_id', $occId)
                                    ->whereNull('cancelled_at')
                                    ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                                    ->where('position', $requestedPos)
                                    ->count();
                                if ($taken >= app(\App\Services\EventRoleSlotService::class)->slotLimitForOccurrence((int) $occId, $slot, $slots)) {
                                    return back()->with('error', __('Выбранная позиция заполнена.'));
                                }
                            }
                        }
                    }

                    // Гендерная квота (only_male/only_female/mixed_5050/mixed_limited) — независимо от направления
                    $genderError = $this->checkGenderQuota((int) $row->user_id, $occId, $registration);
                    if ($genderError) {
                        return back()->with('error', $genderError);
                    }

                    $newPosition = $requestedPos;
                }
            }
        }

        $upd = [
            'cancelled_at'  => $cancelledAt,
            'is_cancelled'  => $isCancelled ? false : true,
            'status'        => $isCancelled ? 'confirmed' : 'cancelled',
            'updated_at'    => now(),
        ];
        if ($isCancelled) {
            // восстановление отменённой записи — маркеры прошлой авто-записи не должны пережить отмену
            $upd += \App\Models\EventRegistration::autoBookingResetAttributes();
        }
        if ($newPosition !== null) {
            $upd['position'] = $newPosition;
        }

        DB::table('event_registrations')
            ->where('id', $registration)
            ->update($upd);

        if (\App\Support\SchemaCache::hasTable('event_registration_logs')) {
            DB::table('event_registration_logs')->insert([
                'registration_id' => $registration,
                'event_id'        => (int) $event->id,
                'occurrence_id'   => $row->occurrence_id ?? null,
                'user_id'         => (int) $row->user_id,
                'actor_id'        => (int) $authUser->id,
                'action'          => $isCancelled ? 'restored' : 'cancelled',
                'created_at'      => now(),
            ]);
        }

        $occId = $row->occurrence_id ?? null;
        if ($occId && !$isCancelled) {
            $occ = \App\Models\EventOccurrence::find((int) $occId);
            if ($occ) {
                app(\App\Services\WaitlistService::class)->onSpotFreed($occ, $row->position ?: '');
            }
        }

        if ($isCancelled) {
            $this->userNotificationService->createRegistrationCreatedNotification(
                userId: (int) $row->user_id,
                eventId: (int) $event->id,
                occurrenceId: null,
                eventTitle: (string) ($event->title ?? ('Мероприятие #' . $event->id))
            );

            if ($occId) {
                \App\Jobs\NotifyOrganizerRegistrationJob::dispatch(
                    (int) $occId,
                    (int) $row->user_id,
                    'org_registered',
                    (int) $authUser->id,
                    $newPosition ?? ($row->position ?: null)
                )->onQueue('default')->afterCommit();
            }

            $this->dispatchAnnounceUpdate((int) $event->id, $occId ?: null);

            return back()->with('status', __('Восстановлено ✅'));
        }

        $this->userNotificationService->createRegistrationCancelledByOrganizerNotification(
            userId: (int) $row->user_id,
            eventId: (int) $event->id,
            occurrenceId: $row->occurrence_id ?? null,
            eventTitle: (string) ($event->title ?? ('Мероприятие #' . $event->id)),
            cancelledByUserId: (int) $authUser->id
        );

        if ($occId) {
            \App\Jobs\NotifyOrganizerRegistrationJob::dispatch(
                (int) $occId,
                (int) $row->user_id,
                'org_cancelled',
                (int) $authUser->id,
                $row->position ?: null
            )->onQueue('default')->afterCommit();
        }

        $this->dispatchAnnounceUpdate((int) $event->id, $occId ?: null);

        // Лог Staff
        if ($authUser->isStaff()) {
            $orgId = $authUser->getOrganizerIdForStaff();
            if ($orgId) app(StaffLogService::class)->log($authUser, $orgId, 'cancel_registration', 'event', $event->id, "Отменил запись в мероприятие: {$event->title}");
        }

        return back()->with('status', __('Бронь отменена ✅'));
    }

    /**
     * DELETE /events/{event}/registrations/{registration}
     */
    public function destroy(Request $request, Event $event, int $registration)
    {
        $authUser = $request->user();
        if (!$authUser) return redirect()->route('login');

        $this->ensureCanCreateEvents($authUser);
        $this->ensureCanManageEvent($authUser, $event);

        $row = DB::table('event_registrations')
            ->where('id', $registration)
            ->where('event_id', (int) $event->id)
            ->first(['id', 'user_id', 'group_key', 'occurrence_id', 'cancelled_at', 'is_cancelled', 'status', 'position']);

        if (!$row) {
            return back()->with('error', __('Регистрация не найдена.'));
        }

        if (!empty($row->group_key)) {
            try {
                $this->groupService->leaveGroup((int) $event->id, (int) $row->user_id);
            } catch (DomainException $e) {
                return back()->with('error', $e->getMessage());
            }
        }

        $deleted = DB::table('event_registrations')
            ->where('id', $registration)
            ->where('event_id', (int) $event->id)
            ->delete();

        if (!$deleted) {
            return back()->with('error', __('Регистрация не найдена.'));
        }

        // Триггерим вейтлист только если запись была активной (реально освободила место)
        $wasActive = empty($row->cancelled_at) && !$row->is_cancelled && $row->status !== 'cancelled';
        if ($wasActive && !empty($row->occurrence_id)) {
            $occ = \App\Models\EventOccurrence::find((int) $row->occurrence_id);
            if ($occ) {
                app(\App\Services\WaitlistService::class)->onSpotFreed($occ, $row->position ?: '');
            }
        }

        $this->userNotificationService->createRegistrationCancelledByOrganizerNotification(
            userId: (int) $row->user_id,
            eventId: (int) $event->id,
            occurrenceId: null,
            eventTitle: (string) ($event->title ?? ('Мероприятие #' . $event->id)),
            cancelledByUserId: (int) $authUser->id
        );

        if (!empty($row->occurrence_id)) {
            \App\Jobs\NotifyOrganizerRegistrationJob::dispatch(
                (int) $row->occurrence_id,
                (int) $row->user_id,
                'org_deleted',
                (int) $authUser->id,
                $row->position ?: null
            )->onQueue('default')->afterCommit();
        }

        $this->dispatchAnnounceUpdate((int) $event->id, $row->occurrence_id ? (int) $row->occurrence_id : null);

        // Лог Staff
        if ($authUser->isStaff()) {
            $orgId = $authUser->getOrganizerIdForStaff();
            if ($orgId) app(StaffLogService::class)->log($authUser, $orgId, 'remove_participant', 'event', $event->id, "Удалил участника из мероприятия: {$event->title}");
        }

        return back()->with('status', __('Регистрация удалена ✅'));
    }

    /**
     * POST /events/{event}/registrations/{registration}/group/create
     */
    public function createGroup(Request $request, Event $event, int $registration)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');

        $this->ensureCanCreateEvents($user);
        $this->ensureCanManageEvent($user, $event);

        $row = DB::table('event_registrations')
            ->where('id', $registration)
            ->where('event_id', (int) $event->id)
            ->first(['id', 'user_id', 'cancelled_at']);

        if (!$row) {
            return back()->with('error', __('Регистрация не найдена.'));
        }

        if (!empty($row->cancelled_at)) {
            return back()->with('error', __('Нельзя создать группу для отменённой регистрации.'));
        }

        try {
            $groupKey = $this->groupService->createGroupForRegistration(
                (int) $event->id,
                (int) $row->user_id
            );

            return back()->with('status', __('Группа создана ✅') . ' ' . $groupKey);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * POST /events/{event}/registrations/group/invite
     */
    public function inviteToGroup(Request $request, Event $event)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');

        $this->ensureCanCreateEvents($user);
        $this->ensureCanManageEvent($user, $event);

        $data = $request->validate([
            'from_user_id' => ['required', 'integer', 'exists:users,id'],
            'to_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        try {
            $this->groupService->inviteToGroup(
                (int) $event->id,
                (int) $data['from_user_id'],
                (int) $data['to_user_id']
            );

            return back()->with('status', __('Приглашение в группу отправлено ✅'));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * PATCH /events/{event}/registrations/{registration}/group/leave
     */
    public function leaveGroup(Request $request, Event $event, int $registration)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');

        $this->ensureCanCreateEvents($user);
        $this->ensureCanManageEvent($user, $event);

        $row = DB::table('event_registrations')
            ->where('id', $registration)
            ->where('event_id', (int) $event->id)
            ->first(['id', 'user_id']);

        if (!$row) {
            return back()->with('error', __('Регистрация не найдена.'));
        }

        try {
            $this->groupService->leaveGroup(
                (int) $event->id,
                (int) $row->user_id
            );

            return back()->with('status', __('Игрок убран из группы ✅'));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
    /**
     * PATCH /events/{event}/registrations/{registration}/note
     */
    public function updateNote(Request $request, Event $event, int $registration)
    {
        $user = $request->user();
        if (!$user) abort(401);

        $this->ensureCanCreateEvents($user);
        $this->ensureCanManageEvent($user, $event);

        $data = $request->validate([
            'organizer_note' => ['nullable', 'string', 'max:500'],
        ]);

        $row = DB::table('event_registrations')
            ->where('id', $registration)
            ->where('event_id', (int) $event->id)
            ->first(['id']);

        if (!$row) abort(404);

        DB::table('event_registrations')
            ->where('id', $registration)
            ->update([
                'organizer_note' => trim((string) ($data['organizer_note'] ?? '')),
                'updated_at'     => now(),
            ]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('status', __('Комментарий сохранён ✅'));
    }

    /**
     * GET /events/{event}/registrations/pdf
     */
    public function exportPdf(Request $request, Event $event)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');

        $this->ensureCanCreateEvents($user);
        $this->ensureCanManageEvent($user, $event);

        $event->loadMissing('gameSettings');

        [$tz, $startsLocal, $endsLocal, $registrations, $location] = $this->resolveExportContext($request, $event, withCreatedAt: true);

        $rawFields    = $request->query('fields', 'name,phone,position');
        $fields       = array_filter(explode(',', is_array($rawFields) ? implode(',', $rawFields) : (string) $rawFields));
        if (empty($fields)) $fields = ['name', 'phone', 'position'];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('events.registrations.pdf', compact(
            'event', 'registrations', 'startsLocal', 'endsLocal', 'tz', 'location', 'fields'
        ))->setPaper('a4', 'portrait');

        $filename = 'registrations-' . $event->id . '-' . now()->format('Ymd') . '.pdf';

        return $pdf->download($filename);
    }

    /**
     * GET /events/{event}/registrations/txt
     */
    public function exportTxt(Request $request, Event $event)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');

        $this->ensureCanCreateEvents($user);
        $this->ensureCanManageEvent($user, $event);

        $event->loadMissing('gameSettings');

        [$tz, $startsLocal, $endsLocal, $registrations, $location] = $this->resolveExportContext($request, $event);

        $posLabels = [
            'setter'   => 'Связующий',
            'outside'  => 'Доигровщик',
            'opposite' => 'Диагональный',
            'middle'   => 'Центральный',
            'libero'   => 'Либеро',
            'reserve'  => 'Резерв',
            'blocker'  => position_name('blocker'),
            'defender' => position_name('defender'),
        ];

        $rawFields    = $request->query('fields', 'name,phone,position');
        $fields       = array_filter(explode(',', is_array($rawFields) ? implode(',', $rawFields) : (string) $rawFields));
        if (empty($fields)) $fields = ['name', 'phone', 'position'];
        $showName     = in_array('name',     $fields, true);
        $showPhone    = in_array('phone',    $fields, true);
        $showPosition = in_array('position', $fields, true);

        $dateLine = '—';
        if ($startsLocal) {
            $dateLine = $startsLocal->format('d.m.Y') . ' · ' . $startsLocal->format('H:i');
            if ($endsLocal) $dateLine .= '–' . $endsLocal->format('H:i');
            $dateLine .= ' (' . $tz . ')';
        }

        $locationLine = '—';
        if ($location) {
            $parts = array_filter([$location->city_name ?? null, $location->address ?? null, $location->name ?? null]);
            $locationLine = implode(', ', $parts) ?: '—';
        }

        $lines = [];
        $lines[] = $event->title;
        $lines[] = 'Дата: ' . $dateLine;
        $lines[] = 'Место: ' . $locationLine;
        $lines[] = 'Участников: ' . $registrations->count();
        $lines[] = str_repeat('─', 50);
        $lines[] = '';

        foreach ($registrations as $i => $r) {
            $fullName = trim(implode(' ', array_filter([
                $r->last_name  ?? '',
                $r->first_name ?? '',
                $r->patronymic ?? '',
            ])));
            $name = $fullName ?: ($r->name ?: ('User #' . $r->user_id));
            if (!empty($r->is_bot)) $name .= ' (бот)';

            $phone    = $r->phone ?: '—';
            $posKey   = $r->position ?? '';
            $posLabel = $posKey ? ($posLabels[$posKey] ?? $posKey) : '—';
            $note     = $r->organizer_note ?? '';

            $line = ($i + 1) . '.';
            if ($showName)     $line .= ' ' . $name;
            if ($showPhone)    $line .= '  |  ' . $phone;
            if ($showPosition) $line .= '  |  ' . $posLabel;
            if ($note !== '')  $line .= '  |  ' . $note;
            $lines[] = $line;
        }

        $lines[] = '';
        $lines[] = str_repeat('─', 50);
        $lines[] = 'Сформировано: ' . now()->setTimezone($tz)->format('d.m.Y H:i') . ' (' . $tz . ')';

        $content  = "\xEF\xBB\xBF" . implode("\n", $lines); // UTF-8 BOM для корректного отображения кириллицы в Windows
        $filename = 'registrations-' . $event->id . '-' . now()->format('Ymd') . '.txt';

        return response($content, 200, [
            'Content-Type'        => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    private function resolveExportContext(Request $request, Event $event, bool $withCreatedAt = false): array
    {
        $occurrenceId = (int) $request->query('occurrence', 0);
        $occurrence   = null;
        if ($occurrenceId) {
            $occurrence = DB::table('event_occurrences')
                ->where('id', $occurrenceId)
                ->where('event_id', (int) $event->id)
                ->first(['id', 'starts_at', 'timezone', 'location_id']);
        }

        $tz          = (string) ($occurrence->timezone ?? $event->timezone ?: 'UTC');
        $startsAt    = $occurrence->starts_at ?? $event->starts_at ?? null;
        $startsLocal = $startsAt ? Carbon::parse($startsAt, 'UTC')->setTimezone($tz) : null;
        $endsLocal   = (!$occurrence && !empty($event->ends_at))
            ? Carbon::parse($event->ends_at, 'UTC')->setTimezone($tz)
            : null;

        $hasOrgNote  = \App\Support\SchemaCache::hasColumn('event_registrations', 'organizer_note');
        $locationId  = $occurrence->location_id ?? $event->location_id ?? null;

        $select = [
            'er.id',
            'er.user_id',
            'er.position',
            $hasOrgNote ? 'er.organizer_note' : DB::raw("NULL::text as organizer_note"),
            'u.name',
            'u.first_name',
            'u.last_name',
            'u.patronymic',
            'u.phone',
            'u.is_bot',
        ];
        if ($withCreatedAt) {
            $select[] = 'er.created_at';
        }

        $registrations = DB::table('event_registrations as er')
            ->join('users as u', 'u.id', '=', 'er.user_id')
            ->where('er.event_id', (int) $event->id)
            ->when($occurrenceId, fn ($q) => $q->where('er.occurrence_id', $occurrenceId))
            ->whereNull('er.cancelled_at')
            ->where(function ($q) {
                $q->whereNull('er.is_cancelled')->orWhere('er.is_cancelled', false);
            })
            ->where(function ($q) {
                $q->whereNull('er.status')->orWhere('er.status', '!=', 'cancelled');
            })
            ->select($select)
            ->orderBy('er.id')
            ->get();

        $location = null;
        if ($locationId && \App\Support\SchemaCache::hasTable('locations')) {
            $location = DB::table('locations as l')
                ->leftJoin('cities as c', 'c.id', '=', 'l.city_id')
                ->where('l.id', (int) $locationId)
                ->first(['l.name', 'l.address', 'c.name as city_name']);
        }

        return [$tz, $startsLocal, $endsLocal, $registrations, $location];
    }

    /**
     * Гендерная квота (only_male/only_female/mixed_5050/mixed_limited) — переиспользует
     * EventRegistrationGuard::checkGenderQuotaForUser(), не дублируя логику.
     * Возвращает текст ошибки, либо null если позиция разрешена.
     */
    private function checkGenderQuota(int $userId, int $occurrenceId, ?int $excludeRegistrationId = null): ?string
    {
        $user       = User::find($userId);
        $occurrence = \App\Models\EventOccurrence::find($occurrenceId);
        if (!$user || !$occurrence) {
            return null;
        }

        $genderResult = app(\App\Services\EventRegistrationGuard::class)
            ->checkGenderQuotaForUser($user, $occurrence, $excludeRegistrationId);

        return $genderResult->errors[0] ?? null;
    }

    // -------------------------------------------------------------------------
    // GET /events/{event}/registrations/broadcast
    // -------------------------------------------------------------------------
    public function broadcastForm(Request $request, Event $event)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');
        $this->ensureCanCreateEvents($user);
        $this->ensureCanManageEvent($user, $event);

        $occurrenceId = (int) $request->query('occurrence', 0);
        if (!$occurrenceId) {
            return redirect()->route('events.registrations.index', ['event' => $event->id])
                ->with('error', __('Выберите конкретную дату для рассылки.'));
        }

        $counts  = $this->buildBroadcastCounts($event->id, $occurrenceId);
        $reach   = $this->buildReach($counts['mainIds']->merge($counts['reserveIds'])->unique()->values()->all());

        return view('events.registrations_broadcast', [
            'event'        => $event,
            'occurrenceId' => $occurrenceId,
            'counts'       => $counts,
            'reach'        => $reach,
        ]);
    }

    // -------------------------------------------------------------------------
    // POST /events/{event}/registrations/broadcast
    // -------------------------------------------------------------------------
    public function broadcastSend(Request $request, Event $event)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');
        $this->ensureCanCreateEvents($user);
        $this->ensureCanManageEvent($user, $event);

        $data = $request->validate([
            'occurrence_id'   => ['required', 'integer', 'min:1'],
            'title'           => ['required', 'string', 'max:255'],
            'body'            => ['required', 'string', 'max:5000'],
            'channels'        => ['required', 'array', 'min:1'],
            'channels.*'      => ['string', 'in:in_app,telegram,vk,max,push'],
            'include_reserve' => ['nullable', 'boolean'],
        ]);

        $occurrenceId   = (int) $data['occurrence_id'];
        $includeReserve = (bool) ($data['include_reserve'] ?? false);
        $channels       = $data['channels'];

        $counts  = $this->buildBroadcastCounts($event->id, $occurrenceId);
        $userIds = $includeReserve
            ? $counts['mainIds']->merge($counts['reserveIds'])->unique()->values()->all()
            : $counts['mainIds']->all();

        // Охват фиксируем ДО постановки в очередь — по тому же $userIds
        $reach = $this->buildReach($userIds);

        BroadcastToRegistrantsJob::dispatch(
            userIds:      $userIds,
            channels:     $channels,
            title:        $data['title'],
            body:         $data['body'],
            eventId:      (int) $event->id,
            occurrenceId: $occurrenceId,
        );

        return redirect()
            ->route('events.registrations.broadcast.form', [
                'event'      => $event->id,
                'occurrence' => $occurrenceId,
            ])
            ->with('broadcast_sent', [
                'queued'   => count($userIds),
                'channels' => $channels,
                'reach'    => $reach,
            ]);
    }

    private function buildBroadcastCounts(int $eventId, int $occurrenceId): array
    {
        $base = DB::table('event_registrations')
            ->where('event_id', $eventId)
            ->where('occurrence_id', $occurrenceId)
            ->where('is_cancelled', false)
            ->whereNull('cancelled_at')
            ->where('status', 'confirmed');

        $mainIds    = (clone $base)->where('position', '!=', 'reserve')->pluck('user_id');
        $reserveIds = (clone $base)->where('position', 'reserve')->pluck('user_id');

        return [
            'mainIds'    => $mainIds,
            'reserveIds' => $reserveIds,
            'mainCount'  => $mainIds->count(),
            'reserveCount' => $reserveIds->count(),
        ];
    }

    private function buildReach(array $userIds): array
    {
        if (empty($userIds)) {
            return ['total' => 0, 'tg' => 0, 'vk' => 0, 'max' => 0, 'push' => 0];
        }

        $row = DB::table('users')
            ->whereIn('id', $userIds)
            ->selectRaw("
                COUNT(*) AS total,
                COUNT(telegram_id) FILTER (WHERE telegram_id IS NOT NULL AND telegram_id <> '') AS tg,
                COUNT(vk_id)       FILTER (WHERE vk_id IS NOT NULL AND vk_id <> '')             AS vk,
                COUNT(max_chat_id) FILTER (WHERE max_chat_id IS NOT NULL AND max_chat_id <> '') AS max_c
            ")
            ->first();

        $push = (int) DB::table('device_tokens')
            ->whereIn('user_id', $userIds)
            ->where('is_active', true)
            ->distinct('user_id')
            ->count('user_id');

        return [
            'total' => (int) $row->total,
            'tg'    => (int) $row->tg,
            'vk'    => (int) $row->vk,
            'max'   => (int) $row->max_c,
            'push'  => $push,
        ];
    }

    private function ensureCanCreateEvents($user): void
    {
        if (!$user) abort(403);

        $role = (string) ($user->role ?? 'user');
        if (!in_array($role, ['admin', 'organizer', 'staff'], true)) {
            \App\Services\EventAccessService::denyNonOrganizer($user);
        }
    }

    private function ensureCanManageEvent($user, Event $event): void
    {
        // Владелец ИЛИ staff у владельца — роль organizer не отменяет
        // staff-назначение на чужих мероприятиях.
        if (!app(\App\Services\EventAccessService::class)->canManageEvent($user, (int) $event->organizer_id)) {
            abort(403);
        }
    }
}