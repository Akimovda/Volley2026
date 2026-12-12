{{-- «Подтверждён организатором»: синяя розетка с белой галочкой рядом с числом рейтинга, по тапу — подсказка с датой (без имени).
     Бейджа нет у массового подтверждения при запуске и у рейтинга, подтверждённого только играми. --}}
@props(['user' => null, 'dir' => 'classic', 'at' => null])
@php($__vAt = $at ?? ($user ? \App\Services\PlayerRatingService::organizerVerifiedAt($user, $dir) : null))
@if($__vAt)
<x-info-tip :text="__('levelscheme.verified_tip', ['date' => $__vAt->format('d.m.Y')])"><svg class="rbadge" viewBox="0 0 24 24" role="img" aria-label="{{ __('levelscheme.verified_aria') }}"><path class="rbadge-bg" d="M12 1.6l2.5 1.7 3-.3 1.3 2.7 2.7 1.3-.3 3L22.4 12l-1.7 2.5.3 3-2.7 1.3-1.3 2.7-3-.3L12 22.4l-2.5-1.7-3 .3-1.3-2.7-2.7-1.3.3-3L1.6 12l1.7-2.5-.3-3 2.7-1.3 1.3-2.7 3 .3z"/><path class="rbadge-tick" d="M7.6 12.3l3.1 3.1 5.7-6.2"/></svg></x-info-tip>
@endif
