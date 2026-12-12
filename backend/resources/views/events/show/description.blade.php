
<div class="ramka">
	
	<h2 class="-mt-05">{{ __('events.show_desc_h2') }}</h2>


				{{-- ТЕКСТ ОПИСАНИЯ --}}
				@if(!empty($event->description_html))
				<div class="mb-2">
					{!! $event->description_html !!}
				</div>
				@endif


				{{-- КРАТКАЯ СВОДКА СОБЫТИЯ --}}
				@php

				$dirLabel = match($event->direction) {
				'classic' => __('events.show_desc_dir_classic'),
				'beach' => __('events.show_desc_dir_beach'),
				default => __('events.show_desc_dir_default')
				};

				@endphp
				

		<div class="row row2">
			<div class="col-md-6 mb-2">
				
				@if($event->organizer)
@php
    $org = $event->organizer;
    $orgAvatar = $org->profile_photo_url;
    $orgSchool = \App\Models\VolleyballSchool::where('organizer_id', $org->id)->first();
@endphp
<div class="d-flex fvc gap-1 mb-1">
    <a href="{{ route('users.show', $org->id) }}">
        <img src="{{ $orgAvatar }}" alt="{{ $org->name }}" style="width:44px;height:44px;border-radius:50%;object-fit:cover;flex-shrink:0;">
    </a>
    <div>
        <div class="f-13" style="opacity:.6">{{ __('events.show_desc_organizer') }}</div>
        <a class="blink b-600" href="{{ route('users.show', $org->id) }}">
            {{ trim(($org->last_name ?? '') . ' ' . ($org->first_name ?? $org->name)) }}
        </a>
        @if($orgSchool)
        <div class="f-13 mt-05">
            <a class="blink" href="{{ route('volleyball_school.show', $orgSchool->slug) }}"><x-menu-icon name="volleyball" class="cd" style="width:1.4rem;height:1.4rem;margin-right:0.3rem;vertical-align:-0.25rem" /> {{ $orgSchool->name }}</a>
        </div>
        @endif
    </div>
