{{-- resources/views/profile/dashboard.blade.php — /profile: «Профиль игрока» (дашборд) --}}
@php
	$cal = $d['calendar'];
	$calHasEvents = collect($cal)->contains(fn ($day) => !empty($day['items']));
	$ratingsAny = $d['ratings']['classic'] || $d['ratings']['beach'];
	$dirNames = ['classic' => __('dashboard.dir_classic'), 'beach' => __('dashboard.dir_beach')];
@endphp
<x-voll-layout body_class="profile-page">
	<x-slot name="title">{{ __('dashboard.title') }}</x-slot>
	<x-slot name="description">{{ __('dashboard.hero_sub') }}</x-slot>
	<x-slot name="canonical">{{ route('profile.dashboard') }}</x-slot>
	<x-slot name="breadcrumbs">
		<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
			<a href="{{ route('profile.dashboard') }}" itemprop="item"><span itemprop="name">{{ __('profile.menu_my_profile') }}</span></a>
			<meta itemprop="position" content="2">
		</li>
	</x-slot>
	<x-slot name="h1">{{ __('dashboard.title') }}</x-slot>
	<x-slot name="t_description">{{ __('dashboard.hero_sub') }}</x-slot>

	<div class="container">
		<div class="row">
			<div class="col-lg-4 col-xl-3 order-2 d-none d-lg-block">
				<div class="sticky"><div class="card-ramka">
					@include('profile._menu', ['menuUser' => $user, 'activeMenu' => 'dashboard'])
				</div></div>
			</div>
			<div class="col-lg-8 col-xl-9 order-1">

				{{-- 1. Шапка --}}
				<div class="ramka pdash-head">
					<img src="{{ $user->profile_photo_url }}" alt="" class="pdash-ava">
					<div class="pdash-who">
						<div class="pdash-name">{{ trim(($user->last_name ?? '') . ' ' . ($user->first_name ?? '')) ?: $user->name }}</div>
						@include('profile._person_meta', ['u' => $user])
					</div>
					<div class="pdash-icons">
						<a class="pdash-ibtn" href="{{ route('profile.complete') }}" aria-label="{{ __('dashboard.edit_profile') }}" title="{{ __('dashboard.edit_profile') }}"><x-ico name="pencil" /></a>
						<a class="pdash-ibtn" href="{{ route('users.show', $user->id) }}" aria-label="{{ __('dashboard.public_profile') }}" title="{{ __('dashboard.public_profile') }}"><x-ico name="eye" /></a>
					</div>
				</div>

				{{-- Подсказка «Подключите MAX или Telegram» (только без подключённого канала) --}}
				@include('notify.card')

				{{-- 2. Рейтинг --}}
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="ball" size="1.2em" /> {{ __('dashboard.my_rating') }} <x-rating-info-button /></h2>
					<div class="pdash-rgrid">
						@foreach(['classic', 'beach'] as $dk)
							@php $r = $d['ratings'][$dk]; @endphp
							<div class="pdash-rcard">
								@if($r)
									<button type="button" class="pdash-stretch js-pdash-chart" data-url="{{ route('profile.rating.chart', ['dir' => $dk]) }}" aria-label="{{ __('dashboard.rating_history') }}"></button>
									<div class="pdash-rtop">
										<span class="pdash-dir"><x-ico :name="$dk === 'beach' ? 'beach' : 'ball'" size="1.3em" /> {{ $dirNames[$dk] }}</span>
										<span class="pdash-rval">
											<x-rating-badge :confirmed="$r['confirmed']" :at="$r['confirmed_at']" />
											<x-info-tip :text="$r['hint']"><span class="pdash-rnumber level-{{ $r['level'] }}" style="color: {{ $r['color'] }}">{{ $r['num'] }}@if($r['pending']) <svg class="lvlpill-pend" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>@endif</span></x-info-tip>
											<x-rating-delta :user-id="$user->id" :dir="$dk" />
										</span>
									</div>
									<div class="pdash-rrow"><span class="levelmark lvlpill pdash-pill level-{{ $r['level'] }}" style="{{ level_pill_style($r['level'], null) }}">{{ $r['name'] }}</span></div>
									@if($r['next'] && $r['left'] !== null)
										<div class="pdash-bar level-{{ $r['level'] }}" style="--pd-c: {{ $r['color'] }}"><span style="width: {{ (int) $r['pct'] }}%"></span></div>
										<div class="pdash-bar-cap">{{ __('dashboard.to_next', ['level' => $r['next'], 'left' => $r['left']]) }}</div>
									@endif
									@if(!$r['confirmed'])
										<x-rating-confirm-help />
									@endif
								@else
									<div class="pdash-rtop"><span class="pdash-dir"><x-ico :name="$dk === 'beach' ? 'beach' : 'ball'" size="1.3em" /> {{ $dirNames[$dk] }}</span></div>
									<div class="pdash-rnone">{{ __('dashboard.level_none') }}</div>
									<a class="btn btn-small" href="{{ route('profile.complete') }}#levels-{{ $dk }}">{{ __('dashboard.level_set') }}</a>
								@endif
							</div>
						@endforeach
					</div>
				</div>

				{{-- 3. Приглашения и запросы (пусто — блока нет) --}}
				@if($d['invites']->isNotEmpty())
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="users" size="1.2em" /> {{ __('dashboard.invites') }} <span class="pdash-badge">{{ $d['invites']->count() }}</span></h2>
					<div class="pdash-inv">
						@foreach($d['invites'] as $inv)
							<div class="pdash-inv-row">
								<div>
									<b>{{ $inv['title'] }}</b>
									<div class="f-13">@if($inv['event'])<a href="{{ $inv['event'] }}">{{ $inv['sub'] }}</a>@else<span class="text-muted">{{ $inv['sub'] }}</span>@endif</div>
									@if($inv['view'])<div class="f-13"><a href="{{ $inv['view'] }}">{{ __('dashboard.inv_open_team') }}</a></div>@endif
								</div>
								<div class="pdash-inv-act">
									<form method="POST" action="{{ $inv['accept'] }}" class="pdash-act-form">@csrf<button type="submit" class="btn btn-small">{{ $inv['accept_label'] ?? __('dashboard.inv_accept') }}</button></form>
									@if($inv['kind'] !== 'sub' || !empty($inv['decline']))
										<form method="POST" action="{{ $inv['decline'] }}" class="pdash-act-form">@csrf<button type="submit" class="btn btn-secondary btn-small">{{ __('dashboard.inv_decline') }}</button></form>
									@endif
								</div>
							</div>
						@endforeach
					</div>
				</div>
				@endif

				{{-- 4. Календарь на 7 дней --}}
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="calendar" size="1.2em" /> {{ __('dashboard.calendar') }}</h2>
					@if($calHasEvents)
						<div class="pdash-cal">
							@foreach($cal as $day)
								<div class="pdash-day {{ $day['today'] ? 'is-today' : '' }} {{ empty($day['items']) ? 'is-empty' : '' }}">
									<div class="pdash-day-h"><b>{{ __('dashboard.weekdays')[$day['date']->dayOfWeekIso - 1] }}</b> {{ $day['date']->format('j') }}</div>
									<div>
										@forelse($day['items'] as $it)
											<a href="{{ $it['url'] }}" class="pdash-ev"><span class="pdash-ev-t">{{ $it['time'] }}</span>{{ $it['title'] }}</a>
										@empty
											<span class="pdash-free">—</span>
										@endforelse
									</div>
								</div>
							@endforeach
						</div>
					@else
						<p class="pdash-all-empty">{{ __('dashboard.cal_empty') }}</p>
						<a class="btn btn-small" href="{{ route('events.index') }}">{{ __('dashboard.cal_find') }}</a>
					@endif
				</div>

				{{-- 5. Плитки (только существующие у игрока) --}}
				@if(!empty($d['tiles']))
				<div class="ramka">
					<div class="pdash-tiles">
						@foreach($d['tiles'] as $t)
							<a href="{{ $t['url'] }}" class="pdash-tile"><span class="pdash-tile-i"><x-ico :name="$t['icon']" /></span><span class="pdash-tile-t">{{ $t['title'] }}</span><span class="pdash-tile-s">{{ $t['sub'] }}</span></a>
						@endforeach
					</div>
				</div>
				@endif

				{{-- 5б. Команды, школы, тренер, Premium (переехали из настроек) --}}
				@include('profile._game_blocks')

				{{-- 6. Организатору --}}
				@if($d['organizer'])
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="clipboard-check" size="1.2em" /> {{ __('dashboard.org_title') }}</h2>
					<div class="pdash-tiles">
						@foreach($d['organizer']['tiles'] as $t)
							<a href="{{ $t['url'] }}" class="pdash-tile"><span class="pdash-tile-i"><x-ico :name="$t['icon']" /></span><span class="pdash-tile-t">{{ $t['title'] }}@if(!empty($t['badge'])) <span class="pdash-badge">{{ $t['badge'] }}</span>@endif</span><span class="pdash-tile-s">{{ $t['sub'] }}</span></a>
						@endforeach
					</div>
				</div>
				@endif

			</div>
		</div>
	</div>
	<x-slot name="script">
		<script src="/assets/fas.js"></script>
		@include('profile._chart_js')
		<script>
		(function () {
			var busy = false, chart = null;
			var errText = @json(__('dashboard.chart_error'));

			$(document).on('click', '.js-pdash-chart', function () {
				if (busy) return;
				busy = true;
				fetch(this.getAttribute('data-url'), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
					.then(function (r) { if (!r.ok) throw new Error('http'); return r.json(); })
					.then(function (res) {
						busy = false;
						jQuery.fancybox.open({
							src: '<div class="pdash-chart-modal">' + res.html + '</div>',
							type: 'html',
							opts: {
								hideScrollbar: false, touch: false, toolbar: false, smallBtn: true, autoFocus: false,
								animationEffect: 'zoom-in-out', transitionEffect: 'zoom-in-out',
								baseClass: 'level-info-fancybox pdash-chart-fancybox',
								afterShow: function () { if (res.chart.games > 0) window.PdashChart.show(res.chart, document.getElementById('pdash-chart-canvas'), function (c) { chart = c; }); },
								afterClose: function () { if (chart) { chart.destroy(); chart = null; } }
							}
						});
					})
					.catch(function () { busy = false; if (window.salert) { window.salert(errText); } else { alert(errText); } });
			});
		})();
		</script>
	</x-slot>
</x-voll-layout>
