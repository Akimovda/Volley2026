{{-- Кнопка «i» → окно «Как считается рейтинг» (fancybox inline, как у уровня на карточке мероприятия; работает по тапу). Окно рендерится один раз на страницу. --}}
@props(['label' => false, 'plain' => false])
<button type="button" {{ $attributes->class(['js-open-level-info', 'rrules-i' => !$plain, 'rrules-i--text' => $label && !$plain]) }} data-target="rating-rules-modal" aria-label="{{ __('levelinfo.info_aria') }}">@if($label)<span>{{ __('levelinfo.how_link') }}</span>@else<span aria-hidden="true">i</span>@endif</button>
@once
	<div id="rating-rules-modal" style="display:none; max-width: 48rem">
		<h3 class="mt-0">{{ __('levelinfo.rules_title') }}</h3>
		@include('pages._rating_rules')
	</div>
@endonce
