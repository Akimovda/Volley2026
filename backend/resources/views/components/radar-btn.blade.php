{{-- Кнопка «Игры рядом со мной» для панели фильтров /events. Иконка — на весь диаметр кнопки:
     рамка кнопки (.topbar-icon-btn) = внешнее кольцо радара; внутри две дуги (~3/4 круга, 65% и 35% радиуса),
     луч из центра вниз-влево до края, точка в центре, «цель» справа сверху. viewBox 68, линии 2.4 (чуть толще соседних).
     Цвета — currentColor: выкл = акцент темы, вкл (.is-active) = белые на залитой кнопке (см. style.css).
     $tip — info-tip только при наведении на десктопе (.info-tip--hover); на тач-экранах подсказки нет, остаётся aria-label. --}}
@props(['id' => 'btnNearMe', 'label' => '', 'tip' => '', 'active' => false])
<span class="info-tip info-tip--hover radar-wrap" id="{{ $id }}Wrap" hidden>
<span class="info-tip-trigger">
<button type="button" id="{{ $id }}" {{ $attributes->class(['topbar-icon-btn', 'topbar-radar-btn', 'is-active' => $active]) }}
    aria-label="{{ $label }}" aria-pressed="{{ $active ? 'true' : 'false' }}">
    <svg viewBox="0 0 68 68" width="100%" height="100%" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true">
        <path d="M12 34A22 22 0 1 1 34 56"/>
        <path d="M22 34A12 12 0 1 1 34 46"/>
        <line x1="34" y1="34" x2="12" y2="56"/>
        <circle cx="34" cy="34" r="2.6" fill="currentColor" stroke="none"/>
        <circle cx="46" cy="22" r="3" fill="currentColor" stroke="none"/>
    </svg>
</button>
</span>
@if(trim((string) $tip) !== '')<span class="info-tip-content" role="tooltip">{{ $tip }}</span>@endif
</span>
