{{-- Подтверждение рейтинга направления на публичном профиле: у имеющих право — кнопка «Подтвердить X» или «Подтверждён · дата»;
     подросток без подтверждения — пометка «ждёт подтверждения». Остальным — только бейдж у числа (x-rating-badge). --}}
@php
	$__viewer = auth()->user();
	$__can = $__viewer && \App\Services\RatingAdjustAccess::canConfirm($__viewer, $user);
	$__vAt = \App\Services\PlayerRatingService::organizerVerifiedAt($user, $dir);
	$__r = \App\Services\PlayerRatingService::rating($user, $dir);
	$__pend = level_pending_text($user, $dir);
@endphp
@if($__pend)<span class="f-12 text-muted">{{ $__pend }}</span>@endif
@if($__can && $__r !== null)
	@if($__vAt)
		<span class="f-12 text-muted" style="display:inline-flex;align-items:center;gap:.4rem"><x-rating-badge :at="$__vAt" /> {{ __('levelscheme.verified_row', ['date' => $__vAt->format('d.m.Y')]) }}</span>
	@else
		<form method="POST" action="{{ route('users.confirm-level', $user) }}">@csrf<input type="hidden" name="direction" value="{{ $dir }}"><button type="submit" class="btn btn-small">{{ __('levelscheme.confirm_value_btn', ['value' => number_format((float) $__r, 2, '.', '')]) }}</button></form>
	@endif
@endif
