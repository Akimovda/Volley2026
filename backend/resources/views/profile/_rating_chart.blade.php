{{-- Окно с графиком рейтинга (дашборд /profile): отдаётся JSON-ом PlayerProfileDashboardController@ratingChart --}}
<div class="pdash-chart">
	<h3 class="pdash-chart-title">{{ __('dashboard.chart_title') }} · {{ $dir === 'beach' ? __('dashboard.dir_beach') : __('dashboard.dir_classic') }}</h3>
	<div class="pdash-chart-cur">
		@php $__num = ($data['provisional'] && !str_starts_with($card['num'], '≈')) ? '≈' . $card['num'] : $card['num']; @endphp
		<div class="pdash-chart-line">
			<x-rating-badge :confirmed="$card['confirmed']" :at="$card['confirmed_at']" /><span class="pdash-rnumber level-{{ $card['level'] }}" style="color: {{ $card['color'] }}">{{ $__num }}</span>
			@if($data['games'] > 0 && !empty($data['delta']))
				<span class="pdash-chart-delta {{ $data['delta']['up'] ? 'is-up' : 'is-down' }}" tabindex="0" role="note" title="{{ __('dashboard.chart_delta_tip') }}" data-tip="{{ __('dashboard.chart_delta_tip') }}">{{ $data['delta']['text'] }}</span>
			@endif
		</div>
		<span class="levelmark lvlpill pdash-pill level-{{ $card['level'] }}" style="{{ level_pill_style($card['level'], null) }}">{{ $card['name'] }}</span>
	</div>
	@if($data['games'] === 0)
		<p class="pdash-chart-empty">{{ __('dashboard.chart_empty') }}</p>
		@if(!empty($nearby))
			<div class="pdash-chart-nearby">
				@foreach($nearby as $n)
					<a href="{{ $n['url'] }}" class="pdash-chart-ev"><span>{{ $n['title'] }}</span> <small>{{ $n['when'] }}</small></a>
				@endforeach
			</div>
		@endif
		<div class="pdash-chart-foot is-empty">
			<a class="btn btn-small" href="{{ route('events.index', ['format' => 'tournament', 'direction' => $dir]) }}">{{ __('dashboard.chart_nearby') }}</a>
			<a class="btn btn-small btn-outline" href="{{ url('/profile/rating?dir=' . $dir) }}">{{ __('dashboard.chart_all') }}</a>
		</div>
	@else
		<div class="pdash-chart-wrap"><canvas id="pdash-chart-canvas" aria-label="{{ __('dashboard.chart_title') }}"></canvas></div>
		@if($data['provisional'])<p class="pdash-chart-note">{{ __('dashboard.chart_provisional') }}</p>@endif
	@endif
	@if($data['games'] > 0)
		<div class="pdash-chart-foot"><a class="btn btn-small" href="{{ url('/profile/rating?dir=' . $dir) }}">{{ __('dashboard.chart_all') }}</a></div>
	@endif
</div>
