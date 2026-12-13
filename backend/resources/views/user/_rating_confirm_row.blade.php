{{-- Подтверждение рейтинга направления на публичном профиле: строка «Подтверждён · дата» + бейдж видят все;
     у имеющих право — иконка-карандаш → блок рейтинга в редактировании профиля игрока (там переключатель подтверждения).
     Подросток без подтверждения — пометка «ждёт подтверждения». --}}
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
	<span class="f-12 text-muted" style="display:inline-flex;align-items:center;gap:.4rem"><x-rating-badge :confirmed="true" :at="$__vAt" /> {{ $__vAt ? __('levelscheme.verified_row', ['date' => $__vAt->format('d.m.Y')]) : __('levelscheme.verified_row_nodate') }}</span>
@endif
@if($__can && $__r !== null)
	<a href="{{ url('/profile/complete?user_id=' . $user->id) }}#rating-{{ $dir }}" class="pdash-ibtn vp-rating-pencil" aria-label="{{ __('levelscheme.edit_rating_aria') }}" title="{{ __('levelscheme.edit_rating_aria') }}"><x-ico name="pencil" /></a>
@endif
