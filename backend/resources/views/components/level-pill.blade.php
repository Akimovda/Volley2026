{{-- Единая пилюля уровня с рейтингом: «Ср · 3.00». Нет уровня — «!?». Подросток без подтверждения — часики + title.
     <x-level-pill :user="$u" dir="classic" :scope="$levelScope" /> --}}
@props(['user', 'dir' => 'classic', 'scope' => 'standard'])
@php
    $__lv = (int) ($user->{$dir . '_level'} ?? 0);
    $__lv = ($__lv >= 1 && $__lv <= \App\Services\LevelScaleService::PLATFORM_LEVELS) ? $__lv : 0;
    $__rt = $__lv ? level_rating_text($user, $dir) : '';
    $__pend = $__lv ? level_pending_text($user, $dir) : '';
@endphp
@if($__lv)
    <span {{ $attributes->class(['levelmark', 'lvlpill', 'level-' . $__lv]) }} style="{{ level_pill_style($__lv, null) }}" @if($__pend) title="{{ $__pend }}" aria-label="{{ $__pend }}" @endif>{{ level_name_short($__lv, $scope) }}@if($__rt) · {{ $__rt }}@endif @if($__pend)<svg class="lvlpill-pend" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>@endif</span>
@else
    <span {{ $attributes->class(['levelmark', 'lvlpill', 'level-na']) }}>!?</span>
@endif
