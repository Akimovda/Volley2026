{{-- Подсказка по тапу/клику — штатный механизм проекта (.info-tip.js-info-tip, public/assets/script.js): работает на тач-устройствах,
     второй тап и тап мимо закрывают. $text — текст подсказки; слот — то, по чему тапают. --}}
@props(['text' => ''])
@if(trim((string) $text) !== '')
<span {{ $attributes->class(['info-tip', 'js-info-tip']) }}><span class="info-tip-trigger">{{ $slot }}</span><span class="info-tip-content">{{ $text }}</span></span>
@else
{{ $slot }}
@endif
