{{-- COMPONENT: event registration --}}


<div class="ramka">	
    {{-- Галерея со Swiper + Fancybox --}}
    @if(isset($event->event_photos) && count($event->event_photos) > 0)
	@php
	// Фильтруем только существующие фото
	$validPhotos = [];
	foreach ($event->event_photos as $photoId) {
	$media = \Spatie\MediaLibrary\MediaCollections\Models\Media::find($photoId);
	if ($media) {
	$validPhotos[] = $media;
	}
	}
	// Обновляем массив в базе если есть удаленные
	if (count($validPhotos) !== count($event->event_photos)) {
	$event->update(['event_photos' => array_column($validPhotos, 'id')]);
	}
	@endphp
	
	@if(count($validPhotos) > 0)
	<div class="event-gallery">
		<div class="event-swiper swiper">
			<div class="swiper-wrapper">
				@foreach($validPhotos as $index => $media)
				<div class="swiper-slide">
					<div class="hover-image">
						<a href="{{ $media->getUrl() }}" class="fancybox" data-fancybox="event-gallery">
							<img src="{{ $media->getUrl('event_thumb') }}" alt="{{ __('events.sp_event_photo_alt', ['n' => $index + 1]) }}" loading="lazy">
							<span></span>
							<div class="hover-image-circle"></div>
						</a>
					</div>						
				</div>
				@endforeach
			</div>
			<div class="swiper-pagination"></div>
		</div>
	</div>
	@else
	{{-- Фото есть в массиве, но все удалены --}}
	<div class="hover-image">
		<img src="/img/{{ $event->direction === 'beach' ? 'beach.webp' : 'classic.webp' }}" alt="{{ __('events.sp_event_photo_alt_simple') }}">
	</div>
	@endif
    @else
	{{-- Нет фото в галерее --}}
	<div class="hover-image">
		<img src="/img/{{ $event->direction === 'beach' ? 'beach.webp' : 'classic.webp' }}" alt="{{ __('events.sp_event_photo_alt_simple') }}">
	</div>
    @endif
</div>



