@php

$nowUtc  = \Illuminate\Support\Carbon::now('UTC');
$occList = $occurrences ?? collect();
$evList  = $events ?? collect();

// Occurrence-режим определяется ТИПОМ переданной коллекции: occurrenceIndex()
// в EventIndexService всегда отдаёт Paginator (даже если в 10-дневном окне
// 0 записей), legacyIndex() отдаёт обычную Collection через $events. Если бы
// определяли режим по "hasOcc" (наличие данных), пустое окно ошибочно считалось
// бы legacy-режимом и чипы дней вообще не рисовались бы.
$isOccurrenceMode = $occList instanceof \Illuminate\Contracts\Pagination\Paginator;

$hasOcc = false;
if ($occList instanceof \Illuminate\Contracts\Pagination\Paginator) {
$hasOcc = $occList->count() > 0;
} elseif ($occList instanceof \Illuminate\Support\Collection) {
$hasOcc = $occList->isNotEmpty();
}

$hasEvents = false;
if (!$isOccurrenceMode) {
if ($evList instanceof \Illuminate\Contracts\Pagination\Paginator) {
$hasEvents = $evList->count() > 0;
} elseif ($evList instanceof \Illuminate\Support\Collection) {
$hasEvents = $evList->isNotEmpty();
}
}


// ✅ TZ пользователя (всегда строка — нужна для группировки по датам)
$userTz = \App\Support\DateTime::effectiveUserTz(auth()->user());
// true только если пользователь явно задал город — иначе карточки покажут timezone события
$userHasCityTz = !is_null(auth()->user()?->city?->timezone);

// ✅ Формат для карточек occurrences
$fmtDate = function ($occ) use ($userTz, $userHasCityTz) {
$eventTz = $occ->timezone ?: ($occ->event?->timezone ?: 'UTC');
$effectiveTz = $userHasCityTz ? $userTz : $eventTz;

$sUser = $occ->starts_at
? \Illuminate\Support\Carbon::parse($occ->starts_at, 'UTC')->setTimezone($effectiveTz)
: null;

if (!$sUser) {
return ['date' => '—', 'time' => '—', 'tz' => $effectiveTz, 'tzLabel' => $effectiveTz, 'eventTz' => $eventTz];
}

$date = $sUser->format('d.m.Y');
$time = $sUser->format('H:i');
$tzLabel = $sUser->format('T') . ' (UTC' . $sUser->format('P') . ')';

return ['date' => $date, 'time' => $time, 'tz' => $effectiveTz, 'tzLabel' => $tzLabel, 'eventTz' => $eventTz];
};


$trainersById   = $trainersById ?? [];
$trainerColumn  = $trainerColumn ?? null;
$trainerIconUrl = asset('icons/trainer.png');

// ✅ Полное окно — 10 календарных дней подряд, по TZ пользователя. Каждый день
// попадает в чипы НЕЗАВИСИМО от наличия событий (иначе зелёная точка "есть
// события" бессмысленна — она была бы у всех показанных дней). Старт окна
// ($windowStartDate) вычислен в EventIndexService::occurrenceIndex() —
// явный ?date=, иначе legacy ?offset=, иначе ближайший день с событиями —
// здесь просто читаем готовое значение, чтобы не дублировать эту логику.
$today = \Illuminate\Support\Carbon::now($userTz)->startOfDay();
$groupedByDate = [];

if ($isOccurrenceMode) {
$windowStart = !empty($windowStartDate)
? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $windowStartDate, $userTz)->startOfDay()
: (clone $today);
for ($i = 0; $i < 10; $i++) {
$d = (clone $windowStart)->addDays($i);
$groupedByDate[$d->format('Y-m-d')] = ['date' => $d, 'occurrences' => []];
}

foreach ($occList as $occ) {
$date = $occ->starts_at
? \Illuminate\Support\Carbon::parse($occ->starts_at, 'UTC')->setTimezone($userTz)->startOfDay()
: null;
if (!$date) continue;

$dateKey = $date->format('Y-m-d');
if (!isset($groupedByDate[$dateKey])) continue; // вне текущего 10-дневного окна

$groupedByDate[$dateKey]['occurrences'][] = $occ;
}
}

$months = __('events.month_short');
$daysOfWeek = __('events.dow_short');

