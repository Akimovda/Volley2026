{{-- resources/views/events/create.blade.php --}}
@php
$prefill = $prefill ?? [];
$volleyballConfig = config('volleyball');

$tournamentGameScheme = old('tournament_game_scheme', $prefill['tournament_game_scheme'] ?? '');
$tournamentTeamSizeMin = old('tournament_team_size_min', $prefill['tournament_team_size_min'] ?? '');
$tournamentReservePlayersMax = old('tournament_reserve_players_max', $prefill['tournament_reserve_players_max'] ?? '');
$tournamentTotalPlayersMax = old('tournament_total_players_max', $prefill['tournament_total_players_max'] ?? '');
$tournamentRequireLibero = old('tournament_require_libero', $prefill['tournament_require_libero'] ?? false);
$tournamentMaxRatingSum = old('tournament_max_rating_sum', $prefill['tournament_max_rating_sum'] ?? '');
$tournamentCaptainConfirmsMembers = old('tournament_captain_confirms_members', $prefill['tournament_captain_confirms_members'] ?? true);
$tournamentAutoSubmitWhenReady = old('tournament_auto_submit_when_ready',
'tournament_allow_incomplete_application',
'tournament_application_mode', $prefill['tournament_auto_submit_when_ready'] ?? false);
$tournamentAllowIncompleteApplication = old('tournament_allow_incomplete_application',
$prefill['tournament_allow_incomplete_application'] ?? false);
$tournamentIndividualReg = (bool) old('tournament_individual_reg', $prefill['tournament_individual_reg'] ?? false);
$kingBeachReg = (bool) old('king_beach_reg', $prefill['king_beach_reg'] ?? false);
$kingBeachMinPlayers = old('king_beach_min_players', $prefill['king_beach_min_players'] ?? 8);
$kingBeachMaxPlayers = old('king_beach_max_players', $prefill['king_beach_max_players'] ?? 8);
@endphp
@php
$registrationMode = old('registration_mode', $prefill['registration_mode'] ?? 'single');

$registrationModeLabels = [
'classic' => [
'single' => __('events.reg_mode_single'),
'team' => __('events.reg_mode_team'),
],
'beach' => [
'single' => __('events.reg_mode_single'),
'mixed_group' => __('events.reg_mode_mixed_group'),
],
];
@endphp
@php

$formats = [
'game' => __('events.fmt_game'),
'training' => __('events.fmt_training'),
'training_game' => __('events.fmt_training_game'),
'coach_student' => __('events.fmt_coach_student_beach'),
'tournament' => __('events.fmt_tournament'),
'camp' => __('events.fmt_camp_caps'),
'master_class' => __('events.fmt_master_class'),
];
// ✅ Timezones groups приходят из контроллера: $tzGroups + $tzDefault
$timezoneGroups  = $tzGroups ?? (array) config('event_timezones.groups', []);
$timezoneDefault = !empty($prefill['timezone'])
? (string) $prefill['timezone']
: (string) ($tzDefault ?? 'Europe/Moscow');

$currentTimezone = (string) old('timezone', $timezoneDefault);

$isAdmin = (auth()->user()?->role ?? null) === 'admin';

$step1Fields = [
'organizer_id',
'title','direction','format','registration_mode','master_min_players','master_max_players',
'tournament_game_scheme',
'tournament_team_size_min',
'tournament_reserve_players_max',
'tournament_total_players_max',
'tournament_require_libero',
'tournament_max_rating_sum',
'tournament_captain_confirms_members',
'tournament_auto_submit_when_ready',
'tournament_allow_incomplete_application',
'tournament_individual_reg',
'king_beach_reg',
'king_beach_min_players',
'king_beach_max_players',
'tournament_application_mode',
// ✅ trainer
'trainer_user_ids',      // новое
'trainer_user_id',       // legacy оставить
'trainer_user_label',    // чтобы ошибки лейбла тоже попадали в шаг 1 (если будут)

'game_subtype','game_min_players','game_max_players',
'game_libero_mode','game_registration_by_positions',
'game_gender_policy','game_gender_limited_side','game_gender_limited_max','game_gender_limited_positions',
'classic_level_min','classic_level_max',
'beach_level_min','beach_level_max',
'allow_registration',
'age_policy','is_snow','is_outdoor','collect_stats','stats_rated','track_lineup',
];
// ✅ Step 2 fields (including registration timings)
$step2Fields = [
'timezone','starts_at_local','ends_at_local','location_id',
'is_recurring','recurrence_type','recurrence_interval','recurrence_months','recurrence_rule',
'reg_starts_days_before','reg_ends_minutes_before','cancel_lock_minutes_before',
];