<div class="ramka" style="z-index:5">
    <h2 class="-mt-05">{{ __('events.sp_h2') }}</h2>
    @if($event->format === 'game' && $event->collect_stats && auth()->check() && app(\App\Services\EventAccessService::class)->canManageEvent(auth()->user(), (int) $event->organizer_id))
    <div class="mb-2">
        <a class="btn btn-small btn-outline" href="{{ route('game.manage', $event) }}?occurrence={{ $occurrence->id }}">⚙️ {{ __('games.btn_manage') }}</a>
    </div>
    @endif
	
    @php
	$maxPlayers    = $occurrence->effectiveMaxPlayers();
	$reserveMax    = (int) ($event->gameSettings?->reserve_players_max ?? 0);
	$totalCapacity = $maxPlayers + $reserveMax;

	$teamStatusMap = [
		'approved'        => ['label' => __('events.sp_status_approved'),       'color' => '#166534', 'bg' => '#f0fdf4'],
		'confirmed'       => ['label' => __('events.sp_status_approved'),       'color' => '#166534', 'bg' => '#f0fdf4'],
		'ready'           => ['label' => __('events.sp_status_ready'),             'color' => '#166534', 'bg' => '#f0fdf4'],
		'submitted'       => ['label' => __('events.sp_status_submitted'),      'color' => '#1e40af', 'bg' => '#dbeafe'],
		'draft'           => ['label' => __('events.sp_status_draft'),        'color' => '#6b7280', 'bg' => '#f3f4f6'],
		'pending'         => ['label' => __('events.sp_status_pending'),            'color' => '#92400e', 'bg' => '#fff7e6'],
		'pending_members' => ['label' => __('events.sp_status_pending_members'), 'color' => '#92400e', 'bg' => '#fff7e6'],
		'incomplete'      => ['label' => __('events.sp_status_incomplete'),           'color' => '#9f1239', 'bg' => '#fff1f2'],
		'cancelled'       => ['label' => __('events.sp_status_cancelled'),           'color' => '#9f1239', 'bg' => '#fff1f2'],
		'rejected'        => ['label' => __('events.sp_status_rejected'),          'color' => '#9f1239', 'bg' => '#fff1f2'],
	];
    @endphp
	
    {{-- ===============================
    СТАТИСТИКА ИГРОКОВ
    =============================== --}}
    @php $isIndividualTournament = $event->format === 'tournament' && \App\Models\Event::isIndividualRegistrationMode($event->registration_mode ?? null); @endphp
    @if($event->format === 'tournament' && !$isIndividualTournament)
	@php
	$teamsMax = $event->tournament_teams_count ?: ($event->tournamentSetting?->teams_count ?? 0);
	$teamSize = $event->tournamentSetting?->team_size_min ?? 2;

	// Резервные команды лиги/события — нужны ниже для разбивки состава на
	// основной/резерв (роспись команд), не только для сводного счётчика.
	$leagueReserveTeamIds = collect();
	$leagueReservePositions = collect(); // team_id → reserve_position
	if ($event->season_id) {
	    $seasonEvt = \App\Models\TournamentSeasonEvent::where('occurrence_id', $occurrence->id)->first();
	    if ($seasonEvt?->league_id) {
	        $leagueReserveRows = \App\Models\TournamentLeagueTeam::where('league_id', $seasonEvt->league_id)
	            ->where('status', 'reserve')
	            ->whereNotNull('team_id')
	            ->orderBy('reserve_position')
	            ->get(['team_id', 'reserve_position']);
	        $leagueReserveTeamIds   = $leagueReserveRows->pluck('team_id');
	        $leagueReservePositions = $leagueReserveRows->pluck('reserve_position', 'team_id');
	    }
	}
	$eventReserveTeamIds = !$event->season_id
	    ? \App\Models\EventTeam::where('event_id', $event->id)
	        ->where('occurrence_id', $occurrence->id)
	        ->whereNotNull('reserve_position')
	        ->pluck('id')
	    : collect();

	$teamStatuses = ['ready','pending','pending_members','submitted','confirmed','approved'];

	// Канонический подсчёт команд/резерва для сводного счётчика — TournamentTeamService::countRegisteredTeams()
	// (тот же счётчик, что и на карточке/дашборде организатора; логика — та же, что и в
	// $leagueReserveTeamIds/$eventReserveTeamIds выше, продублирована внутри метода намеренно —
	// см. докстринг countRegisteredTeams()).
	$teamCounts = app(\App\Services\TournamentTeamService::class)
	    ->countRegisteredTeams((int) $event->id, (int) $occurrence->id, $event->season_id);
	$teamsRegistered = $teamCounts['registered'];
	$teamsReserve    = $teamCounts['reserve'];

	$playersRegistered = \App\Models\EventTeamMember::whereHas('team', fn($q) => $q->where('event_id', $event->id)->where(fn($q2) => $q2->where('occurrence_id', $occurrence->id)->orWhereNull('occurrence_id'))->whereIn('status', $teamStatuses)->when($leagueReserveTeamIds->isNotEmpty(), fn($q3) => $q3->whereNotIn('id', $leagueReserveTeamIds)))
	->where('confirmation_status', 'confirmed')
	->count();
	$playersMax = $teamsMax * $teamSize;
	@endphp
	<div class="text-muted small mb-1">
		{{ __('events.sp_teams_count') }} <strong>{{ $teamsRegistered }}</strong> / {{ $teamsMax }}
		@if($teamsReserve > 0)
		· <span style="opacity:.7">{{ $teamsReserve }} в резерве</span>
		@endif
	</div>
	<div class="text-muted small mb-1">
		{{ __('events.sp_free_spots') }} <strong>{{ max(0, $playersMax - $playersRegistered) }}</strong> / {{ $playersMax }}
	</div>
	@if(auth()->check() && (auth()->user()->role === 'admin' || (int)($event->organizer_id ?? 0) === auth()->id()))
	<div class="mt-1 mb-1">
		<a href="{{ route('tournament.setup', $event) . '?occurrence_id=' . $occurrence->id }}" class="btn btn-primary btn-sm">{{ __('events.sp_setup_btn') }}</a>
	</div>
	@endif
    @elseif(!is_null($registeredTotal))
	<div class="text-muted small mb-1">
		{{ __('events.sp_free_spots_label') }}
		<span id="players-count">{{ $totalCapacity > 0 ? max(0, $totalCapacity - $registeredTotal) : $registeredTotal }}</span>
		@if($totalCapacity)
		/ {{ $totalCapacity }}
		@endif
	</div>
    @endif

    @if($isIndividualTournament && auth()->check() && (auth()->user()->role === 'admin' || (int)($event->organizer_id ?? 0) === auth()->id()))
    {{-- Кнопка «Распределить случайно» перенесена на страницу управления турниром (блок «Команды») --}}
    <div class="mt-1 mb-1">
        <a href="{{ route('tournament.setup', $event) . '?occurrence_id=' . $occurrence->id }}" class="btn btn-secondary btn-sm">{{ __('events.sp_setup_btn') }}</a>
    </div>
    @endif

    @php
    $pCount = ($event->format === 'tournament' && !$isIndividualTournament) ? ($teamsRegistered ?? 0) : ($registeredTotal ?? 0);
    $pMax   = ($event->format === 'tournament' && !$isIndividualTournament) ? ($teamsMax ?? 0) : ($totalCapacity ?? 0);
    $percent = ($pMax > 0) ? min(100, ($pCount / $pMax) * 100) : 0;

    // Шкала заполненности: 0-50% свободно, 51-70% заполняется, 71-99% почти нет мест, 100% мест нет
    if ($percent >= 100) {
        $barClass = 'bg-full';
    } elseif ($percent > 70) {
        $barClass = 'bg-danger';
    } elseif ($percent > 50) {
        $barClass = 'bg-warning';
    } else {
        $barClass = 'bg-success';
    }
    @endphp



    @if($pMax > 0)
	<div class="progress mb-1">
		<div
		id="players-progress"
		class="progress-bar {{ $barClass }}"
		role="progressbar"
		aria-valuenow="{{ $percent }}"
		aria-valuemin="0"
		aria-valuemax="100"
		style="width: {{ $percent }}%">
		</div>
	</div>
	<div id="players-progress-full-label" class="text-muted small mb-2" style="{{ $percent >= 100 ? '' : 'display:none' }}">{{ __('events.card_seats_full') }}</div>
    @endif
	
    {{-- ===============================
    СТАТУС СОБЫТИЯ
    =============================== --}}
    @if($occurrence->isCancelled())
	<div class="event-status event-status--cancelled">{{ __('events.sp_status_cancelled_event') }}</div>
	
    @elseif($occurrence->isFinished())
	<div class="event-status event-status--finished">{{ __('events.sp_status_finished') }}</div>
	
    @elseif($occurrence->isRunning())
	<div class="event-status event-status--running">{{ __('events.sp_status_in_progress') }}</div>
	
    @else
	@php
	$myWaitlist = null;
	if (auth()->check()) {
	    $myWaitlist = \App\Models\OccurrenceWaitlist::query()
	        ->where('occurrence_id', $occurrence->id)
	        ->where('user_id', auth()->id())
	        ->first();
	}
	@endphp
	<div id="join-registration-block">

		{{-- ===============================
		УЖЕ ЗАПИСАН
		=============================== --}}
		@if ($isRegistered)
		<div class="alert alert-success">
			{{ __('events.sp_already_registered') }}
			@if($userPosition)
			<div><span class="f-16">{{ __('events.sp_position_label') }}</span> {{ position_name($userPosition) }}</div>
			@endif
		</div>
		
		{{-- ======= БЛОК ОПЛАТЫ ======= --}}
		@php
		$myReg = null;
		if (auth()->check() && isset($occurrence)) {
        $myReg = \App\Models\EventRegistration::where('user_id', auth()->id())
		->where('occurrence_id', $occurrence->id)
		->where('is_cancelled', false)
		->first();
		}
		@endphp
		@if($myReg && $myReg->subscription_id && $myReg->auto_booked && !$myReg->confirmed_at)
		<div class="alert alert-warning mt-1">
			<strong>{{ __('events.sp_confirm_subscription') }}</strong>
			{{ \Carbon\Carbon::parse($occurrence->starts_at)->subHours(12)->format('d.m H:i') }}
			{{ __('events.sp_confirm_or_cancel') }}
		</div>
		<form method="POST" action="{{ route('registrations.confirm', $myReg->id) }}">
			@csrf
			<button type="submit" class="btn w-100 mt-1">{{ __('events.sp_btn_confirm') }}</button>
		</form>
		@elseif($myReg && $myReg->subscription_id && $myReg->auto_booked && $myReg->confirmed_at)
		<div class="alert alert-success mt-1">{{ __('events.sp_confirmed') }}</div>
		@elseif($myReg && $myReg->premium_auto_booking_id && !$myReg->confirmed_at)
		<div class="alert alert-warning mt-1">
			<strong>{{ __('events.sp_confirm_premium') }}</strong>
			{{ $myReg->premium_auto_confirm_deadline_at?->format('d.m H:i') }}
			{{ __('events.sp_confirm_or_cancel') }}
		</div>
		<form method="POST" action="{{ route('registrations.confirm', $myReg->id) }}">
			@csrf
			<button type="submit" class="btn w-100 mt-1">{{ __('events.sp_btn_confirm') }}</button>
		</form>
		@elseif($myReg && $myReg->premium_auto_booking_id && $myReg->confirmed_at)
		<div class="alert alert-success mt-1">{{ __('events.sp_confirmed') }}</div>
		@endif
		@php
	    $myPayment = null;
	    if (auth()->check() && isset($occurrence)) {
		$myPayment = \App\Models\Payment::where('user_id', auth()->id())
		->where('occurrence_id', $occurrence->id)
		->whereIn('status', ['pending', 'paid'])
		->latest()
		->first();
	    }
		@endphp
		@if($myPayment && $myPayment->status === 'pending')
	    @if(in_array($myPayment->method, ['tbank_link', 'sber_link']))
		<div class="alert alert-warning mt-1">
			{{ __('events.sp_pay_pending') }} <strong>{{ number_format($myPayment->amount_minor/100, 2) }} ₽</strong>
		</div>
		@php
		$payLinkUrl = null;
		$ps = \Illuminate\Support\Facades\DB::table('payment_settings')
		->where('organizer_id', $event->organizer_id)->first();
		if ($ps) {
		$payLinkUrl = $myPayment->method === 'tbank_link' ? ($ps->tbank_link ?? null) : ($ps->sber_link ?? null);
		}
		@endphp
		@if($payLinkUrl)
		<a href="{{ $payLinkUrl }}" target="_blank" class="btn w-100 mt-1">{{ __('events.sp_pay_btn_link') }}</a>
		@endif
		@if(!$myPayment->user_confirmed)
		<form method="POST" action="{{ route('payments.user_confirm', $myPayment->id) }}">
			@csrf
			<button type="submit" class="btn btn-secondary w-100 mt-1">{{ __('events.sp_pay_btn_paid') }}</button>
		</form>
		@else
		<div class="alert alert-info mt-1">{{ __('events.sp_pay_awaiting_admin') }}</div>
		@endif
	    @elseif($myPayment->method === 'yoomoney' && !$myPayment->yoomoney_confirmation_url)
		<div class="alert alert-warning mt-1">{{ __('events.sp_pay_pending') }} <strong>{{ number_format($myPayment->amount_minor/100, 2) }} ₽</strong></div>
		<a href="{{ route('payments.online.choose', $myPayment->id) }}" class="btn w-100 mt-1">{{ __('events.sp_pay_btn_yoomoney') }}</a>
	    @elseif($myPayment->method === 'yoomoney' && $myPayment->yoomoney_confirmation_url)
		@if(($myPayment->fee_minor + $myPayment->tax_minor) > 0)
		<div class="f-14 mt-1" style="opacity:.7">{{ number_format(($myPayment->amount_minor - $myPayment->fee_minor - $myPayment->tax_minor)/100, 2) }} ₽ + {{ number_format(($myPayment->fee_minor + $myPayment->tax_minor)/100, 2) }} ₽ (комиссия и налоги) = <strong>{{ number_format($myPayment->amount_minor/100, 2) }} ₽</strong></div>
		@endif
		<div class="alert alert-warning mt-1">{{ __('events.sp_pay_seat_reserved', ['time' => $myPayment->expires_at?->format('H:i')]) }}</div>
		<a href="{{ $myPayment->yoomoney_confirmation_url }}" target="_blank" class="btn w-100 mt-1">{{ __('events.sp_pay_btn_yoomoney') }}</a>
	    @endif
		@elseif($myPayment && $myPayment->status === 'paid')
	    <div class="alert alert-success mt-1">{{ __('events.sp_pay_paid') }} {{ number_format($myPayment->amount_minor/100, 2) }} ₽</div>
		@endif
		{{-- ======= КОНЕЦ БЛОКА ОПЛАТЫ ======= --}}
		
		@if ($cancel->allowed)
		<form method="POST" action="{{ $leaveAction }}">
			@csrf
			@method('DELETE')
			<button type="submit" class="mt-1 btn btn-danger w-100">
				{{ __('events.sp_btn_cancel_reg') }}
			</button>
		</form>
		@else
		<div class="alert alert-warning mt-1">
			{{ $cancel->message ?? $cancel->errors[0] ?? __('events.sp_cancel_default') }}
		</div>
		@endif
		
		{{-- ===============================
		GUARD ЗАПРЕЩАЕТ
		=============================== --}}
		@elseif (! $join->allowed)
		{{--
		<button class="btn btn-primary w-100" disabled>
			{{ __('events.sp_btn_register') }}
		</button>
		--}}
		@if (!empty($missingProfileFields))
		@php
			$_fieldLabels = [
				'birth_date'    => 'дату рождения',
				'gender'        => 'пол',
				'classic_level' => 'игровой уровень (классика)',
				'beach_level'   => 'игровой уровень (пляжка)',
				'full_name'     => 'имя и фамилию',
				'patronymic'    => 'отчество',
				'phone'         => 'телефон',
				'city'          => 'город',
			];
			$_missingLabels = collect($missingProfileFields)
				->map(fn($k) => $_fieldLabels[$k] ?? $k)
				->implode(', ');
			$_profileUrl = route('profile.complete') . '?' . http_build_query([
				'missing'   => implode(',', $missingProfileFields),
				'return_to' => request()->fullUrl(),
			]);
		@endphp
		<div class="alert alert-info mt-1">
			Для записи на это мероприятие укажи в профиле: {{ $_missingLabels }}.
			<div class="mt-1">
				<a href="{{ $_profileUrl }}" class="btn btn-small btn-primary">{{ __('events.sp_btn_complete_profile') }}</a>
			</div>
		</div>
		@elseif (($join->meta['minor_gate'] ?? null) === 'request_needed')
		<div class="alert alert-info mt-1">
			{{ $join->errors[0] ?? __('levelscheme.minor_need_approval') }}
			<form method="POST" action="{{ $joinAction ?? route('occurrences.join', $occurrence) }}" data-ajax-join class="mt-1">
				@csrf
				<button type="submit" class="btn btn-small btn-primary">{{ __('levelscheme.minor_send_request_btn') }}</button>
			</form>
		</div>
		@elseif (!empty($join->errors))
		<div class="alert alert-info mt-1">
			{{ $join->errors[0] }}
			@if (!empty($join->meta['profile_required']))
			<div class="mt-1">
				<a href="{{ route('profile.complete') }}" class="btn btn-small btn-primary">{{ __('events.sp_btn_complete_profile') }}</a>
			</div>
			@endif
		</div>
		@endif
		
		{{-- ===============================
		МОЖНО ЗАПИСАТЬСЯ
		=============================== --}}
		@else
		@if($myWaitlist)
		{{-- Уже в листе ожидания — скрываем кнопки записи в состав --}}
		<div class="alert alert-info">
			{{ __('events.show_pl_in_waitlist_hint') }}
		</div>
		@else
		@php
        $regMode = $registrationMode ?? 'single';
        $isTeamClassic = in_array($regMode, ['team_classic', 'team']);
        $isTeamBeach   = $regMode === 'team_beach';
		@endphp

		@if($isIndividualTournament && !$isRegistered)
		<div class="alert alert-info mb-1">
			{{ __('events.sp_individual_tournament_hint') }}
		</div>
		@endif

		@if ($isTeamClassic || $isTeamBeach)
		{{-- ===== КОМАНДНАЯ ЗАПИСЬ ===== --}}
		<div class="alert alert-info">
			{{ __('events.sp_team_mode_hint') }}
		</div>
		@php
        $myTeams = $myTournamentTeams ?? collect();
        // Команды в лиговом резерве отображаются в секции «Лист ожидания» ниже — не дублируем здесь
        $_leagueResIds = $leagueReserveTeamIds ?? collect();
        $myActiveTeams  = $myTeams->filter(fn($t) => !$_leagueResIds->contains($t->id));
        $myReserveTeams = $myTeams->filter(fn($t) =>  $_leagueResIds->contains($t->id));
		@endphp
		@if($myActiveTeams->count() > 0)
        @foreach($myActiveTeams as $myTeam)
        @php
        $myTeamStatusInfo = $teamStatusMap[$myTeam->status] ?? ['label' => $myTeam->status, 'color' => '#6b7280', 'bg' => '#f3f4f6'];
        @endphp
        <div class="card mt-1">
            <div class="b-600 cd">{{ $myTeam->name }}</div>
            <div class="f-13" style="opacity:.6">
                {{ __('events.sp_team_status') }}
                <span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;font-weight:600;background:{{ $myTeamStatusInfo['bg'] }};color:{{ $myTeamStatusInfo['color'] }}">{{ $myTeamStatusInfo['label'] }}</span>
                {{ __('events.sp_team_players') }} {{ $myTeam->members->count() }}
            </div>
            <a href="{{ route('tournamentTeams.show', [$event, $myTeam]) }}" class="btn btn-small btn-secondary mt-1">
                {{ __('events.sp_btn_manage_team') }}
			</a>
		</div>
        @endforeach
		@endif
		@if($myReserveTeams->count() > 0 && $myActiveTeams->count() === 0)
		{{-- Пользователь только в лиговом резерве — показываем пояснение без формы создания --}}
		@foreach($myReserveTeams as $myTeam)
		<div class="card mt-1">
			<div class="b-600 cd">{{ $myTeam->name }}</div>
			<div class="f-16">
				<span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:13px;font-weight:600;background:#fff7e6;color:#92400e">
					⏳ {{ __('events.sp_status_reserve') }}
				</span>
			</div>
			<a href="{{ route('tournamentTeams.show', [$event, $myTeam]) }}" class="btn btn-small btn-secondary mt-1">
				{{ __('events.sp_btn_open_team') }}
			</a>
		</div>
		@endforeach
		@endif
		@if(auth()->check() && $myActiveTeams->count() === 0 && $myReserveTeams->count() === 0)
		@php
		$tournamentTeamsFull = isset($teamsMax, $teamsRegistered) && $teamsMax > 0 && $teamsRegistered >= $teamsMax;
		@endphp
		@if($tournamentTeamsFull)
		<div class="alert alert-warning mt-1">
			{!! __('events.sp_team_full_warn') !!}
		</div>
		@endif
		@if (!empty($missingProfileFields))
		@php
			$_tmFieldLabels = [
				'birth_date'    => 'дату рождения',
				'gender'        => 'пол',
				'classic_level' => 'игровой уровень (классика)',
				'beach_level'   => 'игровой уровень (пляжка)',
				'full_name'     => 'имя и фамилию',
				'patronymic'    => 'отчество',
				'phone'         => 'телефон',
				'city'          => 'город',
			];
			$_tmMissingLabels = collect($missingProfileFields)
				->map(fn($k) => $_tmFieldLabels[$k] ?? $k)
				->implode(', ');
			$_tmProfileUrl = route('profile.complete') . '?' . http_build_query([
				'missing'   => implode(',', $missingProfileFields),
				'return_to' => request()->fullUrl(),
			]);
		@endphp
		<div class="alert alert-info mt-1">
			Для записи укажи в профиле: {{ $_tmMissingLabels }}.
			<div class="mt-1">
				<a href="{{ $_tmProfileUrl }}" class="btn btn-small btn-primary">{{ __('events.sp_btn_complete_profile') }}</a>
			</div>
		</div>
		@else
		@php
		$captainSavedTeams = auth()->check()
		    ? \App\Models\UserTeam::where('user_id', auth()->id())
		        ->where('direction', $event->direction ?? 'classic')
		        ->withCount('members')
		        ->orderByDesc('created_at')
		        ->limit(10)
		        ->get()
		    : collect();
		@endphp
		@if($captainSavedTeams->isNotEmpty())
		<div class="mt-2 mb-2">
			<div class="f-15 b-600 mb-1">Использовать сохранённую команду:</div>
			<form method="POST" action="{{ route('tournamentTeams.fromSaved', $event) }}" id="saved-team-form" class="form">
				@csrf
				<input type="hidden" name="occurrence_id" value="{{ $occurrence->id }}">
				<select name="user_team_id" id="saved-team-select" class="mb-1">
					<option value="">— выбрать команду из профиля —</option>
					@foreach($captainSavedTeams as $st)
					<option value="{{ $st->id }}">{{ $st->name }} ({{ $st->members_count }} чел.)</option>
					@endforeach
				</select>
				@if($isTeamClassic)
				<select name="captain_position_code" id="saved-team-pos" class="mb-1">
					<option value="">{{ __('events.sp_position_in_team_ph') }}</option>
					<option value="setter">{{ __('events.positions.setter') }}</option>
					<option value="outside">{{ __('events.positions.outside') }}</option>
					<option value="opposite">{{ __('events.positions.opposite') }}</option>
					<option value="middle">{{ __('profile.positions.middle_full') }}</option>
					<option value="libero">{{ __('events.positions.libero') }}</option>
				</select>
				@elseif($isTeamBeach && $event->registersByBeachRoles())
				<select name="captain_position_code" id="saved-team-pos" class="mb-1">
					<option value="">{{ __('events.sp_position_in_team_ph') }}</option>
					<option value="blocker">{{ __('events.positions.blocker') }}</option>
					<option value="defender">{{ __('events.positions.defender') }}</option>
				</select>
				@endif
				<button type="submit" id="saved-team-btn" class="btn btn-secondary w-100" disabled>
					Зарегистрировать эту команду
				</button>
			</form>
			<div class="f-14 mt-1 mb-2" style="opacity:.6">или создайте новую команду:</div>
		</div>
		@endif
		<form method="POST" action="{{ route('tournamentTeams.store', $event) }}" class="form mt-1">
			@csrf
			<input type="text" name="name" class="form-control mb-1" placeholder="{{ __('events.sp_team_name_ph') }}">
			<input type="hidden" name="occurrence_id" value="{{ $occurrence->id }}">
			<input type="hidden" name="team_kind" value="{{ $isTeamBeach ? 'beach_pair' : 'classic_team' }}">
			@if($isTeamClassic)
			<select name="captain_position_code" class="form-select mb-1" required>
				<option value="">{{ __('events.sp_position_in_team_ph') }}</option>
				<option value="setter">{{ __('events.positions.setter') }}</option>
				<option value="outside">{{ __('events.positions.outside') }}</option>
				<option value="opposite">{{ __('events.positions.opposite') }}</option>
				<option value="middle">{{ __('profile.positions.middle_full') }}</option>
				<option value="libero">{{ __('events.positions.libero') }}</option>
			</select>
			@elseif($isTeamBeach && $event->registersByBeachRoles())
			<select name="captain_position_code" class="form-select mb-1" required>
				<option value="">{{ __('events.sp_position_in_team_ph') }}</option>
				<option value="blocker">{{ __('events.positions.blocker') }}</option>
				<option value="defender">{{ __('events.positions.defender') }}</option>
			</select>
			@endif
			<button type="submit" class="btn mt-1 {{ $tournamentTeamsFull ? 'btn-secondary' : 'btn-primary' }} w-100">
				{{ $tournamentTeamsFull ? __('events.sp_btn_apply_reserve') : __('events.sp_btn_create_team') }}
			</button>
		</form>
		@endif {{-- missingProfileFields @else --}}
		@endif {{-- auth()->check() --}}

		@elseif (empty($freePositions))
		<div class="alert alert-warning">
			{{ __('events.sp_no_spots') }}
		</div>
		@else
		@php
		$activeSubscription = null;
		$activeCoupon = null;
		if (auth()->check() && isset($event)) {
        $activeSubscription = app(\App\Services\SubscriptionService::class)
		->findActiveForEvent(auth()->id(), $event->id);
        if (!$activeSubscription) {
		$activeCoupon = app(\App\Services\CouponService::class)
		->findActiveForEvent(auth()->id(), $event->id);
        }
		}
		// Занятые основные позиции классики — нужны для disabled-кнопок и ссылки на waitlist
		$btnDirection    = $event->registrationDirection();
		$btnOccupied = [];
		if ($btnDirection === 'classic' && $event->gameSettings) {
		    $btnAllSlots = app(\App\Services\EventRoleSlotService::class)->getSlots($event);
		    $btnFreeKeys = collect($freePositions)->pluck('key')->toArray();
		    foreach ($btnAllSlots as $btnSlot) {
		        if ($btnSlot->role !== 'reserve' && !in_array($btnSlot->role, $btnFreeKeys)) {
		            $btnOccupied[$btnSlot->role] = position_name($btnSlot->role);
		        }
		    }
		}
		@endphp
		@if($activeSubscription)
		<div class="alert alert-success mt-1 mb-2">
			{!! __('events.sp_subscription_label') !!} {{ $activeSubscription->template->name }}
			{!! __('events.show_pl_subscription_visits_left', ['count' => $activeSubscription->visits_remaining]) !!}
		</div>
		@elseif($activeCoupon)
		<div class="alert alert-warning mt-1 mb-2">
			<x-menu-icon name="ticket" class="cd" style="width:1.6rem;height:1.6rem;vertical-align:-0.3rem;margin-right:0.3rem" /> {!! __('events.show_pl_coupon_label') !!} {{ $activeCoupon->template->name }}
			{!! __('events.show_pl_coupon_discount', ['pct' => $activeCoupon->getDiscountPct()]) !!}
		</div>
		@endif
		@php $hasOnlyReserve = count($freePositions) === 1 && ($freePositions[0]['key'] ?? '') === 'reserve'; @endphp
		@if($hasOnlyReserve)
		<div class="alert alert-warning mb-1">
			{{ __('events.show_pl_only_reserve') }}
		</div>
		@endif
		@foreach ($freePositions as $pos)
		@php
		$key = (string)($pos['key'] ?? '');
		$free = (int)($pos['free'] ?? 0);
		@endphp

		@php
		// Несколько способов оплаты у организатора → попап выбора перед записью (не для организатора и не по абонементу)
		$payChoices = [];
		if ($event->is_paid && (int) $event->price_minor > 0 && empty($activeSubscription) && (int) auth()->id() !== (int) $event->organizer_id) {
			$payChoices = \App\Support\PaymentMethods::forJs(\App\Models\PaymentSetting::offeredFor((int) $event->organizer_id));
		}
		@endphp
		<form method="POST" action="{{ $joinAction }}" data-ajax-join @if($payChoices) data-pay-choices="{{ json_encode($payChoices, JSON_UNESCAPED_UNICODE) }}" @endif>
			@csrf
			<input type="hidden" name="position" value="{{ $key }}">
			@if(!empty($activeSubscription))
			<input type="hidden" name="subscription_id" value="{{ $activeSubscription->id }}">
			@elseif(!empty($activeCoupon))
			<input type="hidden" name="coupon_code" value="{{ $activeCoupon->code }}">
			@endif
			<button
			type="submit"
			class="d-flex between btn {{ $key === 'reserve' ? 'btn-outline-primary' : 'btn-primary' }} w-100 mb-1"
			{{ $free <= 0 ? 'disabled' : '' }}>
				{{ position_name($key) }}
				<span>
					<span class="pl-1 pr-1 f-11">{{ __('events.show_pl_free_label') }}</span> {{ $free }}
				</span>
			</button>
		</form>
		@endforeach

		{{-- Занятые позиции: показываем disabled + ссылка на waitlist --}}
		@if(!empty($btnOccupied) && auth()->check())
		@foreach ($btnOccupied as $occKey => $occLabel)
		<div class="d-flex between w-100 mb-1" style="padding:8px 14px;border-radius:8px;border:1px solid var(--bs-border-color,#dee2e6);opacity:.55;cursor:default">
			{{ $occLabel }}
			<span class="f-11">{{ __('events.show_pl_occupied_label') }}</span>
		</div>
		@endforeach
		<div class="text-muted small mt-1 mb-1">
			<a href="#waitlist-section">{{ __('events.show_pl_waitlist_pos_taken') }}</a>
		</div>
		@endif

		@if(!$hasOnlyReserve && empty($btnOccupied))
		<div class="text-muted small">
			{!! __('events.show_pl_pick_position') !!}
		</div>
		@endif
		@endif
		@endif {{-- @if($myWaitlist) --}}
		@endif
	</div>{{-- /join-registration-block --}}		
		@endif
