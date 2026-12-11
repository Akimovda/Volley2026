{{-- Журнал правок рейтинга: ТОЛЬКО для edit-player-levels и админа (включать через @can в вызывающем view) --}}
@php
	$__isAdm = auth()->check() && auth()->user()->isAdmin();
	$__rows = [];
	foreach (['classic', 'beach'] as $__d) {
		if ($__a = \App\Services\PlayerRatingService::lastAdjustment($user, $__d)) { $__rows[] = $__a; }
	}
@endphp
@error('rating')<div class="alert alert-error">{{ $message }}</div>@enderror
@if(!$__rows)
<p class="f-12 text-muted" style="margin:0 0 1rem"><a href="{{ route('users.rating-history', $user) }}" class="blink">{{ __('levelscheme.rating_history_link') }}</a></p>
@else
<div class="ramka">
	<h2 class="-mt-05 h2-ico"><x-ico name="ball" size="1.2em" /> {{ __('levelscheme.rating_journal_title') }}</h2>
	@foreach($__rows as $__a)
		@php
			$__who = $__a->set_by_name ?: __('levelscheme.rating_system');
			$__when = \Carbon\Carbon::parse($__a->created_at)->timezone(auth()->user()->timezone ?? 'Europe/Moscow')->format('d.m.Y H:i');
			$__key = $__a->action === 'confirm' ? 'rating_journal_confirm_line' : ($__a->action === 'revert' ? 'rating_journal_revert_line' : 'rating_journal_line');
			$__fmt = fn($v) => $v === null ? '—' : number_format((float) $v, 2, '.', '');
		@endphp
		<p class="f-14">{{ __('levelscheme.' . $__key, ['dir' => __('levelscheme.dir_' . $__a->direction), 'from' => $__fmt($__a->rating_before), 'to' => $__fmt($__a->rating_after), 'who' => $__who, 'when' => $__when]) }}
			<span class="text-muted">({{ __('levelscheme.rating_src_' . $__a->source) }})</span>
			@if($__isAdm && \App\Services\PlayerRatingService::canRevert($__a))
				<form method="POST" action="{{ route('rating-adjustments.revert', $__a->id) }}" style="display:inline">@csrf<button type="submit" class="btn btn-small">{{ __('levelscheme.rating_revert_btn') }}</button></form>
			@endif
		</p>
	@endforeach
	<p class="f-14"><a href="{{ route('users.rating-history', $user) }}" class="blink">{{ __('levelscheme.rating_history_link') }}</a></p>
</div>
@endif
