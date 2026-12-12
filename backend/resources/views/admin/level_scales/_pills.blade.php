@php $__items = $items ?? []; @endphp
<span class="ls-pills">
@foreach($__items as $it)
    <span class="ls-pill" style="background:{{ $it['color'] ?: '#888' }};color:{{ $it['text_color'] ?: '#fff' }}">{{ $it['short_ru'] ?: $it['name_ru'] }}</span>
@endforeach
</span>
