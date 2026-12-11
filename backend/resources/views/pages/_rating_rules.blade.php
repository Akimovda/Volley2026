{{-- Правила рейтинга простыми словами: общий блок для окна «i» и страницы /pages/rating-info. Тексты — lang/*/levelinfo.php (rules). --}}
<div class="rrules">
	<p class="rrules-intro">{{ __('levelinfo.rules_intro') }}</p>
	<ol class="rrules-list">
		@foreach(trans('levelinfo.rules') as $__rule)
			<li><strong>{{ $__rule[0] }}.</strong> {{ $__rule[1] }}</li>
		@endforeach
	</ol>
	<p class="rrules-more"><a class="blink b-600" href="{{ route('level_players') }}">{{ __('levelinfo.to_levels') }} →</a></p>
</div>
