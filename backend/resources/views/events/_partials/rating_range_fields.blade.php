{{-- Допуск по рейтингу: ползунок диапазона (components/rating-slider). Параметры: $dir (classic|beach), $min, $max, [$ctx — контекст шкалы].
     Поля формы остаются прежними: {dir}_rating_min / {dir}_rating_max (пусто = нет границы). --}}
@php
    $__d = ($dir ?? 'classic') === 'beach' ? 'beach' : 'classic';
    $__ctx = $ctx ?? ['organizer_id' => isset($event) && !empty($event->organizer_id) ? (int) $event->organizer_id : (int) auth()->id()];
@endphp
<x-rating-slider :min-name="$__d . '_rating_min'" :max-name="$__d . '_rating_max'" :min="$min ?? null" :max="$max ?? null" :ctx="$__ctx" />