</div>	
				@if($event->organizer && $event->organizer->phone)
				<div class="d-flex mt-1">
					<span class="emo"><x-menu-icon name="phone" class="cd" /></span>
					<a class="blink" href="tel:{{ $event->organizer->phone }}">
						 {{ $event->organizer->formatted_phone }}
					</a>
				</div>	
				@endif
				
				@endif		
				
			</div>
			<div class="col-md-6 mb-2">
				
				{{-- ТРЕНЕР --}}
				@if($event->trainers && $event->trainers->count())
				
				<div class="d-flex">
					<span class="emo"><x-menu-icon name="coach" class="cd" /></span>
					<div>
						<div class="b-600">{{ __('events.show_desc_coach') }}</div>
						
						
						@foreach($event->trainers as $trainer)
						<div>
							<a class="blink" href="{{ route('users.show', $trainer->id) }}">
								{{ $trainer->name ?? $trainer->nickname ?? '—' }}
							</a>
						</div>
						@if(($isRegistered ?? false) && $occurrence->isFinished())
						@php
							$myTrainerRating = \App\Models\TrainerRating::where('occurrence_id', $occurrence->id)
								->where('trainer_user_id', $trainer->id)
								->where('rater_user_id', auth()->id())
								->first();
						@endphp
						@include('trainer._rating_widget', [
							'occurrenceId'    => $occurrence->id,
							'trainerUserId'   => $trainer->id,
							'trainerName'     => $trainer->name ?? $trainer->nickname ?? ('#' . $trainer->id),
							'existingScore'   => $myTrainerRating?->score,
							'existingComment' => $myTrainerRating?->comment,
						])
						@endif
						@endforeach
					</div>
				</div>
				@endif		
				
			</div>			
		</div>	
	
	
		
		
		<div class="row">
			<div class="col-md-6">
				<div class="card pt-1">
					
					@if($event->gameSettings)
					
					
					<div class="event-summary">
						
						<div class="event-row">
							<span class="b-600"><x-menu-icon name="direction" class="cd event-row-icon" /> {{ __('events.show_desc_direction_label') }}</span>
							<span>{{ $dirLabel }}</span>
						</div>
						
						
						@php
						// Для турниров схему берём из tournamentSetting (2x2, 3x3...),
						// для обычных мероприятий — из gameSettings.subtype (4x2, 5x1...)
						$formatRaw = ($event->format === 'tournament' && $event->tournamentSetting?->game_scheme)
							? $event->tournamentSetting->game_scheme
							: $event->gameSettings->subtype;
						$formatLabel = $event->format === 'master_class'
							? __('events.fmt_master_class')
							: volley_scheme_label(
								$formatRaw,
								(string) ($event->gameSettings->libero_mode ?? '') === 'with_libero'
							);
						@endphp
						@if($formatLabel)
						<div class="event-row">
							<span class="b-600"><x-menu-icon name="volleyball" class="cd event-row-icon" /> {{ __('events.show_desc_format_label') }}</span>
							<span>{{ $formatLabel }}</span>
						</div>
						@endif
						
						
						@if($event->gameSettings->min_players && $event->gameSettings->max_players)
						<div class="event-row">
							<span class="b-600"><x-menu-icon name="players" class="cd event-row-icon" /> {{ __('events.show_desc_players_label') }}</span>
							<span>
								{{ $event->gameSettings->min_players }}
								–
								{{ $event->gameSettings->max_players }}
							</span>
						</div>
						@endif

						@if($event->format === 'tournament' && $event->tournament_teams_count)
						<div class="event-row">
							<span class="b-600"><x-menu-icon name="trophy" class="cd event-row-icon" /> {{ __('events.show_desc_teams_label') }}</span>
							<span>{{ $event->tournament_teams_count }}</span>
						</div>
						@endif
						
						{{-- УРОВЕНЬ --}}
						@php
						$__rrD = ($event->direction ?? 'classic') === 'beach' ? 'beach' : 'classic';
						[$__rrMin, $__rrMax] = \App\Services\RatingRangeService::bounds($occurrence ?? null, $event, $__rrD);
						$levelMin = rating_bound_level($__rrMin) ?? 1;
						$levelMax = rating_bound_level($__rrMax) ?? \App\Services\LevelScaleService::PLATFORM_LEVELS;
						$levelScope = level_terminology_scope_for_event($event);
						@endphp
						<div class="event-row between" style="flex-wrap: wrap;gap:.5rem;">
							<span class="b-600"><x-menu-icon name="level" class="cd event-row-icon" /> {{ __('events.show_desc_level_label') }}</span>
							<span>
								@if($levelMin || $levelMax)
									@if($levelMin)
									<span class="level-color-badge" data-level="{{ (int)$levelMin }}" style="color:{{ level_color((int)$levelMin) }};font-weight:700;">{{ level_name($levelMin, $levelScope) }}</span>
									@endif
									@if($levelMin && $levelMax && $levelMin != $levelMax)
									<span style="opacity:.5;"> – </span>
									<span class="level-color-badge" data-level="{{ (int)$levelMax }}" style="color:{{ level_color((int)$levelMax) }};font-weight:700;">{{ level_name($levelMax, $levelScope) }}</span>
									@endif
								@else
									<span class="level-color-badge" style="color:#888;font-weight:700;">{{ __('events.show_desc_level_any') }}</span>
								@endif
							</span>
						</div>
@php $__rrText = rating_range_text($__rrMin, $__rrMax); @endphp
@if($__rrText !== '')
<div class="event-row between" style="flex-wrap: wrap;gap:.25rem;">
	<span class="b-600"><x-menu-icon name="rating" class="cd event-row-icon" /> {{ __('events.show_desc_rating_label') }} <a href="{{ route('level_players') }}" class="rrules-i rrules-i--sm" aria-label="{{ __('levelinfo.to_levels') }}">i</a></span>
	<span>{{ $__rrText }}</span>