</div>
{{-- ===============================
РЕЗЕРВ
=============================== --}}
@php
$regMode       = (string)($event->registration_mode ?? 'single');
$isTournament  = in_array($regMode, ['team_classic','team_beach'], true);
$isFinished    = $occurrence->isFinished();
$isRunning     = $occurrence->isRunning();
$eventStarted  = $isFinished || $isRunning || $occurrence->isCancelled();

$maxPlayers       = $occurrence->effectiveMaxPlayers();
$reserveMaxFull   = (int) ($event->gameSettings?->reserve_players_max ?? 0);
$totalCapacityFull = $maxPlayers + $reserveMaxFull;
$registered       = $registered_total ?? 0;
$isFull           = $totalCapacityFull > 0 && $registered >= $totalCapacityFull;

$direction     = $event->registrationDirection();
$isBeach       = $direction === 'beach';
$isClassic     = $direction === 'classic';

// Все позиции и занятые для чекбоксов waitlist (getSlots кешируется — лишнего SQL нет)
$gs           = $event->gameSettings ?? null;
$allPositions = [];
$occupiedPositions = [];
if ($isClassic && $gs) {
    $wlSlots    = app(\App\Services\EventRoleSlotService::class)->getSlots($event);
    $wlFreeKeys = collect($freePositions)->pluck('key')->toArray();
    foreach ($wlSlots as $wlSlot) {
        $allPositions[$wlSlot->role] = position_name($wlSlot->role);
        if (!in_array($wlSlot->role, $wlFreeKeys)) {
            $occupiedPositions[$wlSlot->role] = position_name($wlSlot->role);
        }
    }
    // reserve не хранится в event_role_slots (в game_settings.reserve_players_max) — добавляем отдельно
    $wlReserveMax = (int)($gs->reserve_players_max ?? 0);
    if ($wlReserveMax > 0) {
        $allPositions['reserve'] = position_name('reserve');
        if (!in_array('reserve', $wlFreeKeys)) {
            $wlReserveTaken = \DB::table('event_registrations')
                ->where('occurrence_id', $occurrence->id)
                ->where('position', 'reserve')
                ->whereNull('cancelled_at')
                ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                ->count();
            if ($wlReserveTaken >= $wlReserveMax) {
                $occupiedPositions['reserve'] = position_name('reserve');
            }
        }
    }
}

