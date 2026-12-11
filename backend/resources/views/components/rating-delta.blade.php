{{-- Изменение рейтинга за последнее мероприятие: «+0.08» зелёным / «−0.05» красным, без стрелок. Подсказка по тапу — .info-tip. --}}
@props(['userId', 'dir' => 'classic'])
@php
    $__d = $userId ? \App\Services\RatingDeltaService::get((int) $userId, (string) $dir) : null;
@endphp
@if($__d)
    @php $__up = $__d['delta'] > 0; $__tip = __('levelscheme.delta_tip', ['event' => $__d['event'], 'date' => $__d['date']->format('d.m.Y')]); @endphp
    <span {{ $attributes->class(['rdelta', $__up ? 'rdelta-up' : 'rdelta-down', 'info-tip', 'js-info-tip']) }}><span class="info-tip-trigger">{{ $__up ? '+' : '−' }}{{ number_format(abs($__d['delta']), 2, '.', '') }}</span><span class="info-tip-content">{{ $__tip }}</span></span>
@endif