</div>
@endif


						{{-- СТАТИСТИКА МАТЧЕЙ / РЕЙТИНГ (format=game + collect_stats) --}}
						@if($event->format === 'game' && $event->collect_stats)
						<div class="event-row">
							<span class="b-600"><x-menu-icon name="chart" class="cd event-row-icon" /> {{ __('events.show_desc_stats_label') }}</span>
							<span>{{ __('events.show_desc_stats_value') }}</span>
						</div>
						@if($event->stats_rated)
						<div class="event-row">
							<span class="b-600"><x-menu-icon name="trophy" class="cd event-row-icon" /> {{ __('events.show_desc_rated_label') }}</span>
							<span>{{ __('events.show_desc_yes') }}</span>
						</div>
						@endif
						@php
						// Кнопка результатов — когда сбор данных начался (есть не «ожидающий» матч или уже вводились очки);
						// кнопка управления — владельцу/staff
						$__gStage = !empty($occurrence) ? \App\Models\TournamentStage::where('event_id', $event->id)->where('occurrence_id', $occurrence->id)->where('type', 'friendly')->first() : null;
						$__gStarted = $__gStage && \App\Models\TournamentMatch::where('stage_id', $__gStage->id)
							->where(fn ($q) => $q->where('status', '!=', 'scheduled')
								->orWhereExists(fn ($r) => $r->from('match_rally_events')->whereColumn('match_rally_events.match_id', 'tournament_matches.id')))
							->exists();
						@endphp
						@if($__gStarted && !empty($occurrence))
						<div class="d-flex flex-wrap gap-1 mt-1">
							<a class="btn btn-small btn-outline" href="{{ route('game.results', $event) }}?occurrence={{ $occurrence->id }}">📊 {{ __('games.btn_results') }}</a>
						</div>
						@endif
						@endif

						{{-- ОПЛАТА --}}
						<div class="event-row">
							<span class="b-600"><x-menu-icon name="money" class="cd event-row-icon" /> {{ __('events.show_desc_payment_label') }}</span>
							<span>
								@if(!is_null($event->price_minor))
									{{ money_human($event->price_minor, $event->price_currency) }}
								@elseif(!empty($event->price_text))
									{{ $event->price_text }}
								@else
									{{ __('events.show_desc_payment_free') }}
								@endif
							</span>
						</div>
						
					</div>
					
					@elseif($event->format === 'tournament' && $event->tournamentSetting)
					@php $tSetting = $event->tournamentSetting; @endphp

					<div class="event-summary">

					<div class="event-row">
					<span class="b-600"><x-menu-icon name="direction" class="cd event-row-icon" /> {{ __('events.show_desc_direction_label') }}</span>
					<span>{{ $dirLabel }}</span>
					</div>

					@if($tSetting->game_scheme)
					<div class="event-row">
					<span class="b-600"><x-menu-icon name="volleyball" class="cd event-row-icon" /> {{ __('events.show_desc_format_label') }}</span>
					<span>{{ $tSetting->game_scheme }}</span>
					</div>
					@endif

					@if($tSetting->team_size_min || $tSetting->team_size_max)
					<div class="event-row">
					<span class="b-600"><x-menu-icon name="players" class="cd event-row-icon" /> {{ __('events.show_desc_lineup_label') }}</span>
					<span>{{ $tSetting->team_size_min ?? '?' }} – {{ $tSetting->team_size_max ?? '?' }}</span>
					</div>
					@endif

					@if($tSetting->teams_count)
					<div class="event-row">
					<span class="b-600"><x-menu-icon name="trophy" class="cd event-row-icon" /> {{ __('events.show_desc_teams_label') }}</span>
					<span>{{ $tSetting->teams_count }}</span>
					</div>
					@endif

					@php
					$__rrD = ($event->direction ?? 'classic') === 'beach' ? 'beach' : 'classic';
					[$__rrMin, $__rrMax] = \App\Services\RatingRangeService::bounds($occurrence ?? null, $event, $__rrD);
					$levelMin = rating_bound_level($__rrMin) ?? 1;
					$levelMax = rating_bound_level($__rrMax) ?? \App\Services\LevelScaleService::PLATFORM_LEVELS;
					$levelScope = level_terminology_scope_for_event($event);
					@endphp
					<div class="event-row" style="flex-direction:column;gap:.5rem;">
					<span class="b-600"><x-menu-icon name="level" class="cd event-row-icon" /> {{ __('events.show_desc_level_label') }}</span>
					<span>
					@if($levelMin || $levelMax)
					@if($levelMin)
					<span class="level-color-badge" data-level="{{ (int)$levelMin }}" style="color:{{ level_color((int)$levelMin) }};font-weight:700;">{{ level_name($levelMin, $levelScope) }}</span>
					@endif
					@if($levelMin && $levelMax && $levelMin != $levelMax)
					<span style="opacity:.5;"> – </span>
					<span class="level-color-badge" data-level="{{ (int)$levelMax }}" style="color:{{ level_color((int)$levelMax) }};font-weight:700;">{{ level_name($levelMax, $levelScope) }}</span>
					@endif
					@else
					<span class="level-color-badge" style="color:#888;font-weight:700;">{{ __('events.show_desc_level_any') }}</span>
					@endif
					</span>
					</div>

