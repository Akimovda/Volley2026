{{-- «Рейтинг подтверждён»: синяя розетка с белой галочкой рядом с числом рейтинга, по тапу — подсказка (с датой, если она есть).
     Единое определение подтверждения — PlayerRatingService::isConfirmed (N+ игр по направлению или ручное подтверждение организатора/помощника/админа).
     Передайте либо user+dir, либо готовые confirmed (bool) и at (дата подтверждения или null). --}}
@props(['user' => null, 'dir' => 'classic', 'at' => null, 'confirmed' => null])
@php
	$__ok = $confirmed ?? ($user ? \App\Services\PlayerRatingService::isConfirmed($user, $dir) : false);
	$__vAt = $at ?? (($user && $__ok) ? \App\Services\PlayerRatingService::confirmedAt($user, $dir) : null);
@endphp
@if($__ok)
<x-info-tip :text="$__vAt ? __('levelscheme.verified_tip', ['date' => $__vAt->format('d.m.Y')]) : __('levelscheme.verified_tip_nodate')"><svg class="rbadge" viewBox="0 0 24 24" role="img" aria-label="{{ __('levelscheme.verified_aria') }}"><path class="rbadge-bg" d="M12 1.6l2.5 1.7 3-.3 1.3 2.7 2.7 1.3-.3 3L22.4 12l-1.7 2.5.3 3-2.7 1.3-1.3 2.7-3-.3L12 22.4l-2.5-1.7-3 .3-1.3-2.7-2.7-1.3.3-3L1.6 12l1.7-2.5-.3-3 2.7-1.3 1.3-2.7 3 .3z"/><path class="rbadge-tick" d="M7.6 12.3l3.1 3.1 5.7-6.2"/></svg></x-info-tip>
@endif