$step3Fields = [
'is_private',
'is_paid',
'price_amount',
'price_currency',
'requires_personal_data',
'remind_registration_enabled',
'remind_registration_minutes_before',
'show_participants',
'cover_upload',
'cover_media_id',
'description_html',
];


// --- wizard initial step (server-side) ---
$initialStep = (int) request()->query('step', session('wizard_initial_step', 0));
// helper: ловим и обычные ошибки, и ошибки массива вида field.0
$hasErr = function (string $field) use ($errors): bool {
return $errors->has($field) || $errors->has($field . '.*');
};

if ($initialStep < 1 || $initialStep > 3) {
	$initialStep = 1;
	
	if ($errors->any()) {
	foreach ($step3Fields as $f) { if ($hasErr($f)) { $initialStep = 3; break; } }
	
	if ($initialStep === 1) {
	foreach ($step2Fields as $f) { if ($hasErr($f)) { $initialStep = 2; break; } }
	}
	} else {
	// fallback по old()
	if (
	old('timezone') || old('starts_at_local') || old('location_id') ||
	old('is_recurring') || old('recurrence_type') || old('recurrence_interval') || old('recurrence_months') ||
	old('reg_starts_days_before') || old('reg_ends_minutes_before') || old('cancel_lock_minutes_before')
	) {
	$initialStep = 2;
	} elseif (
	old('is_private') || old('is_paid') ||
	old('requires_personal_data') ||
	old('cover_media_id') ||
	old('remind_registration_enabled') ||
	old('remind_registration_minutes_before') ||
	old('show_participants') ||
	old('description_html') // ✅ чтобы оставаться на шаге 3
	) {
	$initialStep = 3;
	}
	}
    }
	
    // --- other precomputed helpers ---
    $monthsMap = __('events.month_short');
	
    $oldMonths = old('recurrence_months', $prefill['recurrence_months'] ?? []);
    if (is_string($oldMonths)) $oldMonths = [$oldMonths];
    if (!is_array($oldMonths)) $oldMonths = [];
    $oldMonths = array_map('intval', $oldMonths);
	
    // ✅ Prefill trainers (multi + legacy fallback)
    $oldTrainerIds = old('trainer_user_ids', $prefill['trainer_user_ids'] ?? []);
    if (is_string($oldTrainerIds)) $oldTrainerIds = [$oldTrainerIds];
    if (!is_array($oldTrainerIds)) $oldTrainerIds = [];
    $oldTrainerIds = array_values(array_filter(array_unique(array_map('intval', $oldTrainerIds)), fn($id) => $id > 0));
    // ✅ Prefill tозрастные ограничения
    $oldAgePolicy = (string) old('age_policy', $prefill['age_policy'] ?? 'adult');
    if (!in_array($oldAgePolicy, ['adult','child','any'], true)) $oldAgePolicy = 'any';
	
    
    // legacy fallback: если пришёл один trainer_user_id
    $legacyOne = (int) old('trainer_user_id', $prefill['trainer_user_id'] ?? 0);
    if ($legacyOne > 0 && !in_array($legacyOne, $oldTrainerIds, true)) {
	$oldTrainerIds[] = $legacyOne;
    }
    
    // label для инпута (теперь контроллер отдаёт trainerPrefillLabel)
    $oldTrainerLabel = (string) old('trainer_user_label', $trainerPrefillLabel ?? ($prefill['trainer_user_label'] ?? ''));
	
	
    // ✅ registration offsets defaults — read from named select fields (reg_ends_h/m, cancel_lock_h/m)
    $oldRegStartsDaysBefore = (int) old('reg_starts_d', old('reg_starts_days_before', $prefill['reg_starts_d'] ?? 3));
    $oldRegStartsHoursBefore = (int) old('reg_starts_h', $prefill['reg_starts_h'] ?? 0);

    if (old('reg_ends_h') !== null || old('reg_ends_m') !== null) {
        $regEndsHours   = max(0, (int) old('reg_ends_h', 0));
        $regEndsMinutes = max(0, (int) old('reg_ends_m', 0));
    } elseif (old('reg_ends_minutes_before') !== null) {
        $tmp = max(1, (int) old('reg_ends_minutes_before'));
        $regEndsHours   = intdiv($tmp, 60);
        $regEndsMinutes = $tmp % 60;
    } else {
        $regEndsHours   = 0;
        $regEndsMinutes = 15;
    }

    if (old('cancel_lock_h') !== null || old('cancel_lock_m') !== null) {
        $cancelLockHours   = max(0, (int) old('cancel_lock_h', 0));
        $cancelLockMinutes = max(0, (int) old('cancel_lock_m', 0));
    } elseif (old('cancel_lock_minutes_before') !== null) {
        $tmp = max(1, (int) old('cancel_lock_minutes_before'));
        $cancelLockHours   = intdiv($tmp, 60);
        $cancelLockMinutes = $tmp % 60;
    } else {
        $cancelLockHours   = 1;
        $cancelLockMinutes = 0;
    }

    if (old('cancel_lock_waitlist_h') !== null || old('cancel_lock_waitlist_m') !== null) {
        $cancelLockWaitlistHours   = max(0, (int) old('cancel_lock_waitlist_h', 0));
        $cancelLockWaitlistMinutes = max(0, (int) old('cancel_lock_waitlist_m', 0));
    } elseif (old('cancel_lock_waitlist_minutes_before') !== null) {
        $tmp = (int) old('cancel_lock_waitlist_minutes_before');
        $cancelLockWaitlistHours   = intdiv($tmp, 60);
        $cancelLockWaitlistMinutes = $tmp % 60;
    } else {
        $cancelLockWaitlistHours   = 0;
        $cancelLockWaitlistMinutes = 0;
    }

    // Computed totals for hidden fallback fields
    $oldRegEndsMinutesBefore           = $regEndsHours * 60 + $regEndsMinutes;
    $oldCancelLockMinutesBefore        = $cancelLockHours * 60 + $cancelLockMinutes;
    $oldCancelLockWaitlistMinutesBefore = $cancelLockWaitlistHours * 60 + $cancelLockWaitlistMinutes;

    // Дни+часы вариант (Турниры/Кемпы) — те же минуты, разложенные на дни+часы
    $regEndsDaysAlt              = intdiv($oldRegEndsMinutesBefore, 1440);
    $regEndsHoursAlt             = intdiv($oldRegEndsMinutesBefore % 1440, 60);
    $cancelLockDaysAlt           = intdiv($oldCancelLockMinutesBefore, 1440);
    $cancelLockHoursAlt          = intdiv($oldCancelLockMinutesBefore % 1440, 60);
    $cancelLockWaitlistDaysAlt   = intdiv($oldCancelLockWaitlistMinutesBefore, 1440);
    $cancelLockWaitlistHoursAlt  = intdiv($oldCancelLockWaitlistMinutesBefore % 1440, 60);
	@endphp
	
	
	
	
	<x-voll-layout body_class="create-blade"> 
		
    <x-slot name="image">
					<div class="top-section-img" data-aos="fade" data-aos-duration="1000">
						<div class="top-section-light-img">
							<img src="/img/arh/create_events.png" alt="img">
						</div>	
						<div class="top-section-dark-img">
							<img src="/img/arh/create_events.png" alt="img">
						</div>
					</div>	
	</x-slot>		
		
		<x-slot name="title">
			{{ __('events.create_title') }}
		</x-slot>
		
		<x-slot name="description">
			{{ __('events.create_title') }}
		</x-slot>
		
		<x-slot name="canonical">
			{{-- Ссылка страницы в тег canonical, например --}} 
			{{ route('users.index') }}
		</x-slot>
		
		<x-slot name="h1">
			{{ __('events.create_title') }}
		</x-slot>
		
		
		
		<x-slot name="t_description">
			<h2 class="-mt-1">{{ __('events.create_step_short_pre') }} <span id="wizard_step_num">1</span> {{ __('events.create_step_short_of') }}</h2>	
			<div class="mt-1">
				<div class="wizard-pill" id="pill_1">{{ __('events.create_pill_1') }}</div>
				<div class="wizard-pill" id="pill_2">{{ __('events.create_pill_2') }}</div>
				<div class="wizard-pill" id="pill_3">{{ __('events.create_pill_3') }}</div>			
			</div>
		</x-slot>
		
		<x-slot name="breadcrumbs">
			<li itemprop="itemListElement" itemscope="" itemtype="http://schema.org/ListItem">
				<a href="{{ route('events.create') }}" itemprop="item"><span itemprop="name">{{ __('events.create_title') }}</span></a>
				<meta itemprop="position" content="2">
			</li>
		</x-slot>	
		
		<x-slot name="d_description">
			<div class="wizard-wrap">
				<div class="wizard-line">
					<div id="wizard_bar" style="width: 33%;"></div>
				</div>
				<span id="wizard_percent" class="cd b-600">33%</span>
			</div>	
		</x-slot>
		
		<x-slot name="style">
			<link href="/assets/org.css" rel="stylesheet">
			<link href="/css/cropper.min.css" rel="stylesheet">
			<style>
				.cropper-modal-overlay {
					position: fixed; top: 0; bottom: 0; left: 0; right: 0;
					text-align: center; display: flex; flex-flow: column;
					align-items: center; justify-content: center;
					font-size: 0; overflow: hidden; z-index: 10000;
					pointer-events: none; opacity: 0; transition: opacity 0.3s ease;
				}
				.cropper-modal-overlay--active { opacity: 1; pointer-events: auto; }
				.cropper-modal-overlay:before, .cropper-modal-overlay:after {
					content: ""; position: absolute; top: 100vh; width: 100%; height: 100%;
					background: #fff; opacity: 0.8; transition-duration: 0.4s;
					transition-property: all;
					transition-timing-function: cubic-bezier(.47, 0, .74, .71);
					clip-path: polygon(100% 80%, 100% 100%, 0% 100%, 0% 20%);
				}
				.cropper-modal-overlay:after {
					clip-path: polygon(100% 0%, 100% 80%, 0% 20%, 0% 0%);
					top: -100vh; opacity: 0.5;
				}
				.cropper-modal-overlay--active:before, .cropper-modal-overlay--active:after {
					top: 0; left: 0;
					transition-timing-function: cubic-bezier(.22, .61, .36, 1);
				}
				body.dark .cropper-modal-overlay:before, body.dark .cropper-modal-overlay:after { background: #000; }
				.cropper-modal-container {
					position: relative; z-index: 10001; background: #fff;
					border-radius: 1.6rem; padding: 2rem; width: 90vw;
					max-width: 100rem; max-height: 90vh; display: flex;
					flex-direction: column;
					box-shadow: rgba(0,0,0,.1) 0px 1rem 2.2rem, rgba(0,0,0,.05) 0px .5rem 1.2rem;
					transform: scale(0.95); transition: transform 0.3s ease; overflow: hidden;
				}
				.cropper-modal-overlay--active .cropper-modal-container { transform: scale(1); }
				body.dark .cropper-modal-container { background: #2a2b3a; color: #e9ecef; }
				.cropper-image-wrapper {
					background: #f5f5f5; border-radius: 8px; overflow: hidden;
					margin-bottom: 1rem; flex: 1; min-height: 0;
					display: flex; align-items: center; justify-content: center;
				}
				body.dark .cropper-image-wrapper { background: #1e1e2a; }
				.cropper-image-wrapper img {
					max-width: 100%; max-height: 100%; width: auto; height: auto;
					display: block; margin: 0 auto; cursor: move;
				}
				.cropper-modal-container h3 {
					margin: 0 0 2rem 0; text-align: center; flex-shrink: 0; font-size: 2rem;
				}
				.cropper-buttons {
					display: flex; gap: 1rem; justify-content: center; flex-shrink: 0; margin-top: 1rem;
				}
				.cropper-modal-overlay .fancybox-loading {
					position: absolute; top: calc(50% - 75px); left: calc(50% - 75px);
					width: 150px; height: 150px; display: none; z-index: 10002;
				}
				.cropper-modal-overlay.loading .cropper-modal-container * { pointer-events: none; }
				.cropper-modal-overlay.loading .fancybox-loading { display: block !important; }
			</style>
		</x-slot>			
		
		
		<div class="container">
    {{-- Детект встроенного браузера MAX/Telegram/VK --}}
    <div id="inapp-browser-warning" style="display:none;background:#fff3cd;border:1px solid #ffc107;border-radius:.75rem;padding:1rem 1.25rem;margin-bottom:1rem;">
        <x-ico name="warn" size="1.3em" /> {!! __('events.create_inapp_warn') !!}
        <br><br>
        <a href="{{ url()->current() }}" target="_blank" class="btn btn-secondary btn-small"><x-ico name="globe" /> {{ __('events.create_open_browser') }}</a>
    </div>
    <script>
    (function(){
        var ua = navigator.userAgent || '';
        var isInApp = /MAX/i.test(ua) || /VKWebApp/i.test(ua) || /FB_IAB/i.test(ua) || /Instagram/i.test(ua);
        if (isInApp) {
            var el = document.getElementById('inapp-browser-warning');
            if (el) el.style.display = '';
        }
    })();
    </script>

			
			{{-- FLASH --}}
			@if (session('private_link'))
			
			<div class="ramka">	
				<div class="alert alert-info">
					<div class="b-600">{{ __('events.create_private_link_label') }}</div>
					<div class="mt-1">
						<a class="text-blue-700 underline break-all" href="{{ session('private_link') }}">
							{{ session('private_link') }}
						</a>
					</div>					
				</div>
			</div>
			@endif
			
			{{-- SUCCESS --}}
			@if (session('status'))
			<div class="ramka">	
				<div class="alert alert-success">
					{{ session('status') }}
				</div>
			</div>
			@endif
			
			{{-- ERROR --}}
			@if (session('error'))
			<div class="ramka">		
				<div class="alert alert-error">
					{{ session('error') }}
				</div>
			</div>
			@endif
			
			{{-- VALIDATION ERRORS --}}
			@if ($errors->any())
			<div class="ramka">		
				<div class="alert alert-error">
					<div class="alert-title">{{ __('events.create_check_fields') }}</div>
					<ul class="list">
						@foreach (collect($errors->all())->unique() as $err)
						<li>{{ $err }}</li>
						@endforeach
					</ul>
				</div>
			</div>				
			@endif
			@if (session('wizard_errors'))
			<div class="ramka">
				<div class="alert alert-error">
					<div class="alert-title">{{ __('events.create_check_fields') }}</div>
					<ul class="list">
						@foreach (collect(session('wizard_errors'))->flatten()->unique() as $msg)
						<li>{{ $msg }}</li>
						@endforeach
					</ul>
				</div>
			</div>
            @endif
			@if (!empty($drafts) && $drafts->isNotEmpty())
			<div class="ramka">
				<div class="alert alert-info">
					<div class="alert-title">{{ $drafts->count() > 1 ? __('events.drafts_found_title', ['n' => $drafts->count()]) : __('events.draft_found_title') }}</div>
					@foreach ($drafts as $d)
					@php
						$dTitle = trim((string) (($d->payload['title'] ?? '')));
						$dWhen  = $d->updated_at->copy()->timezone(config('app.timezone'))->format('d.m.Y H:i');
					@endphp
					<div style="display:flex; gap:1rem; flex-wrap:wrap; align-items:center; justify-content:space-between; margin-top:1rem;">
						<div>{{ $dTitle !== '' ? '«'.$dTitle.'»' : __('events.draft_untitled') }} <span style="opacity:.6;">· {{ __('events.draft_changed', ['when' => $dWhen]) }}</span></div>
						<div style="display:flex; gap:1rem; flex-wrap:wrap;">
							<a href="{{ route('events.draft.restore', ['draft' => $d->id]) }}" class="btn btn-small">{{ __('events.draft_continue') }}</a>
							<form method="POST" action="{{ route('events.draft.destroy', ['draft' => $d->id]) }}" style="margin:0;">
								@csrf
								@method('DELETE')
								<button type="submit" class="btn btn-outline btn-small">{{ __('events.draft_discard') }}</button>
							</form>
						</div>
					</div>
					@endforeach
				</div>
			</div>
			@elseif (session('draft_restored'))
			<div class="ramka">
				<div class="alert alert-info">
					<div class="alert-title">{{ __('events.draft_restored') }}</div>
				</div>
			</div>
			@endif
			
			<div class="form">					
				<form 
				method="POST"
				action="{{ route('events.store') }}"
				data-initial-step="{{ $initialStep }}"
				data-admin-id="{{ auth()->id() }}"
				data-organizer-city-id="{{ auth()->user()->city_id ?? '' }}"
				data-users-search-url="{{ route('ajax.users.search') }}"
				data-has-errors="{{ $errors->any() ? '1' : '0' }}"
				enctype="multipart/form-data"
                >
					@csrf
					<input type="hidden" name="wizard_step" id="wizard_step" value="{{ $initialStep }}">
					{{-- черновик, с которым работает форма (его обновляет автосохранение; создастся при первом сохранении) --}}
					<input type="hidden" name="draft_id" id="draft_id" value="{{ old('draft_id', session('draft_id')) }}">
					{{-- ✅ city-first --}}
					<input type="hidden" name="city_id" id="event_city_id" value="{{ auth()->user()->city ? auth()->user()->city->id : '' }}">
					
					{{-- ✅ timezone пусть отправляется всегда (даже если select будет disabled) --}}
					<input type="hidden" name="timezone" id="event_timezone_hidden" value="{{ auth()->user()->city->timezone ?? '' }}">
					{{-- Копия существующего события (?from_event_id=) — не рассылать жителям города повторно --}}
					@if(!empty($prefill['_prefill_source_event_id']))
					<input type="hidden" name="copied_from_event_id" value="{{ (int) $prefill['_prefill_source_event_id'] }}">
					@endif
					{{-- STEP 1 --}}
					<div data-step="1" class="wizard-step step-shell">
						@include('events._partials.create.step1')
					</div>
					{{-- STEP 2 --}}
					<div data-step="2" class="wizard-step hidden step-shell">
						@include('events._partials.create.step2')
					</div>
					
					{{-- STEP 3 --}}
					<div data-step="3" class="wizard-step hidden step-shell">
						@include('events._partials.create.step3')
</div>	
</form>

</div>
</div>


<x-slot name="script"> 
	<script src="/assets/fas.js"></script>    
	<script src="/assets/org.js"></script>
	<script>
		window.volleyballConfig = @json($volleyballConfig);
		window.VP_CHILD_LEVELS = @json(array_map('strval', child_event_levels()));
	</script>
	{{-- Page JS --}}
	<script src="/js/config/volleyball-config.js"></script>
	<script src="@asset_v('js/events-create.js')"></script>
	@if (session('draft_restored') || $errors->any())
	<script>window.__restoreValues = {!! json_encode(old(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!};</script>
	<script src="@asset_v('js/events-create-restore.js')"></script>
	@endif
		@include('partials.city-add')
	
	<script>
		let rerenderTimer = null;
		
		// Универсальная функция перерисовки одного селекта
		function safeRerenderEl(selector) {
			const $select = $(selector);
			if (!$select.length) {
				//console.log('Селект не найден:', selector);
				return;
			}
			
			const $wrapper = $select.prev('.form-select-wrapper');
			
			if ($wrapper.length) {
				// Сохраняем значение
				const currentValue = $select.val();
				
				// Удаляем старую обертку
				$wrapper.remove();
				$select.removeData('custom-initialized');
				
				// Создаем новую
				if (typeof createCustomSelect === 'function') {
					createCustomSelect($select);
					$select.val(currentValue);
					
					// Обновляем отображение
					setTimeout(function() {
						const $newWrapper = $select.prev('.form-select-wrapper');
						if ($newWrapper.length && typeof updateCustomSelect === 'function') {
							updateCustomSelect($select, $newWrapper);
						}
					}, 20);
				}
				} else {
				//console.log('Нет кастомной обертки для:', selector);
			}
		}

		// Переключение способа оплаты
		(function() {
		    const sel = document.getElementById('payment_method');
		    const linkWrap = document.getElementById('payment_link_wrap');
		    const hintCash = document.getElementById('hint_cash');
		    const hintLink = document.getElementById('hint_link');
		    const hintYoo  = document.getElementById('hint_yoomoney');
		    const methodWrap = document.getElementById('payment_method_wrap');
		    const isPaid = document.getElementById('is_paid');
		    const cashTrackingWrap = document.getElementById('cash_tracking_wrap');

		    const orgSettings = {
		        tbank: '{{ $orgPaySettings?->tbank_link ?? "" }}',
		        sber:  '{{ $orgPaySettings?->sber_link ?? "" }}',
		    };

		    const refundWrap = document.getElementById('refund_wrap');

		    function syncPaymentMethod() {
		        if (!sel) return;
		        const v = sel.value;
		        const isLink = v === 'tbank_link' || v === 'sber_link';

		        if (linkWrap) linkWrap.style.display = isLink ? '' : 'none';
		        if (hintCash) hintCash.style.display = v === 'cash' ? '' : 'none';
		        if (hintLink) hintLink.style.display = isLink ? '' : 'none';
		        if (hintYoo)  hintYoo.style.display  = v === 'yoomoney' ? '' : 'none';
		        if (cashTrackingWrap) cashTrackingWrap.style.display = v === 'cash' ? '' : 'none';

		        // Политика возврата — только для ЮМани
		        if (refundWrap) refundWrap.style.display = v === 'yoomoney' ? '' : 'none';

		        // Автозаполнение ссылки из настроек
		        const linkInput = linkWrap?.querySelector('[name="payment_link"]');
		        if (linkInput && !linkInput.value) {
		            if (v === 'tbank_link') linkInput.value = orgSettings.tbank;
		            if (v === 'sber_link')  linkInput.value = orgSettings.sber;
		        }
		    }

		    function syncIsPaid() {
		        if (!methodWrap || !isPaid) return;
		        const paid = isPaid.checked;
		        methodWrap.style.display = paid ? '' : 'none';
		        if (!paid && refundWrap) refundWrap.style.display = 'none';
		        if (paid) syncPaymentMethod();
		    }

		    sel?.addEventListener('change', syncPaymentMethod);
		    isPaid?.addEventListener('change', syncIsPaid);

		    syncPaymentMethod();
		    syncIsPaid();
		})();
		// Логика tournament_payment_mode перенесена в events-create.js
		
		// Существующая функция для всех селектов
		function safeRerenderAll() {
			if (rerenderTimer) clearTimeout(rerenderTimer);
			rerenderTimer = setTimeout(function() {
				$('select').each(function() {
					safeRerenderEl(this);
				});
			}, 150);
		}
		
		// Делаем функции глобальными (чтоб из консоли можно было вызывать)
		window.safeRerenderEl = safeRerenderEl;
		window.safeRerenderAll = safeRerenderAll;
		
		// Вешаем на все значимые события
		$('form').on('change', '#direction, #format, #game_subtype, #game_libero_mode, #game_gender_policy', safeRerenderAll);
		
		// Скрытие блока бота при командной записи
		$('form').on('change', '#registration_mode, #format', function() {
			if (typeof window.applyAllowRegShowIf === 'function') window.applyAllowRegShowIf();
		});
		$(document).ready(function() {
			if (typeof window.applyAllowRegShowIf === 'function') window.applyAllowRegShowIf();
		});
		// Показ/скрытие блока "Начало регистрации для ограничиваемого пола"
		function toggleGenderLimitedReg() {
			var policy = $('#game_gender_policy').val();
			var side = $('input[name="game_gender_limited_side"]:checked').val();
			var $box = $('#gender_limited_reg_box');
			var $label = $('#gender_limited_reg_label');
			if (policy === 'mixed_limited') {
				$box.show();
				if (side === 'male') $label.text(@json(__('events.gender_limited_male')));
				else if (side === 'female') $label.text(@json(__('events.gender_limited_female')));
				else $label.text(@json(__('events.gender_limited_neutral')));
			} else {
				$box.hide();
				$('#game_gender_limited_reg_starts_days_before').val('');
			}
		}
		$(document).on('change', '#game_gender_policy, input[name="game_gender_limited_side"]', toggleGenderLimitedReg);
		$(function(){ toggleGenderLimitedReg(); });

		
		// На клик по городу
		$('body').on('click', '.city-item', function() {
			setTimeout(safeRerenderAll, 100);
		});
		
		// Первичная отрисовка
		safeRerenderEl('#format');
		safeRerenderEl('#game_gender_policy');
		
		// На AJAX
		$(document).ajaxComplete(safeRerenderAll);
		
	</script>			
	
</x-slot>			


<script>
document.addEventListener('DOMContentLoaded', function() {
    function syncMinutes(hoursId, minsId, hiddenId) {
        var hSel = document.getElementById(hoursId);
        var mSel = document.getElementById(minsId);
        var hidden = document.getElementById(hiddenId);
        if (!hSel || !mSel || !hidden) return;

        function sync() {
            var total = parseInt(hSel.value) * 60 + parseInt(mSel.value);
            if (total < 1) total = 1;
            hidden.value = total;
        }

        hSel.addEventListener('change', sync);
        mSel.addEventListener('change', sync);
        sync();
    }

    function syncMinutesAllowZero(hoursId, minsId, hiddenId) {
        var hSel = document.getElementById(hoursId);
        var mSel = document.getElementById(minsId);
        var hidden = document.getElementById(hiddenId);
        if (!hSel || !mSel || !hidden) return;
        function sync() { hidden.value = parseInt(hSel.value) * 60 + parseInt(mSel.value); }
        hSel.addEventListener('change', sync);
        mSel.addEventListener('change', sync);
        sync();
    }

    syncMinutes('reg_ends_hours', 'reg_ends_mins', 'reg_ends_minutes_before');
    syncMinutes('cancel_lock_hours', 'cancel_lock_mins', 'cancel_lock_minutes_before');
    syncMinutesAllowZero('cancel_lock_waitlist_hours', 'cancel_lock_waitlist_mins', 'cancel_lock_waitlist_minutes_before');
});
</script>
<script>
(function () {
    var form = document.querySelector('form[action*="events"]');
    if (!form) return;
    var SAVE_TIMEOUT_MS = 45000; // дольше запрос обычно не живёт: nginx отдаёт 504 через 30 с
    var timer = null;
    var txtSaving = @json(__('events.create_saving'));
    var txtStuck  = @json(__('events.create_save_stuck'));

    function unlock(btn) {
        clearTimeout(timer);
        btn.disabled = false;
        btn.dataset.submitted = 'false';
        if (btn.dataset.origText) btn.textContent = btn.dataset.origText;
    }

    form.addEventListener('submit', function (e) {
        var btn = form.querySelector('button[type="submit"]');
        if (!btn) return;
        if (btn.dataset.submitted === 'true') {
            e.preventDefault();
            return;
        }
        // Валидаторы (тренер, шаги) могут отменить отправку уже ПОСЛЕ этого обработчика (он стоит раньше в очереди),
        // поэтому блокируем кнопку и заводим таймер только если отправка действительно состоялась.
        setTimeout(function () {
            if (e.defaultPrevented) return;
            btn.dataset.origText = btn.textContent;
            btn.dataset.submitted = 'true';
            btn.disabled = true;
            btn.textContent = txtSaving;

            // Если ответа нет слишком долго (обрыв сети, зависший WebView) — не оставляем
            // человека с вечным «Сохранение...»: данные формы на странице целы, можно повторить.
            timer = setTimeout(function () {
                unlock(btn);
                if (window.swal) {
                    swal({ text: txtStuck, icon: 'warning' });
                } else {
                    alert(txtStuck);
                }
            }, SAVE_TIMEOUT_MS);
        }, 0);
    });

    // Возврат на страницу из bfcache (кнопка «назад») — иначе кнопка остаётся заблокированной
    window.addEventListener('pageshow', function (ev) {
        var btn = form.querySelector('button[type="submit"]');
        if (btn && ev.persisted && btn.dataset.submitted === 'true') unlock(btn);
    });

    // ── Автосохранение черновика на сервере ─────────────────────────────────────
    var draftUrl = @json(route('events.draft.save'));
    var dirty = false, saveTimer = null, lastSent = '', inflight = false, pending = false;
    var draftIdEl = document.getElementById('draft_id');

    function draftBody() {
        var fd = new FormData(form);
        // файлы в черновик не кладём (фото грузятся отдельно, в форме — только ID)
        Array.from(fd.keys()).forEach(function (k) {
            fd.getAll(k).forEach(function (v) { if (v instanceof File) fd.delete(k); });
        });
        return fd;
    }
    function isSubmitting() {
        var btn = form.querySelector('button[type="submit"]');
        return !!(btn && btn.dataset.submitted === 'true');
    }
    function sig(fd) {
        var parts = [];
        fd.forEach(function (v, k) { if (k !== '_token') parts.push(k + '=' + v); });
        return parts.join('&');
    }
    function saveDraft(useBeacon) {
        if (!dirty || isSubmitting()) return;
        var fd = draftBody();
        var s = sig(fd);
        if (s === lastSent) return;
        // маячок ответа не отдаёт — без известного draft_id им нельзя (создался бы дубль), шлём fetch с keepalive
        if (useBeacon && navigator.sendBeacon && draftIdEl && draftIdEl.value) {
            lastSent = s;
            navigator.sendBeacon(draftUrl, fd);
            return;
        }
        // пока идёт первое сохранение (id ещё нет) второе не отправляем — иначе создадутся два черновика
        if (inflight) { pending = true; return; }
        lastSent = s;
        inflight = true;
        fetch(draftUrl, {
            method: 'POST', body: fd, credentials: 'same-origin', keepalive: !!useBeacon,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (r) { return r.json(); }).then(function (j) {
            if (j && j.draft_id && draftIdEl) {
                draftIdEl.value = String(j.draft_id);
                lastSent = sig(draftBody());
            }
        }).catch(function () { lastSent = ''; }).then(function () {
            inflight = false;
            if (pending) { pending = false; schedule(); }
        });
    }
    function schedule() {
        clearTimeout(saveTimer);
        saveTimer = setTimeout(function () { saveDraft(false); }, 2500);
    }
    // только действия пользователя (программные change от скриптов формы игнорируем)
    ['input', 'change'].forEach(function (evt) {
        form.addEventListener(evt, function (ev) {
            if (!ev.isTrusted) return;
            dirty = true;
            schedule();
        }, true);
    });
    // кнопки «Далее/Назад» мастера не порождают input — сохраняем при смене шага
    var stepEl = document.getElementById('wizard_step');
    if (stepEl && window.MutationObserver) {
        new MutationObserver(function () { if (dirty) schedule(); })
            .observe(stepEl, { attributes: true, attributeFilter: ['value'] });
    }
    // приложение свернули / вкладку закрыли — досылаем то, что не успело уйти по таймеру
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') saveDraft(true);
    });
    window.addEventListener('pagehide', function () { saveDraft(true); });
})();
</script>

</x-voll-layout>
