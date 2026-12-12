{{-- Окно с графиком рейтинга (дашборд /profile): отдаётся JSON-ом PlayerProfileDashboardController@ratingChart --}}
<div class="pdash-chart">
	<h3 class="pdash-chart-title">{{ __('dashboard.chart_title') }} · {{ $dir === 'beach' ? __('dashboard.dir_beach') : __('dashboard.dir_classic') }}</h3>
	<div class="pdash-chart-cur">
		<span class="pdash-rnumber level-{{ $card['level'] }}" style="color: {{ $card['color'] }}">{{ $card['num'] }}</span>
		<span class="levelmark lvlpill pdash-pill level-{{ $card['level'] }}" style="{{ level_pill_style($card['level'], null) }}">{{ $card['name'] }}</span>
	</div>
	@if($data['games'] === 0)
		<p class="pdash-chart-empty">{{ __('dashboard.chart_empty') }}</p>
		@if(!empty($nearby))
			<div class="pdash-chart-nearby">
				<b>{{ __('dashboard.chart_nearby') }}</b>
				@foreach($nearby as $n)
					<a href="{{ $n['url'] }}" class="pdash-chart-ev"><span>{{ $n['title'] }}</span> <small>{{ $n['when'] }}</small></a>
				@endforeach
			</div>
		@endif
	@else
		<div class="pdash-chart-wrap"><canvas id="pdash-chart-canvas" aria-label="{{ __('dashboard.chart_title') }}"></canvas></div>
		@if($data['provisional'])<p class="pdash-chart-note">{{ __('dashboard.chart_provisional') }}</p>@endif
	@endif
	<div class="pdash-chart-foot"><a class="btn btn-small" href="{{ url('/profile/rating?dir=' . $dir) }}">{{ __('dashboard.chart_all') }}</a></div>
</div>
