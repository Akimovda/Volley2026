{{-- Низ карточки рейтинга (x-rating-card): мелко серым «Подтверждён дд.мм» или «Как подтвердить? ›»; пометка «ждёт подтверждения» у подростка;
     в конце — карандаш (только у имеющих право) → блок рейтинга в редактировании профиля игрока. --}}
@php
	$__viewer = auth()->user();
	$__can = $__viewer && \App\Services\RatingAdjustAccess::canConfirm($__viewer, $user);
	$__ok = \App\Services\PlayerRatingService::isConfirmed($user, $dir);
	$__vAt = \App\Services\PlayerRatingService::confirmedAt($user, $dir);
	$__r = \App\Services\PlayerRatingService::rating($user, $dir);
	$__pend = level_pending_text($user, $dir);
@endphp
@if($__pend)<span class="f-12 text-muted">{{ $__pend }}</span>@endif
@if($__ok)
	<span class="f-12 text-muted">{{ $__vAt ? __('levelscheme.verified_row_short', ['date' => $__vAt->format('d.m')]) : __('levelscheme.verified_row_nodate') }}</span>
@elseif($__r !== null)
	<x-rating-confirm-help />
@endif
@if($__can && $__r !== null)
	<a href="{{ url('/profile/complete?user_id=' . $user->id) }}#rating-{{ $dir }}" class="pdash-ibtn vp-rating-pencil" aria-label="{{ __('levelscheme.edit_rating_aria') }}" title="{{ __('levelscheme.edit_rating_aria') }}"><x-ico name="pencil" /></a>
@endif
