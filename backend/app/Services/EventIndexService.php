<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventOccurrence;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EventIndexService
{
    private EventVisibilityService $visibility;

    private bool $hasOccurrences;
    private bool $hasRegistrations;
    private bool $hasCancelledAt;
    private bool $hasIsCancelled;
    private bool $hasStatus;

    private array $locationColumns;

    public function __construct(EventVisibilityService $visibility)
    {
        $this->visibility = $visibility;

        $this->hasOccurrences   = \App\Support\SchemaCache::hasTable('event_occurrences');
        $this->hasRegistrations = \App\Support\SchemaCache::hasTable('event_registrations');

        $this->hasCancelledAt = $this->hasRegistrations && \App\Support\SchemaCache::hasColumn('event_registrations', 'cancelled_at');
        $this->hasIsCancelled = $this->hasRegistrations && \App\Support\SchemaCache::hasColumn('event_registrations', 'is_cancelled');
        $this->hasStatus      = $this->hasRegistrations && \App\Support\SchemaCache::hasColumn('event_registrations', 'status');

        $this->locationColumns = $this->detectLocationColumns();
    }
    private function applyActiveOccurrenceScope($query): void
    {
        if (\App\Support\SchemaCache::hasColumn('event_occurrences', 'cancelled_at')) {
            $query->whereNull('cancelled_at');
        }
    
        if (\App\Support\SchemaCache::hasColumn('event_occurrences', 'is_cancelled')) {
            $query->where(function ($q) {
                $q->whereNull('is_cancelled')
                  ->orWhere('is_cancelled', false);
            });
        }
    }
    /*
    |--------------------------------------------------------------------------
    | ENTRY POINT
    |--------------------------------------------------------------------------
    */

    public function handle(Request $request)
    {
        $user   = auth()->user();
        $userId = (int) ($user?->id ?? 0);

        $role = strtolower(trim((string) ($user?->role ?? 'user')));
        $isAdmin = in_array($role, ['admin','superadmin','owner','root'], true);

        $direction = trim((string) $request->query('direction',''));
        $format    = trim((string) $request->query('format',''));

        $levelRaw = $request->query('level');
        $level = ($levelRaw === null || $levelRaw === '') ? null : (int) $levelRaw;
        $location = trim((string) $request->query('location', ''));
        
        if (!in_array($direction, ['', 'classic', 'beach'], true)) {
            $direction = '';
        }

        if ($this->hasOccurrences) {
            return $this->occurrenceIndex($user, $userId, $isAdmin, $direction, $format, $level, $location);
        }

        return $this->legacyIndex($user, $userId, $isAdmin, $direction, $format, $level);
    }

    /*
    |--------------------------------------------------------------------------
    | OCCURRENCE INDEX
    |--------------------------------------------------------------------------
    */

    /**
     * Базовый запрос туров ленты: активные туры + фильтр города/региона (кэмпы и многодневные — всем) + правила видимости
     * (приватность, направление, формат, уровень, локация, бренд). Окно дат и сортировка — снаружи.
     * $cityFilter=false — без фильтра города (блок «Скоро» применяет свой: кэмпы и мастер-классы всем, турниры по региону).
     */
    public function buildOccurrenceQuery($user, int $userId, bool $isAdmin, string $direction, string $format, ?int $level, string $location = '', bool $cityFilter = true)
    {
        $occQ = EventOccurrence::query()
            ->with([
                'event.location:' . implode(',', $this->locationColumns),
                'event.location.city:id,name,region,timezone',
                'event.gameSettings:event_id,subtype,libero_mode,max_players,reserve_players_max,registration_by_roles,gender_policy,gender_limited_side,gender_limited_reg_starts_days_before',
                'event.media'
            ]);
        
        $this->applyActiveOccurrenceScope($occQ);
        // applyDateFilter() (скрыть уже завершившиеся) применяется ниже — только к окнам «с сегодняшнего дня»;
        // окна в прошлом (архив дат, стрелка ‹) показывают и завершённые мероприятия.
        
        $occQ->orderBy('starts_at', 'asc');

        // Гео-фильтр: страна/город из поп-апа и кнопки-булавки; по умолчанию — город пользователя (с регионом)
        $cityIdQuery = $cityFilter ? EventGeoFilter::cityIdQuery(EventGeoFilter::resolve(request(), $user)) : null;
        if ($cityIdQuery) {
            // Кэмпы и другие многодневные мероприятия (длительность ≥ 24 ч) показываем всем регионам: на них едут из
            // других городов. Фильтр города к ним не применяется; остальные фильтры (приватность, направление, уровень…) действуют.
            $occQ->where(function ($cityOrMultiDay) use ($cityIdQuery) {
                $cityOrMultiDay->whereHas('event', function ($eq) use ($cityIdQuery) {
                    $eq->whereHas('location', fn ($lq) => $lq->whereIn('city_id', $cityIdQuery));
                })
                ->orWhere('event_occurrences.duration_sec', '>=', 86400)
                ->orWhereHas('event', fn ($eq) => $eq->where('format', 'camp'));
            });
        }

        // Staff: получаем organizer_id своего организатора
        $staffOrganizerIds = [];
        if ($userId > 0 && $user) { // помощник — независимо от собственной роли
            $staffOrganizerIds = \DB::table('organizer_staff')
                ->where('staff_user_id', $userId)
                ->pluck('organizer_id')
                ->map(fn($v) => (int)$v)
                ->all();
        }

        // Приватные события к которым у пользователя есть доступ по токену
        $privateAccessEventIds = [];
        if ($userId > 0) {
            $privateAccessEventIds = \DB::table('event_private_accesses')
                ->where('user_id', $userId)
                ->pluck('event_id')
                ->map(fn($v) => (int)$v)
                ->all();
        }

        $occQ->whereHas('event', function ($q) use ($user,$userId,$isAdmin,$direction,$format,$level,$location,$staffOrganizerIds,$privateAccessEventIds) {

            if (!$isAdmin) {
                $q->where(function ($outer) use ($userId, $staffOrganizerIds, $privateAccessEventIds) {

                    // 1. Обычные публичные мероприятия с записью
                    $outer->where(function ($w) {
                        $w->where('allow_registration', true)
                          ->where('is_private', false);
                    });

                    // 2. Оплаченные рекламные (публичные)
                    $outer->orWhere(function ($w) {
                        $w->where('allow_registration', false)
                          ->where('is_private', false)
                          ->where(function ($ww) {
                              $ww->where('ad_payment_status', 'paid')
                                 ->orWhere(function ($old) {
                                     // Старые события до введения системы оплаты
                                     $old->whereNull('ad_payment_status')
                                         ->where('created_at', '<', '2026-04-13 00:00:00');
                                 });
                          });
                    });

                    // 2b. White-label: мероприятия бренда текущего приложения (в т.ч. приватные)
                    $brandId = $this->visibility->currentBrandId();
                    if ($brandId !== null && \App\Support\SchemaCache::hasColumn('events', 'brand_id')) {
                        $outer->orWhere(function ($w) use ($brandId) {
                            $w->where('brand_id', $brandId)->where('allow_registration', true);
                        });
                    }

                    // 3. Приватные события по которым был доступ по токену
                    if (!empty($privateAccessEventIds)) {
                        $outer->orWhereIn('id', $privateAccessEventIds);
                    }

                    // 4. Свои события (Organizer/Staff) — все включая приватные и неоплаченные
                    if ($userId > 0) {
                        if (\App\Support\SchemaCache::hasColumn('events', 'organizer_id')) {
                            $outer->orWhere('organizer_id', $userId);
                        }
                        foreach (['created_by', 'creator_user_id', 'created_user_id'] as $col) {
                            if (\App\Support\SchemaCache::hasColumn('events', $col)) {
                                $outer->orWhere($col, $userId);
                            }
                        }
                    }

                    // 5. Staff видит все события своего Organizer
                    if (!empty($staffOrganizerIds) && \App\Support\SchemaCache::hasColumn('events', 'organizer_id')) {
                        $outer->orWhereIn('organizer_id', $staffOrganizerIds);
                    }
                });
            }

            if ($direction !== '') {
                $q->where('direction', $direction);
            }

            if ($format !== '') {
                $q->where('format', $format);
            }
            
            $this->applyLevelFilterVariantB($q, $direction, $level);

            $this->visibility->applyPrivateVisibilityScope($q, $user, '');

            // White-label: приложение видит только мероприятия организаторов
            // своего бренда; основное приложение (is_default) видит все бренды
            // (приватность уже отфильтрована выше, это ортогональная ось).
            if (\App\Support\SchemaCache::hasColumn('events', 'brand_id')) {
                $currentBrand = app(\App\Models\Brand::class);
                if (!$currentBrand->is_default) {
                    $q->where('brand_id', $currentBrand->id);
                }
            }

            if ($location !== '') {
                $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $location) . '%';
                $q->whereHas('location', function ($lq) use ($like) {
                    $lq->where(function ($w) use ($like) {
                        $w->where('name', 'ilike', $like)
                          ->orWhere('address', 'ilike', $like);
                    });
                });
            }
        });

        return $occQ;
    }

    private function occurrenceIndex($user, int $userId, bool $isAdmin, string $direction, string $format, ?int $level, string $location = '')
    {
        $occQ = $this->buildOccurrenceQuery($user, $userId, $isAdmin, $direction, $format, $level, $location);

        // Окно — 10 календарных дней подряд, а НЕ 10 ближайших дат где реально
        // есть события — иначе чипы дней показывали бы только дни с событиями,
        // и зелёная точка "есть события" была бы бессмысленна (у всех показанных
        // дней она есть). Стартовый день окна определяется так:
        // 1) явный ?date=YYYY-MM-DD — уважаем всегда (не ломать ссылки шаринга/
        //    анонсов, которые могут указывать на конкретный день серии);
        // 2) иначе ?offset= (legacy-пагинация ±10 дней, старые ссылки/закладки);
        // 3) иначе — ближайший день (от сегодня), где по ТЕКУЩИМ фильтрам
        //    (направление/город/уровень/локация — уже применены в whereHas выше)
        //    есть хотя бы одно мероприятие; если фильтрам ничего не соответствует
        //    вообще — сегодня (пустая лента с плашками "нет мероприятий").
        $windowTz = \App\Support\DateTime::effectiveUserTz($user);
        $today    = Carbon::now($windowTz)->startOfDay();

        $archiveFloorUtc = (clone $occQ)->reorder()->min('starts_at');
        $archiveFloor    = $archiveFloorUtc
            ? Carbon::parse($archiveFloorUtc, 'UTC')->setTimezone($windowTz)->startOfDay()
            : (clone $today);
        if ($archiveFloor->gt($today)) {
            $archiveFloor = clone $today;
        }

        $dateParam    = trim((string) request('date', ''));
        $explicitDate = null;
        if ($dateParam !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateParam)) {
            try {
                $explicitDate = Carbon::createFromFormat('Y-m-d', $dateParam, $windowTz)->startOfDay();
            } catch (\Throwable $e) {
                $explicitDate = null;
            }
        }

        if ($explicitDate) {
            // Прошедшая дата открывает архив; раньше границы архива (самая ранняя запись) не уходим —
            // пустое окно из далёкого прошлого бессмысленно.
            $windowStart = $explicitDate->lt($archiveFloor) ? clone $archiveFloor : $explicitDate;
        } else {
            $offset = max(0, (int) request('offset', 0));
            if ($offset > 0) {
                $windowStart = (clone $today)->addDays($offset * 10);
            } else {
                // Без явной даты лента ВСЕГДА открывается с сегодняшнего дня (даже если сегодня событий нет —
                // тогда у дня будет плашка «нет мероприятий»); раньше окно прыгало на ближайший день с событиями.
                $windowStart = clone $today;
            }
        }

        $windowEnd = (clone $windowStart)->addDays(9)->endOfDay();

        if (!$windowStart->lt($today)) {
            $this->applyDateFilter($occQ);
        }

        $occurrences = $occQ
            ->where('starts_at', '>=', $windowStart->clone()->setTimezone('UTC'))
            ->where('starts_at', '<=', $windowEnd->clone()->setTimezone('UTC'))
            ->paginate(500);

        /*
        |--------------------------------------------------------------------------
        | REGISTRATION SNAPSHOT
        |--------------------------------------------------------------------------
        */

        $occurrenceIds = $occurrences->pluck('id')->all();

        $registeredCounts = $this->registrationSnapshot($occurrenceIds);

        /*
        |--------------------------------------------------------------------------
        | USER REGISTRATIONS
        |--------------------------------------------------------------------------
        */

        $userRegistrations = $this->userRegistrations($user, $occurrenceIds);

        /*
        |--------------------------------------------------------------------------
        | ENRICH OCCURRENCES
        |--------------------------------------------------------------------------
        */

        foreach ($occurrences as $occ) {

            $registered = $registeredCounts[$occ->id] ?? 0;

            // Ёмкость даты (авто увеличение кворума); не расширена — max_players даты ?? мероприятия, как раньше
            $maxPlayers = app(OccurrenceLimitService::class)->maxPlayers($occ);

            $occ->availability = [
                'registered' => $registered,
                'remaining'  => max(0, $maxPlayers - $registered),
                'max'        => $maxPlayers,
            ];

            $isJoined = in_array((int)$occ->id, $userRegistrations, true);

         
            $quick = app(\App\Services\EventRegistrationGuard::class)->quickCheck($user, $occ);
            
            $occ->join = !$quick->allowed
                ? (object)['allowed' => false, 'code' => $quick->code, 'message' => $quick->message]
                : (object)['allowed' => !$isJoined, 'code' => null,
                'message' => $isJoined ? __('Вы уже записаны.') : null];

            $occ->cancel = (object)[
                'allowed' => $isJoined,
                'message' => null,
            ];
        }

        [$joinedIds,$restrictedIds] = $this->joinedIds('occurrence_id');

        $occurrenceIdsForLikes = $occurrences->pluck('id')->filter()->unique()->values()->all();
        [$eventLikeCounts, $likedEventIds] = $this->eventLikesData($occurrenceIdsForLikes, $userId);

        $now = now('UTC');
        $activeLocationNames = DB::table('locations as l')
            ->whereExists(function ($sub) use ($now) {
                $sub->selectRaw('1')
                    ->from('event_occurrences as eo')
                    ->join('events as e', 'e.id', '=', 'eo.event_id')
                    ->where(function ($w) {
                        $w->whereColumn('eo.location_id', 'l.id')
                          ->orWhereColumn('e.location_id', 'l.id');
                    })
                    ->where('eo.starts_at', '>', $now)
                    ->whereNull('eo.cancelled_at');
            })
            ->orderBy('l.name')
            ->pluck('l.name');

        // Блок «Скоро: кемпы, мастер-классы, турниры» — только на обычной ленте (без фильтров формата/направления/уровня/локации);
        // показывает события позже первых FEED_SKIP_DAYS (4) дней окна (раньше — позже всего окна в 10 дней), порядок случайный
        $upcomingSpecial = ($format === '' && $direction === '' && $level === null && $location === '' && self::ratingFilterFromRequest() === [null, null])
            ? app(\App\Services\UpcomingSpecialService::class)->forUser($user, $windowStart->clone()->addDays(\App\Services\UpcomingSpecialService::FEED_SKIP_DAYS)->setTimezone('UTC'))
            : ['occurrences' => collect(), 'card' => []];

        return view('events.index',[
            'geoTree' => EventGeoFilter::tree($user),
            'geoSel' => EventGeoFilter::resolve(request(), $user),
            'upcomingSpecial' => $upcomingSpecial,
            'occurrences' => $occurrences,
            'joinedOccurrenceIds' => $joinedIds,
            'restrictedOccurrenceIds' => $restrictedIds,
            'events' => collect(),
            'joinedEventIds' => [],
            'restrictedEventIds' => [],
            'activeLocationNames' => $activeLocationNames,
            'windowStartDate' => $windowStart->format('Y-m-d'),
            'archiveFloorDate' => $archiveFloor->format('Y-m-d'),
            'eventLikeCounts' => $eventLikeCounts,
            'likedEventIds' => $likedEventIds,
        ]);
    }

    /**
     * «Игры рядом со мной»: ближайшие игры по расстоянию до площадок (радиус $radiusKm), по ВСЕМУ списку будущих игр
     * (окно 30 дней), с теми же фильтрами направления/формата/уровня/локации/рейтинга и правилами видимости, что у ленты;
     * фильтр города не применяется. Координаты используются только для расчёта и нигде не сохраняются и не логируются.
     *
     * @return array{occurrences: \Illuminate\Support\Collection, card: array}
     */
    public function nearby($user, float $lat, float $lng, string $direction, string $format, ?int $level, string $location, int $radiusKm = 50, int $limit = 30, ?string $date = null): array
    {
        $userId  = (int) ($user?->id ?? 0);
        $role    = strtolower(trim((string) ($user?->role ?? 'user')));
        $isAdmin = in_array($role, ['admin', 'superadmin', 'owner', 'root'], true);
        if (!in_array($direction, ['', 'classic', 'beach'], true)) {
            $direction = '';
        }

        $q = $this->buildOccurrenceQuery($user, $userId, $isAdmin, $direction, $format, $level, $location, false);
        $this->applyDateFilter($q);
        $nowUtc = now('UTC');
        $q->reorder()->orderBy('starts_at', 'asc')
            ->where('starts_at', '>=', $nowUtc)->where('starts_at', '<=', $nowUtc->copy()->addDays(30));
        // выбрана пилюля даты — только этот календарный день (в часовом поясе пользователя, как и пилюли ленты)
        if ($date !== null) {
            $tz    = \App\Support\DateTime::effectiveUserTz($user);
            $start = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $date, $tz)->startOfDay()->utc();
            $q->where('starts_at', '>=', $start)->where('starts_at', '<', $start->copy()->addDay());
        }

        $scored = [];
        foreach ($q->limit(800)->get() as $occ) {
            $loc = $occ->event?->location;
            if (!$loc || $loc->lat === null || $loc->lng === null) {
                continue;
            }
            $dLat = deg2rad((float) $loc->lat - $lat);
            $dLng = deg2rad((float) $loc->lng - $lng);
            $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad((float) $loc->lat)) * sin($dLng / 2) ** 2;
            $km = 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
            if ($km > $radiusKm) {
                continue;
            }
            $scored[] = ['occ' => $occ, 'km' => $km];
        }
        usort($scored, fn ($x, $y) => [$x['km'], $x['occ']->starts_at] <=> [$y['km'], $y['occ']->starts_at]);
        $scored = array_slice($scored, 0, $limit);

        $occs = collect($scored)->map(function ($s) {
            $s['occ']->nearby_km = \App\Services\InviteCandidatesService::roundKm($s['km']);

            return $s['occ'];
        })->values();

        return ['occurrences' => $occs, 'card' => $occs->isEmpty() ? [] : $this->cardData($user, $occs)];
    }

    /**
     * Данные для events/_card.blade.php вне ленты (блок «Скоро»): обогащает туры (availability/join/cancel — как в occurrenceIndex)
     * и отдаёт массивы для карточки (записи пользователя, лайки). Саму ленту не затрагивает.
     *
     * @param \Illuminate\Support\Collection $occurrences коллекция EventOccurrence
     */
    public function cardData($user, \Illuminate\Support\Collection $occurrences): array
    {
        $userId        = (int) ($user?->id ?? 0);
        $occurrenceIds = $occurrences->pluck('id')->all();
        $registered    = $this->registrationSnapshot($occurrenceIds);
        $userRegs      = $this->userRegistrations($user, $occurrenceIds);

        foreach ($occurrences as $occ) {
            $reg = $registered[$occ->id] ?? 0;
            $max = app(OccurrenceLimitService::class)->maxPlayers($occ);

            $occ->availability = ['registered' => $reg, 'remaining' => max(0, $max - $reg), 'max' => $max];

            $isJoined = in_array((int) $occ->id, $userRegs, true);
            $quick    = app(\App\Services\EventRegistrationGuard::class)->quickCheck($user, $occ);

            $occ->join = !$quick->allowed
                ? (object) ['allowed' => false, 'code' => $quick->code, 'message' => $quick->message]
                : (object) ['allowed' => !$isJoined, 'code' => null, 'message' => $isJoined ? __('Вы уже записаны.') : null];

            $occ->cancel = (object) ['allowed' => $isJoined, 'message' => null];
        }

        [$joinedIds, $restrictedIds] = $this->joinedIds('occurrence_id');
        [$likeCounts, $likedIds]     = $this->eventLikesData($occurrenceIds, $userId);

        return [
            'joinedOccurrenceIds'     => $joinedIds,
            'restrictedOccurrenceIds' => $restrictedIds,
            'eventLikeCounts'         => $likeCounts,
            'likedEventIds'           => $likedIds,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | EVENT LIKES (счётчики + отметки текущего пользователя, events/_card.blade.php)
    | Ключ — occurrence_id (конкретный тур), а не event_id (серия) — иначе лайк
    | на одной дате повторяющегося мероприятия показывался бы на всех датах.
    |--------------------------------------------------------------------------
    */

    private function eventLikesData(array $occurrenceIds, int $userId): array
    {
        if (empty($occurrenceIds) || !\App\Support\SchemaCache::hasTable('event_likes')) {
            return [[], []];
        }

        $counts = DB::table('event_likes')
            ->selectRaw('occurrence_id, count(*) as likes')
            ->whereIn('occurrence_id', $occurrenceIds)
            ->groupBy('occurrence_id')
            ->pluck('likes', 'occurrence_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        $likedOccurrenceIds = [];
        if ($userId > 0) {
            $likedOccurrenceIds = DB::table('event_likes')
                ->where('user_id', $userId)
                ->whereIn('occurrence_id', $occurrenceIds)
                ->pluck('occurrence_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        return [$counts, $likedOccurrenceIds];
    }

    /*
    |--------------------------------------------------------------------------
    | REGISTRATION SNAPSHOT
    |--------------------------------------------------------------------------
    */

    private function registrationSnapshot(array $occurrenceIds): array
    {
        if (!$this->hasRegistrations || empty($occurrenceIds)) {
            return [];
        }

        $rows = DB::table('event_registrations')
            ->selectRaw('occurrence_id, count(*) as registered')
            ->whereIn('occurrence_id', $occurrenceIds)
            ->when($this->hasCancelledAt, fn($q)=>$q->whereNull('cancelled_at'))
            ->when($this->hasIsCancelled, function ($q) {
                $q->where(function ($w) {
                    $w->whereNull('is_cancelled')
                      ->orWhere('is_cancelled', false);
                });
            })
            ->when($this->hasStatus, fn($q)=>$q->where('status','confirmed'))
            ->groupBy('occurrence_id')
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $result[(int)$row->occurrence_id] = (int)$row->registered;
        }

        return $result;
    }

    /*
    |--------------------------------------------------------------------------
    | USER REGISTRATIONS
    |--------------------------------------------------------------------------
    */

    private function userRegistrations($user, array $occurrenceIds): array
    {
        if (!$user || empty($occurrenceIds)) {
            return [];
        }

        $regIds = DB::table('event_registrations')
            ->where('user_id', $user->id)
            ->whereIn('occurrence_id', $occurrenceIds)
            ->when($this->hasCancelledAt, fn($q) => $q->whereNull('cancelled_at'))
            ->when($this->hasIsCancelled, function ($q) {
                $q->where(function ($w) {
                    $w->whereNull('is_cancelled')
                      ->orWhere('is_cancelled', false);
                });
            })
            ->when($this->hasStatus, fn($q) => $q->where('status', 'confirmed'))
            ->pluck('occurrence_id')
            ->map(fn($v) => (int)$v);

        // Добавляем occurrence_id из командных турниров (по occurrence_id)
        $teamIds = DB::table('event_team_members')
            ->join('event_teams', 'event_teams.id', '=', 'event_team_members.event_team_id')
            ->where('event_team_members.user_id', $user->id)
            ->whereIn('event_team_members.confirmation_status', ['confirmed', 'joined'])
            ->whereIn('event_teams.status', ['draft', 'ready', 'pending_members', 'submitted', 'confirmed', 'approved'])
            ->whereIn('event_teams.occurrence_id', $occurrenceIds)
            ->pluck('event_teams.occurrence_id')
            ->map(fn($v) => (int)$v);

        // Для командных турниров: если игрок в команде по event_id — считать записанным
        // на все occurrences этого турнира (команды могут быть привязаны к другой дате)
        $tournamentEventIds = DB::table('event_team_members as etm')
            ->join('event_teams as et', 'et.id', '=', 'etm.event_team_id')
            ->join('events as e', 'e.id', '=', 'et.event_id')
            ->where('etm.user_id', $user->id)
            ->whereIn('etm.confirmation_status', ['confirmed', 'joined'])
            ->whereIn('et.status', ['draft', 'ready', 'pending_members', 'submitted', 'confirmed', 'approved'])
            ->whereIn('e.registration_mode', ['team_classic', 'team_beach'])
            ->distinct()
            ->pluck('et.event_id');

        if ($tournamentEventIds->isNotEmpty()) {
            $tournamentOccIds = DB::table('event_occurrences')
                ->whereIn('event_id', $tournamentEventIds)
                ->whereIn('id', $occurrenceIds)
                ->pluck('id')
                ->map(fn($v) => (int)$v);
            $teamIds = $teamIds->merge($tournamentOccIds);
        }

        return $regIds->merge($teamIds)->unique()->values()->all();
    }

    /*
    |--------------------------------------------------------------------------
    | LEGACY INDEX
    |--------------------------------------------------------------------------
    */

    private function legacyIndex($user,int $userId,bool $isAdmin,string $direction,string $format,?int $level)
    {
        $eventsQ = Event::query();

        if (!$isAdmin) {
            $eventsQ->where(function($q) {
                $q->where('allow_registration', true)
                  ->orWhere(function($w) {
                      $w->where('allow_registration', false)
                        ->where(function($ww) {
                            $ww->where('ad_payment_status', 'paid')
                               ->orWhereNull('ad_payment_status');
                        });
                  });
            });
        }

        if ($direction !== '') {
            $eventsQ->where('direction',$direction);
        }

        if ($format !== '') {
            $eventsQ->where('format',$format);
        }

        $this->applyLevelFilterVariantB($eventsQ,$direction,$level);

        $this->visibility->applyPrivateVisibilityScope($eventsQ,$user,'events.');

        $events = $eventsQ->orderByDesc('id')->get();

        [$joinedIds,$restrictedIds] = $this->joinedIds('event_id');

        return view('events.index',[
            'events'=>$events,
            'joinedEventIds'=>$joinedIds,
            'restrictedEventIds'=>$restrictedIds,
            'occurrences'=>collect(),
            'joinedOccurrenceIds'=>[],
            'restrictedOccurrenceIds'=>[]
        ]);
    }

   /*
    |--------------------------------------------------------------------------
    | DATE FILTER
    |--------------------------------------------------------------------------
    */
    private function applyDateFilter($query): void
    {
        if (!\App\Support\SchemaCache::hasColumn('event_occurrences','starts_at')) {
            return;
        }
    
        $now = Carbon::now('UTC');
    
        /*
        |--------------------------------------------------------------------------
        | Если есть ends_at
        |--------------------------------------------------------------------------
        */
    
        if (\App\Support\SchemaCache::hasColumn('event_occurrences','ends_at')) {
    
            $query->where(function($q) use ($now){
    
                $q->where(function($w) use ($now){
                    $w->whereNotNull('ends_at')
                      ->where('ends_at','>', $now);
                })
    
                ->orWhere(function($w) use ($now){
                    $w->whereNull('ends_at')
                      ->where('starts_at','>', $now);
                });
    
            });
    
            return;
        }
    
        /*
        |--------------------------------------------------------------------------
        | Если ends_at нет — считаем через duration_sec
        |--------------------------------------------------------------------------
        */
    
        if (\App\Support\SchemaCache::hasColumn('event_occurrences','duration_sec')) {
    
            $query->whereRaw(
                // COALESCE: у тура без записанной длительности (NULL) конец = начало — иначе выражение даёт NULL и тур пропадает из ленты
                "starts_at + (COALESCE(duration_sec, 0) * interval '1 second') > ?",
                [$now]
            );
    
            return;
        }
    
        /*
        |--------------------------------------------------------------------------
        | fallback
        |--------------------------------------------------------------------------
        */
    
        $query->where('starts_at','>', $now);
    }
    /*
    |--------------------------------------------------------------------------
    | LEVEL FILTER
    |--------------------------------------------------------------------------
    */

    /**
     * Публичный — переиспользуется VolleyballSchoolController для фильтра
     * по уровню в списке мероприятий на странице школы (та же логика, что /events).
     */
    public static function applyLevelFilterVariantB($q,string $direction,?int $level): void
    {
        // ползунок /events: ?rating_min=&rating_max= (приоритетнее старого ?level=)
        [$rf, $rt] = self::ratingFilterFromRequest();
        if ($rf !== null || $rt !== null) {
            self::applyRatingRangeFilter($q, $direction, $rf, $rt);
            return;
        }

        if (is_null($level)) return;

        // Уровень платформы → диапазон рейтинга; в выдачу попадают мероприятия, чей диапазон ПЕРЕСЕКАЕТСЯ с ним (этап 3)
        $range = \App\Services\LevelScaleService::platformRange($level);

        self::applyRatingRangeFilter($q, $direction, $range['from'], $range['to']);
    }

    /** Границы фильтра рейтинга из запроса (rating_min/rating_max, 1.00–7.00, запятая допустима). @return array{0:?string,1:?string} */
    public static function ratingFilterFromRequest(): array
    {
        $out = [];
        foreach (['rating_min', 'rating_max'] as $k) {
            $v = \App\Services\RatingRangeService::parseInput(request()->query($k));
            $out[] = ($v === false || $v === null || $v === '') ? null : number_format((float) $v, 2, '.', '');
        }

        return $out;
    }

    /** Фильтр по диапазону рейтинга [from; to] (пересечение с диапазоном мероприятия; у мероприятия обе границы заданы). */
    public static function applyRatingRangeFilter($q,string $direction,?string $from,?string $to): void
    {
        if ($from === null && $to === null) return;
        $from = $from ?? '1.00';
        $to   = $to   ?? '7.00';

        $apply = function ($qq, string $d) use ($from,$to) {
            if (!\App\Support\SchemaCache::hasColumn('events', $d.'_rating_min')) return;
            // пересечение; мероприятие без границы с какой-то стороны — открыто с этой стороны
            $qq->whereRaw('COALESCE('.$d.'_rating_min, 1) <= ?', [$to])->whereRaw('COALESCE('.$d.'_rating_max, 7) >= ?', [$from]);
        };

        if ($direction === 'beach')   { $apply($q,'beach');   return; }
        if ($direction === 'classic') { $apply($q,'classic'); return; }

        $q->where(function ($outer) use ($apply){
            $outer->where(fn($c)=>$apply($c,'classic'))
                  ->orWhere(fn($b)=>$apply($b,'beach'));
        });
    }

    /*
    |--------------------------------------------------------------------------
    | JOINED IDS
    |--------------------------------------------------------------------------
    */

    /** Туры и события, на которые пользователь уже записан (для блока «Скоро»: рекламировать их не нужно). @return array{0: array, 1: array} */
    public function joinedForUpcoming(): array
    {
        return [$this->joinedIds('occurrence_id')[0], $this->joinedIds('event_id')[0]];
    }

    private function joinedIds(string $column): array
    {
        $user = auth()->user();

        if (!$user || !$this->hasRegistrations) {
            return [[],[]];
        }

        $ids = DB::table('event_registrations')
            ->where('user_id', $user->id)
            ->when($this->hasCancelledAt, fn($q) => $q->whereNull('cancelled_at'))
            ->when($this->hasIsCancelled, function ($q) {
                $q->where(function ($w) {
                    $w->whereNull('is_cancelled')
                      ->orWhere('is_cancelled', false);
                });
            })
            ->when($this->hasStatus, fn($q) => $q->where('status', 'confirmed'))
            ->pluck($column)
            ->map(fn($v)=>(int)$v);

        // Добавляем occurrence_id из командных турниров (event_team_members)
        if ($column === 'occurrence_id') {
            $teamIds = DB::table('event_team_members')
                ->join('event_teams', 'event_teams.id', '=', 'event_team_members.event_team_id')
                ->where('event_team_members.user_id', $user->id)
                ->whereIn('event_team_members.confirmation_status', ['confirmed', 'joined'])
                ->whereIn('event_teams.status', ['draft', 'ready', 'pending_members', 'submitted', 'confirmed', 'approved'])
                ->whereNotNull('event_teams.occurrence_id')
                ->pluck('event_teams.occurrence_id')
                ->map(fn($v) => (int)$v);

            $ids = $ids->merge($teamIds);
        }

        return [
            $ids->unique()->values()->all(),
            [],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | LOCATION COLUMNS DETECTION
    |--------------------------------------------------------------------------
    */

    private function detectLocationColumns(): array
    {
        $cols = ['id','name','address','city_id'];

        foreach (['lat','lng','latitude','longitude'] as $c) {
            if (\App\Support\SchemaCache::hasColumn('locations',$c)) {
                $cols[] = $c;
            }
        }

        return $cols;
    }
}