// $myWaitlist вычислена выше (в @else event-not-started); если событие отменено/завершено — null
$myWaitlist = $myWaitlist ?? null;

// Список резерва для организатора
$isOrganizer = auth()->check() && (
auth()->user()->role === 'admin' ||
(int)($event->organizer_id ?? 0) === auth()->id()
);

$waitlistCount = \App\Models\OccurrenceWaitlist::query()
->where('occurrence_id', $occurrence->id)
->count();

// Гендерное окно закрыто для текущего пользователя — он может встать только в очередь
$genderWindowClosed    = (bool)($join->meta['gender_window_closed'] ?? false);
$genderWindowPositions = $join->meta['gender_window_positions'] ?? [];
$genderWindowOpensAt   = isset($join->meta['gender_window_opens_at'])
    ? \Carbon\Carbon::parse($join->meta['gender_window_opens_at'])
        ->setTimezone($userTz ?? 'Europe/Moscow')
        ->format('d.m.Y H:i')
    : null;

// Блок «записаться в очередь» — для игрока. Показываем при полном заполнении ИЛИ
// когда заняты классические позиции ИЛИ когда гендерное окно закрыто (встать в очередь
// разрешено до открытия окна). Скрываем если пользователь уже записан в состав
// (включая запасные места) — ему нечего делать в очереди.
// Командная игра (format=game, registration_mode=team*): записываются командами, индивидуальной очереди нет
$isTeamGameWl = $event->format === 'game' && in_array($regMode, ['team', 'team_classic', 'team_beach'], true);
$showWaitlistJoinForm = !$isTournament && !$isTeamGameWl && !$eventStarted && auth()->check() && !$isRegistered && (
    $isFull || ($isClassic && !empty($occupiedPositions)) || $genderWindowClosed
);

// Блок «просмотр очереди» — открыт всем (не только организатору/админу), кто видит
// страницу события: список содержит только имя/позицию, без контактов и ссылок на
// профиль. Не зависит от того, зарегистрирован ли сам смотрящий.
$showWaitlistViewer = !$isTournament && !$isTeamGameWl && !$eventStarted && $waitlistCount > 0;
@endphp

