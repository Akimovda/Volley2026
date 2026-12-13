<?php
	
	namespace App\Services;
	
	use App\Models\User;
	use App\Models\EventOccurrence;
	use App\Models\OccurrenceWaitlist;
	use App\Services\EventRoleSlotService;
	use Illuminate\Support\Carbon;
	use Illuminate\Support\Facades\Schema;
	use Illuminate\Support\Collection;
	
	final class EventRegistrationGuard
	{
		private EventRoleSlotService $slotService;
		private TournamentTeamService $teamService;

		public function __construct(EventRoleSlotService $slotService, TournamentTeamService $teamService)
		{
			$this->slotService = $slotService;
			$this->teamService = $teamService;
		}
		
		public function check(
			?User $user,
			EventOccurrence $occurrence,
			array $context = []
		): GuardResult {
			
			$result = GuardResult::allow([
				'free_positions' => [],
				'is_registered'  => false,
				'user_position'  => null,
			]);
			
			$result->meta['is_registered'] = false;
			$result->meta['user_position'] = null;
			
			$position = $this->normalizePosition($context);
			$event = $occurrence->event;
			
			if (!$event) {
				$result->errors[] = 'Событие не найдено.';
				return $result;
			}

			// Командный турнир — прямая запись заблокирована.
			// Сначала проверяем окно регистрации (чтобы UI мог показать «откроется ...» / «закрыта»),
			// затем добавляем неблокирующую подсказку «нужна команда».
			if (in_array((string)($event->registration_mode ?? ''), ['team_classic', 'team_beach'], true)) {
				$nowUtc = Carbon::now('UTC');
				$tz     = (string)($event?->timezone ?? 'Europe/Moscow');

				// Счётчик команд вычисляем один раз — нужен во всех ранних возвратах
				// tournament_teams_count (events) — авторитетный источник (см. CLAUDE.md);
				// effectiveGameSettings()->teams_count (event_game_settings) может быть устаревшим
				// значением GameCalculator и расходиться с реальным лимитом команд.
				$teamsMax         = (int)(
					$event->tournament_teams_count
					?: $event->tournamentSetting?->teams_count
					?: $occurrence->effectiveGameSettings()->teams_count
					?: 0
				);
				// Канонический подсчёт (исключает и лиговый, и событийный резерв,
				// см. мини-диагностику event 395, 2026-07-16) — TournamentTeamService::countRegisteredTeams().
				// Это и есть реальный путь seatline AJAX (/occurrences/{id}/availability →
				// EventsController::availabilityOccurrence() → сюда) — buildAvailabilitySnapshot()
				// ниже по методу для team_classic/team_beach недостижим (эта ветка всегда возвращает раньше).
				$teamCounts = $this->teamService->countRegisteredTeams(
					(int) $occurrence->event_id,
					(int) $occurrence->id,
					$event->season_id ?? null
				);
				$teamsReg     = $teamCounts['registered'];
				$teamsReserve = $teamCounts['reserve'];
				$teamsMeta = [
					'tournament_teams_max'        => $teamsMax,
					'tournament_teams_registered' => $teamsReg,
					'tournament_teams_remaining'  => max(0, $teamsMax - $teamsReg),
					'tournament_teams_reserve'    => $teamsReserve,
				];

				if ($this->isTeamGame($event)) {
					$gMax   = (int) $occurrence->effectiveMaxPlayers();
					$gReg   = $this->teamGamePlayersCount($occurrence);
					$gTotal = $gMax + (int) ($event->gameSettings?->reserve_players_max ?? 0);
					$teamsMeta += [
						'max_players'      => $gMax,
						'total_capacity'   => $gTotal,
						'registered_total' => $gReg,
						'remaining_total'  => max(0, $gTotal - $gReg),
					];
				}

				if (
					$occurrence->starts_at &&
					$nowUtc->greaterThanOrEqualTo(Carbon::parse($occurrence->starts_at, 'UTC'))
				) {
					$result->addError('Мероприятие уже началось.');
					$result->data['meta'] = $teamsMeta;
					return $result;
				}

				if (!$occurrence->effectiveAllowRegistration()) {
					$result->addError('Регистрация на мероприятие выключена.');
					$result->data['meta'] = $teamsMeta;
					return $result;
				}

				$regStartsAt = $occurrence->effectiveRegistrationStartsAt();
				if ($regStartsAt && $nowUtc->lessThan($regStartsAt)) {
					$opens = \App\Support\RelativeDay::dateAtTime($regStartsAt->copy()->setTimezone($tz), 'd F в H:i', 'ru');
					$result->addError('Регистрация ещё не началась — откроется ' . $opens . '.');
					$result->data['meta'] = $teamsMeta;
					return $result;
				}

				$regEndsAt = $occurrence->effectiveRegistrationEndsAt();
				if ($regEndsAt && $nowUtc->greaterThanOrEqualTo($regEndsAt)) {
					$result->addError('Регистрация уже завершена.');
					$result->data['meta'] = $teamsMeta;
					return $result;
				}

				// Регистрация открыта — оставляем allowed=true и подсказку про команду.
				$result->errors[] = 'На турнир можно записаться только в составе команды.';
				$result->data['meta'] = $teamsMeta;

				return $result;
			}

			$direction = $event->registrationDirection();
            $isClassic = $direction === 'classic';
            $isBeach = $direction === 'beach';
			
			/*
				|--------------------------------------------------------------------------
				| REGISTRATIONS
				|--------------------------------------------------------------------------
			*/
			
			$registrations = ($occurrence->registrations ?? collect())
				->filter(fn($r) => !$r->is_cancelled && $r->status !== 'cancelled')
				->values();
			if (!$registrations instanceof Collection) {
				$registrations = collect($registrations);
			}
			
			$registrationsByPosition = $registrations->groupBy('position');
			
			$userRegistration = $this->detectUserRegistration(
				$user,
				$registrations,
				$result
			);
			
			/*
				|--------------------------------------------------------------------------
				| MAX PLAYERS
				|--------------------------------------------------------------------------
			*/
			
			$settings = $event->gameSettings ?? null;
			
			// Ёмкость даты (docs/auto-quorum.md): не расширена — occurrence.max_players ?? event_game_settings.max_players, как раньше
			$maxPlayers = app(OccurrenceLimitService::class)->maxPlayers($occurrence);
			
			/*
				|--------------------------------------------------------------------------
				| AGE POLICY
				|--------------------------------------------------------------------------
			*/
			
			$agePolicy = $occurrence->age_policy
				?? $event->age_policy
				?? 'any';
			
			/*
				|--------------------------------------------------------------------------
				| ПОСЛЕДОВАТЕЛЬНОСТЬ ПРОВЕРОК (ИСПРАВЛЕНО)
				|--------------------------------------------------------------------------
			*/
			
			// 1. Проверка авторизации и окна регистрации
			$this->checkAuthAndWindow($user, $occurrence, $event, $result);

			// 1.5. Проверка заполненности профиля (requires_personal_data)
			$this->checkPersonalData($user, $occurrence, $event, $result);

			// 2. Проверка возрастной политики (исправлено)
			$this->checkAgePolicy($user, $occurrence, $event, $agePolicy, $result);
			
			// 3. Проверка гендерной политики
			[$genderBlocked, $policy] = $this->applyGenderPolicy(
                $user,
                $settings,
                $registrations,
                $maxPlayers,
                $result,
                null,
                false,
                $occurrence
            );
			
			// 4. Проверка уровня игрока
			$this->checkLevelPolicy($user, $occurrence, $event, $result);
			
			// 5. Расчет свободных позиций (только после всех проверок)
			$freePositions = $this->calculatePositions(
				$event,
				$settings,
				$registrationsByPosition,
				$userRegistration,
				$position,
				$user,
				app(OccurrenceLimitService::class)->roleLimits($occurrence, $this->slotService->getSlots($event))
			);
			
			// 6. Проверка доступности мест / позиций
            $this->checkCapacityAndPositions(
                $occurrence,
                $registrations,
                $maxPlayers,
                $freePositions,
                $position,
                $isClassic,
                $isBeach,
                $result
            );
			
			/*
				|--------------------------------------------------------------------------
				| SNAPSHOT
				|--------------------------------------------------------------------------
			*/
			
			$this->buildAvailabilitySnapshot(
				$occurrence,
				$registrations,
				$maxPlayers,
				$result,
				$freePositions,
				$agePolicy,
				$policy,
				$genderBlocked
			);

			// Гейт листа ожидания: если есть кто-то в очереди (помимо текущего user) —
			// основная запись закрыта, доступна только запись в waitlist.
			// Турниры пропускаем — у них своя ветка (notifyNext без автозаписи).
			$this->checkWaitlistGate($user, $occurrence, $event, $result);

			if (!empty($result->errors)) {
				$result->allowed = false;
			}

			return $result;
		}

		/*
			|--------------------------------------------------------------------------
			| WAITLIST GATE
			|--------------------------------------------------------------------------
			| Если на мероприятии уже есть кто-то в листе ожидания (помимо текущего
			| пользователя) — обычная запись в основной состав запрещается.
			| Освободившееся место будет автоматически отдано первому подходящему
			| из очереди через WaitlistService::autoBookNext().
		*/
		private function checkWaitlistGate(
			?User $user,
			EventOccurrence $occurrence,
			$event,
			GuardResult $result
		): void {
			if (
                (string) ($event->format ?? '') === 'tournament' &&
                in_array((string)($event->registration_mode ?? ''), ['team_classic', 'team_beach'], true)
            ) {
				return;
			}

			// Свободные основные позиции (без reserve — reserve не конкурирует с очередью)
			$freeMainKeys = collect($result->data['free_positions'] ?? [])
				->pluck('key')
				->filter(fn($k) => $k !== 'reserve')
				->values()
				->toArray();

			// Настройки гендерной политики — нужны чтобы понять, может ли
			// конкретный участник очереди физически занять свободную позицию
			$settings           = $event->gameSettings ?? null;
			$genderPolicy       = (string)($settings?->gender_policy ?? 'mixed_open');
			$genderLimitedSide  = (string)($settings?->gender_limited_side ?? '');
			$genderLimitedPos   = $settings?->gender_limited_positions ?? [];
			if (is_string($genderLimitedPos)) {
				$genderLimitedPos = json_decode($genderLimitedPos, true) ?: [];
			}
			$targetGender = match($genderLimitedSide) {
				'male'   => 'm',
				'female' => 'f',
				default  => null,
			};

			// Момент открытия окна регистрации для ограниченного пола
			$genderWindowOpensAt = null;
			if ($genderPolicy === 'mixed_limited' && $targetGender && $occurrence->starts_at) {
				$daysBefore = $settings?->gender_limited_reg_starts_days_before ?? null;
				if ($daysBefore !== null) {
					$genderWindowOpensAt = \Carbon\Carbon::parse($occurrence->starts_at, 'UTC')
						->subDays((int) $daysBefore);
				}
			}

			// Загружаем записи очереди (с гендером участника для точной проверки)
			$waitlistEntries = OccurrenceWaitlist::query()
				->where('occurrence_id', $occurrence->id)
				->when($user, fn($q) => $q->where('user_id', '!=', $user->id))
				->when($genderPolicy === 'mixed_limited', fn($q) => $q->with('user:id,gender'))
				->get();

			// Забаненные (неоплата наличными и т.п.) автозапись пропускает — значит и место
			// они «занять» не могут, остальных блокировать не должны
			$bannedWaiters = app(UserRestrictionService::class)
				->blockKinds($waitlistEntries->pluck('user_id')->all(), (int) $occurrence->event_id);
			if ($bannedWaiters) {
				$waitlistEntries = $waitlistEntries->reject(fn ($e) => isset($bannedWaiters[(int) $e->user_id]))->values();
			}

			// Проверяем: есть ли в очереди хоть один, кто реально может занять
			// одну из свободных основных позиций (учитывая гендерную политику)
			$hasBlockingOthers = $waitlistEntries->contains(
				function (OccurrenceWaitlist $entry) use ($freeMainKeys, $genderPolicy, $targetGender, $genderLimitedPos, $genderWindowOpensAt) {
					if (empty($freeMainKeys)) {
						return false;
					}

					// Какие из свободных позиций этот участник может занять по гендеру
					$eligibleKeys = $freeMainKeys;
					if ($genderPolicy === 'mixed_limited' && $targetGender && $entry->user) {
						$g = strtolower((string)($entry->user->gender ?? ''));
						if ($g && $g[0] === $targetGender) {
							// Окно ещё не открылось — ограниченный пол не может занять место прямо сейчас
							if ($genderWindowOpensAt && now('UTC')->lessThan($genderWindowOpensAt)) {
								return false;
							}
							// Ограниченный пол — только разрешённые позиции
							$eligibleKeys = array_values(
								array_filter($freeMainKeys, fn($k) => in_array($k, $genderLimitedPos, true))
							);
						}
					}

					if (empty($eligibleKeys)) {
						return false; // этот участник не может занять ни одну свободную позицию
					}

					// Совпадают ли позиции участника очереди с доступными для него свободными?
					return collect($eligibleKeys)->contains(fn($k) => $entry->subscribedToPosition($k));
				}
			);

			$result->meta['waitlist_has_others'] = $hasBlockingOthers;

			if ($hasBlockingOthers) {
				// Проверяем: есть ли свободные запасные места (reserve)?
				$freeReserveEntry = collect($result->data['free_positions'] ?? [])
					->firstWhere('key', 'reserve');

				if ($freeReserveEntry && ($freeReserveEntry['free'] ?? 0) > 0) {
					// Есть свободные запасные — не блокируем регистрацию.
					// reserve — отдельная роль (скамейка), не обход очереди на основные позиции.
					// waitlist_only НЕ ставим, чтобы UI показал кнопку «Запасной».
					$result->meta['waitlist_has_others'] = true;
				} else {
					// Запасных нет — стандартная блокировка через лист ожидания.
					$result->meta['waitlist_only'] = true;
					$result->errors[] = 'На мероприятии есть лист ожидания. Запись закрыта — доступна только запись в лист ожидания.';
				}
			}
		}
		
		/*
			|--------------------------------------------------------------------------
			| USER REGISTRATION
			|--------------------------------------------------------------------------
		*/
		
		private function detectUserRegistration(
			?User $user,
			Collection $registrations,
			GuardResult $result
		) {
			
			if (!$user) {
				return null;
			}
			
			$userRegistration = $registrations->firstWhere('user_id', $user->id);
			
			if ($userRegistration) {
				$result->meta['is_registered'] = true;
				$result->meta['user_position'] = $userRegistration->position;
			}
			
			return $userRegistration;
		}
		/*
			|--------------------------------------------------------------------------
			| USER REGISTRATION для главной страницы EVENTS
			|--------------------------------------------------------------------------
		*/
		public function quickCheck(?User $user, EventOccurrence $occurrence): object
        {
            if (!$user) {
                return (object)['allowed' => true, 'code' => null, 'message' => null];
            }

            $event    = $occurrence->event;
            $dir      = (string)($event?->direction ?? 'classic');
            $agePolicy = (string)($occurrence->age_policy ?? $event?->age_policy ?? 'any');

            // Командный турнир — прямая запись заблокирована.
            // Если окно регистрации ещё не открыто/уже закрыто/мероприятие началось — отдаём
            // allowed=false БЕЗ кода 'team_only', чтобы карточка показала корректный alert
            // («Регистрация откроется …» / «Регистрация закрыта» / «Мероприятие уже началось»).
            if (in_array((string)($event?->registration_mode ?? ''), ['team_classic', 'team_beach'], true)) {
                $nowUtc = Carbon::now('UTC');

                if (
                    $occurrence->starts_at &&
                    $nowUtc->greaterThanOrEqualTo(Carbon::parse($occurrence->starts_at, 'UTC'))
                ) {
                    return (object)['allowed' => false, 'code' => null, 'message' => null];
                }

                if (!$occurrence->effectiveAllowRegistration()) {
                    return (object)['allowed' => false, 'code' => null, 'message' => null];
                }

                $regStartsAt = $occurrence->effectiveRegistrationStartsAt();
                if ($regStartsAt && $nowUtc->lessThan($regStartsAt)) {
                    return (object)['allowed' => false, 'code' => null, 'message' => null];
                }

                $regEndsAt = $occurrence->effectiveRegistrationEndsAt();
                if ($regEndsAt && $nowUtc->greaterThanOrEqualTo($regEndsAt)) {
                    return (object)['allowed' => false, 'code' => null, 'message' => null];
                }

                // Регистрация открыта — нужна команда
                return (object)['allowed' => false, 'code' => 'team_only',
                    'message' => __('Запись только в составе команды')];
            }

            // --- Возраст ---
            if ($agePolicy === 'adult' || $agePolicy === 'child') {
                $birthDate = $user->birth_date ?? null;
                if (!$birthDate) {
                    return (object)['allowed' => false, 'code' => 'age_blocked',
                        'message' => __('🔞 Вы не проходите по возрасту')];
                }
                $age = \Illuminate\Support\Carbon::parse($birthDate)
                         ->diffInYears(\Illuminate\Support\Carbon::parse($occurrence->starts_at, 'UTC'));
                if ($agePolicy === 'adult') {
                    if ($age < 18 && $event) {
                        // подросток на взрослом мероприятии: строго 18+ / по одобрению организатора (MinorsAccessService)
                        $minor = app(\App\Services\MinorsAccessService::class)->evaluate($user, $event, $occurrence, false);
                        switch ($minor['status']) {
                            case \App\Services\MinorsAccessService::STRICT:
                                return (object)['allowed' => false, 'code' => 'age_blocked',
                                    'message' => __('🔞 Это мероприятие только для взрослых (18+)')];
                            case \App\Services\MinorsAccessService::REQUEST_NEEDED:
                                // кнопка «Записаться» активна: нажатие создаёт запрос организатору; уровень проверит организатор
                                return (object)['allowed' => true, 'code' => 'minor_request', 'message' => $minor['message']];
                            case \App\Services\MinorsAccessService::PASS:
                                break; // одобрен — дальше обычная проверка диапазона
                            default:
                                return (object)['allowed' => false, 'code' => 'minor_' . $minor['status'], 'message' => $minor['message']];
                        }
                    } elseif ($age < 18) {
                        return (object)['allowed' => false, 'code' => 'age_blocked',
                            'message' => __('🔞 Это мероприятие только для взрослых (18+)')];
                    }
                } else {
                    $ageMin = (int)($event?->child_age_min ?? 0);
                    $ageMax = (int)($event?->child_age_max ?? 0);
                    if ($ageMax > 0 && $age > $ageMax) {
                        return (object)['allowed' => false, 'code' => 'age_blocked',
                            'message' => __('🔞 Вы не проходите по возрасту')];
                    }
                    if ($ageMin > 0 && $age < $ageMin) {
                        return (object)['allowed' => false, 'code' => 'age_blocked',
                            'message' => __('🔞 Вы не проходите по возрасту')];
                    }
                }
            }
        
            // --- Рейтинг (диапазон мероприятия; подросток без подтверждения — потолок 3.49) ---
            $rrDir = $dir === 'beach' ? 'beach' : 'classic';
            [$rMin, $rMax] = $occurrence->ratingBounds($rrDir);
            $rrStatus = \App\Services\RatingRangeService::check($user, $rrDir, $rMin, $rMax);
            // приглашение организатора/помощника/тренера с допуском — обход диапазона (только этот игрок и эта игра, до начала)
            if (in_array($rrStatus, [\App\Services\RatingRangeService::TOO_LOW, \App\Services\RatingRangeService::TOO_HIGH, \App\Services\RatingRangeService::PENDING], true)
                && \App\Services\InviteAdmissionService::has($user, $occurrence)) {
                $rrStatus = \App\Services\RatingRangeService::OK;
            }
            if ($rrStatus === \App\Services\RatingRangeService::TOO_HIGH) {
                return (object)['allowed' => false, 'code' => 'level_too_high',
                    'message' => __('😎 Вы слишком крут(а) для этого мероприятия!')];
            }
            if ($rrStatus === \App\Services\RatingRangeService::TOO_LOW) {
                return (object)['allowed' => false, 'code' => 'level_too_low',
                    'message' => __('😥 Вы ещё не готовы для этого мероприятия!')];
            }
            if ($rrStatus === \App\Services\RatingRangeService::PENDING) {
                return (object)['allowed' => false, 'code' => 'level_pending',
                    'message' => \App\Services\RatingRangeService::pendingMessage($user, $rrDir, $rMin, $rMax)];
            }

        // --- Гендерное окно регистрации ---
        $gs = $event?->gameSettings ?? null;
        if (
            $gs &&
            $gs->gender_policy === 'mixed_limited' &&
            $gs->gender_limited_side &&
            $gs->gender_limited_reg_starts_days_before !== null &&
            $occurrence->starts_at
        ) {
            $viewerGender = strtolower((string) $user->gender);
            $side = $gs->gender_limited_side;
            $targetGender = $side === 'male' ? 'm' : ($side === 'female' ? 'f' : null);

            if ($targetGender && $viewerGender !== '' && $viewerGender[0] === $targetGender) {
                $nowUtc = Carbon::now('UTC');
                $restrictedOpensAt = Carbon::parse($occurrence->starts_at, 'UTC')
                    ->subDays((int) $gs->gender_limited_reg_starts_days_before);

                if ($nowUtc->lessThan($restrictedOpensAt)) {
                    $label = $side === 'female' ? 'девушек' : 'мужчин';
                    $tz = $occurrence->event?->timezone ?? 'Europe/Moscow';
                    $opensFormatted = \App\Support\RelativeDay::dateAtTime($restrictedOpensAt->copy()->setTimezone($tz), 'd.m.Y H:i', 'ru');
                    return (object)[
                        'allowed' => false,
                        'code'    => 'gender_reg_not_started',
                        'message' => __('Регистрация для :label ещё не началась — откроется :opens.', ['label' => $label, 'opens' => $opensFormatted]),
                    ];
                }
            }
        }

        return (object)['allowed' => true, 'code' => null, 'message' => null];
    }

    /*
        |--------------------------------------------------------------------------
        | POSITIONS
        |--------------------------------------------------------------------------
    */
		
		private function calculatePositions(
			$event,
			$settings,
			Collection $registrationsByPosition,
			$userRegistration,
			?string $position,
			?User $user,
			array $roleLimits = []
		): array {
			
			$freePositions = [];
			$slots = $this->slotService->getSlots($event);
			// Лимит роли для ДАТЫ (OccurrenceLimitService::roleLimits); не расширена — равен max_slots
			$limitOf = fn ($slot) => (int) ($roleLimits[$slot->role] ?? $slot->max_slots);

			/*
				|--------------------------------------------------------------------------
				| REAL TAKEN PER POSITION
				|--------------------------------------------------------------------------
			*/

			// Единственная не-reserve роль на событие (пляжка/king_beach: только
			// 'player', в отличие от классики с несколькими именованными позициями).
			// В этом случае считаем ЛЮБУЮ активную регистрацию, кроме reserve, занявшей
			// эту роль — не сверяя строго position === role. Причина: организатор мог
			// добавить игрока вручную через EventRegistrationsManagementController::
			// addPlayer() — для не-classic направлений форма не показывает выбор позиции,
			// и до фикса (2026-07-30) position писался пустой строкой. Такие
			// регистрации молча выпадали из строгого подсчёта — карточка позиции
			// показывала больше свободных мест, чем реально есть, расходясь с верхним
			// счётчиком "Свободных мест" (тот считает просто все активные регистрации).
			$isSingleMainRole = $slots->where('role', '!=', 'reserve')->count() === 1;

			$takenPerRole = [];

			foreach ($slots as $slot) {

				if ($isSingleMainRole && $slot->role !== 'reserve') {
					// Без except()/collapse(): $registrationsByPosition иногда приходит как
					// Eloquent\Collection (наследует Support\Collection, поэтому проверка типа
					// выше её не конвертирует) — Eloquent\Collection::except() ожидает модели
					// с getKey(), а тут элементы это группы-коллекции, не модели.
					$taken = 0;
					foreach ($registrationsByPosition as $posKey => $group) {
						if ($posKey === 'reserve') {
							continue;
						}
						$taken += $group->count();
					}

					if ($userRegistration && $userRegistration->position !== 'reserve') {
						$taken--;
					}
				} else {
					$taken = $registrationsByPosition
						->get($slot->role)?->count() ?? 0;

					if (
						($userRegistration)
						&& $userRegistration->position === $slot->role
					) {
						$taken--;
					}
				}

				$takenPerRole[$slot->role] = $taken;
			}
			
			/*
				|--------------------------------------------------------------------------
				| NORMAL PLAYERS (REAL SLOTS)
				|--------------------------------------------------------------------------
			*/
			
			foreach ($slots as $slot) {
				
				$taken = $takenPerRole[$slot->role] ?? 0;
				$free  = $limitOf($slot) - $taken;
				
				// Проверяем наличие свободных мест на позиции
				if ($free <= 0) {
					continue;
				}
				
				/*
					|--------------------------------------------------------------------------
					| GENDER LIMITED FILTER
					|--------------------------------------------------------------------------
				*/
				
				if ($settings && $settings->gender_policy === 'mixed_limited' && $user) {
					
					$viewerGender = strtolower((string)$user->gender);
					
					$side = $settings->gender_limited_side;
					$positions = $settings->gender_limited_positions ?? [];
					
					if (is_string($positions)) {
						$positions = json_decode($positions, true) ?: [];
					}
					
					$targetGender = null;
					
					if ($side === 'male')   $targetGender = 'm';
					if ($side === 'female') $targetGender = 'f';
					
					if (
						$targetGender &&
						$viewerGender &&
						$viewerGender[0] === $targetGender &&
						!in_array($slot->role, $positions, true)
					) {
						continue;
					}
					
				}
				
				$freePositions[] = [
					'key'   => $slot->role,
					'free'  => $free,
					'limit' => $limitOf($slot)
				];
			}

			/*
				|--------------------------------------------------------------------------
				| RESERVE SLOTS
				| Открываются только когда ВСЕ основные позиции заняты глобально.
				| Проверяем по всем слотам без гендерного фильтра — чтобы мужчина
				| с заполненным setter-слотом не видел reserve, пока есть свободные
				| outside-места (доступные другому полу).
				|
				| При mixed_limited: если 'reserve' не входит в gender_limited_positions,
				| ограничиваемый пол не видит запасные места.
				|--------------------------------------------------------------------------
			*/
			$reserveMax = (int) ($settings?->reserve_players_max ?? 0);
			if ($reserveMax > 0 && empty($freePositions)) {
				// Все слоты глобально заняты (без гендерного фильтра)
				$allMainFull = collect($slots)->every(
					fn($s) => ($limitOf($s) - ($takenPerRole[$s->role] ?? 0)) <= 0
				);
				if ($allMainFull) {
					// Гендерный фильтр для reserve
					$genderBlockReserve = false;
					if ($settings && $settings->gender_policy === 'mixed_limited' && $user) {
						$rvg = strtolower((string)($user->gender ?? ''));
						$rSide = $settings->gender_limited_side;
						$rPos = $settings->gender_limited_positions ?? [];
						if (is_string($rPos)) $rPos = json_decode($rPos, true) ?: [];
						$rTg = match($rSide) { 'male' => 'm', 'female' => 'f', default => null };
						if ($rTg && $rvg && $rvg[0] === $rTg && !in_array('reserve', $rPos, true)) {
							$genderBlockReserve = true;
						}
					}

					if (!$genderBlockReserve) {
						$reserveCount = $registrationsByPosition->get('reserve')?->count() ?? 0;
						// Не считаем текущую запись пользователя (если он уже запасной)
						if ($userRegistration && $userRegistration->position === 'reserve') {
							$reserveCount = max(0, $reserveCount - 1);
						}
						$freeReserve = max(0, $reserveMax - $reserveCount);
						if ($freeReserve > 0) {
							$freePositions[] = [
								'key'   => 'reserve',
								'free'  => $freeReserve,
								'limit' => $reserveMax,
							];
						}
					}
				}
			}

			return $freePositions;
		}
		
		/*
			|--------------------------------------------------------------------------
			| PERSONAL DATA
			|--------------------------------------------------------------------------
		*/

		private function checkPersonalData(
			?User $user,
			EventOccurrence $occurrence,
			$event,
			GuardResult $result
		): void {
			if (!$user) return;

			$required = !is_null($occurrence->requires_personal_data)
				? (bool) $occurrence->requires_personal_data
				: (bool) ($event->requires_personal_data ?? false);

			if (!$required) return;

			$requirements = app(\App\Services\EventRegistrationRequirements::class);
			$missing = $requirements->missing($user, $event);

			// Уровень обрабатывает checkLevelPolicy — здесь проверяем только личные данные
			$personalMissing = array_filter($missing, fn($m) => !in_array($m, ['classic_level', 'beach_level']));

			if (!empty($personalMissing)) {
				$result->errors[] = 'Для записи на это мероприятие необходимо заполнить личные данные в профиле.';
				$result->meta['profile_required'] = true;
			}
		}

		/*
			|--------------------------------------------------------------------------
			| AUTH + REGISTRATION WINDOW
			|--------------------------------------------------------------------------
		*/

		/**
		 * Раннее окно для владельцев абонементов: до общего старта регистрации записаться
		 * может игрок с действующим абонементом на это мероприятие (если раннее окно уже открыто).
		 */
		private function hasEarlySubscriptionAccess(?User $user, EventOccurrence $occurrence, Carbon $nowUtc): bool
		{
			if (!$user) {
				return false;
			}
			$early = $occurrence->effectiveSubscriptionRegistrationStartsAt();
			if (!$early || $nowUtc->lessThan($early)) {
				return false;
			}
			return app(\App\Services\SubscriptionService::class)
				->findActiveForEvent((int) $user->id, (int) $occurrence->event_id) !== null;
		}

		private function checkAuthAndWindow(
			?User $user,
			EventOccurrence $occurrence,
			$event,
			GuardResult $result,
			bool $skipGenderWindow = false
		): void {
			
			if (!$user) {
				$result->errors[] = 'Для записи необходимо войти в аккаунт.';
			}
			
			$nowUtc = Carbon::now('UTC');
			
			if (
				$occurrence->starts_at &&
				$nowUtc->greaterThanOrEqualTo(
					Carbon::parse($occurrence->starts_at, 'UTC')
				)
			) {
				$result->errors[] = 'Мероприятие уже началось.';
			}
			
            if (!$occurrence->effectiveAllowRegistration()) {
                $result->errors[] = 'Регистрация на мероприятие выключена.';
            }
			
			if (
				$occurrence->registration_starts_at &&
				$nowUtc->lessThan(
					Carbon::parse($occurrence->registration_starts_at, 'UTC')
				)
				&& !$this->hasEarlySubscriptionAccess($user, $occurrence, $nowUtc)
			) {
				$result->errors[] = 'Регистрация ещё не началась.';
			}

			// ОГРАНИЧИВАЕМЫЙ ПОЛ: отдельное окно регистрации
			$gs = $occurrence->event?->gameSettings ?? null;
			if (
				$gs &&
				$gs->gender_policy === 'mixed_limited' &&
				$gs->gender_limited_side &&
				$gs->gender_limited_reg_starts_days_before !== null &&
				$user &&
				$occurrence->starts_at
			) {
				$viewerGender = strtolower((string) $user->gender);
				$side = $gs->gender_limited_side;
				$targetGender = $side === 'male' ? 'm' : ($side === 'female' ? 'f' : null);

				if ($targetGender && $viewerGender !== '' && $viewerGender[0] === $targetGender) {
					$restrictedOpensAt = Carbon::parse($occurrence->starts_at, 'UTC')
						->subDays((int) $gs->gender_limited_reg_starts_days_before);

					if ($nowUtc->lessThan($restrictedOpensAt)) {
						$genderLimitedPositions = $gs->gender_limited_positions ?? [];
						if (is_string($genderLimitedPositions)) {
							$genderLimitedPositions = json_decode($genderLimitedPositions, true) ?: [];
						}
						// Всегда сохраняем мета — нужно для UI (показ waitlist) и валидации позиций в контроллере
						$result->meta['gender_window_closed']    = true;
						$result->meta['gender_window_positions'] = $genderLimitedPositions;
						$result->meta['gender_window_opens_at']  = $restrictedOpensAt->toISOString();

						if (!$skipGenderWindow) {
							$label = $side === 'female' ? 'девушек' : 'мужчин';
							$result->errors[] = 'Регистрация для ' . $label . ' ещё не началась — откроется ' .
								\App\Support\RelativeDay::dateAtTime(
									$restrictedOpensAt->copy()->setTimezone($occurrence->event?->timezone ?? 'Europe/Moscow'), 'd.m.Y H:i', 'ru'
								) . '.';
						}
					}
				}
			}
			
			if (
				$occurrence->registration_ends_at &&
				$nowUtc->greaterThanOrEqualTo(
					Carbon::parse($occurrence->registration_ends_at, 'UTC')
				)
			) {
				$result->errors[] = 'Регистрация уже завершена.';
			}
		}
		
		/*
			|--------------------------------------------------------------------------
			| AGE (ИСПРАВЛЕНО)
			|--------------------------------------------------------------------------
		*/
		
		private function checkAgePolicy(
			?User $user,
			EventOccurrence $occurrence,
			$event,
			string $policy,
			GuardResult $result
		): void {
			if ($policy === 'any') {
				return;
			}

			if (!$user) {
				$result->errors[] = $policy === 'adult'
					? 'Для записи на мероприятие необходимо войти в аккаунт.'
					: 'Для записи на детское мероприятие необходимо войти в аккаунт.';
				return;
			}

			if (!\App\Support\SchemaCache::hasColumn('users', 'birth_date') || !$user->birth_date) {
				$result->errors[] = $policy === 'adult'
					? 'Для записи на это мероприятие укажи дату рождения в профиле.'
					: 'Для записи на детское мероприятие укажи дату рождения в профиле.';
				return;
			}

			$eventDate = $occurrence->starts_at
				? Carbon::parse($occurrence->starts_at, 'UTC')
				: ($event->starts_at ? Carbon::parse($event->starts_at, 'UTC') : null);

			if (!$eventDate) {
				$result->errors[] = 'Дата мероприятия не указана.';
				return;
			}

			$age = Carbon::parse($user->birth_date)->diffInYears($eventDate);

			if ($policy === 'adult') {
				if ($age < 18) {
					// подросток: строго 18+ / по одобрению организатора; побочных эффектов нет — запрос создаёт EventRegistrationController
					$minor = app(\App\Services\MinorsAccessService::class)->evaluate($user, $event, $occurrence, false);
					if ($minor['status'] !== \App\Services\MinorsAccessService::PASS) {
						$result->errors[] = (string) $minor['message'];
						$result->meta['minor_gate'] = $minor['status'];
					}
				}
				return;
			}

			// policy === 'child'
			$min = (int)($event->child_age_min ?? 0);
			$max = (int)($event->child_age_max ?? 0);

			if ($min > 0 && $age < $min) {
				$result->errors[] = "Возраст участника меньше допустимого для этого мероприятия (нужно от {$min} лет).";
				return;
			}

			if ($max > 0 && $age > $max) {
				$result->errors[] = "Возраст участника больше допустимого для этого мероприятия (нужно до {$max} лет).";
				return;
			}
		}

		/**
		 * Проверяет право участника записаться/встать в резерв без проверки мест.
		 * Используется в листе ожидания (постановка в очередь) и в autoBookNext()
		 * (реальная посадка).
		 *
		 * Гендерная политика проверяется в два разных места по-разному:
		 * - only_male / only_female / mixed_5050 — хард-правило и квота по общему
		 *   количеству, не завязаны на конкретную позицию, проверяются здесь как
		 *   и раньше (иначе игрок "не того" пола мог бы встать в очередь на
		 *   событие, где ему в принципе нет места).
		 * - mixed_limited — КВОТУ (кол-во уже занятых мест на позиции) здесь НЕ
		 *   проверяем: это условие момента ПОСАДКИ, а не входа в очередь, т.к.
		 *   к моменту реальной посадки состав очереди/занятость могут измениться
		 *   (см. diagnosis_event380_waitlist_gender_2026-07-30.md). ДОПУСК позиции
		 *   ("куда вообще можно", в отличие от "сколько уже занято") сюда
		 *   намеренно НЕ включён — этот метод не знает, какие позиции выберет
		 *   вызывающий код (в OccurrenceWaitlistController позиции могут ещё
		 *   доопределяться после этого вызова, см. gender_window_closed ветку) —
		 *   допуск проверяется отдельным методом checkGenderPositionsAllowed()
		 *   на ФИНАЛЬНОМ наборе позиций. autoBookNext() проверяет и квоту, и
		 *   допуск самостоятельно, в привязке к конкретной освобождающейся
		 *   позиции — см. WaitlistService::autoBookNext().
		 */
		public function checkEligibility(?User $user, EventOccurrence $occurrence, bool $skipGenderWindow = false): GuardResult
		{
			$result = GuardResult::allow();
			$event  = $occurrence->event;

			if (!$event) {
				$result->addError('Событие не найдено.');
				return $result;
			}

			$agePolicy = $occurrence->age_policy ?? $event->age_policy ?? 'any';

			$this->checkAuthAndWindow($user, $occurrence, $event, $result, $skipGenderWindow);
			$this->checkPersonalData($user, $occurrence, $event, $result);
			$this->checkAgePolicy($user, $occurrence, $event, $agePolicy, $result);
			$this->checkLevelPolicy($user, $occurrence, $event, $result);

			if ($user && empty($result->errors)) {
				$genderResult = $this->checkGenderQuotaForUser($user, $occurrence, null, null, true);
				foreach ($genderResult->errors as $genderError) {
					$result->errors[] = $genderError;
				}
			}

			// checkAuthAndWindow использует $result->errors[] = ... (без addError),
			// поэтому allowed может остаться true даже при наличии ошибок окна.
			// Приводим в соответствие здесь, как делает основной check().
			if (!empty($result->errors)) {
				$result->allowed = false;
			}

			return $result;
		}

		/**
		 * Статическая пригодность игрока для мероприятия (возраст/личные данные/
		 * уровень/жёсткий гендерный допуск позиции) — БЕЗ проверки окна регистрации
		 * и БЕЗ проверки текущей занятости мест. Используется при СОЗДАНИИ premium
		 * джоба авто-записи: на этот момент регистрация на будущую occurrence ещё
		 * может быть не открыта (это нормально — сама запись случится позже, когда
		 * откроется окно), поэтому checkEligibility()/check() здесь не подходят —
		 * оба зовут checkAuthAndWindow() и вернули бы "регистрация ещё не началась".
		 * Квота mixed_limited (сколько уже занято) сюда намеренно не входит — она
		 * зависит от момента, проверяется отдельно в момент реальной посадки.
		 */
		public function checkStaticEligibility(?User $user, EventOccurrence $occurrence, ?string $position = null): GuardResult
		{
			$result = GuardResult::allow();
			$event  = $occurrence->event;

			if (!$event) {
				$result->addError('Событие не найдено.');
				return $result;
			}

			$agePolicy = $occurrence->age_policy ?? $event->age_policy ?? 'any';

			$this->checkPersonalData($user, $occurrence, $event, $result);
			$this->checkAgePolicy($user, $occurrence, $event, $agePolicy, $result);
			$this->checkLevelPolicy($user, $occurrence, $event, $result);

			if ($position !== null && empty($result->errors)) {
				$genderResult = $this->checkGenderPositionsAllowed($user, $event->gameSettings ?? null, [$position]);
				foreach ($genderResult->errors as $genderError) {
					$result->errors[] = $genderError;
				}
			}

			if (!empty($result->errors)) {
				$result->allowed = false;
			}

			return $result;
		}

		/**
		 * Хард-допуск позиций при mixed_limited: ограниченному полу разрешены
		 * ТОЛЬКО позиции из gender_limited_positions — это правило политики (кто
		 * вообще имеет право туда встать), а не квота (сколько уже занято),
		 * поэтому проверяется независимо от текущей занятости и НЕ пропускается
		 * при входе в очередь.
		 *
		 * Вызывать на ФИНАЛЬНОМ наборе позиций (после любых auto-fill/нормализации
		 * на стороне вызывающего кода) — иначе пустой или подменённый на входе
		 * $positions обходит проверку. См. OccurrenceWaitlistController::store()
		 * и diagnosis_event380_waitlist_gender_2026-07-30.md.
		 *
		 * $positions пустым быть не должно к моменту вызова — это ответственность
		 * вызывающего кода (форма обязана требовать явный выбор позиции для
		 * classic-мероприятий); сам метод пустой список просто пропускает молча
		 * (нечего проверять), поэтому "пусто = разрешено" здесь не работает как
		 * лазейка — её закрывает вызывающий код требованием непустого выбора.
		 */
		public function checkGenderPositionsAllowed(?User $user, $settings, array $positions): GuardResult
		{
			$result = GuardResult::allow();

			if (!$user || empty($positions)) {
				return $result;
			}

			$policy = (string)($settings?->gender_policy ?? 'mixed_open');
			if ($policy !== 'mixed_limited' || !$settings) {
				return $result;
			}

			$g = strtolower(trim((string)($user->gender ?? '')));
			$viewerGender = null;
			if (in_array($g, ['m', 'male'], true)) $viewerGender = 'm';
			if (in_array($g, ['f', 'female'], true)) $viewerGender = 'f';
			if (!$viewerGender) {
				return $result;
			}

			$targetGender = match ($settings->gender_limited_side ?? null) {
				'male'   => 'm',
				'female' => 'f',
				default  => null,
			};
			if (!$targetGender || $viewerGender !== $targetGender) {
				return $result; // политика не касается пола этого пользователя
			}

			$allowedPositions = $settings->gender_limited_positions ?? [];
			if (is_string($allowedPositions)) {
				$allowedPositions = json_decode($allowedPositions, true) ?: [];
			}

			$forbidden = array_values(array_diff($positions, $allowedPositions));
			if (empty($forbidden)) {
				return $result;
			}

			// Показываем РАЗРЕШЁННЫЕ позиции (не запрещённые) — это то, что игроку
			// реально нужно знать, чтобы поправить выбор. Раньше здесь ошибочно
			// подставлялся список запрещённых позиций под текст "доступны только:"
			// (получалось бы "доступны только: outside", хотя outside как раз
			// недоступна) — исправлено 2026-07-30.
			$allowedLabels = array_filter(array_map(fn($p) => __('events.positions.' . $p), $allowedPositions));

			$result->allowed = false;
			$result->errors[] = !empty($allowedLabels)
				? __('events.gender_position_not_allowed', ['positions' => implode(', ', $allowedLabels)])
				: __('events.gender_position_not_allowed_generic');

			return $result;
		}

		/**
		 * Проверяет гендерную квоту (only_male/only_female/mixed_5050/mixed_limited)
		 * для конкретного пользователя без остальных проверок checkEligibility().
		 * Используется при ручном назначении/смене позиции организатором
		 * (EventRegistrationsManagementController) и в WaitlistService::autoBookNext()
		 * (посадка из очереди на конкретную освободившуюся позицию), чтобы не
		 * дублировать логику applyGenderPolicy().
		 *
		 * $excludeRegistrationId — исключить эту регистрацию из подсчёта уже
		 * занятых мест (например, саму перемещаемую запись).
		 *
		 * $onlyPosition — позиция, на которую реально претендует пользователь ПРЯМО
		 * СЕЙЧАС (например, освободившийся слот в autoBookNext). Если задана и не
		 * входит в gender_limited_positions — квота mixed_limited вообще не
		 * применяется (позиция вне её области действия), даже если count по ДРУГИМ
		 * ограниченным позициям того же события уже на потолке. Без этого параметра
		 * (null, поведение по умолчанию — как у существующих вызовов из
		 * EventRegistrationsManagementController) квота считается как раньше.
		 *
		 * $excludeLimitedQuota — полностью отключить числовую квоту mixed_limited
		 * (блок "count >= limit"), не трогая остальные политики (only_male/
		 * only_female/mixed_5050). Используется ТОЛЬКО из checkEligibility() —
		 * квота mixed_limited должна проверяться в момент реальной посадки
		 * (autoBookNext), а не при постановке в очередь.
		 */
		public function checkGenderQuotaForUser(
			User $user,
			EventOccurrence $occurrence,
			int|array|null $excludeRegistrationId = null,
			?string $onlyPosition = null,
			bool $excludeLimitedQuota = false
		): GuardResult {
			$result = GuardResult::allow();
			$event  = $occurrence->event;

			if (!$event) {
				return $result;
			}

			$settings   = $event->gameSettings;
			$maxPlayers = (int) ($settings?->max_players ?? 0);

			$query = \App\Models\EventRegistration::with('user')
				->where('occurrence_id', $occurrence->id)
				->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
				->whereRaw("(status IS NULL OR status != 'cancelled')");

			// Массив — для двустороннего свопа позиций: обе стороны обмена исключаются
			// из подсчёта квоты сразу для ОБЕИХ проверок (каждый игрок проверяется на
			// позицию, в которую переходит, без учёта текущего места ни его самого,
			// ни второго участника обмена — иначе ещё не освобождённая позиция
			// партнёра по свопу ложно засчитывается как "занято").
			if ($excludeRegistrationId) {
				$excludeIds = is_array($excludeRegistrationId) ? $excludeRegistrationId : [$excludeRegistrationId];
				$query->whereNotIn('id', $excludeIds);
			}

			$registrations = $query->get();

			$this->applyGenderPolicy($user, $settings, $registrations, $maxPlayers, $result, $onlyPosition, $excludeLimitedQuota, $occurrence);

			return $result;
		}

		/*
			|--------------------------------------------------------------------------
			| LEVEL POLICY
			|--------------------------------------------------------------------------
		*/
		
		private function checkLevelPolicy(
			?User $user,
			EventOccurrence $occurrence,
			$event,
			GuardResult $result
		): void {
			if (!$user) {
				return;
			}
			
			$direction = (string) ($event->direction ?? 'classic');
			
			$rrDir = $direction === 'beach' ? 'beach' : 'classic';
			[$min, $max] = $occurrence->ratingBounds($rrDir);
			$status = \App\Services\RatingRangeService::check($user, $rrDir, $min, $max);
			// допуск по приглашению организатора/помощника/тренера (см. InviteAdmissionService)
			if (in_array($status, [\App\Services\RatingRangeService::TOO_LOW, \App\Services\RatingRangeService::TOO_HIGH, \App\Services\RatingRangeService::PENDING], true)
				&& \App\Services\InviteAdmissionService::has($user, $occurrence)) {
				return;
			}

			if ($status === \App\Services\RatingRangeService::NO_RATING) {
				$result->errors[] = 'Для записи необходимо указать игровой уровень.';
				return;
			}
			if ($status === \App\Services\RatingRangeService::PENDING) {
				$result->errors[] = \App\Services\RatingRangeService::pendingMessage($user, $rrDir, $min, $max);
				return;
			}
			if ($status === \App\Services\RatingRangeService::TOO_LOW) {
				$result->errors[] = 'Ваш уровень ниже допустимого для этого мероприятия.';
			}
			if ($status === \App\Services\RatingRangeService::TOO_HIGH) {
				$result->errors[] = 'Ваш уровень выше допустимого для этого мероприятия.';
			}
		}
		
		/*
			|--------------------------------------------------------------------------
			| CAPACITY AND POSITIONS (НОВЫЙ МЕТОД)
			|--------------------------------------------------------------------------
		*/
		
		private function checkCapacityAndPositions(
			EventOccurrence $occurrence,
			Collection $registrations,
			int $maxPlayers,
			array $freePositions,
			?string $position,
			bool $isClassic,
			bool $isBeach,
			GuardResult $result
		): void {
			$registeredTotal = $occurrence->registrations_count ?? $registrations->count();
			$remainingTotal = max(0, $maxPlayers - $registeredTotal);
			
			// Пляжка: проверяем только общий лимит мест
			if ($isBeach) {
				if ($maxPlayers > 0 && $remainingTotal <= 0) {
					$result->errors[] = 'Свободных мест на мероприятие больше нет.';
				}
				return;
			}
			
			// Классика: если вообще нет свободных позиций — запись невозможна
			if ($isClassic) {
                if ($maxPlayers > 0 && empty($freePositions)) {
                    $registeredTotal = $occurrence->registrations_count ?? $registrations->count();
                    if ($registeredTotal >= $maxPlayers) {
                        $result->errors[] = 'Свободных мест на мероприятие больше нет.';
                    } else {
                        $result->errors[] = 'Нет доступных позиций для записи.';
                    }
                    return;
                }
            
                if ($maxPlayers <= 0 && empty($freePositions)) {
                    $result->errors[] = 'Для классического волейбола не настроены позиции для записи.';
                    return;
                }
            
                if ($position !== null) {
                    $selected = collect($freePositions)->firstWhere('key', $position);
            
                    if (!$selected || (int) ($selected['free'] ?? 0) <= 0) {
                        $result->errors[] = 'На выбранную позицию мест больше нет.';
                    }
                }
            }
		}
		
		/*
			|--------------------------------------------------------------------------
			| GENDER POLICY
			|--------------------------------------------------------------------------
		*/
		
		private function applyGenderPolicy(
            ?User $user,
            $settings,
            Collection $registrations,
            int $maxPlayers,
            GuardResult $result,
            ?string $onlyPosition = null,
            bool $excludeLimitedQuota = false,
            ?EventOccurrence $occurrence = null
        ): array {
			
			$policy = (string)($settings?->gender_policy ?? 'mixed_open');
			
			$viewerGender = null;
			
			if ($user && \App\Support\SchemaCache::hasColumn('users', 'gender')) {
				
				$g = strtolower(trim((string)$user->gender));
				
				if (in_array($g, ['m','male'], true)) $viewerGender = 'm';
				if (in_array($g, ['f','female'], true)) $viewerGender = 'f';
			}
			
			$male = 0;
			$female = 0;
			
			foreach ($registrations as $r) {
				
				$g = strtolower(trim((string)($r->user->gender ?? '')));
				
				if (in_array($g, ['m','male'], true)) $male++;
				if (in_array($g, ['f','female'], true)) $female++;
			}
			
			$genderBlocked = false;
			
			if ($viewerGender && $policy === 'only_male' && $viewerGender !== 'm') {
				
				$genderBlocked = true;
				$result->errors[] = 'Запись доступна только для мужчин.';
			}
			
			if ($viewerGender && $policy === 'only_female' && $viewerGender !== 'f') {
				
				$genderBlocked = true;
				$result->errors[] = 'Запись доступна только для женщин.';
			}
			
			if ($viewerGender && $policy === 'mixed_5050') {
                if ($maxPlayers > 0) {
                    $perGenderLimit = intdiv($maxPlayers, 2);
            
                    if ($viewerGender === 'm' && $male >= $perGenderLimit) {
                        $genderBlocked = true;
                        $result->errors[] = 'Достигнут лимит мужских мест для формата 50/50.';
                    }
            
                    if ($viewerGender === 'f' && $female >= $perGenderLimit) {
                        $genderBlocked = true;
                        $result->errors[] = 'Достигнут лимит женских мест для формата 50/50.';
                    }
                }
            }
			/*
				|--------------------------------------------------------------------------
				| MIXED LIMITED
				|--------------------------------------------------------------------------
			*/
			if ($viewerGender && $policy === 'mixed_limited' && $settings) {
				
				$side = $settings->gender_limited_side;
				$limit = (int)($settings->gender_limited_max ?? 0);
				// Квота даты масштабируется по числу команд даты (авто увеличение кворума, docs/auto-quorum.md)
				if ($occurrence) {
					$limit = app(OccurrenceLimitService::class)->genderLimitFor($occurrence, $limit);
				}
				
				$positions = $settings->gender_limited_positions ?? [];
				
				if (is_string($positions)) {
					$positions = json_decode($positions, true) ?: [];
				}
				
				$targetGender = null;

				if ($side === 'male')   $targetGender = 'm';
				if ($side === 'female') $targetGender = 'f';

				// Квота привязана к конкретной позиции: если позиция, на которую
				// претендует пользователь ПРЯМО СЕЙЧАС ($onlyPosition — например,
				// освободившийся слот в autoBookNext), не входит в
				// gender_limited_positions — квота к ней не относится вообще, даже
				// если count по ДРУГИМ ограниченным позициям того же события уже на
				// потолке (см. diagnosis_event380_waitlist_gender_2026-07-30.md).
				// $onlyPosition === null (вызовы без этого параметра, напр. ручное
				// назначение организатором) — поведение как раньше, без сужения.
				$positionRelevant = $onlyPosition === null || in_array($onlyPosition, $positions, true);

				if ($targetGender && $viewerGender === $targetGender && $positionRelevant && !$excludeLimitedQuota) {

					$count = 0;
					
					foreach ($registrations as $r) {
						
						$g = strtolower((string)($r->user->gender ?? ''));
						$pos = $r->position ?? null;
						
						if (
							$g &&
							$g[0] === $targetGender &&
							in_array($pos, $positions, true)
						) {
							$count++;
						}
						
					}
					
					if ($count >= $limit) {

						$genderBlocked = true;

						$posLabels = array_filter(array_map(
							fn($p) => __('events.positions.' . $p),
							$positions
						));

						if ($positions === ['player']) {
							// Запись без амплуа: единая роль — квота общая, без названия позиции
							$result->errors[] = __('events.gender_quota_general_full', [
								'count'  => $count,
								'max'    => $limit,
								'gender' => $targetGender === 'f' ? __('events.gender_women') : __('events.gender_men'),
							]);
						} elseif (!empty($posLabels)) {
							$result->errors[] = __('events.gender_quota_position_full', [
								'position' => implode(', ', $posLabels),
								'count'    => $count,
								'max'      => $limit,
								'gender'   => $targetGender === 'f' ? __('events.gender_women') : __('events.gender_men'),
							]);
						} else {
							$result->errors[] = 'Все места для вашего пола уже заняты.';
						}

					}
				}
			}
			return [$genderBlocked, $policy];
		}
		
		/*
			|--------------------------------------------------------------------------
			| SNAPSHOT
			|--------------------------------------------------------------------------
		*/
		
		public function isTeamGame($event): bool
		{
			return $event->format === 'game'
				&& in_array((string) ($event->registration_mode ?? ''), ['team', 'team_classic', 'team_beach'], true);
		}

		/** Подтверждённые игроки основных (не резервных, не friendly) команд тура. */
		public function teamGamePlayersCount(EventOccurrence $occurrence): int
		{
			return app(EventOccurrenceStatsService::class)
				->teamGamePlayersCount((int) $occurrence->id, (int) $occurrence->event_id);
		}

		private function buildAvailabilitySnapshot(
			EventOccurrence $occurrence,
			Collection $registrations,
			int $maxPlayers,
			GuardResult $result,
			array $freePositions,
			string $agePolicy,
			string $policy,
			bool $genderBlocked
		): void {
			
			$registeredTotal = $occurrence->registrations_count ?? $registrations->count();

			// Командная игра: игроки в составах EventTeam, а не в event_registrations
			if ($this->isTeamGame($occurrence->event)) {
				$registeredTotal = $this->teamGamePlayersCount($occurrence);
			}

			$reserveMax = (int) ($occurrence->event->gameSettings?->reserve_players_max ?? 0);
			$totalCapacity = $maxPlayers + $reserveMax;
			$remainingTotal = max(0, $totalCapacity - $registeredTotal);

			$result->data['free_positions'] = $freePositions;

			$meta = [
				'max_players'          => $maxPlayers,
				'reserve_players_max'  => $reserveMax,
				'total_capacity'       => $totalCapacity,
				'registered_total'     => $registeredTotal,
				'remaining_total'      => $remainingTotal,
				'is_registered'    => $result->meta['is_registered'] ?? false,
				'user_position'    => $result->meta['user_position'] ?? null,
				'age_policy'       => $agePolicy,
				'age_blocked'      => false,
				'need_birthdate'   => false,
				'gender_policy'    => $policy,
				'gender_blocked'   => $genderBlocked
			];

			// Данные команд для турнира — ТОЛЬКО для реально командной регистрации (игрок
			// записывается сразу в составе команды). tournament_individual сюда специально
			// НЕ входит: там игрок записывается сам за себя, команды формируются ПОСЛЕ
			// регистрации жеребьёвкой — натуральная единица счётчика мест это игроки, а не
			// команды (иначе карточка показывает "6 из 4 команд" при 24 живых игроках —
			// см. CLAUDE.md, событие 423). Для tournament_individual ниже просто не заходим
			// в этот блок, и общий else в seatline_script.blade.php честно посчитает по
			// total_capacity/registered_total, как на странице самого мероприятия.
			if (
                (string)($occurrence->event->format ?? '') === 'tournament' &&
                in_array((string)($occurrence->event->registration_mode ?? ''), ['team_classic', 'team_beach', 'team'], true)
            ) {
				$regMode   = (string)($occurrence->event->registration_mode ?? '');
				// game_scheme (напр. "4x2"/"5x1") — ЗАПРЕЩЕНО парсить team_size регуляркой
				// (даёт неверное число, см. CLAUDE.md: "4x2" распознавался бы как team_size=4,
				// хотя реальный team_size_min может быть 6 и больше) — источник истины
				// event_tournament_settings.team_size_min, регэксп — только legacy-фолбэк,
				// если строки настроек турнира ещё нет.
				$teamSize = (int) ($occurrence->event->tournamentSetting?->team_size_min ?: 0);
				if ($teamSize <= 0) {
					$gsSubtype = (string)($occurrence->event->gameSettings?->subtype ?? '');
					$teamSize  = preg_match('/^(\d+)x\d+$/i', $gsSubtype, $m) ? (int)$m[1] : 2;
				}

				// Приоритет источников — см. комментарий выше по коду (первый блок team_classic/team_beach).
				// Если лимит команд нигде не настроен (типично для tournament_individual до жеребьёвки) —
				// выводим его из лимита игроков; если и лимита игроков нет — оставляем 0 (JS честно
				// покажет "игроков" вместо "команд", см. seatline_script.blade.php).
				$teamsMax  = (int)(
					$occurrence->event->tournament_teams_count
					?: $occurrence->event->tournamentSetting?->teams_count
					?: $occurrence->effectiveGameSettings()->teams_count
					?: 0
				);
				if ($teamsMax <= 0 && $totalCapacity > 0) {
					$teamsMax = (int) ceil($totalCapacity / max(1, $teamSize));
				}

				// Для командного турнира (team_beach / team_classic) регистрации
				// хранятся в event_teams, а не в event_registrations.
				// Канонический подсчёт (исключает и лиговый, и событийный резерв,
				// см. мини-диагностику event 395, 2026-07-16) — TournamentTeamService::countRegisteredTeams().
				if (in_array($regMode, ['team_beach', 'team_classic', 'team'], true)) {
					$teamCounts = $this->teamService->countRegisteredTeams(
						(int) $occurrence->event_id,
						(int) $occurrence->id,
						$occurrence->event->season_id ?? null
					);
					$teamsRegistered = $teamCounts['registered'];
					$meta['tournament_teams_reserve'] = $teamCounts['reserve'];
				} else {
					// Обычный турнир — считаем через group_key в регистрациях
					$byGroup = \Illuminate\Support\Facades\DB::table('event_registrations')
						->where('occurrence_id', $occurrence->id)
						->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
						->whereNotNull('group_key')
						->distinct('group_key')
						->count('group_key');
					$teamsRegistered = $byGroup > 0
						? $byGroup
						: (int) ceil($registeredTotal / max(1, $teamSize));
				}

				$meta['tournament_teams_max']        = $teamsMax;
				$meta['tournament_teams_registered'] = $teamsRegistered;
				$meta['tournament_teams_remaining']  = max(0, $teamsMax - $teamsRegistered);
			}

			$result->data['meta'] = $meta;
		}
		
		/*
			|--------------------------------------------------------------------------
			| HELPERS
			|--------------------------------------------------------------------------
		*/
		
		private function normalizePosition(array $context): ?string
		{
			
			if (!array_key_exists('position', $context) || !is_string($context['position'])) {
				return null;
			}
			
			$p = trim($context['position']);

			if ($p === '' || mb_strlen($p) > 32) {
				return null;
			}

			return $p;
		}

	}
