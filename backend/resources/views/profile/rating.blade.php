{{-- resources/views/profile/rating.blade.php — /profile/rating: история рейтинга (график с рабочей зоной оси Y, лента, «Как поднять рейтинг») --}}
@php
	$dirNames = ['classic' => __('dashboard.dir_classic'), 'beach' => __('dashboard.dir_beach')];
	$hasBoth = $cards['classic'] && $cards['beach'];
	$showChart = $data && count($data['points']) >= 2;
	$__num = $card ? (($data['provisional'] && !str_starts_with($card['num'], '≈')) ? '≈' . $card['num'] : $card['num']) : null;
@endphp
<x-voll-layout body_class="profile-page">
	<x-slot name="title">{{ __('dashboard.rating_page_title') }}</x-slot>
	<x-slot name="description">{{ __('dashboard.rating_page_sub') }}</x-slot>
	<x-slot name="canonical">{{ route('profile.rating') }}</x-slot>
	<x-slot name="breadcrumbs">
		<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
			<a href="{{ route('profile.dashboard') }}" itemprop="item"><span itemprop="name">{{ __('profile.menu_my_profile') }}</span></a>
			<meta itemprop="position" content="2">
		</li>
		<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
			<a href="{{ route('profile.rating') }}" itemprop="item"><span itemprop="name">{{ __('dashboard.rating_page_title') }}</span></a>
			<meta itemprop="position" content="3">
		</li>
	</x-slot>
	<x-slot name="h1">{{ __('dashboard.rating_page_title') }}</x-slot>
	<x-slot name="t_description">{{ __('dashboard.rating_page_sub') }}</x-slot>

	<div class="container">
		<div class="row">
			<div class="col-lg-4 col-xl-3 order-2 d-none d-lg-block">
				<div class="sticky"><div class="card-ramka">
					@include('profile._menu', ['menuUser' => $user, 'activeMenu' => 'dashboard'])
				</div></div>
			</div>
			<div class="col-lg-8 col-xl-9 order-1">

				{{-- Шапка: направление, число, итог, уровень --}}
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="ball" size="1.2em" /> {{ __('dashboard.my_rating') }} <x-rating-info-button /></h2>
					@if($hasBoth)
						<div class="pdash-tabs">
							@foreach(['classic', 'beach'] as $dk)
								<a href="{{ route('profile.rating', ['dir' => $dk]) }}" class="pdash-tab {{ $dir === $dk ? 'is-active' : '' }}" @if($dir === $dk) aria-current="page" @endif>{{ $dirNames[$dk] }}</a>
							@endforeach
						</div>
					@endif
					@if($card)
						<div class="pdash-chart-cur">
							<div class="pdash-chart-line">
								<x-rating-badge :confirmed="$card['confirmed']" :at="$card['confirmed_at']" /><span class="pdash-rnumber level-{{ $card['level'] }}" style="color: {{ $card['color'] }}">{{ $__num }}</span>
								@if($data['games'] > 0 && !empty($data['delta']))
									<span class="pdash-chart-delta {{ $data['delta']['up'] ? 'is-up' : 'is-down' }}" tabindex="0" role="note" title="{{ __('dashboard.chart_delta_tip') }}" data-tip="{{ __('dashboard.chart_delta_tip') }}">{{ $data['delta']['text'] }}</span>
								@endif
							</div>
							<span class="levelmark lvlpill pdash-pill level-{{ $card['level'] }}" style="{{ level_pill_style($card['level'], null) }}">{{ $card['name'] }}</span>
						</div>
						@if($data['provisional'])<p class="pdash-chart-note">{{ __('dashboard.chart_provisional') }}</p>@endif
					@else
						<div class="pdash-rnone">{{ __('dashboard.level_none') }}</div>
						<a class="btn btn-small" href="{{ route('profile.complete') }}#levels-{{ $dir }}">{{ __('dashboard.level_set') }}</a>
					@endif
				</div>

				@if($card)
					{{-- График: кусочно-линейная ось Y (рабочая зона по данным игрока + сжатые полоски остальных уровней) --}}
					<div class="ramka">
						<h2 class="-mt-05">{{ __('dashboard.rating_chart_h') }}</h2>
						@if($showChart)
							<div class="pdash-chart-wrap pdash-chart-wrap--page"><canvas id="pdash-chart-canvas" aria-label="{{ __('dashboard.chart_title') }}"></canvas></div>
						@else
							<p class="pdash-chart-empty">{{ __('dashboard.chart_empty') }}</p>
						@endif
					</div>

					{{-- Лента изменений --}}
					<div class="ramka">
						<h2 class="-mt-05">{{ __('dashboard.tl_title') }}</h2>
						@if(count($timeline))
							<ul class="pdash-tl">
								@foreach($timeline as $row)
									<li class="pdash-tl-row is-{{ $row['kind'] }}"@if($loop->iteration > 3) data-tl-more hidden @endif>
										<span class="pdash-tl-date">{{ $row['date'] }}</span>
										<span class="pdash-tl-main">
											@if(!empty($row['url']))<a href="{{ $row['url'] }}"><b>{{ $row['title'] }}</b></a>@else<b>{{ $row['title'] }}</b>@endif
											@if($row['sub'])<span class="pdash-tl-sub">{{ $row['sub'] }}</span>@endif
										</span>
										@if($row['delta'])<span class="pdash-tl-delta {{ $row['up'] ? 'is-up' : 'is-down' }}">{{ $row['delta'] }}</span>@endif
									</li>
								@endforeach
							</ul>
							@if(count($timeline) > 3)
								<div class="pdash-tl-toggle">
									<button type="button" class="pdash-tl-link" id="pdash-tl-toggle" aria-expanded="false"
										data-all="{{ __('dashboard.tl_show_all', ['n' => count($timeline)]) }}" data-less="{{ __('dashboard.tl_collapse') }}">{{ __('dashboard.tl_show_all', ['n' => count($timeline)]) }}</button>
								</div>
							@endif
						@else
							<p class="pdash-chart-empty">{{ __('dashboard.tl_empty') }}</p>
						@endif
					</div>

					{{-- Как поднять рейтинг --}}
					<div class="ramka">
						<h2 class="-mt-05">{{ __('dashboard.raise_title') }}</h2>
						<p>{{ __('dashboard.raise_text') }}</p>
						@foreach(['tournaments' => 'raise_tournaments', 'games' => 'raise_games'] as $k => $lk)
							@if(!empty($raise[$k]))
								<h3 class="pdash-raise-h">{{ __('dashboard.' . $lk) }}</h3>
								<div class="pdash-chart-nearby">
									@foreach($raise[$k] as $n)
										<a href="{{ $n['url'] }}" class="pdash-chart-ev"><span>{{ $n['title'] }}</span> <small>{{ $n['when'] }}</small></a>
									@endforeach
								</div>
							@endif
						@endforeach
						@if(empty($raise['tournaments']) && empty($raise['games']))
							<p class="pdash-chart-empty">{{ __('dashboard.raise_none') }}</p>
						@endif
						<div class="pdash-chart-foot is-empty">
							<a class="btn btn-small" href="{{ route('events.index', ['format' => 'tournament', 'direction' => $dir]) }}">{{ __('dashboard.raise_all_t') }}</a>
							<a class="btn btn-small btn-outline" href="{{ route('events.index', ['direction' => $dir]) }}">{{ __('dashboard.raise_all_g') }}</a>
						</div>
					</div>
				@endif

				<p><a href="{{ route('profile.dashboard') }}">{{ __('dashboard.rating_back') }}</a></p>
			</div>
		</div>
	</div>
	<x-slot name="script">
		<script src="/assets/fas.js"></script>
		@if($showChart)
			@include('profile._chart_js')
			<script>
			(function () {
				var data = @json($data);
				window.PdashChart.show(data, document.getElementById('pdash-chart-canvas'));
			})();
			</script>
		@endif
		<script>
		(function () {
			var btn = document.getElementById('pdash-tl-toggle');
			if (!btn) return;
			var rows = document.querySelectorAll('[data-tl-more]');
			btn.addEventListener('click', function () {
				var open = btn.getAttribute('aria-expanded') !== 'true';
				rows.forEach(function (r) { r.hidden = !open; });
				btn.setAttribute('aria-expanded', open ? 'true' : 'false');
				btn.textContent = open ? btn.getAttribute('data-less') : btn.getAttribute('data-all');
			});
		})();
		</script>
	</x-slot>
</x-voll-layout>