@if($showWaitlistJoinForm || $showWaitlistViewer)
<div class="ramka" id="waitlist-section">
    <h2 class="-mt-05">{{ __('events.show_pl_waitlist_h2') }}</h2>

    @if($showWaitlistJoinForm)
    @if(!auth()->check())
	<div class="text-muted small">{{ __('events.show_pl_waitlist_login') }}</div>

    @elseif($myWaitlist)
	{{-- Уже в резерве --}}
	<div class="alert alert-success">
		{{ __('events.show_pl_waitlist_in') }}
		@if($isClassic && !empty($myWaitlist->positions))
		<div class="mt-1 small">
			{{ __('events.show_pl_waitlist_positions') }} <strong>{{ implode(', ', array_map('position_name', $myWaitlist->positions)) }}</strong>
		</div>
		@endif
		@if($myWaitlist->notification_expires_at && $myWaitlist->notification_expires_at->isFuture())
		<div class="mt-1 small text-warning">
			{{ __('events.show_pl_waitlist_reserved_until', ['time' => $myWaitlist->notification_expires_at->setTimezone($userTz ?? 'UTC')->format('H:i')]) }}
		</div>
		@endif
	</div>
	
	<form method="POST" action="{{ route('occurrences.waitlist.leave', $occurrence) }}" class="mt-1">
		@csrf
		@method('DELETE')
		<button type="submit" class="btn btn-outline-secondary">{{ __('events.show_pl_waitlist_leave') }}</button>
	</form>
	
    @else
	{{-- Форма записи в резерв --}}
	<div class="text-muted small mb-2">
		@if($genderWindowClosed)
			{{ __('events.show_pl_waitlist_gender_window', ['opens_at' => $genderWindowOpensAt ?? '']) }}
		@elseif($isBeach)
			{{ __('events.show_pl_waitlist_full_beach') }}
		@elseif($isFull)
			{{ __('events.show_pl_waitlist_full') }}
		@else
			{{ __('events.show_pl_waitlist_pos_taken') }}
		@endif
	</div>

	@if($waitlistCount > 0)
	<div class="text-muted small mb-2">
		{!! trans_choice('events.show_pl_waitlist_count', $waitlistCount, ['count' => $waitlistCount]) !!}
	</div>
	@endif

	<form method="POST" action="{{ route('occurrences.waitlist.join', $occurrence) }}">
		@csrf

		@if($isClassic)
		@php
		// При $isFull все заняты → все позиции. Иначе — только занятые.
		$wlCheckboxPositions = !empty($occupiedPositions) ? $occupiedPositions : $allPositions;

		// Допуск позиций по гендерной политике (mixed_limited) — НЕ квота.
		// Ограниченному полу (напр. женщины при positions=["setter"]) разрешено
		// вставать в очередь ТОЛЬКО на позиции из gender_limited_positions —
		// это правило "куда вообще можно", а не "сколько уже занято", поэтому
		// применяется независимо от текущей занятости квоты (иначе, например,
		// setter будет доступен даже когда женская квота на нём уже выбрана —
		// это нормально, автопосадка отклонит, когда придёт очередь; но outside
		// для женщины не должен появляться вообще). См.
		// diagnosis_event380_waitlist_gender_2026-07-30.md — не путать с ранее
		// убранной фильтрацией по квоте (та была ошибочной и удалена).
		if ($gs && $gs->gender_policy === 'mixed_limited' && auth()->check()) {
		    $wlUserGender    = strtolower((string)(auth()->user()->gender ?? ''));
		    $wlSide          = $gs->gender_limited_side ?? '';
		    $wlLimitedPos    = $gs->gender_limited_positions ?? [];
		    if (is_string($wlLimitedPos)) $wlLimitedPos = json_decode($wlLimitedPos, true) ?: [];
		    $wlTargetGender  = match($wlSide) { 'male' => 'm', 'female' => 'f', default => '' };
		    if ($wlTargetGender && $wlUserGender && $wlUserGender[0] === $wlTargetGender) {
		        // Пользователь относится к ограниченной стороне — оставляем только разрешённые позиции
		        $wlCheckboxPositions = array_filter(
		            $wlCheckboxPositions,
		            fn($key) => in_array($key, $wlLimitedPos, true),
		            ARRAY_FILTER_USE_KEY
		        );
		    }
		}

		// Одна занятая позиция — чекбокс избыточен, отправляем её напрямую.
		$wlSingleKey = count($wlCheckboxPositions) === 1 ? array_key_first($wlCheckboxPositions) : null;
		@endphp
		@if($wlSingleKey)
		<input type="hidden" name="positions[]" value="{{ $wlSingleKey }}">
		<div class="text-muted small mb-2">
			{{ __('events.show_pl_waitlist_single_pos', ['position' => $wlCheckboxPositions[$wlSingleKey]]) }}
		</div>
		@elseif(!empty($wlCheckboxPositions))
		<div class="mb-2 form">
			<label>{{ __('events.show_pl_waitlist_pick_pos') }}</label>
			<div class="d-flex flex-wrap gap-2">
				@foreach($wlCheckboxPositions as $wlKey => $wlLabel)
				<label class="checkbox-item mb-0">
					<input type="checkbox" name="positions[]" value="{{ $wlKey }}">
					<div class="custom-checkbox"></div>
					<span>{{ $wlLabel }}</span>
				</label>
				@endforeach
			</div>
			<div class="text-muted small mt-1">
				{{ __('events.show_pl_waitlist_no_pick', ['positions' => implode(', ', $wlCheckboxPositions)]) }}
			</div>
		</div>
		@endif
		@endif

		<button type="submit" class="btn btn-primary">{{ __('events.show_pl_waitlist_join') }}</button>
	</form>
	@endif
	@endif

			{{-- Список резерва для организатора — независимо от того, записан ли сам организатор --}}
			@if($showWaitlistViewer)
			@php
			$waitlistEntries = \App\Models\OccurrenceWaitlist::query()
            ->where('occurrence_id', $occurrence->id)
            ->with('user')
            ->orderBy('created_at')
            ->get();
			@endphp
			<div class="mt-3">
				<div class="b-500 mb-1">{{ __('events.show_pl_waitlist_list') }}</div>
				@foreach($waitlistEntries as $i => $entry)
				<div class="d-flex align-items-center gap-1 small py-1 border-bottom">
					<span class="text-muted">{{ $i + 1 }}.</span>
					<span>{{ trim(($entry->user->last_name ?? '') . ' ' . ($entry->user->first_name ?? '')) ?: ($entry->user->name ?? '#'.$entry->user_id) }}</span>
					@if(!empty($entry->positions))
					<span class="text-muted">({{ implode(', ', array_map('position_name', $entry->positions)) }})</span>
					@endif
					@if($entry->isNotificationActive())
					<span class="badge bg-warning text-dark ms-auto">{{ __('events.show_pl_waitlist_notified') }}</span>
					@endif
				</div>
				@endforeach
			</div>
			@endif
		</div>
		
		@endif
		
		{{-- ===============================
		ПРИГЛАСИТЬ ИГРОКА (объединённый блок)
		=============================== --}}
		@if (auth()->check() && !$eventStarted && !$isTournament)
		@php
		$inviteSearchUrl = route('ajax.users.search');
		$inviteAction    = route('events.invite', ['event' => $event->id]);
		$hasGroupUi      = !empty($groupUi['enabled']);
		$gs              = $event->gameSettings ?? null;
		$subtype         = (string)($gs->subtype ?? '');
		$isPair          = $subtype === '2x2';
		$inviteLabel     = $isPair ? __('events.show_pl_invite_mode_pair') : __('events.show_pl_invite_mode_team');
		// кого текущий пользователь уже пригласил на этот тур (приглашение = уведомление event_invite): показываем пилюлями вместо подсказки
		$invitedUsers = collect();
		if (auth()->check()) {
			$invitedIds = \Illuminate\Support\Facades\DB::table('user_notifications')
				->where('type', 'event_invite')
				->whereRaw("(payload->>'occurrence_id') = ?", [(string) $occurrence->id])
				->whereRaw("(payload->>'from_user_id') = ?", [(string) auth()->id()])
				->orderByDesc('id')->limit(100)->pluck('user_id')->unique()->values();
			if ($invitedIds->isNotEmpty()) {
				$invitedUsers = \App\Models\User::query()->whereIn('id', $invitedIds)->get(['id', 'first_name', 'last_name', 'name'])
					->sortBy(fn ($u) => $invitedIds->search($u->id))->values();
			}
		}
		@endphp
	
		<div class="ramka" id="invite-players-block" style="z-index:5;display:{{ $isRegistered ? '' : 'none' }}">
			<h2 class="-mt-05">{{ __('events.show_pl_invite_h2') }}</h2>

			{{-- Радио-переключатель типа приглашения --}}
			@if($hasGroupUi && !empty($groupUi['registration']))
			<div class="d-flex gap-3 mb-2 form">
                <label class="radio-item">
					<input type="radio" name="invite_mode" value="game" id="invite-mode-game" checked>
					<div class="custom-radio"></div>
					<span>{{ __('events.show_pl_invite_mode_game') }}</span>
				</label>
				<label class="radio-item">
					<input type="radio" name="invite_mode" value="group" id="invite-mode-group">
					<div class="custom-radio"></div>
					<span>{{ $isPair ? __('events.show_pl_invite_mode_pair') : __('events.show_pl_invite_mode_team') }}</span>
				</label>
			</div>
			@endif
			
			{{-- === БЛОК: Пригласить на игру === --}}
			<div id="invite-game-block">
				@if($invitedUsers->isNotEmpty())
				<div class="mb-2" id="invite-sent-pills">
					<div class="text-muted small mb-1">{{ __('events.show_pl_invite_sent_label') }}</div>
					<div style="display:flex;flex-wrap:wrap;gap:.6rem">
						@foreach($invitedUsers as $iu)
						@php $iuName = trim(($iu->last_name ?? '') . ' ' . ($iu->first_name ?? '')) ?: ($iu->name ?: ('#' . $iu->id)); @endphp
						<span class="badge badge-sm" style="font-size:1.3rem;padding:.5rem 1.1rem">{{ $iuName }}</span>
						@endforeach
					</div>
				</div>
				@else
				<div class="text-muted small mb-2">
					{{ __('events.show_pl_invite_game_hint') }}
				</div>
				@endif
				<form class="form w-100" method="POST" action="{{ $inviteAction }}" id="invite-player-form">
					@csrf
					<input type="hidden" name="occurrence_id" value="{{ $occurrence->id }}">
					<div class="ac-box">
						<div id="invite-selected-list" class="mb-2"></div>
						<div style="position:relative" class="mb-2" id="invite-ac-wrap">
							<input type="text" id="invite-ac-input" autocomplete="off" class="form-control"
							placeholder="{{ __('events.show_pl_invite_search_ph') }}">
							<div id="invite-ac-dd" class="form-select-dropdown trainer_dd"></div>
						</div>
						<button type="submit" id="invite-submit-btn" class="btn btn-primary w-100" disabled title="{{ __('events.show_pl_invite_pick_hint') }}">
							{{ __('events.show_pl_invite_send') }}
						</button>
					</div>
				</form>
			</div>
			
			{{-- === БЛОК: Пригласить в пару/команду === --}}
			@if($hasGroupUi && !empty($groupUi['registration']))
			<div id="invite-group-block" style="display:none">
				
				{{-- Состав текущей группы --}}
				@if(!empty($groupUi['group_key']))
				<div class="mb-2">
					@php
					$groupLabel = $isPair ? __('events.show_pl_group_pair_lineup') : __('events.show_pl_group_team_lineup');
					$leaveLabel = $isPair ? __('events.show_pl_group_pair_leave') : __('events.show_pl_group_team_leave');
					@endphp
					<div class="fw-bold mb-2">{{ $groupLabel }}</div>
					@if(!empty($groupUi['group_members']) && $groupUi['group_members']->count())
					<ul class="mb-2">
						@foreach($groupUi['group_members'] as $member)
						<li>
							{{ $member->name ?: $member->email ?: ('#'.$member->user_id) }}
							@if((int)$member->user_id === (int)auth()->id())
							<strong>{{ __('events.show_pl_group_you') }}</strong>
							@endif
						</li>
						@endforeach
					</ul>
					@else
					<div class="text-muted small mb-2">{{ $isPair ? __('events.show_pl_group_pair_alone') : __('events.show_pl_group_team_alone') }}</div>
					@endif
					<form method="POST" action="{{ route('events.group.leave', ['event' => $event->id]) }}" class="mb-2">
						@csrf
						<button type="submit" class="btn btn-sm btn-outline-danger">{{ $leaveLabel }}</button>
					</form>
				</div>
				@else
				{{-- Нет группы — кнопка объединиться --}}
				<form method="POST" action="{{ route('events.group.create', ['event' => $event->id]) }}" class="mb-2 w-100">
					@csrf
					<button type="submit" class="btn btn-outline-primary w-100">{{ __('events.show_pl_group_unite') }}</button>
				</form>
				@endif
				
				{{-- Форма поиска и приглашения --}}
				<div class="text-muted small mb-2">{{ $isPair ? __('events.show_pl_group_invite_pair') : __('events.show_pl_group_invite_team') }}</div>
				<form class="w-100 form" method="POST" action="{{ route('events.group.invite', ['event' => $event->id]) }}" id="group-invite-form">
					@csrf
					<input type="hidden" name="to_user_id" id="group-invite-user-id" value="">
					<div style="position:relative" class="mb-2" id="group-invite-ac-wrap">
						<input type="text" id="group-invite-ac-input" autocomplete="off" class="form-control"
						placeholder="{{ __('events.show_pl_group_search_ph') }}">
						<div id="group-invite-ac-dd" class="form-select-dropdown trainer_dd"></div>
					</div>
					<div id="group-invite-selected" class="mb-2 text-muted small"></div>
					<button type="submit" id="group-invite-btn" class="btn btn-outline-primary w-100" disabled>
						{{ $isPair ? __('events.show_pl_group_invite_pair_btn') : __('events.show_pl_group_invite_team_btn') }}
					</button>
				</form>
				
				{{-- Входящие приглашения --}}
				@if(!empty($groupUi['pending_invites']) && $groupUi['pending_invites']->count())
				<div class="mt-3">
					<div class="fw-bold mb-2">{{ __('events.show_pl_group_inbox') }}</div>
					@foreach($groupUi['pending_invites'] as $invite)
					<div class="border rounded p-3 mb-2">
						<div class="text-sm mb-2">
							{!! __('events.show_pl_group_inv_from', ['name' => '<strong>'.e($invite->from_user_name ?: $invite->from_user_email ?: ('#'.$invite->from_user_id)).'</strong>']) !!}
						</div>
						<div class="d-flex gap-2 flex-wrap">
							<form method="POST" action="{{ route('events.group.accept', ['event' => $event->id, 'invite' => $invite->id]) }}">
								@csrf
								<button type="submit" class="btn btn-primary btn-sm">{{ __('events.show_pl_group_accept') }}</button>
							</form>
							<form method="POST" action="{{ route('events.group.decline', ['event' => $event->id, 'invite' => $invite->id]) }}">
								@csrf
								<button type="submit" class="btn btn-outline-secondary btn-sm">{{ __('events.show_pl_group_decline') }}</button>
							</form>
						</div>
					</div>
					@endforeach
				</div>
				@endif
			</div>
			@endif
			
		</div>
		
		<script>
			(function(){
				// Переключатель режима приглашения
				var modeGame  = document.getElementById('invite-mode-game');
				var modeGroup = document.getElementById('invite-mode-group');
				var blockGame  = document.getElementById('invite-game-block');
				var blockGroup = document.getElementById('invite-group-block');
				
				if (modeGame && modeGroup) {
					modeGame.addEventListener('change', function() {
						blockGame.style.display  = '';
						blockGroup.style.display = 'none';
					});
					modeGroup.addEventListener('change', function() {
						blockGame.style.display  = 'none';
						blockGroup.style.display = '';
					});
				}
			})();
		</script>
		
		@endif
		{{-- ===============================
		СПИСОК ИГРОКОВ
		=============================== --}}
		@if($showParticipants)
		
		<div class="ramka">
			<h2 class="-mt-05">{{ ($event->format === 'tournament' && !$isIndividualTournament) ? __('events.show_pl_list_h2_tournament') : __('events.show_pl_list_h2') }}</h2>
			<style>
				/* команды: первые 4 игрока, остальные раскрываются — при наведении (мышь) или по нажатию (телефон, приложение) */
				.pl-more{display:grid;grid-template-rows:0fr;transition:grid-template-rows .25s ease}
				.pl-more-in{overflow:hidden;min-height:0}
				.pl-team.is-open .pl-more{grid-template-rows:1fr}
				.pl-more-toggle{margin:.1rem 0 .2rem 0;padding:.3rem 0;font-size:1.3rem;font-weight:600;color:#2563eb;cursor:pointer;user-select:none;-webkit-tap-highlight-color:transparent}
				.pl-t-less{display:none}
				.pl-team.is-open .pl-t-more{display:none}
				.pl-team.is-open .pl-t-less{display:inline}
				@media (hover:hover){
					.pl-team:hover .pl-more{grid-template-rows:1fr}
					.pl-team:hover:not(.is-open) .pl-more-toggle{display:none}
				}
				body.dark .pl-more-toggle{color:#E7612F}
			</style>
			<script>
			(function () {
				function toggle(t) { var c = t.closest('.pl-team'); if (c) c.classList.toggle('is-open'); }
				document.addEventListener('click', function (e) { var t = e.target.closest && e.target.closest('.pl-more-toggle'); if (t) toggle(t); });
				document.addEventListener('keydown', function (e) {
					if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('pl-more-toggle')) { e.preventDefault(); toggle(e.target); }
				});
			})();
			</script>

			@if(!is_null($player_quality ?? null))
			<div class="f-14 cd mb-2"><x-info-tip :text="__('events.player_quality_tip')">{{ __('events.player_quality', ['value' => number_format($player_quality, 2, '.', '')]) }}</x-info-tip> <x-level-pill :level="rating_bound_level($player_quality)" :rating="$player_quality" :scope="level_terminology_scope_for_event($event ?? null)" /></div>
			@endif

			@php
			$teamGameList = $event->format === 'game' && in_array((string) ($event->registration_mode ?? ''), ['team', 'team_classic', 'team_beach'], true);
			@endphp
			@if($teamGameList)
			@php
			$gameTeams = \App\Models\EventTeam::where('event_id', $event->id)
				->where(fn($q) => $q->where('occurrence_id', $occurrence->id)->orWhereNull('occurrence_id'))
				->whereIn('status', ['ready','pending_members','draft','submitted','pending','confirmed','approved','incomplete'])
				->whereNull('reserve_position')
				->with(['members' => fn($q) => $q->where('confirmation_status', 'confirmed'), 'members.user'])
				->orderByRaw("CASE WHEN status IN ('ready','submitted','confirmed','approved') THEN 0 ELSE 1 END")
				->orderBy('name')->get()
				->reject(fn($t) => !empty($t->meta['friendly']))->values();
			@endphp
			@if($gameTeams->isEmpty())
			<div class="alert alert-info">{{ __('events.show_pl_no_teams') }}</div>
			@else
			@foreach($gameTeams as $gTeam)
			@php
			$gMembers = $gTeam->members->sortBy(fn($m) => $m->role_code === 'captain' ? 0 : 1);
			$gStatus  = $teamStatusMap[$gTeam->status] ?? ['label' => $gTeam->status, 'color' => '#6b7280', 'bg' => '#f3f4f6'];
			@endphp
			<div class="card mb-1 pl-team" style="padding: 0.5rem 0.8rem">
				<div class="d-flex between fvc mb-05">
					<div class="d-flex fvc" style="gap:.5rem">
						<span style="min-width:26px;height:26px;border-radius:8px;background:var(--bg2,#f0f0f0);display:inline-flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:var(--text-muted,#888);flex-shrink:0">#{{ $loop->iteration }}</span>
						<a href="{{ route('tournamentTeams.show', [$event, $gTeam]) }}" class="blink f-15 b-600">{{ $gTeam->name }}</a>
					</div>
					<span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:11px;font-weight:600;background:{{ $gStatus['bg'] }};color:{{ $gStatus['color'] }}">{{ $gStatus['label'] }}</span>
				</div>
				<div class="f-14">
					@foreach($gMembers as $gm)
					@if($loop->iteration === 5)<div class="pl-more"><div class="pl-more-in">@endif
					@php $gu = $gm->user; $gn = $gu ? (trim(($gu->last_name ?? '') . ' ' . ($gu->first_name ?? '')) ?: $gu->name) : __('events.show_pl_deleted'); @endphp
					<div>
						@if($gu)<a href="{{ route('users.show', $gu->id) }}" class="blink">{{ $gn }}</a>@else{{ $gn }}@endif
						@if($gm->role_code === 'captain') <span style="opacity:.6">· ©</span>@endif
						@if($gm->position_code) <span style="opacity:.6">· {{ position_name($gm->position_code) }}</span>@endif
					</div>
					@if($loop->last && $loop->count > 4)</div></div>@endif
					@endforeach
					@if($gMembers->count() > 4)
					<div class="pl-more-toggle" role="button" tabindex="0"><span class="pl-t-more"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px"><path d="m6 9 6 6 6-6"/></svg> {{ __('events.show_pl_more', ['n' => $gMembers->count() - 4]) }}</span><span class="pl-t-less"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px"><path d="m18 15-6-6-6 6"/></svg> {{ __('events.show_pl_less') }}</span></div>
					@endif
				</div>
			</div>
			@endforeach
			@endif
			@else
			@if($event->format === 'tournament' && !$isIndividualTournament)
			@php
            $allTournamentTeams = \App\Models\EventTeam::where('event_id', $event->id)
			->where(fn($q) => $q->where('occurrence_id', $occurrence->id)->orWhereNull('occurrence_id'))
			->whereIn('status', ['ready','pending_members','draft','submitted','pending','confirmed','approved','incomplete'])
			->with(['captain', 'members.user'])
			->orderByRaw("CASE WHEN status IN ('ready','submitted','confirmed','approved') THEN 0 ELSE 1 END")
			->get();
			// Разделяем основной состав и резерв (лига или event-резерв)
			$allReserveIds = $leagueReserveTeamIds->merge($eventReserveTeamIds)->unique();
			$tournamentTeams        = $allReserveIds->isNotEmpty()
			    ? $allTournamentTeams->whereNotIn('id', $allReserveIds->all())
			    : $allTournamentTeams;
			$tournamentTeamsReserve = $allReserveIds->isNotEmpty()
			    ? $allTournamentTeams->whereIn('id', $allReserveIds->all())
			        ->sortBy(fn($t) => $leagueReservePositions->get($t->id) ?? ($t->reserve_position ?? 999))
			    : collect();

			// Определяем команду текущего пользователя (confirmed/joined)
			$myTeamIdOnEvent = null;
			$myPendingRequestTeamIds = collect();
			$myPendingInvitesByTeam  = collect(); // pending-приглашения: event_team_id → invite
			if (auth()->check()) {
				$myMemberships = \App\Models\EventTeamMember::whereHas('team', fn($q) => $q->where('event_id', $event->id)
						->where(fn($q2) => $q2->where('occurrence_id', $occurrence->id)->orWhereNull('occurrence_id')))
					->where('user_id', auth()->id())
					->whereIn('confirmation_status', ['confirmed', 'joined', 'requested'])
					->get();
				$myTeamIdOnEvent = $myMemberships->whereIn('confirmation_status', ['confirmed','joined'])->first()?->event_team_id;
				$myPendingRequestTeamIds = $myMemberships->where('confirmation_status', 'requested')->pluck('event_team_id');

				// Pending-приглашения в команды этого мероприятия
				$myPendingInvitesByTeam = \App\Models\EventTeamInvite::query()
					->where('event_id', $event->id)
					->where('invited_user_id', auth()->id())
					->where('status', 'pending')
					->get()
					->keyBy('event_team_id');
			}
			@endphp
			@if($tournamentTeams->isEmpty())
            <div class="alert alert-info">{{ __('events.show_pl_no_teams') }}</div>
			@else
            @foreach($tournamentTeams as $tTeam)
			@php
				$confirmedMembers = $tTeam->members->where('confirmation_status', 'confirmed')->sortBy(fn($m) => $m->role_code === 'captain' ? 0 : 1);
				$isBeachPair = $tTeam->team_kind === 'beach_pair';
				$hasVacancy  = $isBeachPair && $confirmedMembers->count() < 2;
				$iMyTeam     = (int)$myTeamIdOnEvent === (int)$tTeam->id;
				$iAlreadyRequested = $myPendingRequestTeamIds->contains($tTeam->id);
				$myInvite    = $myPendingInvitesByTeam->get($tTeam->id); // pending-приглашение именно в эту команду
				$cancelUntil = $occurrence->effectiveCancelSelfUntil();
				$joinOpen    = !$cancelUntil || now('UTC')->lessThanOrEqualTo($cancelUntil);
				$canJoin     = $hasVacancy && auth()->check() && !$iMyTeam && !$iAlreadyRequested && !$myTeamIdOnEvent && $joinOpen && !$myInvite;
				$statusInfo = $teamStatusMap[$tTeam->status] ?? ['label' => $tTeam->status, 'color' => '#6b7280', 'bg' => '#f3f4f6'];
			@endphp
			<div class="card mb-1 pl-team" style="padding: 0.5rem 0.8rem{{ $iMyTeam ? ';border:1.5px solid #2563eb' : '' }}">
				<div class="d-flex between fvc mb-05">
					<div class="d-flex fvc" style="gap:.5rem">
						<span style="min-width:26px;height:26px;border-radius:8px;background:var(--bg2,#f0f0f0);display:inline-flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:var(--text-muted,#888);flex-shrink:0;letter-spacing:-.3px">#{{ $loop->iteration }}</span>
						<a href="{{ route('tournamentTeams.show', [$event, $tTeam]) }}" class="blink f-15 b-600">{{ $tTeam->name }}</a>
					</div>
					<div class="d-flex fvc" style="gap:0.4rem;flex-wrap:wrap;justify-content:flex-end">
						@if($iMyTeam)
						<span class="f-12 b-600" style="color:#2563eb">{{ __('events.show_pl_my_team') }}</span>
						@endif
						<span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:11px;font-weight:600;background:{{ $statusInfo['bg'] }};color:{{ $statusInfo['color'] }}">{{ $statusInfo['label'] }}</span>
						@if($hasVacancy && !$iMyTeam)
						<span class="f-12 b-600" style="color:#f97316">{{ __('events.show_pl_seek_partner') }}</span>
						@endif
					</div>
				</div>
				@foreach($confirmedMembers as $m)
				@if($loop->iteration === 5)<div class="pl-more"><div class="pl-more-in">@endif
				@php
					$mUser   = $m->user;
					$mLevel  = $isBeachPair ? (int)($mUser->beach_level ?? $mUser->classic_level ?? 0) : (int)($mUser->classic_level ?? $mUser->beach_level ?? 0);
					$mColor  = $mLevel > 0 ? level_color($mLevel) : '#aaaaaa';
					$mName   = trim(($mUser->last_name ?? '') . ' ' . ($mUser->first_name ?? '')) ?: ($mUser->name ?? '?');
				@endphp
				@if(!$mUser)<div class="d-flex fvc" style="gap:0.5rem;margin-bottom:0.3rem"><span class="f-13 text-muted" style="width:16px;text-align:right;flex-shrink:0">{{ $loop->iteration }}.</span><span class="text-muted">{{ __('events.show_pl_deleted') }}</span></div>@continue @endif
				<div class="d-flex fvc" style="flex-wrap:wrap;gap:0.5rem;margin-bottom:0.3rem;">
					<span class="f-13 text-muted" style="width:16px;text-align:right;flex-shrink:0;">{{ $loop->iteration }}.</span>
					<a href="{{ route('users.show', $mUser) }}">
						<span class="avatar-mini {{ $mUser->isPremium() ? 'avatar-premium' : '' }}" style="display:inline-block;position:relative;">
							<img src="{{ $mUser->profile_photo_url }}" alt="" style="width:34px;height:34px;border-radius:50%;object-fit:cover;flex-shrink:0;">
						</span>
					</a>
					<a href="{{ route('users.show', $mUser) }}" class="blink f-15">{{ $mName }}</a>
					<x-level-pill :user="$mUser" :dir="$isBeachPair ? 'beach' : 'classic'" />
				</div>
				@if($loop->last && $loop->count > 4)</div></div>@endif
				@endforeach
				@if($confirmedMembers->count() > 4)
				<div class="pl-more-toggle" role="button" tabindex="0"><span class="pl-t-more"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px"><path d="m6 9 6 6 6-6"/></svg> {{ __('events.show_pl_more', ['n' => $confirmedMembers->count() - 4]) }}</span><span class="pl-t-less"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px"><path d="m18 15-6-6-6 6"/></svg> {{ __('events.show_pl_less') }}</span></div>
				@endif
				{{-- Вакантный слот --}}
				@if($hasVacancy)
				<div class="d-flex fvc" style="gap:0.5rem;margin-bottom:0.3rem;">
					<span class="f-13 text-muted" style="width:16px;text-align:right;flex-shrink:0;">2.</span>
					<div style="width:34px;height:34px;border-radius:50%;background:var(--bg2,#f5f5f5);flex-shrink:0;display:flex;align-items:center;justify-content:center;border:2px dashed #ccc;font-size:1.8rem;color:#aaa;">?</div>
					<span class="level-dot" style="background:#ccc"></span>
					@if($myInvite)
					{{-- Игроку отправлено персональное приглашение → кнопка принятия --}}
					<a href="{{ route('tournamentTeamInvites.show', ['token' => $myInvite->token]) }}"
					   class="btn btn-primary btn-small" style="font-size:1.2rem;padding:3px 10px">
						✅ {{ __('events.show_pl_accept_invite') }}
					</a>
					@elseif($canJoin)
					<form method="POST" action="{{ route('tournamentTeams.joinRequest', [$event, $tTeam]) }}">
						@csrf
						<button class="btn btn-small" style="font-size:1.2rem;padding:3px 10px">{{ __('events.show_pl_join_pair') }}</button>
					</form>
					@elseif($iAlreadyRequested)
					<span class="f-13" style="color:#f97316;font-style:italic">{{ __('events.show_pl_request_sent') }}</span>
					@elseif($iMyTeam)
					<span class="f-13" style="opacity:.4;font-style:italic">{{ __('events.show_pl_my_pair') }}</span>
					@else
					<span class="f-13" style="opacity:.4;font-style:italic">{{ __('events.show_pl_seat_free') }}</span>
					@endif
				</div>
				@endif
			</div>
            @endforeach
			@if($tournamentTeamsReserve->isNotEmpty())
			<div class="mt-2">
				<div class="text-muted small b-600 mb-05" style="opacity:.7">⏳ Лист ожидания ({{ $tournamentTeamsReserve->count() }})</div>
				@foreach($tournamentTeamsReserve as $tTeam)
				@php
					$confirmedMembers = $tTeam->members->where('confirmation_status', 'confirmed')->sortBy(fn($m) => $m->role_code === 'captain' ? 0 : 1);
					$isBeachPair  = $tTeam->team_kind === 'beach_pair';
					$hasVacancy   = $isBeachPair && $confirmedMembers->count() < 2;
					$iMyTeam      = (int)$myTeamIdOnEvent === (int)$tTeam->id;
					$offerPending = $tTeam->isReserveOfferPending();
				@endphp
				<div class="card mb-1 pl-team" style="padding:0.5rem 0.8rem;opacity:.85{{ $iMyTeam ? ';border:1.5px solid #2563eb' : '' }}{{ $offerPending ? ';border:1.5px solid #16a34a;opacity:1' : '' }}">
					<div class="d-flex between fvc mb-05">
						<div class="d-flex fvc" style="gap:.5rem">
							<span style="min-width:26px;height:26px;border-radius:8px;background:var(--bg2,#f0f0f0);display:inline-flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:var(--text-muted,#888);flex-shrink:0;letter-spacing:-.3px">
								#{{ $tTeam->reserve_position ?? $loop->iteration }}
							</span>
							<a href="{{ route('tournamentTeams.show', [$event, $tTeam]) }}" class="blink f-15 b-600">{{ $tTeam->name }}</a>
						</div>
						<div class="d-flex fvc" style="gap:.4rem;flex-wrap:wrap;justify-content:flex-end">
							@if($iMyTeam)
							<span class="f-12 b-600" style="color:#2563eb">{{ __('events.show_pl_my_team') }}</span>
							@endif
							@if($offerPending)
							<span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:11px;font-weight:600;background:#f0fdf4;color:#16a34a">🎉 Место предложено</span>
							@if((int) $tTeam->captain_user_id === (int) auth()->id())
							<a href="{{ route('tournamentTeams.reserveConfirmShow', [$event, $tTeam, $tTeam->confirmation_token]) }}" class="btn btn-small">✅ Подтвердить участие</a>
							@endif
							@endif
						</div>
					</div>
					@foreach($confirmedMembers as $m)
					@if($loop->iteration === 5)<div class="pl-more"><div class="pl-more-in">@endif
					@php
						$mUser  = $m->user;
						$mLevel = $isBeachPair ? (int)($mUser->beach_level ?? $mUser->classic_level ?? 0) : (int)($mUser->classic_level ?? $mUser->beach_level ?? 0);
						$mColor = $mLevel > 0 ? level_color($mLevel) : '#aaaaaa';
						$mName  = trim(($mUser->last_name ?? '') . ' ' . ($mUser->first_name ?? '')) ?: ($mUser->name ?? '?');
					@endphp
					@if(!$mUser)<div class="d-flex fvc" style="gap:0.5rem;margin-bottom:0.3rem"><span class="f-13 text-muted" style="width:16px;text-align:right;flex-shrink:0">{{ $loop->iteration }}.</span><span class="text-muted">{{ __('events.show_pl_deleted') }}</span></div>@continue @endif
					<div class="d-flex fvc" style="flex-wrap:wrap;gap:0.5rem;margin-bottom:0.3rem">
						<span class="f-13 text-muted" style="width:16px;text-align:right;flex-shrink:0">{{ $loop->iteration }}.</span>
						<a href="{{ route('users.show', $mUser) }}">
							<span class="avatar-mini {{ $mUser->isPremium() ? 'avatar-premium' : '' }}" style="display:inline-block;position:relative;">
								<img src="{{ $mUser->profile_photo_url }}" alt="" style="width:32px;height:32px;border-radius:50%;object-fit:cover;flex-shrink:0">
							</span>
						</a>
						<a href="{{ route('users.show', $mUser) }}" class="blink f-14">{{ $mName }}</a>
					<x-level-pill :user="$mUser" :dir="$isBeachPair ? 'beach' : 'classic'" />
					</div>
					@if($loop->last && $loop->count > 4)</div></div>@endif
					@endforeach
					@if($confirmedMembers->count() > 4)
					<div class="pl-more-toggle" role="button" tabindex="0"><span class="pl-t-more"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px"><path d="m6 9 6 6 6-6"/></svg> {{ __('events.show_pl_more', ['n' => $confirmedMembers->count() - 4]) }}</span><span class="pl-t-less"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px"><path d="m18 15-6-6-6 6"/></svg> {{ __('events.show_pl_less') }}</span></div>
					@endif
					@if($hasVacancy)
					<div class="d-flex fvc" style="gap:0.5rem;margin-bottom:0.2rem">
						<span class="f-13 text-muted" style="width:16px;text-align:right;flex-shrink:0">2.</span>
						<div style="width:32px;height:32px;border-radius:50%;background:var(--bg2,#f5f5f5);flex-shrink:0;display:flex;align-items:center;justify-content:center;border:2px dashed #ccc;font-size:1.6rem;color:#aaa">?</div>
						<span class="level-dot level-dot--sm" style="background:#ccc"></span>
						<span class="f-13" style="opacity:.5;font-style:italic">{{ __('events.show_pl_seek_partner') }}</span>
					</div>
					@endif
				</div>
				@endforeach
			</div>
			@endif
			@if($errors->has('join'))
			<div class="alert alert-danger mt-1">{{ $errors->first('join') }}</div>
			@endif
			@endif
			@else
			<div id="players-list"></div>
			@if($reserveMax > 0)
			<div id="reserve-players-section" style="display:none;margin-top:1rem;">
				<div class="text-muted small b-600 mb-05"><x-menu-icon name="players" class="cd" style="width:1.5rem;height:1.5rem;vertical-align:-0.25rem;margin-right:0.3rem" /> {{ __('events.show_pl_reserve_players') }}</div>
				<div id="reserve-players-list"></div>
			</div>
			@endif
			@endif
			@endif
		</div>
		@endif

		@php
		$showPlJsI18n = [
			'searching' => __('events.show_pl_js_searching'),
			'not_found' => __('events.show_pl_js_not_found'),
			'error' => __('events.show_pl_js_error'),
			'send_invites' => __('events.show_pl_js_send_invites'),
			'selected_prefix' => __('events.show_pl_js_selected_prefix'),
		];
		@endphp
		<script>
			const i18n = @json($showPlJsI18n);
			(function(){
				var input   = document.getElementById('invite-ac-input');
				var dd      = document.getElementById('invite-ac-dd');
				var selList = document.getElementById('invite-selected-list');
				var btn     = document.getElementById('invite-submit-btn');
				var form    = document.getElementById('invite-player-form');
				var timer   = null;
				var url     = '/ajax/users/search';
				var selected = {}; // id -> label
				
				if (!input) return;
				
				function esc(s){ return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
				
				function showDd() {
					dd.classList.add('form-select-dropdown--active');
				}
				
				function hideDd() {
					dd.classList.remove('form-select-dropdown--active');
				}
				
				function renderSelected() {
					selList.innerHTML = '';
					var ids = Object.keys(selected);
					
					if (ids.length === 0) {
						selList.innerHTML = '';
						return;
					}
					
					ids.forEach(function(id) {
						var span = document.createElement('span');
						span.className = 'd-flex mb-1 between f-16 fvc pl-1 pr-1';
						
						var t = document.createElement('span');
						t.textContent = selected[id];
						
						var btn = document.createElement('button');
						btn.type = 'button';
						btn.className = 'trainer-chip-remove btn btn-small btn-secondary';
						btn.setAttribute('data-id', id);
						btn.textContent = '×';
						btn.addEventListener('click', function() {
							delete selected[id];
							var f = form.querySelector('input[name="to_user_ids[]"][value="'+id+'"]');
							if (f) f.remove();
							renderSelected();
							updateBtn();
						});
						
						span.appendChild(t);
						span.appendChild(btn);
						selList.appendChild(span);
						
						var hidden = document.createElement('input');
						hidden.type = 'hidden';
						hidden.name = 'to_user_ids[]';
						hidden.value = id;
						hidden.setAttribute('data-invite-hidden', id);
						form.appendChild(hidden);
					});
				}
				
				function updateBtn() {
					var count = Object.keys(selected).length;
					btn.disabled = count === 0;
					btn.textContent = count > 0
					? i18n.send_invites + ' (' + count + ')'
					: i18n.send_invites;
				}
				
				function pick(id, label) {
					id = String(id);
					if (selected[id]) {
						hideDd();
						input.value = '';
						return;
					}
					selected[id] = label;
					renderSelected();
					updateBtn();
					hideDd();
					dd.innerHTML = '';
					input.value = '';
					input.focus();
				}
				
				function render(items) {
					dd.innerHTML = '';
					if (!items.length) {
						dd.innerHTML = '<div class="city-message">' + i18n.not_found + '</div>';
						showDd();
						return;
					}
					
					items.forEach(function(item) {
						var id = String(item.id);
						var already = !!selected[id];
						var div = document.createElement('div');
						div.className = 'trainer-item form-select-option';
						if (already) div.style.opacity = '0.4';
						div.setAttribute('data-id', id);
						div.setAttribute('data-label', item.label || item.name);

						var botBadge = item.is_bot ? '<span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:11px;font-weight:600;background:#fef3c7;color:#92400e;margin-left:.5rem">🤖 бот</span>' : '';
						div.innerHTML = '<div class="text-sm text-gray-900">' + esc(item.label || item.name) + botBadge + '</div>';
						
						if (!already) {
							div.addEventListener('click', function() {
								pick(id, item.label || item.name);
							});
						}
						
						dd.appendChild(div);
					});
					
					showDd();
				}
				
				input.addEventListener('input', function() {
					clearTimeout(timer);
					var q = input.value.trim();
					if (q.length < 2) {
						hideDd();
						return;
					}
					
					dd.innerHTML = '<div class="city-message">' + i18n.searching + '</div>';
					showDd();
					
					timer = setTimeout(function() {
						fetch(url + '?q=' + encodeURIComponent(q), {
							headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
							credentials: 'same-origin'
						})
						.then(function(r) { return r.status === 401 ? { items: [] } : r.json(); })
						.then(function(data) {
							render(data.items || []);
						})
						.catch(function() {
							dd.innerHTML = '<div class="city-message">' + i18n.error + '</div>';
							showDd();
						});
					}, 250);
				});
				
				document.addEventListener('click', function(e) {
					var wrap = document.getElementById('invite-ac-wrap');
					if (wrap && !wrap.contains(e.target)) {
						hideDd();
					}
				});
				
				input.addEventListener('keydown', function(e) {
					if (e.key === 'Escape') hideDd();
				});
				
				form.addEventListener('submit', function(e) {
					if (Object.keys(selected).length === 0) {
						e.preventDefault();
						input.focus();
					}
				});
			})();
			
			// ===== Group invite autocomplete =====
			(function () {
				var input   = document.getElementById('group-invite-ac-input');
				var dd      = document.getElementById('group-invite-ac-dd');
				var hidden  = document.getElementById('group-invite-user-id');
				var selected = document.getElementById('group-invite-selected');
				var btn     = document.getElementById('group-invite-btn');
				var form    = document.getElementById('group-invite-form');
				var timer   = null;
				
				if (!input) return;
				
				function esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
				function showDd() { dd.classList.add('form-select-dropdown--active'); }
				function hideDd() { dd.classList.remove('form-select-dropdown--active'); }
				
				function pick(id, label) {
					hidden.value = String(id);
					selected.textContent = i18n.selected_prefix + ' ' + label;
					btn.disabled = false;
					hideDd();
					dd.innerHTML = '';
					input.value = label;
				}
				
				function reset() {
					hidden.value = '';
					selected.textContent = '';
					btn.disabled = true;
				}
				
				function render(items) {
					dd.innerHTML = '';
					if (!items.length) {
						dd.innerHTML = '<div class="city-message">' + i18n.not_found + '</div>';
						showDd();
						return;
					}
					items.forEach(function(item) {
						var div = document.createElement('div');
						div.className = 'trainer-item form-select-option';
						var botBadge = item.is_bot ? '<span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:11px;font-weight:600;background:#fef3c7;color:#92400e;margin-left:.5rem">🤖 бот</span>' : '';
						div.innerHTML = '<div class="text-sm">' + esc(item.label || item.name) + botBadge + '</div>';
						div.addEventListener('click', function() {
							pick(item.id, item.label || item.name);
						});
						dd.appendChild(div);
					});
					showDd();
				}
				
				input.addEventListener('input', function() {
					clearTimeout(timer);
					reset();
					var q = input.value.trim();
					if (q.length < 2) { hideDd(); return; }
					
					dd.innerHTML = '<div class="city-message">' + i18n.searching + '</div>';
					showDd();
					
					timer = setTimeout(function() {
						fetch('/ajax/users/search?exclude_bots=1&q=' + encodeURIComponent(q), {
							headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
							credentials: 'same-origin'
						})
						.then(function(r) { return r.status === 401 ? { items: [] } : r.json(); })
						.then(function(data) { render(data.items || []); })
						.catch(function() {
							dd.innerHTML = '<div class="city-message">' + i18n.error + '</div>';
							showDd();
						});
					}, 250);
				});
				
				document.addEventListener('click', function(e) {
					var wrap = document.getElementById('group-invite-ac-wrap');
					if (wrap && !wrap.contains(e.target)) hideDd();
				});
				
				input.addEventListener('keydown', function(e) {
					if (e.key === 'Escape') hideDd();
				});
				
				form.addEventListener('submit', function(e) {
					if (!hidden.value) {
						e.preventDefault();
						input.focus();
					}
				});
			})();

			// Saved teams form enable/disable button
			(function() {
				var sel = document.getElementById('saved-team-select');
				var btn = document.getElementById('saved-team-btn');
				var posSelect = document.getElementById('saved-team-pos');
				if (!sel || !btn) return;
				function syncBtn() {
					var hasTeam = !!sel.value;
					var hasPos = !posSelect || !!posSelect.value;
					btn.disabled = !(hasTeam && hasPos);
					btn.style.opacity = (hasTeam && hasPos) ? '1' : '.4';
				}
				sel.addEventListener('change', syncBtn);
				if (posSelect) posSelect.addEventListener('change', syncBtn);
				syncBtn();
			})();
		</script>