$levelOptions = level_numbers();
    $levelScope = level_terminology_scope_for_user(auth()->user());

    // ✅ Текущие значения фильтров — считаем один раз здесь, используем и в
    // компактной верхней панели, и в поп-апе фильтров, и в мини-формах.
    $fDir      = request('direction', '');
    $fFormat   = request('format', '');
    $fLevel    = request('level', '');
    $fRMin     = request('rating_min', '');
    $fRMax     = request('rating_max', '');
    $fLocation = request('location', '');
    $fCity     = request('city', '');
    $fCountry  = request('country', '');
    $geoSel    = $geoSel ?? ['mode' => 'none', 'country_sel' => 'all', 'city_sel' => 'all'];
    $geoPinAll = ($geoSel['mode'] ?? 'none') === 'none';

    $formatLabels = [
        'game'               => __('events.fmt_game'),
        'training'           => __('events.fmt_training'),
        'training_game'      => __('events.fmt_training_game'),
        'coach_student'      => __('events.fmt_coach_student'),
        'tournament'         => __('events.fmt_tournament'),
        'tournament_classic' => __('events.fmt_tournament_classic'),
        'tournament_beach'   => __('events.fmt_tournament_beach'),
        'camp'               => __('events.fmt_camp'),
        'master_class'       => __('events.fmt_master_class'),
    ];

    // Связь типа с направлением — тип без явной привязки (game/training/
    // training_game/tournament/camp) доступен для обоих направлений;
    // coach_student реально создаётся только для пляжа (см.
    // events-create.js allowBeach), tournament_classic/tournament_beach —
    // направление зашито в самом названии типа.
    $formatDirections = [
        'coach_student'      => ['beach'],
        'tournament_classic' => ['classic'],
        'tournament_beach'   => ['beach'],
    ];

    $formatLabelsFiltered = $fDir === ''
        ? $formatLabels
        : array_filter(
            $formatLabels,
            fn($k) => in_array($fDir, $formatDirections[$k] ?? ['classic', 'beach'], true),
            ARRAY_FILTER_USE_KEY
        );

    $hasActiveSecondaryFilters = $fFormat !== '' || $fLevel !== '' || $fRMin !== '' || $fRMax !== '' || $fLocation !== '';
    $userCityId = auth()->user()?->city_id;

    // SEO: только "чистые" осмысленные комбинации format/direction получают
    // уникальные title/description/h1 + self-canonical (реальный SSR-фильтр
    // в EventIndexService, не косметика). Любая другая комбинация фильтров
    // (level/location/city/остальные format) — canonical на базовый /events,
    // чтобы не плодить в индексе дубли фасетной навигации.
    if ($fFormat === 'tournament' && $fDir === 'beach') {
        $seoTitle = __('events.seo_tournament_beach_title');
        $seoDescription = __('events.seo_tournament_beach_description');
        $seoH1 = __('events.seo_tournament_beach_h1');
        $seoCanonical = route('events.index', ['format' => 'tournament', 'direction' => 'beach']);
    } elseif ($fFormat === 'tournament') {
        $seoTitle = __('events.seo_tournament_title');
        $seoDescription = __('events.seo_tournament_description');
        $seoH1 = __('events.seo_tournament_h1');
        $seoCanonical = route('events.index', ['format' => 'tournament']);
    } elseif ($fFormat === '' && $fDir === 'beach') {
        $seoTitle = __('events.seo_beach_title');
        $seoDescription = __('events.seo_beach_description');
        $seoH1 = __('events.seo_beach_h1');
        $seoCanonical = route('events.index', ['direction' => 'beach']);
    } else {
        $seoTitle = __('events.index_title');
        $seoDescription = __('events.index_description');
        $seoH1 = __('events.index_h1');
        $seoCanonical = route('events.index');
    }
	@endphp
	
	<x-voll-layout body_class="events-page">
		<x-slot name="title">{{ $seoTitle }}</x-slot>
		<x-slot name="description">{{ $seoDescription }}</x-slot>
		<x-slot name="canonical">{!! $seoCanonical !!}</x-slot>
		
		<x-slot name="breadcrumbs">
			<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
				<a href="{{ route('events.index') }}" itemprop="item">
					<span itemprop="name">{{ __('events.index_breadcrumb') }}</span>
				</a>
				<meta itemprop="position" content="2">
			</li>
		</x-slot>
		
		<x-slot name="h1">{{ $seoH1 }}</x-slot>
		
		<x-slot name="h2">
            @if($isOccurrenceMode && !empty($groupedByDate))
			@php
			$firstKey = array_key_first($groupedByDate);
			$lastKey  = array_key_last($groupedByDate);
			$firstLbl = $firstKey ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $firstKey, $userTz)->format('d.m.Y') : '';
			$lastLbl  = $lastKey  ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $lastKey,  $userTz)->format('d.m.Y') : '';
			@endphp
			{{ $firstLbl }} - {{ $lastLbl }}
            @endif
		</x-slot>
		
		<x-slot name="t_description">
			{{ __('events.index_t_description') }}
		</x-slot>

		<x-slot name="image">
			<div class="top-section-img" data-aos="fade" data-aos-duration="1000">
				<div class="top-section-light-img">
					<img src="/img/events-light.webp" alt="img">
				</div>
				<div class="top-section-dark-img">
					<img src="/img/events-dark.webp" alt="img">
				</div>
			</div>
		</x-slot>

		<x-slot name="style">
            <style>
				/* В нативных приложениях заголовок страницы и диапазон дат не нужны */
				html.is-app .events-page .top-section-txt h1,
				html.is-app .events-page .top-section-txt h2 { display: none; }
			</style>
		</x-slot>
		
		
		
		<div class="container">

			{{-- Поп-ап "Фильтры" (fancybox inline) — тип/уровень/локация, скрыто на странице --}}
			<div id="nearbyAskModal" style="display:none; max-width: 40rem">
				<h2 class="title-h -mt-05">{{ __('events.nearby_ask_title') }}</h2>
				<p>{{ __('events.nearby_ask_text') }}</p>
				<div class="fgx-actions">
					<button type="button" class="btn btn-outline" id="nearbyAskNo">{{ __('events.nearby_ask_no') }}</button>
					<button type="button" class="btn" id="nearbyAskYes">{{ __('events.nearby_ask_yes') }}</button>
				</div>
			</div>

			<div id="eventsFilterModal" style="display:none; max-width: 48rem">
				<h2 class="title-h -mt-05">{{ __('events.btn_filter') }}</h2>
				<div class="form" style="overflow: visible">
					<form method="GET" action="{{ route('events.index') }}">
						<input type="hidden" name="direction" value="{{ $fDir }}">
						<div class="row g-2">
							<div class="col-12">
								<label class="form-label mb-1">{{ __('events.filter_event_type') }}</label>
								<select name="format" id="format" class="form-select">
									<option value="" {{ $fFormat==='' ? 'selected' : '' }}>{{ __('events.filter_any') }}</option>
									@foreach($formatLabelsFiltered as $k => $lbl)
									<option value="{{ $k }}" {{ $fFormat===$k ? 'selected' : '' }}>{{ $lbl }}</option>
									@endforeach
								</select>
							</div>

							<div class="col-12">
								<label class="form-label mb-1">{{ __('events.filter_rating_level') }}</label>
								<x-rating-slider min-name="rating_min" max-name="rating_max" :min="$fRMin" :max="$fRMax" :ctx="['scope' => $levelScope]" />
							</div>

							@php
							$fgxData = [
								'tree' => $geoTree ?? [],
								'country' => $geoSel['country_sel'] ?? 'all',
								'city' => (string) ($geoSel['city_sel'] ?? 'all'),
								'location' => (string) $fLocation,
								'i18n' => [
									'all' => __('events.filter_any'),
									'search' => __('events.filter_city_search'),
									'empty' => __('events.filter_city_empty'),
								],
							];
							@endphp
							<div class="col-12" id="fgxGeo" data-fgx="{{ json_encode($fgxData, JSON_UNESCAPED_UNICODE) }}">
								<label class="form-label mb-1">{{ __('events.filter_country') }}</label>
								<div class="fgx-dd" data-fgx-dd="country"><button type="button" class="fgx-btn" aria-haspopup="listbox" aria-expanded="false"></button><div class="fgx-list" role="listbox" hidden></div></div>
								<input type="hidden" name="country" value="">

								<label class="form-label mb-1 mt-1">{{ __('events.filter_city') }}</label>
								<div class="fgx-dd" data-fgx-dd="city"><button type="button" class="fgx-btn" aria-haspopup="listbox" aria-expanded="false"></button><div class="fgx-list" role="listbox" hidden></div></div>
								<input type="hidden" name="city" value="">

								<label class="form-label mb-1 mt-1">{{ __('events.filter_location') }}</label>
								<div class="fgx-dd" data-fgx-dd="location"><button type="button" class="fgx-btn" aria-haspopup="listbox" aria-expanded="false"></button><div class="fgx-list" role="listbox" hidden></div></div>
								<input type="hidden" name="location" value="">
							</div>
							<script src="@asset_v('js/events-geo-filter.js')" defer></script>

							<div class="col-12 filter-photos-row">
								<button type="button" class="btn btn-outline" id="btnFilterPhotos" onclick="toggleAllImgs(document.getElementById('btn-toggle-all-imgs'))">{{ __('events.btn_hide_photos') }} / {{ __('events.btn_show_photos') }}</button>
							</div>

							<div class="col-12 fgx-actions">
								<a href="{{ route('events.index', ['reset' => 1]) }}" class="btn btn-outline">{{ __('events.filter_reset') }}</a>
								<button type="submit" class="btn">{{ __('events.filter_apply') }}</button>
							</div>
						</div>
					</form>
				</div>
			</div>

			@if (session('status'))
			<div class="ramka">
				<div class="alert alert-success">
					{{ session('status') }}
					@if (session('private_link'))
					<strong>{{ __('events.private_link') }}</strong>
					<a class="text-decoration-underline" href="{{ session('private_link') }}" target="_blank" rel="noopener">
						{{ session('private_link') }}
					</a>
					@endif
				</div>
			</div>
			@endif
			
			@if (session('error'))
			<div class="ramka">
				<div class="alert alert-warning">
					{{ session('error') }}
				</div>
			</div>
			@endif
			
			{{-- =========================
			ВАРИАНТ 1: OCCURRENCES
			========================= --}}
			@if ($isOccurrenceMode)
			@guest
			<script>
			// Гость: запоминаем выбранные фильтры в браузере (залогиненным фильтр хранит сервер): при следующем заходе на /events без параметров применяем их, пока пользователь не нажмёт «Сбросить»
			(function () {
				var KEY = 'eventsFilters', FIELDS = ['direction', 'format', 'level', 'rating_min', 'rating_max', 'location', 'country', 'city'];
				try {
					var q = new URLSearchParams(location.search);
					if (q.has('reset')) {
						localStorage.removeItem(KEY);
						q.delete('reset');
						history.replaceState(null, '', location.pathname + (q.toString() ? '?' + q : ''));
						return;
					}
					var explicit = FIELDS.some(function (f) { return q.has(f); });
					if (explicit) {
						var saved = {};
						FIELDS.forEach(function (f) { if (q.get(f)) saved[f] = q.get(f); });
						if (Object.keys(saved).length) localStorage.setItem(KEY, JSON.stringify(saved));
						else localStorage.removeItem(KEY);
						return;
					}
					var st = JSON.parse(localStorage.getItem(KEY) || 'null');
					if (!st || !Object.keys(st).length) return;
					FIELDS.forEach(function (f) { if (st[f]) q.set(f, st[f]); });
					location.replace(location.pathname + '?' + q.toString());
				} catch (e) {}
			})();
			</script>
			@endguest
			{{-- Верхняя лента дней --}}
			<div class="tabs-content">
				<div id="days"></div>	
				<div class="mob-sticky">
					<div class="card-ramka event-dates-ramka">

						<div class="events-topbar" data-aos-delay="250" data-aos="fade-up">
							<button type="button"
								id="btnOpenFilters"
								class="topbar-icon-btn{{ $hasActiveSecondaryFilters ? ' has-active' : '' }}"
								title="{{ __('events.btn_filter') }}"
								aria-label="{{ __('events.btn_filter') }}">
								<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
									<line x1="4" y1="6" x2="20" y2="6"></line>
									<circle cx="9" cy="6" r="2" fill="currentColor" stroke="none"></circle>
									<line x1="4" y1="12" x2="20" y2="12"></line>
									<circle cx="16" cy="12" r="2" fill="currentColor" stroke="none"></circle>
									<line x1="4" y1="18" x2="20" y2="18"></line>
									<circle cx="11" cy="18" r="2" fill="currentColor" stroke="none"></circle>
								</svg>
							</button>

							{{-- Направление: сегменты Все | классика | пляж, одно нажатие = смена направления (тот же ?direction=) --}}
							<form method="GET" action="{{ route('events.index') }}" class="evdir-switch" role="group" aria-label="{{ __('events.dir_label') }}">
								<input type="hidden" name="format" value="{{ $fFormat }}">
								<input type="hidden" name="level" value="{{ $fLevel }}">
								<input type="hidden" name="rating_min" value="{{ $fRMin }}">
								<input type="hidden" name="rating_max" value="{{ $fRMax }}">
								<input type="hidden" name="location" value="{{ $fLocation }}">
								<input type="hidden" name="country" value="{{ $fCountry }}">
								<input type="hidden" name="city" value="{{ $fCity }}">
								<button type="submit" name="direction" value="" title="{{ __('events.dir_all') }}" class="evdir-pill{{ $fDir==='' ? ' is-active' : '' }}" aria-pressed="{{ $fDir==='' ? 'true' : 'false' }}"><span>{{ __('events.dir_all') }}</span></button>
								<button type="submit" name="direction" value="classic" class="evdir-pill evdir-pill--ico{{ $fDir==='classic' ? ' is-active' : '' }}" aria-pressed="{{ $fDir==='classic' ? 'true' : 'false' }}" aria-label="{{ __('events.dir_classic') }}" title="{{ __('events.dir_classic') }}"><x-ico name="ball" size="2.6rem" /></button>
								<button type="submit" name="direction" value="beach" class="evdir-pill evdir-pill--ico{{ $fDir==='beach' ? ' is-active' : '' }}" aria-pressed="{{ $fDir==='beach' ? 'true' : 'false' }}" aria-label="{{ __('events.dir_beach') }}" title="{{ __('events.dir_beach') }}"><x-ico name="beach" size="2.6rem" /></button>
							</form>

							<button type="button" id="btn-toggle-all-imgs" class="topbar-icon-btn" onclick="toggleAllImgs(this)" title="{{ __('events.btn_hide_photos') }}" aria-label="{{ __('events.btn_hide_photos') }}">
								<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
									<path d="M4 8h3l2-2h6l2 2h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"></path>
									<circle cx="12" cy="14" r="3.2"></circle>
									<line x1="3" y1="4" x2="21" y2="20"></line>
								</svg>
							</button>

							{{-- Булавка: тот же выбор, что в фильтре. «Все» → мой город (если есть), иначе — открыть фильтр; выбран город/страна → «Все» --}}
							@php $pinOpensFilter = $geoPinAll && !$userCityId; @endphp
							<form method="GET" action="{{ route('events.index') }}" id="cityToggleForm">
								<input type="hidden" name="direction" value="{{ $fDir }}">
								<input type="hidden" name="format" value="{{ $fFormat }}">
								<input type="hidden" name="level" value="{{ $fLevel }}">
								<input type="hidden" name="rating_min" value="{{ $fRMin }}">
								<input type="hidden" name="rating_max" value="{{ $fRMax }}">
								<input type="hidden" name="location" value="">
								<input type="hidden" name="country" value="{{ $geoPinAll ? '' : 'all' }}">
								<input type="hidden" name="city" value="{{ $geoPinAll ? $userCityId : 'all' }}">
							</form>
							<button type="{{ $pinOpensFilter ? 'button' : 'submit' }}" @if(!$pinOpensFilter) form="cityToggleForm" @else id="btnPinOpenFilters" @endif
								class="topbar-icon-btn{{ $geoPinAll ? ' is-active' : '' }}"
								title="{{ $geoPinAll ? __('events.filter_city_all_title') : __('events.filter_city_my_title') }}"
								aria-label="{{ __('events.filter_all_cities') }}">
								<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
									<path d="M12 22s7-7.58 7-12A7 7 0 1 0 5 10c0 4.42 7 12 7 12z"></path>
									<circle cx="12" cy="10" r="2.5"></circle>
								</svg>
							</button>

							{{-- Радар «Игры рядом со мной»: скрыт, пока JS не убедится, что геолокация доступна (в приложении — только с плагином) --}}
							<x-radar-btn id="btnNearMe" :label="__('events.nearby_tip')" :tip="__('events.nearby_tip')" />
						</div>

						{{-- Навигация prev/next — окно всегда ровно 10 календарных дней от
						$windowStart (который может быть не выровнен по границе "сегодня +
						N*10", если старт был вычислен как "ближайший день с событиями"),
						поэтому вперёд/назад считаем от него, не по offset-арифметике.
						"Предыдущие" — только если окно не упирается в сегодня (иначе стрелка
						отключена, чтобы ряд не прыгал). Стрелки-иконки стоят по бокам ленты
						чипов на всех ширинах (.days-nav-row), не скроллятся вместе с чипами. --}}
						@php
						$archiveFloor = !empty($archiveFloorDate)
						? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $archiveFloorDate, $userTz)->startOfDay()
						: (clone $today);
						$prevWindowStart = (clone $windowStart)->subDays(10);
						if ($prevWindowStart->lt($archiveFloor)) $prevWindowStart = clone $archiveFloor;
						$showPrevNav = $windowStart->gt($archiveFloor);
						$nextDateParam = (clone $windowStart)->addDays(10)->format('Y-m-d');
						$prevDateParam = $prevWindowStart->format('Y-m-d');
						$baseParams    = array_filter([
						'direction' => request('direction'),
						'format'    => request('format'),
						'level'     => request('level'),
						'rating_min' => request('rating_min'),
						'rating_max' => request('rating_max'),
						'location'  => request('location'),
						'country'   => request('country'),
						'city'      => request('city'),
						], fn($v) => $v !== '' && $v !== null);
						@endphp
						@php
						$prevNavHref = $showPrevNav ? route('events.index', array_merge($baseParams, ['date' => $prevDateParam])) : null;
						$nextNavHref = route('events.index', array_merge($baseParams, ['date' => $nextDateParam]));
						@endphp

						<div class="days-nav-row">
						@if($prevNavHref)
						<a href="{{ $prevNavHref }}" class="day-nav-arrow day-nav-arrow--prev no-highlight"
						title="{{ __('events.days_prev_title') }}" aria-label="{{ __('events.days_prev_title') }}">
							<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
						</a>
						@else
						<span class="day-nav-arrow day-nav-arrow--prev is-disabled" aria-hidden="true">
							<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg>
						</span>
						@endif
						<div class="days-strip" id="daysStrip">
						<div class="tabs mb-0">
                            {{-- Чипы дат --}}
                            @foreach($groupedByDate as $dateKey => $dayData)
                            @php
							$d       = $dayData['date'];
							$day     = (int)$d->format('j');
							$month   = (int)$d->format('n');
							$weekday = (int)$d->format('N');
							$labelDate = $day . ' ' . ($months[$month] ?? '');
							$dow = $daysOfWeek[$weekday] ?? '';
							$isWeekend = $weekday >= 6;
							$dayHasEvents = !empty($dayData['occurrences']);
							// Доп. кружки по типам мероприятий дня: тренировка / кемп / турнир
							$dayFormats = collect($dayData['occurrences'])->map(fn ($o) => (string) ($o->event?->format ?? ''))->unique()->all();
							$dayKindDots = [];
							if (array_intersect($dayFormats, ['training', 'training_game', 'training_pro_am'])) $dayKindDots['training'] = __('events.fmt_training');
							if (in_array('camp', $dayFormats, true)) $dayKindDots['camp'] = __('events.fmt_camp');
							if (in_array('tournament', $dayFormats, true)) $dayKindDots['tournament'] = __('events.fmt_tournament');
                            @endphp
                            <a href="javascript:void(0)" class="tab no-highlight day-chip {{ $isWeekend ? 'is-weekend' : '' }} {{ $loop->first ? 'active' : '' }}"
							data-date="{{ $dateKey }}"
							title="{{ $labelDate }}">
                                <div class="dc-dow">{{ $dow }}</div>
                                <div class="dc-date">{{ $day }}</div>
                                <span class="dc-dots" aria-hidden="true">
									<span class="dc-dot {{ $dayHasEvents ? '' : 'dc-dot--empty' }}"></span>
									@foreach($dayKindDots as $kindKey => $kindTitle)
									<span class="dc-dot dc-dot--{{ $kindKey }}" title="{{ $kindTitle }}"></span>
									@endforeach
								</span>
							</a>
                            @endforeach
                            <div class="tab-highlight"></div>
						</div>
						</div>

						<a href="{{ $nextNavHref }}" class="day-nav-arrow day-nav-arrow--next no-highlight"
						title="{{ __('events.days_next_title') }}" aria-label="{{ __('events.days_next_title') }}">
							<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
						</a>
						</div>{{-- /.days-nav-row --}}
					</div>
				</div>


				@include('events._upcoming_special', ['upcoming' => $upcomingSpecial ?? ['occurrences' => collect(), 'card' => []]])

				<div id="nearbyFeed" hidden></div>
				<div class="days-feed" id="daysFeed">
                    @foreach($groupedByDate as $dateKey => $dayData)
                    @php
                    $d       = $dayData['date'];
                    $weekday = (int)$d->format('N');
                    $isWeekend = $weekday >= 6;
                    $dow = $daysOfWeek[$weekday] ?? '';
                    $dateLabel = $d->locale(app()->getLocale())->translatedFormat('j F');
                    $isToday = $d->isSameDay($today);
                    $isTomorrow = $d->isSameDay((clone $today)->addDay());
                    $dayPrefix = $isToday ? __('events.day_header_today') : ($isTomorrow ? __('events.day_header_tomorrow') : null);
                    $dayHeaderLabel = ($dayPrefix ? $dayPrefix . ' · ' : '') . $dow . ', ' . $dateLabel;
                    @endphp
                    <section class="day-section" data-date="{{ $dateKey }}">
                        <h3 class="day-section-title {{ $isWeekend ? 'is-weekend' : '' }}">{{ $dayHeaderLabel }}</h3>
                        @if(empty($dayData['occurrences']))
                        <div class="ramka">
                            <div class="alert alert-info day-empty-plaque">
                                <div>{{ __('events.empty_list_day') }}</div>
                                <div class="f-13 text-muted mt-05">{{ __('events.empty_list_day_notify') }}</div>
                            </div>
                        </div>
                        @else
                        <div class="row mb-0">
                            @foreach ($dayData['occurrences'] as $occ)
							@include('events._card')
                            @endforeach
						</div>
						@endif
					</section>
                    @endforeach
				</div>

			</div>{{-- .tabs-content --}}
			
			@else
			<div class="ramka">
				<div class="alert alert-info">
					{{ __('events.empty_list') }}
				</div>
			</div>
			@endif
			
			{{-- JOIN MODAL (Fancybox inline) --}}
			<div id="joinModalContent" style="display:none; max-width: 56rem">
				<h2 id="jmTitle" class="title-h -mt-05">{{ __('events.join_title') }}</h2>
				<div id="jmMeta" class="mb-05"></div>
				<div id="jmAddr" class="mb-2"></div>
				<div id="jmError" class="alert alert-danger" style="display:none"></div>
				<div id="jmLoading" class="mb-1" style="display:none;">{{ __('events.join_loading') }}</div>
				<div id="jmPositions"></div>
				<div class="f-16 mt-2" id="jmHint">{{ __('events.join_after_choice') }}</div>
			</div>
			
			<form id="joinForm" method="POST" action="" style="display:none">
				@csrf
				<input type="hidden" name="position" id="joinPosition" value="">
			</form>

			@guest
			@include('auth._login_popup')
			@endguest

		</div>
		<x-slot name="script">
			<script src="/assets/fas.js"></script>
			<script>
				
				const positionNames = @json(__('events.positions'));
				
				const titleEl   = document.getElementById('jmTitle');
				const metaEl    = document.getElementById('jmMeta');
				const addrEl    = document.getElementById('jmAddr');
				const posWrap   = document.getElementById('jmPositions');
				const errBox    = document.getElementById('jmError');
				const loadingEl = document.getElementById('jmLoading');
				const joinForm  = document.getElementById('joinForm');
				const joinPos   = document.getElementById('joinPosition');
				
				function showError(message) {
					if (!errBox) return;
					errBox.textContent = message;
					errBox.style.display = '';
					var h = document.getElementById('jmHint'); if (h) h.style.display = 'none';   // при ошибке подсказка про выбор позиции не нужна
				}
				function clearError() {
					if (!errBox) return;
					errBox.textContent = '';
					errBox.style.display = 'none';
					var h = document.getElementById('jmHint'); if (h) h.style.display = '';
				}
				function setLoading(isLoading) {
					if (!loadingEl) return;
					loadingEl.style.display = isLoading ? '' : 'none';
				}
				
				function openJoinModal(payload) {
					clearError();
					setLoading(true);
					posWrap.innerHTML = '';
					titleEl.textContent = payload.title || @json(__('events.join_title'));
					metaEl.textContent  = [payload.date, payload.time, payload.tz ? '('+payload.tz+')' : ''].filter(Boolean).join(' ');
					addrEl.textContent  = payload.address || '';
                    
					jQuery.fancybox.open({
						src: '#joinModalContent',
						type: 'inline',
						opts: { hideScrollbar: false, touch: false, toolbar: false, smallBtn: true, animationEffect: 'zoom-in-out', transitionEffect: 'zoom-in-out', preventCaptionOverlap: false,}
					});
				}
				
				function renderPositions(occurrenceId, freePositions) {
					posWrap.innerHTML = '';
					setLoading(false);
					if (!Array.isArray(freePositions) || freePositions.length === 0) {
						showError(@json(__('events.join_no_free')));
						return;
					}
					freePositions.forEach(p => {
						const key   = p.key || p.role || '';
						const free  = p.free ?? 0;
						const label = positionNames[key] || key;
						const btn   = document.createElement('button');
						btn.type      = 'button';
						btn.className = 'd-flex between btn btn-primary w-100 mb-1';
						btn.innerHTML = label + '<span><span class="pl-1 pr-1 f-11">' + @json(__('events.join_free_label')) + '</span>' + free + '</span>';
						btn.addEventListener('click', () => {
							joinForm.action   = '/occurrences/' + occurrenceId + '/join';
							joinPos.value     = key;
							jQuery.fancybox.close();
							joinForm.submit();
						});
						posWrap.appendChild(btn);
					});
				}
				
				
				
				// Подросток на взрослом мероприятии (нужно одобрение организатора): кнопка отправки запроса.
				// Отправляет ту же форму записи — сервер создаёт запрос организатору и возвращает на страницу мероприятия с подтверждением.
				function renderMinorRequest(occurrenceId) {
					posWrap.innerHTML = '';
					const btn = document.createElement('button');
					btn.type      = 'button';
					btn.className = 'btn btn-primary';
					btn.textContent = @json(__('levelscheme.minor_send_request_btn'));
					btn.addEventListener('click', () => {
						btn.disabled = true;
						joinForm.action = '/occurrences/' + occurrenceId + '/join';
						joinPos.value   = '';
						jQuery.fancybox.close();
						joinForm.submit();
					});
					const wrap = document.createElement('div');
					wrap.style.cssText = 'text-align:center;margin-top:1rem';
					wrap.appendChild(btn);
					posWrap.appendChild(wrap);
				}

				async function fetchAvailability(occurrenceId) {
					try {
						const res  = await fetch('/occurrences/' + occurrenceId + '/availability', {
							headers: { 'Accept': 'application/json' },
							credentials: 'same-origin',
						});
						const data = await res.json();
						if (data && data.redirect_url) { window.location = data.redirect_url; return null; }
						if (!res.ok || data.ok === false) {
							showError((data && data.message) ? data.message : @json(__('events.join_load_error')));
							if (data && data.minor_gate === 'request_needed') renderMinorRequest(occurrenceId);
							return null;
						}
						return data;
                        } catch (e) {
						showError(@json(__('events.join_net_error')));
						return null;
					}
				}
				
				function bindJoinButtons(root) {
				(root || document).querySelectorAll('.js-open-join').forEach(btn => {
					if (btn.dataset.joinBound === '1') return;
					btn.dataset.joinBound = '1';
					btn.addEventListener('click', async () => {
						const occurrenceId = btn.dataset.occurrenceId;
						openJoinModal({
							title:   btn.dataset.title,
							date:    btn.dataset.date,
							time:    btn.dataset.time,
							tz:      btn.dataset.tz,
							address: btn.dataset.address,
						});
						const data = await fetchAvailability(occurrenceId);
						setLoading(false);
						if (!data) return;
						renderPositions(occurrenceId, data.free_positions || data.data?.free_positions || []);
					});
				});
				}
				bindJoinButtons(document);
				
				@include('events._partials.seatline_script')

				// ===== Отступ прилипания ленты дат от реальной высоты шапки =====
				// .mob-sticky имел top в rem (9.4rem/8.5rem на ≤480px), но в .is-app
				// высота шапки зависит от env(safe-area-inset-top) — разного на каждом
				// устройстве (notch/Dynamic Island/без выреза). Хардкод в rem был МЕНЬШЕ
				// реальной высоты шапки на телефонах с вырезом → прилипшая лента съезжала
				// ПОД шапку, верх чипов (день недели) обрезался. window.getFixedHeaderBottom()
				// (script.js) — единая утилита для этого расчёта, используется и здесь, и
				// десктопным поповером шапки (positionMenus в script.js) — раньше расчёт
				// был продублирован в двух местах.
				// КРИТИЧНО: этот блок должен выполняться РАНЬШЕ любого потенциально
				// рискованного кода ниже (лента дней/IntersectionObserver и т.п.) — весь
				// этот <script> выполняется последовательно как ОДИН блок, и необработанное
				// исключение в любом statement останавливает ВСЁ, что идёт после него в
				// этом же тэге (регресс 2026-08: IntersectionObserver без feature-detection
				// был объявлен раньше этого блока и в одном из билдов приложения ронял его
				// целиком — чипы дат уезжали под шапку, потому что этот код просто не
				// успевал выполниться). CSS top остаётся безопасным дефолтом, если что-то
				// в скрипте всё же упадёт.
				(function syncStickyOffset() {
					const mobSticky = document.querySelector('.events-page .mob-sticky');
					const headerEl = document.querySelector('.fix-header');
					if (!mobSticky || !headerEl) return;
					// В .is-app (Capacitor iOS/Android) top задаёт ЧИСТЫЙ CSS в style.css
					// (`.is-app .events-page .mob-sticky`, calc с env(safe-area-inset-top))
					// — env() браузер пересчитывает сам при каждом relayout, гонки в этой
					// части нет в принципе (в отличие от JS-снимка style.top, который не
					// обновляется сам, если WKWebView/Android WebView применит safe-area
					// асинхронно уже после первого apply()). Единственное, что здесь всё ещё
					// нужно от JS для .is-app — актуальная высота СОДЕРЖИМОГО шапки БЕЗ
					// safe-area (--fh-content-h: гармошка меню/шрифты/перенос текста) — это
					// уже настоящее изменение размера бокса, которое ResizeObserver ловит
					// корректно и без задержек. У .is-app своя модель шапки (top:0 +
					// padding-top:env(...), см. ".is-app .fix-header" в style.css) — safe-area
					// у неё «сидит» в padding-top, поэтому чтобы не учесть её дважды (один раз
					// в offsetHeight, второй раз явным env() в CSS-формуле чипов), вычитаем
					// текущий padding-top перед записью переменной.
					function apply() {
						mobSticky.style.top = window.getFixedHeaderBottom(12) + 'px';
						var safeTopPx = parseFloat(getComputedStyle(headerEl).paddingTop) || 0;
						document.documentElement.style.setProperty('--fh-content-h', (headerEl.offsetHeight - safeTopPx) + 'px');
					}
					apply();
					window.addEventListener('resize', apply);
					window.addEventListener('orientationchange', apply);
					window.addEventListener('load', apply);
					// Telegram WebApp SDK сообщает safe area АСИНХРОННО (viewportChanged/
					// safeAreaChanged), уже после первого рендера — обычный resize на это
					// не реагирует. voll-layout.blade.php диспатчит это кастомное событие
					// при каждом обновлении --tg-safe-area-inset-top.
					window.addEventListener('vp:header-resize', apply);
					// Догрузка шрифтов может незначительно сдвинуть высоту шапки уже
					// ПОСЛЕ 'load' (веб-шрифты часто ставятся в очередь, а не блокируют
					// load) — пересчитываем ещё раз, когда шрифты гарантированно готовы.
					if (document.fonts && document.fonts.ready) {
						document.fonts.ready.then(apply).catch(function(){});
					}
					// Возврат из фона (свёрнутое приложение/вкладка) — на некоторых
					// платформах safe-area/высота статус-бара пересчитывается заново
					// только в этот момент, не через resize.
					document.addEventListener('visibilitychange', function() {
						if (!document.hidden) apply();
					});
					// Самый надёжный триггер: ResizeObserver прямо на .fix-header —
					// ловит ЛЮБУЮ причину изменения её реальной высоты (safe-area,
					// сворачивание топбара, переносы текста и т.п.) одним общим
					// механизмом, без необходимости перечислять причины по отдельности.
					// apply() дешёвый (просто пишет style.top), дёргать его часто
					// безопасно. Поддержан WKWebView; на средах без ResizeObserver
					// (крайне маловероятно) остаются остальные обработчики выше.
					if ('ResizeObserver' in window) {
						new ResizeObserver(apply).observe(headerEl);
					}
				})();

				// ===== Сворачивание топбара при "прилипании" ленты дат =====
				// .mob-sticky прилипает к верху при скролле — в этот момент топбар
				// (фильтр/направление/фото/гео) внутри той же карточки сворачивается,
				// остаются видны только чипы дат. Проверяем через getBoundingClientRect
				// против реального top (теперь считается в syncStickyOffset выше, а не
				// хардкодится в rem) — так брейкпоинт не приходится дублировать в JS.
				(function initStickyCollapse() {
					const mobSticky = document.querySelector('.events-page .mob-sticky');
					const ramka = document.querySelector('.event-dates-ramka');
					if (!mobSticky || !ramka) return;

					let ticking = false;
					function checkStuck() {
						ticking = false;
						const stickyTop = parseFloat(getComputedStyle(mobSticky).top) || 0;
						const rectTop = mobSticky.getBoundingClientRect().top;
						ramka.classList.toggle('is-scrolled', rectTop <= stickyTop + 1);
					}
					window.addEventListener('scroll', function() {
						if (ticking) return;
						ticking = true;
						requestAnimationFrame(checkStuck);
					}, { passive: true });
					checkStuck();
				})();

				// ===== Лента дней: чипы ↔ скролл (двусторонняя связь) =====
				// Клик по чипу — плавный скролл к разделу дня, с учётом реальной
				// высоты липкой ленты дат (.mob-sticky), измеренной getBoundingClientRect
				// (тот же приём, что и в syncStickyOffset выше) — без этого раздел дня
				// уезжал бы ПОД шапку/ленту. Обратная связь (скролл → активный чип) —
				// через IntersectionObserver, с явной проверкой поддержки (как и
				// lazyMaps в script.js) — не все WebView-сборки приложения его
				// поддерживают одинаково надёжно, а необработанное исключение здесь
				// остановило бы остальной код в этом <script>-теге. Весь блок в
				// try/catch — тоже профилактика от каскадного отказа: критичный
				// layout-код (syncStickyOffset/initStickyCollapse) уже отработал ВЫШЕ,
				// но countdown/toggle-фото/поп-ап фильтров идут ПОСЛЕ этого блока и не
				// должны от него зависеть.
				try {
					// Единая точка правды для "где заканчивается прилипший верх страницы"
					// (шапка сайта + топбар фильтров + лента чипов дат, весь .mob-sticky,
					// НЕ только .fix-header — они разной высоты!). Используется и при
					// скролле к разделу дня (scrollToDaySection), и при определении
					// активного дня по скроллу (recomputeActiveDay) — нашли на реальном
					// баге (2026-08), что использование ДВУХ РАЗНЫХ границ (одна через
					// .mob-sticky.bottom, другая по ошибке через window.getFixedHeaderBottom()
					// — это высота ТОЛЬКО шапки сайта, без топбара/чипов) давало
					// систематическое смещение активного дня "на один" относительно
					// реальной прокрученной позиции.
					function stickyBottom() {
						const stickyBar = document.querySelector('.events-page .mob-sticky');
						return stickyBar ? stickyBar.getBoundingClientRect().bottom : 0;
					}

					// Явный клик по чипу — приоритетнее фоновой эвристики IntersectionObserver
					// на короткое окно после клика. Нашли на реальном баге (2026-08): IO
					// продолжает срабатывать ещё ~200мс ПОСЛЕ финальной scrollend-коррекции
					// (микро-сдвиг в несколько px из-за сворачивания/разворачивания топбара
					// у самого начала ленты — там порог is-scrolled особенно чувствителен),
					// и это позднее срабатывание иногда переопределяло только что
					// зафиксированный явным кликом активный день обратно на соседний.
					// Пользователь явно выбрал день тапом — эвристика скролла не должна его
					// перебивать, пока он ещё не начал скроллить сам.
					let suppressObserverUntil = 0;

					// Плавный скролл окна на rAF. getTop() вызывается КАЖДЫЙ кадр (живая цель).
					// Новый вызов отменяет предыдущую анимацию; касание/колесо пользователя — тоже.
					let scrollAnim = null;
					function animateScrollTo(getTop, onDone, onFinish) {
						if (scrollAnim) scrollAnim.cancel();
						const html = document.documentElement;
						const prevSB = html.style.scrollBehavior;
						html.style.scrollBehavior = 'auto'; // иначе CSS smooth «сгладит» каждый кадр
						const startY = window.pageYOffset;
						const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
						const dist = Math.abs(getTop() - startY);
						const duration = reduce ? 0 : Math.min(700, 220 + dist * 0.2);
						const t0 = performance.now();
						let raf = 0, ended = false;
						function end(completed) {
							if (ended) return;
							ended = true;
							cancelAnimationFrame(raf);
							window.removeEventListener('touchstart', onUser, true);
							window.removeEventListener('wheel', onUser, true);
							html.style.scrollBehavior = prevSB;
							scrollAnim = null;
							if (onFinish) onFinish();
							if (completed && onDone) onDone();
						}
						function onUser() { end(false); }
						window.addEventListener('touchstart', onUser, { capture: true, passive: true });
						window.addEventListener('wheel', onUser, { capture: true, passive: true });
						scrollAnim = { cancel: () => end(false) };
						function frame(now) {
							const p = duration > 0 ? Math.min(1, (now - t0) / duration) : 1;
							const e = p < 0.5 ? 4 * p * p * p : 1 - Math.pow(-2 * p + 2, 3) / 2;
							const target = getTop();
							window.scrollTo(0, p >= 1 ? target : startY + (target - startY) * e);
							if (p >= 1) { end(true); return; }
							raf = requestAnimationFrame(frame);
						}
						raf = requestAnimationFrame(frame);
					}

					function scrollToDaySection(dateKey) {
						const target = document.querySelector('.day-section[data-date="' + dateKey + '"]');
						if (!target) return;
						suppressObserverUntil = performance.now() + 10000; // снимается по окончании анимации

						function alignedTop() {
							return Math.max(0, target.getBoundingClientRect().top + window.pageYOffset - stickyBottom() - 12);
						}


						// Топбар дат (фильтр/направление/фото/гео) сворачивается/разворачивается
						// при пересечении порога "прилипания" (is-scrolled) — если скролл
						// проходит через этот порог, высота .mob-sticky меняется ПРЯМО ВО ВРЕМЯ
						// анимации, и разовый расчёт до старта промахивается. РАНЬШЕ здесь была
						// доводка через фиксированный setTimeout(450) — не подошло: реальная
						// длительность smooth-скролла зависит от дистанции и может занимать
						// больше секунды на длинных прокрутках (замерено), поэтому таймаут либо
						// стрелял раньше окончания анимации (WebKit может игнорировать/откладывать
						// scrollTo, вызванный ПОКА идёт другая smooth-анимация — итоговая позиция
						// оставалась по старому, неверному расчёту), либо позже необходимого.
						// Теперь ждём РЕАЛЬНОГО завершения скролла: нативное событие 'scrollend'
						// (Chrome/Safari 16.4+), либо RAF-поллинг "scrollY не меняется N кадров
						// подряд" как фоллбэк — и только тогда одна корректирующая доводка по
						// уже осевшей (после сворачивания/разворачивания топбара) высоте.
						// После окончания скролла ЯВНО фиксируем активный чип на dateKey —
						// не полагаемся только на IntersectionObserver. Нашли на реальном
						// баге (2026-08): IO закономерно перехватывает ПРОМЕЖУТОЧНЫЙ день во
						// время самой анимации (пролетая мимо него), а после финальной
						// доводки в несколько px (недостаточно для нового пересечения) НЕ
						// перевычисляется заново — активным навсегда "застревал" день,
						// увиденный мельком в процессе скролла, а не тот, что реально выбрал
						// пользователь.
						function finalizeActiveChip() {
							setActiveChip(dateKey, { centerChip: true, updateUrl: true });
							// IntersectionObserver — асинхронный (колбэк всегда в отдельной
							// задаче/микротаске) и может сработать ЧУТЬ ПОЗЖЕ этого вызова,
							// перезаписав активный чип обратно на промежуточный — особенно
							// заметно на коротких скроллах между соседними днями (анимация
							// почти мгновенная, гонка более вероятна). Повторное подтверждение
							// на следующем кадре гарантированно побеждает такую гонку.
							requestAnimationFrame(() => setActiveChip(dateKey, { centerChip: true, updateUrl: true }));
						}

						// Скролл анимируем САМИ (rAF), а не нативным smooth + 'scrollend'.
						// Найдено на реальном баге (2026-10, iOS 26 Safari): после 2-3 тапов по
						// чипам Safari молча игнорировал scrollTo({behavior:'smooth'}) (чип
						// подсвечивался, страница не двигалась) — у html стоит CSS
						// scroll-behavior:smooth, и незавершённая/прерванная нативная анимация
						// блокирует следующие. Своя анимация не зависит ни от этого, ни от
						// поддержки 'scrollend', и каждый кадр пересчитывает цель (высота
						// липкой ленты меняется прямо во время скролла).
						animateScrollTo(alignedTop, finalizeActiveChip, () => {
							suppressObserverUntil = performance.now() + 300;
						});
					}

					// Центрирует чип в горизонтальной ленте вручную через scrollLeft — НЕ
					// через chip.scrollIntoView(). Найдено на реальном баге (2026-08):
					// scrollIntoView({inline:'center'}) официально скроллит только СВОЙ
					// ближайший scroll-контейнер по нужной оси, но реализация в части
					// движков (в т.ч. воспроизведено в headless Chromium через
					// IntersectionObserver, вызывающий эту функцию ПРЯМО ВО ВРЕМЯ вертикальной
					// smooth-анимации скролла страницы) может задеть и вертикальный скролл
					// СТРАНИЦЫ как побочный эффект — из-за этого тап по чипу иногда уводил
					// страницу на сотни-тысячи px мимо цели (особенно при скролле вверх).
					// Прямая работа с scrollLeft полностью исключает любое влияние на
					// вертикальный скролл — эта функция гарантированно трогает только ленту.
					function centerChipInStrip(chip) {
						const strip = document.getElementById('daysStrip');
						if (!strip || !chip) return;
						const stripRect = strip.getBoundingClientRect();
						const chipRect = chip.getBoundingClientRect();
						const delta = (chipRect.left + chipRect.right) / 2 - (stripRect.left + stripRect.right) / 2;
						strip.scrollLeft += delta;
					}

					function setActiveChip(dateKey, options) {
						options = options || {};
						document.querySelectorAll('.day-chip[data-date]').forEach(c => {
							c.classList.toggle('active', c.dataset.date === dateKey);
						});
						if (options.centerChip) {
							const chip = document.querySelector('.day-chip[data-date="' + dateKey + '"]');
							if (chip) centerChipInStrip(chip);
						}
						if (options.updateUrl && window.history && window.history.replaceState) {
							// Safari бросает SecurityError при >100 вызовов replaceState за 30 с
							try {
								const url = new URL(window.location.href);
								url.searchParams.set('date', dateKey);
								window.history.replaceState(null, '', url.toString());
							} catch (e) { }
						}
					}

					document.querySelectorAll('.day-chip[data-date]').forEach(chip => {
						chip.addEventListener('click', () => {
							if (document.body.classList.contains('nearby-mode')) return; // режим радара: пилюли фильтруют список «рядом» (events-nearby.js)
							setActiveChip(chip.dataset.date, { centerChip: true, updateUrl: true });
							scrollToDaySection(chip.dataset.date);
						});
					});

					if ('IntersectionObserver' in window) {
						const sections = Array.from(document.querySelectorAll('.day-section[data-date]'));
						if (sections.length) {
							// Нашли на реальном баге (2026-08): IntersectionObserver присылает в
							// entries ТОЛЬКО элементы, чьё пересечение ИЗМЕНИЛОСЬ с прошлого
							// вызова, а не полный снимок всех видимых секций — выбор "активной"
							// ТОЛЬКО среди entries этого конкретного batch (и даже среди всех
							// currently-intersecting, если секция физически высокая и её top
							// давно ушёл далеко за экран, а bottom ещё в зоне) регулярно давал
							// не тот день, особенно при скролле вверх. Надёжный паттерн —
							// IntersectionObserver ТОЛЬКО как триггер "что-то изменилось,
							// пересчитай", а сам выбор активного дня — прямой запрос
							// getBoundingClientRect() ПО ВСЕМ секциям заново при каждом
							// срабатывании: "последняя секция, чей заголовок уже пересёк
							// границу под шапкой" (максимальный top среди top ≤ границы).
							function recomputeActiveDay() {
								if (performance.now() < suppressObserverUntil) return;
								if (document.body.classList.contains('nearby-mode')) return;
								// stickyBottom()+12 — ТА ЖЕ граница и тот же запас, что и в
								// alignedTop() при скролле к разделу (иначе систематическое
								// смещение активного дня "на один", см. комментарий выше про
								// stickyBottom()).
								const boundary = stickyBottom() + 12;
								let bestDate = null;
								let bestTop = -Infinity;
								sections.forEach(s => {
									const top = s.getBoundingClientRect().top;
									if (top <= boundary + 1 && top > bestTop) {
										bestTop = top;
										bestDate = s.dataset.date;
									}
								});
								if (!bestDate) bestDate = sections[0].dataset.date;
								setActiveChip(bestDate, { centerChip: true, updateUrl: true });
							}

							const stickyBar = document.querySelector('.events-page .mob-sticky');
							const stickyH = stickyBar ? stickyBar.getBoundingClientRect().height : 100;
							const observer = new IntersectionObserver(recomputeActiveDay, {
								root: null,
								rootMargin: '-' + Math.ceil(stickyH + 20) + 'px 0px -70% 0px',
								threshold: 0,
							});

							sections.forEach(s => observer.observe(s));
						}
					}
				} catch (e) {
					console.error('events day-feed scroll sync error', e);
				}

				// ===== Countdown =====
				function pad2(n) { n = Math.max(0, n|0); return (n < 10 ? '0' : '') + n; }
				function tickCountdown(el) {
					var iso = el.getAttribute('data-target-utc');
					if (!iso) return;
					var target = Date.parse(iso);
					if (isNaN(target)) return;
					var diff = target - Date.now();
					if (diff <= 0) { el.textContent = @json(__('events.countdown_open')); return; }
					var totalMin = Math.floor(diff / 60000);
					var days = Math.floor(totalMin / (60*24));
					var minsLeft = totalMin - days*60*24;
					var hh = Math.floor(minsLeft / 60);
					var mm = minsLeft - hh*60;
					var ddEl = el.querySelector('[data-dd]');
					var hhmmEl = el.querySelector('[data-hhmm]');
					if (ddEl) ddEl.textContent = String(days);
					if (hhmmEl) hhmmEl.textContent = pad2(hh) + ':' + pad2(mm);
				}
				function tickAllCountdowns() {
					document.querySelectorAll('[data-countdown]').forEach(tickCountdown);
				}
				tickAllCountdowns();
				setInterval(tickAllCountdowns, 30000);
				
				// ===== Toggle ALL photos =====
				var _allHidden = JSON.parse(localStorage.getItem('eventImgHidden') || '{}').hidden || false;
				
				function applyImgState(hidden) {
					document.querySelectorAll('.card-img-top img').forEach(function(img) {
						if (hidden) {
							// Скрываем
							img.style.display = 'none';
							} else {
							// Показываем и подменяем data-src на src
							img.style.display = '';
							
							// Если есть атрибут data-src, переносим его значение в src
							if (img.hasAttribute('data-src')) {
								var dataSrcValue = img.getAttribute('data-src');
								img.setAttribute('src', dataSrcValue);
								// Опционально: удаляем data-src, чтобы не делать это повторно
								img.removeAttribute('data-src');
							}
						}
					});
					
					var btn = document.getElementById('btn-toggle-all-imgs');
					if (btn) {
						btn.classList.toggle('is-active', hidden);
						var label = hidden ? @json(__('events.btn_show_photos')) : @json(__('events.btn_hide_photos'));
						btn.setAttribute('title', label);
						btn.setAttribute('aria-label', label);
					}
					localStorage.setItem('eventImgHidden', JSON.stringify({ hidden: hidden }));
					_allHidden = hidden;
				}
				
				// применяем сохранённое состояние при загрузке
				if (_allHidden) {
					applyImgState(true);
					} else {
					// если не скрыты, заменяем data-src на src
					document.querySelectorAll('.card-img-top img').forEach(function(img) {
						if (img.hasAttribute('data-src')) {
							img.src = img.getAttribute('data-src');
						}
					});
				}
				
				window.toggleAllImgs = function(btn) {
					applyImgState(!_allHidden);
				};

				// Единая инициализация карточек, вставленных в страницу после загрузки (радар «Игры рядом», events-nearby.js):
				// иконки колонок, фото (с учётом «Скрыть все фото»), места, кнопки записи, обратный отсчёт, галерея.
				window.initEventCards = function(root) {
					root = root || document;
					if (typeof initIcons === 'function') initIcons();   // lib.js: SVG в .icon-calendar/level/men
					root.querySelectorAll('.card-img-top img').forEach(function(img) {
						if (_allHidden) { img.style.display = 'none'; return; }
						if (img.hasAttribute('data-src')) { img.src = img.getAttribute('data-src'); img.removeAttribute('data-src'); }
					});
					root.querySelectorAll('[data-countdown]').forEach(tickCountdown);
					bindJoinButtons(root);
					initSeatLines(root);
					watchEventStart();
					if (window.initCardGalleries) window.initCardGalleries(root);
				};

				// ===== Поп-ап "Фильтры" (тип/уровень/локация) =====
				var btnPinOpenFilters = document.getElementById('btnPinOpenFilters');
				if (btnPinOpenFilters) {
					btnPinOpenFilters.addEventListener('click', function() {
						var b = document.getElementById('btnOpenFilters');
						if (b) b.click();
					});
				}
				var btnOpenFilters = document.getElementById('btnOpenFilters');
				if (btnOpenFilters) {
					btnOpenFilters.addEventListener('click', function() {
						jQuery.fancybox.open({
							src: '#eventsFilterModal',
							type: 'inline',
							opts: { hideScrollbar: false, touch: false, toolbar: false, smallBtn: true, animationEffect: 'zoom-in-out', transitionEffect: 'zoom-in-out', baseClass: 'events-filter-fancybox' }
						});
					});
				}
			</script>
			<script>
				window.NEARBY_CFG = {
					url: @json(route('events.nearby')),
					t: @json(['loading' => __('events.nearby_loading'), 'denied' => __('events.nearby_denied'), 'error' => __('events.nearby_error')])
				};
			</script>
			<script src="@asset_v('js/events-nearby.js')" defer></script>
		</x-slot>
		
		
	</x-voll-layout>
