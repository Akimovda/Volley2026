<?php
	
	namespace App\Services\Validation;
	
	use Illuminate\Http\Request;
	use Illuminate\Support\Facades\Validator;
	use Illuminate\Validation\Rule;
	use Illuminate\Contracts\Validation\Validator as ValidatorContract;
	use App\Services\EventRegistrationRules;
	
	class EventCreateValidator
	{
		/**
			* Создаёт валидатор для создания события
		*/
		public function make(Request $request): ValidatorContract
		{
			\App\Services\RatingRangeService::normalizeRequest($request);
			$validator = Validator::make(
            $request->all() + $request->files->all(),
            [
			
            /*
				|--------------------------------------------------------------------------
				| BASIC
				|--------------------------------------------------------------------------
			*/
			
            'title' => ['nullable','string','max:255'],
			
            'direction' => [
			'required',
			'in:classic,beach'
            ],
            
			
            'format' => [
			'required',
			'in:game,training,training_game,training_pro_am,coach_student,tournament,camp,master_class'
            ],
            'master_min_players' => ['nullable','integer','min:1','max:1000'],
            'master_max_players' => ['nullable','integer','min:1','max:1000'],
            'registration_mode' => [
                'nullable',
                'string',
                'max:32'
            ],
			
            'allow_registration' => ['required','boolean'],
            'bot_assistant_enabled'      => ['sometimes', 'boolean'],
            'bot_assistant_threshold'    => ['sometimes', 'integer', 'min:5', 'max:30'],
            'bot_assistant_max_fill_pct' => ['sometimes', 'integer', 'min:10', 'max:60'],
			
            'age_policy' => [
			'nullable',
			'in:adult,child,any'
            ],
            'minors_policy' => ['nullable', 'in:approval,strict'],
			
            /*
				|--------------------------------------------------------------------------
				| TRAINERS
				|--------------------------------------------------------------------------
			*/
			
            'trainer_user_ids' => ['nullable','array'],
			
            'trainer_user_ids.*' => [
			'integer',
			'min:1',
			'distinct'
            ],
			
            'trainer_user_id' => [
			'nullable',
			'integer',
			'min:1'
            ],
           
			
            /*
				|--------------------------------------------------------------------------
				| BEACH FLAGS
				|--------------------------------------------------------------------------
			*/
			
            'is_snow' => ['nullable','boolean'],
            'is_outdoor' => ['nullable','boolean'],
            'collect_stats' => ['nullable','boolean'],
            // Авто увеличение кворума (docs/auto-quorum.md)
            'auto_quorum_enabled' => ['nullable','boolean'],
            'auto_quorum_players_per_team' => ['nullable','integer','min:1','max:20'],
            'auto_quorum_max_teams' => ['nullable','integer','min:2','max:50'],
            'stats_rated' => ['nullable','boolean'],
            'with_minors' => ['nullable','boolean'],
			
            /*
				|--------------------------------------------------------------------------
				| TIME
				|--------------------------------------------------------------------------
			*/
			
            'timezone' => ['nullable','string','timezone'],
			
            'starts_at_local' => [
			'required',
			'date_format:Y-m-d H:i:s,Y-m-d H:i,Y-m-d\TH:i,Y-m-d\TH:i:s'
            ],
			
            'duration_sec' => [
                'nullable',
                'integer',
                'min:300',
                'max:' . (30 * 24 * 3600)
            ],
            'notify_unrated_players' => ['nullable', 'boolean'],
            'duration_days' => ['nullable', 'integer', 'min:0', 'max:30'],
            'duration_hours' => ['nullable', 'integer', 'min:0', 'max:23'],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:59'],
			
            /*
				|--------------------------------------------------------------------------
				| LOCATION
				|--------------------------------------------------------------------------
			*/
			
            'city_id' => [
			'nullable',
			'integer',
			'exists:cities,id'
            ],
			
            'location_id' => [
			'required',
			'integer',
			Rule::exists('locations','id')
			->where(function ($q) use ($request) {

				$cityId = (int)$request->input('city_id',0);

				if ($cityId > 0) {
					$q->where('city_id',$cityId);
				}
			})
            ],

            'timeline_color' => [
                'nullable',
                'regex:/^#[0-9A-Fa-f]{6}$/',
            ],

            'court_id' => ['nullable', 'integer', 'exists:location_courts,id'],
            'booking_starts_at' => ['nullable', 'date_format:Y-m-d\TH:i'],

            /*
				|--------------------------------------------------------------------------
				| LEVELS
				|--------------------------------------------------------------------------
			*/
			
            'classic_rating_min' => ['nullable','numeric','between:1,7','regex:/^\d(\.\d{1,2})?$/'],
            'classic_rating_max' => ['nullable','numeric','between:1,7','regex:/^\d(\.\d{1,2})?$/'],
			
            'beach_rating_min' => ['nullable','numeric','between:1,7','regex:/^\d(\.\d{1,2})?$/'],
            'beach_rating_max' => ['nullable','numeric','between:1,7','regex:/^\d(\.\d{1,2})?$/'],
			
            /*
				|--------------------------------------------------------------------------
				| GAME SETTINGS
				|--------------------------------------------------------------------------
			*/
			
            'game_subtype' => [
			'nullable',
			'in:4x4,4x2,5x1,2x2,3x3'
            ],
			
            'teams_count' => [
			'nullable',
			'integer',
			'min:2',
			'max:200'
            ],
            
            'game_min_players' => [
			'nullable',
			'integer',
			'min:1',
			'max:99'
            ],
			
            'game_max_players' => [
			'nullable',
			'integer',
			'min:1',
			'max:99'
            ],

            'game_reserve_players_max' => [
			'nullable',
			'integer',
			'min:0',
			'max:20'
            ],

            'game_registration_by_positions' => ['nullable', 'boolean'],
            'tournament_registration_by_roles' => ['nullable', 'boolean'],   // командный турнир 2×2: пара «Бл + Защ»
            'game_registration_by_roles' => ['nullable', 'boolean'],   // пляжка 2×2: «По амплуа» (Блокирующий + Защитник)
            'track_lineup' => ['nullable', 'boolean'],

            'game_allow_girls' => ['nullable','boolean'],
			
            'game_girls_max' => [
			'nullable',
			'integer',
			'min:0',
			'max:99'
            ],
			
            'game_libero_mode' => [
			'nullable',
			'in:with_libero,without_libero'
            ],
			
            'game_has_libero' => ['nullable','boolean'],
			
            'game_positions' => ['nullable','array'],
			
            'game_positions.*' => [
			'in:setter,outside,opposite,middle,libero'
            ],
			 /*
				|--------------------------------------------------------------------------
				| TOURNAMENT SETTINGS
				|--------------------------------------------------------------------------
			*/

            'tournament_game_scheme' => [
                'nullable',
                'in:4x4,4x2,5x1,5x1_libero,2x2,3x3'
            ],

            'tournament_team_size_min' => [
                'nullable',
                'integer',
                'min:1',
                'max:50'
            ],

            'tournament_reserve_players_max' => [
                'nullable',
                'integer',
                'min:0',
                'max:20'
            ],

            'tournament_total_players_max' => [
                'nullable',
                'integer',
                'min:1',
                'max:50'
            ],

            'tournament_max_rating_sum' => [
                'nullable',
                'numeric',
                'min:0',
                'max:99.99'
            ],
            
            'tournament_teams_count' => [
                'nullable',
                'integer',
                'min:3',
                'max:100'
            ],
            'tournament_min_teams' => ['nullable', 'integer', 'min:2', 'max:100'],
            'tournament_min_players' => ['nullable', 'integer', 'min:2', 'max:1000'],
            'tournament_individual_reg' => ['nullable', 'boolean'],
            'king_beach_reg' => ['nullable', 'boolean'],
            'king_beach_min_players' => ['nullable', 'integer', 'min:1', 'max:200'],
            'king_beach_max_players' => ['nullable', 'integer', 'min:1', 'max:200'],
            'child_age_min' => [
                'nullable',
                'integer',
                'min:6',
                'max:17',
            ],
            
            'child_age_max' => [
                'nullable',
                'integer',
                'min:6',
                'max:17',
            ],
            'tournament_captain_confirms_members' => ['nullable', 'boolean'],

            'tournament_auto_submit_when_ready' => ['nullable', 'boolean'],
            'tournament_allow_incomplete_application' => ['nullable', 'boolean'],
            'tournament_application_mode' => ['nullable', 'string', 'in:auto,manual'],

            'tournament_payment_mode' => ['nullable', 'string', 'in:team,per_player'],
            'tournament_seeding_mode' => [
                'nullable',
                'in:manual,random,rating'
            ],

            /*
				|--------------------------------------------------------------------------
				| SEASON / LEAGUE (recurring tournament)
				|--------------------------------------------------------------------------
			*/

            'create_season' => ['nullable', 'in:0,1'],
            'season_league_mode' => ['nullable', 'in:new,existing'],
            'new_league_name' => ['nullable', 'string', 'max:255'],
            'existing_league_id' => ['nullable', 'integer', 'min:1'],
            'existing_season_id' => ['nullable', 'integer', 'min:1'],

            /*
				|--------------------------------------------------------------------------
				| GENDER POLICY
				|--------------------------------------------------------------------------
			*/
			
            'game_gender_policy' => [
			'nullable',
			'in:only_male,only_female,mixed_open,mixed_limited,mixed_5050'
            ],
			
            'game_gender_limited_side' => [
			'nullable',
			'in:male,female'
            ],
			
            'game_gender_limited_reg_starts_days_before' => [
                'nullable',
                'integer',
                'min:0',
                'max:365',
            ],

            'game_gender_limited_max' => [
			'nullable',
			'integer',
			'min:0',
			'max:99'
            ],
			
            'game_gender_limited_positions' => ['nullable','array'],
			
            'game_gender_limited_positions.*' => [
			'in:setter,outside,opposite,middle,libero'
            ],
			
            /*
				|--------------------------------------------------------------------------
				| PRIVACY / PAYMENT
				|--------------------------------------------------------------------------
			*/
			
            'is_private' => ['nullable','boolean'],
            'is_paid' => ['nullable','boolean'],
			
            
            'price_amount' => [
                'nullable',
                'numeric',
                'min:10',
                'max:500000',
            ],
            
            'price_currency' => [
                'nullable',
                'string',
                'size:3',
                'in:RUB,USD,EUR,KZT,KGS,BYN,UZS,AMD,AZN,TJS,TMT,GEL,MDL',
            ],
			

            'payment_method'      => ['nullable', 'string', 'in:cash,tbank_link,sber_link,yoomoney'],
            'cash_payment_tracking_enabled' => ['nullable', 'boolean'],
            'payment_link'        => ['nullable', 'url', 'max:500'],
            'refund_hours_full'   => ['nullable', 'integer', 'min:0', 'max:720'],
            'refund_hours_partial'=> ['nullable', 'integer', 'min:0', 'max:720'],
            'refund_partial_pct'  => ['nullable', 'integer', 'min:0', 'max:100'],
            'requires_personal_data' => ['nullable','boolean'],
			
            'organizer_id' => [
			'nullable',
			'integer',
			'min:1'
            ],
			
            /*
				|--------------------------------------------------------------------------
				| RECURRING
				|--------------------------------------------------------------------------
			*/
			
            'is_recurring' => ['nullable','boolean'],
			
            'recurrence_rule' => [
			'nullable',
			'string',
			'max:255'
            ],
			
            'recurrence_type' => [
			'nullable',
			'in:daily,weekly,monthly'
            ],
			
            'recurrence_interval' => [
			'nullable',
			'integer',
			'min:1',
			'max:365'
            ],
			
			'recurrence_weekdays' => ['nullable','array'],
			'recurrence_weekdays.*' => ['integer','min:1','max:7'],		
			
			
			'recurrence_end_type' => [
			'nullable',
			'in:none,until,count'
			],
			'recurrence_end_until' => [
			'nullable',
			'date'
			],
			'recurrence_end_count' => [
			'nullable',
			'integer',
			'min:1',
			'max:365'
			],
			
			
			
            'recurrence_months' => ['nullable','array'],
			
            'recurrence_months.*' => [
			'integer',
			'min:1',
			'max:12'
            ],
			
            /*
				|--------------------------------------------------------------------------
				| REMINDERS
				|--------------------------------------------------------------------------
			*/
			
            'remind_registration_enabled' => ['nullable','boolean'],
			
            'remind_registration_minutes_before' => [
			'nullable',
			'integer',
			'min:0',
			'max:10080'
            ],
			
            'show_participants' => ['nullable','boolean'],
			
            /*
				|--------------------------------------------------------------------------
				| DESCRIPTION
				|--------------------------------------------------------------------------
			*/
			
            'description_html' => [
			'nullable',
			'string',
			'max:500000'
            ],
			
            /*
				|--------------------------------------------------------------------------
				| REGISTRATION WINDOWS
				|--------------------------------------------------------------------------
			*/
			
            'reg_starts_days_before' => [
			'nullable',
			'integer',
			'min:0',
			'max:365'
            ],

            // max:87780 = 60 дней 23 часа — верхняя граница дни+часы UI (Турниры/Кемпы)
            'reg_ends_minutes_before' => [
			'nullable',
			'integer',
			'min:0',
			'max:87780'
            ],

            'cancel_lock_minutes_before' => [
			'nullable',
			'integer',
			'min:0',
			'max:87780'
            ],

            // Запрет отмены при наличии листа ожидания — без этих правил
            // Validator::validate() молча вырезает поля из $data (нет ключа
            // в rules() → нет в validated()), buildRegistrationWindows()
            // не находит ни cancel_lock_waitlist_h/_m, ни _minutes_before
            // и cancel_self_until_waitlist навсегда остаётся NULL при создании.
            'cancel_lock_waitlist_minutes_before' => [
			'nullable',
			'integer',
			'min:0',
			'max:87780'
            ],

            // Named select fields (server-side computation)
            'reg_starts_d' => ['nullable', 'integer', 'min:0', 'max:90'],
            'reg_starts_h' => ['nullable', 'integer', 'min:0', 'max:23'],
            // Раннее окно для владельцев абонементов (за N дней/часов до начала; только раньше общего старта)
            'sub_reg_starts_d' => ['nullable', 'integer', 'min:0', 'max:90'],
            'sub_reg_starts_h' => ['nullable', 'integer', 'min:0', 'max:23'],
            'reg_ends_h'   => ['nullable', 'integer', 'min:0', 'max:24'],
            'reg_ends_m'   => ['nullable', 'integer', 'min:0', 'max:59'],
            'cancel_lock_h' => ['nullable', 'integer', 'min:0', 'max:24'],
            'cancel_lock_m' => ['nullable', 'integer', 'min:0', 'max:59'],
            'cancel_lock_waitlist_h' => ['nullable', 'integer', 'min:0', 'max:24'],
            'cancel_lock_waitlist_m' => ['nullable', 'integer', 'min:0', 'max:59'],
			
			]);
			
			$validator->setCustomMessages([
				'duration_sec.max'  => __('events.err_duration_max'),
				'duration_days.max' => __('events.err_duration_max'),
				'duration_sec.min'  => __('events.err_duration_min'),
			]);

			/*
				|--------------------------------------------------------------------------
				| CUSTOM VALIDATION
				|--------------------------------------------------------------------------
			*/
			
            $validator->after(function ($v) use ($request) {
            $data = $v->getData();

            // Доступность выбранного способа оплаты для этого организатора
            if (!empty($data['is_paid'])) {
                $method = (string) ($data['payment_method'] ?? 'cash');
                $available = \App\Models\PaymentSetting::availableMethodsFor((int) auth()->id());
                if (!in_array($method, $available)) {
                    $v->errors()->add('payment_method', __('events.pay_method_not_configured'));
                }
            }

            // Игра со статистикой — матч строго между двумя командами
            if (($data['format'] ?? '') === 'game' && !empty($data['collect_stats']) && (int) ($data['teams_count'] ?? 2) > 2) {
                $v->errors()->add('teams_count', __('events.stats_teams_limit'));
            }

            // Авто увеличение кворума: формат/режим/«Статистика»/максимум команд
            foreach (app(\App\Services\AutoQuorumService::class)->validateSettings(
                $data,
                (string) ($data['format'] ?? ''),
                (string) ($data['direction'] ?? 'classic'),
                (string) ($data['registration_mode'] ?? 'single')
            ) as $field => $message) {
                $v->errors()->add($field, $message);
            }

            $format = (string) ($data['format'] ?? '');
            $direction = (string) ($data['direction'] ?? 'classic');
            $policy = (string) ($data['game_gender_policy'] ?? '');
            $isKingBeach = in_array($format, ['tournament', 'tournament_beach'], true)
                && $direction === 'beach'
                && !empty($data['king_beach_reg']);

            if ($format === 'master_class') {
                // Гендерные ограничения для мастер-класса не применяются (поле формы скрыто, значение игнорируем)
                $policy = '';
                $mMin = $data['master_min_players'] ?? null;
                $mMax = $data['master_max_players'] ?? null;
                if ($mMax === null || $mMax === '' || (int) $mMax < 1) {
                    $v->errors()->add('master_max_players', __('events.master_max_required'));
                } elseif ($mMin !== null && $mMin !== '' && (int) $mMin > (int) $mMax) {
                    $v->errors()->add('master_max_players', __('events.master_max_lt_min'));
                }
            }

            // restricted reg start не может быть раньше общего (days_before_restricted <= days_before_general)
            if ($policy === 'mixed_limited') {
                $restrDays = $data['game_gender_limited_reg_starts_days_before'] ?? null;
                $generalDays = $data['reg_starts_days_before'] ?? null;
                if ($restrDays !== null && $restrDays !== '' &&
                    $generalDays !== null && $generalDays !== '' &&
                    (int) $restrDays > (int) $generalDays
                ) {
                    $v->errors()->add('game_gender_limited_reg_starts_days_before',
                        __('events.err_gender_reg_earlier'));
                }
            }

            $agePolicy = (string)($data['age_policy'] ?? 'adult');
            $childAgeMin = $data['child_age_min'] ?? null;
            $childAgeMax = $data['child_age_max'] ?? null;
            
            if ($agePolicy === 'child') {
                if (is_null($childAgeMin) || is_null($childAgeMax)) {
                    $v->errors()->add('child_age_min', __('events.err_child_age_required'));
                } elseif ((int)$childAgeMin > (int)$childAgeMax) {
                    $v->errors()->add('child_age_min', __('events.err_child_age_order'));
                }
            }
        
            $isTournament = in_array($format, ['tournament', 'tournament_classic', 'tournament_beach'], true);
            $durationSec = isset($data['duration_sec']) && $data['duration_sec'] !== ''
                ? (int) $data['duration_sec']
                : null;
            
            $durationDays = (int) ($data['duration_days'] ?? 0);
            $durationHours = (int) ($data['duration_hours'] ?? 0);
            $durationMinutes = (int) ($data['duration_minutes'] ?? 0);
            
            $durationPartsSec = ($durationDays * 86400) + ($durationHours * 3600) + ($durationMinutes * 60);
            
            if (($durationSec ?? 0) <= 0 && $durationPartsSec <= 0) {
                $v->errors()->add('duration_sec', __('events.err_duration_required'));
            }
            
            if (($durationSec ?? 0) === 0 && $durationPartsSec > 0 && $durationPartsSec < 300) {
                $v->errors()->add('duration_sec', __('events.err_duration_min'));
            }
            
            if (($durationSec ?? 0) === 0 && $durationPartsSec > (30 * 24 * 3600)) {
                $v->errors()->add('duration_sec', __('events.err_duration_max'));
            }
            /*
            |--------------------------------------------------------------------------
            | MAX PLAYERS (game vs tournament)
            |--------------------------------------------------------------------------
            */
        
            $maxRaw = $isKingBeach
                ? ($data['king_beach_max_players'] ?? null)
                : ($isTournament
                    ? ($data['tournament_total_players_max'] ?? null)
                    : ($data['game_max_players'] ?? null));

            $maxField = $isKingBeach
                ? 'king_beach_max_players'
                : ($isTournament
                    ? 'tournament_total_players_max'
                    : 'game_max_players');
        
            $max = ($maxRaw === null || $maxRaw === '')
                ? 0
                : (int) $maxRaw;
        
            // King Beach проверяется отдельно ниже (там же чётность min) — здесь пропускаем,
            // чтобы не дублировать/не расходиться с сообщением.
            if ($policy === 'mixed_5050' && $max > 0 && !$isKingBeach) {
                if ($max < 2) {
                    $v->errors()->add($maxField, __('events.err_5050_min'));
                } elseif ($max % 2 !== 0) {
                    $v->errors()->add($maxField, __('events.err_5050_even'));
                }
            }
        
            /*
            |--------------------------------------------------------------------------
            | TOURNAMENT RULES
            |--------------------------------------------------------------------------
            */
        
            if ($isTournament) {
                $scheme = (string) ($data['tournament_game_scheme'] ?? '');

                if ($direction === 'classic' && in_array($scheme, ['2x2', '3x3'], true)) {
                    $v->errors()->add(
                        'tournament_game_scheme',
                        __('events.err_scheme_classic_beach')
                    );
                }

                if ($direction === 'beach' && in_array($scheme, ['4x2', '5x1', '5x1_libero'], true)) {
                    $v->errors()->add(
                        'tournament_game_scheme',
                        __('events.err_scheme_beach_classic')
                    );
                }

                if ($isKingBeach) {
                    // King Beach обходит расчёт team_size × teams_count — свои поля min/max,
                    // teams_count/team_size не требуются (нет команд на этапе регистрации).
                    if ($scheme !== '2x2') {
                        $v->errors()->add('king_beach_reg', __('events.king_beach_scheme_error'));
                    }

                    $kbMin = (int) ($data['king_beach_min_players'] ?? 0);
                    $kbMax = (int) ($data['king_beach_max_players'] ?? 0);

                    if ($kbMin < 4) {
                        $v->errors()->add('king_beach_min_players', __('events.king_beach_min_players_error'));
                    }

                    if ($kbMax > 0 && $kbMax < $kbMin) {
                        $v->errors()->add('king_beach_max_players', __('events.king_beach_max_players_error'));
                    }

                    // Расширенное правило чётности: при 50/50 ОБА поля должны быть чётными
                    // (на отличие от общего max-only чека выше — для king_beach min тоже
                    // определяет размер стартовой группы, должен делиться пополам по полу).
                    if ($policy === 'mixed_5050') {
                        if ($kbMin % 2 !== 0) {
                            $v->errors()->add('king_beach_min_players', __('events.king_beach_min_players_parity_error'));
                        }
                        if ($kbMax > 0 && $kbMax % 2 !== 0) {
                            $v->errors()->add('king_beach_max_players', __('events.king_beach_max_players_parity_error'));
                        }
                    }
                } else {
                    $teamMin = (int) ($data['tournament_team_size_min'] ?? 0);
                    $totalMax = (int) ($data['tournament_total_players_max'] ?? 0);
                    $teamsCount = (int) ($data['tournament_teams_count'] ?? 0);
                    $individualReg = !empty($data['tournament_individual_reg']);
                    $minTeams = (int) ($data['tournament_min_teams'] ?? 0);
                    if (!$individualReg && $minTeams > 0 && $teamsCount > 0 && $minTeams > $teamsCount) {
                        $v->errors()->add('tournament_min_teams', __('events.tournament_min_teams_gt_total'));
                    }
                    // Индивидуальная регистрация: «Минимум игроков» не больше максимума участников (команд × состав)
                    $minPlayersQ = (int) ($data['tournament_min_players'] ?? 0);
                    if ($individualReg && $minPlayersQ > 0 && $teamsCount > 0 && $teamMin > 0 && $minPlayersQ > $teamsCount * $teamMin) {
                        $v->errors()->add('tournament_min_players', __('events.tournament_min_players_gt_max', ['max' => $teamsCount * $teamMin]));
                    }

                    if ($teamsCount <= 0) {
                        $teamsCount = 4;
                    }

                    if ($teamMin > 0 && $totalMax > 0 && $totalMax < $teamMin) {
                        $v->errors()->add(
                            'tournament_total_players_max',
                            __('events.err_team_max_lt_min')
                        );
                    }

                    if ($teamsCount < 3 || $teamsCount > 100) {
                        $v->errors()->add(
                            'tournament_teams_count',
                            __('events.err_teams_count_range')
                        );
                    }
                }
            }
                    
            /*
            |--------------------------------------------------------------------------
            | REGISTRATION MODE
            |--------------------------------------------------------------------------
            */
        
            $registrationMode = (string) ($data['registration_mode'] ?? 'single');
        
            if ($isTournament) {
                $registrationMode = $direction === 'beach'
                    ? 'team_beach'
                    : 'team_classic';
            }
        
            try {
                EventRegistrationRules::assertModeAllowed($direction, $registrationMode);
            } catch (\DomainException $e) {
                $v->errors()->add('registration_mode', $e->getMessage());
            }
        });
			return $validator;
		}
	}		