@php $__rrText = rating_range_text($__rrMin, $__rrMax); @endphp
@if($__rrText !== '')
<div class="event-row between" style="flex-wrap: wrap;gap:.25rem;">
	<span class="b-600"><x-menu-icon name="rating" class="cd event-row-icon" /> {{ __('events.show_desc_rating_label') }} <a href="{{ route('level_players') }}" class="rrules-i rrules-i--sm" aria-label="{{ __('levelinfo.to_levels') }}">i</a></span>
	<span>{{ $__rrText }}</span>
</div>
@endif

					<div class="event-row">
					<span class="b-600"><x-menu-icon name="money" class="cd event-row-icon" /> {{ __('events.show_desc_payment_label') }}</span>
					<span>
					@if(!is_null($event->price_minor))
					{{ money_human($event->price_minor, $event->price_currency) }}
					@elseif(!empty($event->price_text))
					{{ $event->price_text }}
					@else
					{{ __('events.show_desc_payment_free') }}
					@endif
					</span>
					</div>

					</div>

					@endif

					
				</div>
			</div>
			<div class="col-md-6">
				<div class="card pb-05 pt-1">
					@php
					$effectiveAgePolicy = 'any';
					
					if (isset($occurrence) && !empty($occurrence->age_policy)) {
					$effectiveAgePolicy = (string) $occurrence->age_policy;
					} elseif (!empty($event->age_policy)) {
					$effectiveAgePolicy = (string) $event->age_policy;
					}
					
					$genderLabels = __('events.show_desc_genders');
					
					$positionLabels = [
					'setter'   => __('events.positions.setter'),
					'outside'  => __('events.positions.outside'),
					'opposite' => __('events.positions.opposite'),
					'middle'   => __('events.positions.middle_full'),
					'libero'   => __('events.positions.libero'),
					'reserve'  => __('events.positions.reserve'),
					];

					$limitedPositions = $event->gameSettings?->gender_limited_positions;

					if (is_string($limitedPositions)) {
					$limitedPositions = json_decode($limitedPositions, true) ?: [];
					}

					$limitedPositions = collect($limitedPositions ?: [])
					->map(fn ($p) => $positionLabels[$p] ?? position_name($p))
					->values()
					->all();
					@endphp
					
					{{-- БЛОК ОГРАНИЧЕНИЙ --}}
					@if(
					in_array($effectiveAgePolicy, ['adult', 'child'], true) ||
					$event->is_private ||
					$event->requires_personal_data ||
					($event->gameSettings && (
					$event->gameSettings->gender_policy ||
					$event->gameSettings->gender_limited_side ||
					$event->gameSettings->gender_limited_max
					))
					)
					
					
					
					
					<div class="event-summary">
						
						<div class="event-row d-block">
							<span class="b-600"><x-menu-icon name="warning" class="cd event-row-icon" /> {{ __('events.show_desc_restrictions_label') }}</span>
							
							
							
							<ul class="list mt-1">
								
								{{-- ВОЗРАСТ --}}
								
								@if(($event->age_policy ?? '') === 'child')
								<div class="text-muted small mt-1">
									{{ __('events.show_desc_for_kids') }}
									@if(!is_null($event->child_age_min) && !is_null($event->child_age_max))
									{{ __('events.show_desc_age_range', ['min' => (int)$event->child_age_min, 'max' => (int)$event->child_age_max]) }}
									@endif
								</div>
                                @endif
								@if($effectiveAgePolicy === 'adult')
								<li>{{ ($event->minors_policy ?? 'approval') === 'strict' ? __('events.show_desc_adults_strict') : __('events.show_desc_adults_minors_approval') }}</li>
								@elseif($effectiveAgePolicy === 'child')
								<li>{{ __('events.show_desc_only_kids') }}</li>
								@else
								<li>{{ __('events.show_desc_no_age_limits') }}</li>
								@endif
								
								
								{{-- ЛИБЕРО --}}
								@if($event->gameSettings?->libero_mode)
								<li>
									{{ __('events.show_desc_libero') }}
									<strong>
										{{ $event->gameSettings->libero_mode === 'with_libero' ? __('events.show_desc_yes') : __('events.show_desc_no') }}
									</strong>
								</li>
								@endif
								
								
								{{-- ПОЛИТИКА ПОЛА --}}
								
								
								@if($event->gameSettings?->gender_policy)
								<li>
									{{ __('events.show_desc_gender_label') }}
									<strong>
										{{ $genderLabels[$event->gameSettings->gender_policy] ?? $event->gameSettings->gender_policy }}
									</strong>
								</li>
								@endif
								
								
								{{-- ЛИМИТ ПОЛА --}}
								@if(
								$event->gameSettings?->gender_policy === 'mixed_limited' &&
								$event->gameSettings?->gender_limited_side &&
								$event->gameSettings?->gender_limited_max
								)
								
								@php
								$side = $event->gameSettings->gender_limited_side;
								$limit = $event->gameSettings->gender_limited_max;
								
								$label = $side === 'female'
								? __('events.show_desc_girls')
								: __('events.show_desc_men');
								@endphp
								
								<li>
									{{ $label }}:
									<strong>{{ __('events.show_desc_gender_limit_to', ['limit' => $limit]) }}</strong>
								</li>

								@if($event->gameSettings?->gender_limited_reg_starts_days_before !== null)
									@php
										$regDays = (int) $event->gameSettings->gender_limited_reg_starts_days_before;
										$regLabel = $side === 'female' ? __('events.show_desc_girls') : __('events.show_desc_men');
									@endphp
									<li>
										{{ $regLabel }}: {{ __('events.show_desc_gender_reg_starts') }}
										<strong>{{ trans_choice('events.show_desc_days_before_start', $regDays, ['count' => $regDays]) }}</strong>
									</li>
								@endif
								
								@endif
								
								{{-- ПОЗИЦИИ ОГРАНИЧЕНИЙ --}}
								@if(
								$event->gameSettings?->gender_policy === 'mixed_limited' &&
								!empty($limitedPositions)
								)
								<li>
									{{ __('events.show_desc_positions_limited') }}
									{{ implode(', ', $limitedPositions) }}
								</li>
								@endif
								
								
								@if($event->is_private)
								<li>{{ __('events.show_desc_private') }}</li>
								@endif
								
								@if($event->requires_personal_data)
								<li>{{ __('events.show_desc_personal_data') }}</li>
								@endif
								
							</ul>
						</div>	
					</div>				
					
					
				</div>
			</div>		
		</div>
		
		

		
		
		
		
		@endif
		
		
	</div>		