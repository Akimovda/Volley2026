{{-- Единая пилюля уровня с рейтингом: «Ср · 3.00». Нет уровня — серая «Нет рейтинга». Подросток без подтверждения — часики + title.
      --}}
@props(['user' => null, 'dir' => 'classic', 'scope' => 'standard', 'full' => false, 'level' => null, 'rating' => null])
@php
    // user — пилюля игрока; либо явные level (1..8) и rating (число) — пилюля диапазона (ползунок)
    $__lv = $level !== null ? (int) $level : (int) ($user->{$dir . '_level'} ?? 0);
    $__lv = ($__lv >= 1 && $__lv <= \App\Services\LevelScaleService::PLATFORM_LEVELS) ? $__lv : 0;
    $__rt = $level !== null ? ($rating !== null ? number_format((float) $rating, 2, '.', '') : '') : ($__lv ? level_rating_text($user, $dir) : '');
    $__pend = ($__lv && $user) ? level_pending_text($user, $dir) : '';
    $__hint = $__pend !== '' ? level_pending_tip($user, $dir) : (($__lv && $user) ? level_provisional_text($user, $dir) : '');
    // полное название (каталог); для длинных названий своих шкал (>14 симв.) — короткое
    $__name = $__lv ? level_name_short($__lv, $scope) : '';
    if ($__lv && filter_var($full, FILTER_VALIDATE_BOOLEAN)) {
        $__fn = level_name($__lv, $scope);
        if (mb_strlen($__fn) <= 14) { $__name = $__fn; }
    }
@endphp
@if($__lv)
    @php
        $__pill = '<span ' . $attributes->class(['levelmark', 'lvlpill', 'level-' . $__lv])->toHtml() . ' style="' . e(level_pill_style($__lv, null)) . '">'
            . e($__name) . ($__rt ? ' · ' . e($__rt) : '') . ' '
            . ($__pend ? '<svg class="lvlpill-pend" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>' : '')
            . '</span>';
    @endphp
    @if($__hint)<x-info-tip :text="$__hint">{!! $__pill !!}</x-info-tip>@else{!! $__pill !!}@endif
@else
    <span {{ $attributes->class(['levelmark', 'lvlpill', 'level-na']) }}>{{ __('levelscheme.no_rating') }}</span>
@endif
