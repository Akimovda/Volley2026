{{-- Тело страницы «Об уровнях и рейтинге игроков» (общее для /level_players и окна ?embed=1). Нужен $levelScope: 'standard' | 'spb' | 'intl'.
     Шкала — по региону и бренду (LevelScaleService::pageItems); описания — по ПЛАТФОРМЕННЫМ уровням (levelinfo.desc_*). --}}
@php
	$__ctx = ['scope' => $levelScope];
	$__items = \App\Services\LevelScaleService::pageItems($__ctx);
	$__viewer = auth()->user();
@endphp
<div class="level-section lvlp">
	<div class="tabs-content">
		<div class="tabs">
			<h2 class="tab active" data-tab="classic">{{ __('levelinfo.tab_classic') }}</h2>
			<h2 class="tab" data-tab="beach">{{ __('levelinfo.tab_beach') }}</h2>
			<div class="tab-highlight"></div>
		</div>

		<div class="tab-panes">
			@foreach(['classic', 'beach'] as $__dir)
				@php
					$__r = $__viewer ? \App\Services\PlayerRatingService::rating($__viewer, $__dir) : null;
					$__pct = $__r !== null ? max(0, min(100, ((float) $__r - 1) / 6 * 100)) : null;
					$__pend = $__r !== null ? level_pending_text($__viewer, $__dir) : '';
				@endphp
				<div class="tab-pane @if($loop->first) active @endif" id="{{ $__dir }}">
					<div class="lvlp-scale" role="img" aria-label="{{ __('levelinfo.scale_label') }}">
						@if($__pct !== null)
							<div class="lvlp-marker" style="left: {{ round($__pct, 2) }}%">
								<span class="lvlp-bubble" style="transform: translateX(-{{ round($__pct, 2) }}%)">{{ __('levelinfo.you_here') }}
									<x-rating-text :user="$__viewer" :dir="$__dir" />@if($__pend !== '') <x-info-tip :text="$__pend"><svg class="lvlpill-pend" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></x-info-tip>@endif
								</span>
								<span class="lvlp-pin"></span>
							</div>
						@endif
						<div class="lvlp-bar">
							@foreach($__items as $__it)
								<span class="lvlp-seg" style="flex: {{ $__it['width'] }} 1 0; {{ $__it['pill'] }}"></span>
							@endforeach
						</div>
						<div class="lvlp-ticks" aria-hidden="true">
							@foreach($__items as $__it)
								<span class="lvlp-tick @if(!$loop->first && $loop->iteration % 2 === 0) lvlp-tick--minor @endif" style="left: {{ round($__it['pct'], 2) }}%">{{ $__it['from'] }}</span>
							@endforeach
							<span class="lvlp-tick lvlp-tick--end" style="left: 100%">7.00</span>
						</div>
					</div>

					<div class="lvlp-list">
						@foreach($__items as $__it)
							<div class="lvlp-level">
								<div class="lvlp-head">
									<strong class="levelmark lvlp-name" style="{{ $__it['pill'] }}">{{ $__it['name'] }}</strong>
									<span class="lvlp-range">{{ $__it['from'] }}–{{ $__it['to'] }}</span>
								</div>
								@foreach($__it['levels'] as $__l)
									<p class="lvlp-desc">
										@if(count($__it['levels']) > 1)<span class="lvlp-sub">{{ level_name($__l, 'standard') }} · {{ $__it['ranges'][$__l]['from'] }}–{{ $__it['ranges'][$__l]['to'] }}</span>@endif
										{{ level_tooltip_description($__l, $__dir) }}
									</p>
								@endforeach
							</div>
						@endforeach
					</div>
				</div>
			@endforeach
		</div>
	</div>
</div>
