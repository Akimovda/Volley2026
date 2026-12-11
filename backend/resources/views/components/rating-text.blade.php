{{-- Число рейтинга игрока: «≈3.20» с подсказкой «Предварительный рейтинг — мало игр»; рейтинг без игр — подсказка «Заявленный уровень…». Нет рейтинга — «—». --}}
@props(['user' => null, 'dir' => 'classic'])
@php
    $__t = $user ? level_rating_text($user, $dir) : '';
    $__h = $user ? level_provisional_text($user, $dir) : '';
@endphp
@if($__t === '')—@else<x-info-tip :text="$__h">{{ $__t }}</x-info-tip>@endif
