{{-- Шкала уровня: 8 сегментов цветами уровней платформы, текущий выделен (остальные приглушены).
     @props level (1..8), scope — терминология/цвета шкалы. Используется в карточке рейтинга (x-rating-card). --}}
@props(['level' => 0, 'scope' => 'standard'])
@php $__max = \App\Services\LevelScaleService::PLATFORM_LEVELS; @endphp
<div {{ $attributes->class(['lvscale']) }} role="img" aria-label="{{ (int) $level }} / {{ $__max }}">
    @for($i = 1; $i <= $__max; $i++)
        <span class="lvscale-seg{{ $i === (int) $level ? ' is-current' : '' }}" style="--seg: {{ level_color($i, $scope) }}"></span>
    @endfor
</div>
