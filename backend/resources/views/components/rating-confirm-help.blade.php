{{-- Ссылка «Как подтвердить?» → окно с пояснением (fancybox inline, как «Как считается рейтинг»). Показывать только у неподтверждённого рейтинга на СВОЕЙ карточке. --}}
<button type="button" class="js-open-level-info pdash-howconf" data-target="rating-confirm-modal">{{ __('levelscheme.how_confirm_link') }} ›</button>
@once
	<div id="rating-confirm-modal" style="display:none; max-width: 42rem">
		<h3 class="mt-0">{{ __('levelscheme.how_confirm_title') }}</h3>
		<p>{{ __('levelscheme.how_confirm_text') }}</p>
	</div>
@endonce
