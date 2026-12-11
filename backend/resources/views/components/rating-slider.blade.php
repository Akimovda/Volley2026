{{-- Двойной ползунок диапазона рейтинга 1.00–7.00. Реальные поля формы: name="{{ $min_name }}" и name="{{ $max_name }}" (type=text; пусто = без границы).
     Параметры: min_name, max_name, min, max (значения), ctx (контекст шкалы: organizer_id/location_id/event_id/scope/brand_id), id, label. --}}
@props(['minName', 'maxName', 'min' => null, 'max' => null, 'ctx' => [], 'id' => null, 'label' => null])
@php
    $__id = $id ?: ('rs_' . preg_replace('/[^a-z0-9_]/i', '_', $minName));
    $__scale = \App\Services\LevelScaleService::resolve((array) $ctx);
    $__scope = (string) (($ctx['scope'] ?? null) ?: 'standard');
    $__loc = app()->getLocale() === 'en' ? 'en' : 'ru';
    $__items = [];
    foreach ($__scale['items'] as $__it) {
        $__items[] = [
            'from' => number_format((float) $__it['rating_from'], 2, '.', ''),
            'name' => (string) (($__it['name_' . $__loc] ?? null) ?: $__it['name_ru']),
            'short' => (string) (($__it['short_' . $__loc] ?? null) ?: (($__it['short_ru'] ?? null) ?: (($__it['name_' . $__loc] ?? null) ?: $__it['name_ru']))),
            'color' => (string) ($__it['color'] ?? '#9e9e9e'),
            'text' => (string) (($__it['text_color'] ?? null) ?: '#ffffff'),
        ];
    }
    $__fmt = fn ($v) => ($v === null || $v === '') ? '' : number_format((float) str_replace(',', '.', (string) $v), 2, '.', '');
    $__vMin = $__fmt(old($minName, $min));
    $__vMax = $__fmt(old($maxName, $max));
    $__i18n = ['none' => __('levelscheme.rs_none'), 'order' => __('events.err_rating_order')];
@endphp
@once
    <link rel="stylesheet" href="@asset_v('assets/rating-slider.css')">
    <script src="@asset_v('js/rating-slider.js')" defer></script>
@endonce
<div class="rs-root" id="{{ $__id }}" data-scale='@json($__items)' data-i18n='@json($__i18n)'>
    @if($label)<div class="f-15" style="opacity:.7">{{ $label }}</div>@endif
    <div class="rs-names" aria-live="polite"></div>
    <button type="button" class="rs-fine-btn" aria-expanded="false" aria-controls="{{ $__id }}_fine">
        <span class="rs-fine-lbl">{{ __('levelscheme.rs_fine') }}</span><span class="rs-fine-val"></span>
    </button>
    <div class="rs-fine-fields hidden" id="{{ $__id }}_fine">
        <div><label for="{{ $__id }}_min">{{ __('events.level_from') }}</label>
            <input type="text" inputmode="decimal" autocomplete="off" maxlength="4" placeholder="1.00" class="vp-rr-input" data-rs-min name="{{ $minName }}" id="{{ $__id }}_min" value="{{ $__vMin }}"></div>
        <div><label for="{{ $__id }}_max">{{ __('events.level_to') }}</label>
            <input type="text" inputmode="decimal" autocomplete="off" maxlength="4" placeholder="7.00" class="vp-rr-input" data-rs-max name="{{ $maxName }}" id="{{ $__id }}_max" value="{{ $__vMax }}"></div>
    </div>
    @error($minName)<div class="text-xs text-red-600 mt-1">{{ $message }}</div>@enderror
    @error($maxName)<div class="text-xs text-red-600 mt-1">{{ $message }}</div>@enderror
    <div class="rs-stage">
        <div class="rs-pills" aria-hidden="true">
            <svg class="rs-tails" width="100%" height="100%"><polyline class="rs-t-min" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><polyline class="rs-t-max" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            <div class="rs-pw rs-pw-min"><x-level-pill :level="1" rating="1.00" :scope="$__scope" :full="true" class="rs-pill" /></div>
            <div class="rs-pw rs-pw-max"><x-level-pill :level="8" rating="7.00" :scope="$__scope" :full="true" class="rs-pill" /></div>
        </div>
        <div class="rs-track">
            <div class="rs-handle rs-h-min" role="slider" tabindex="0" aria-label="{{ __('events.level_from') }}" aria-valuemin="1" aria-valuemax="7"><span class="rs-ball"><x-ico name="ball" size="26px" /></span></div>
            <div class="rs-handle rs-h-max" role="slider" tabindex="0" aria-label="{{ __('events.level_to') }}" aria-valuemin="1" aria-valuemax="7"><span class="rs-ball"><x-ico name="ball" size="26px" /></span></div>
        </div>
        <div class="rs-ticks" aria-hidden="true">
            @foreach([1,2,3,4,5,6,7] as $__t)<span style="left:{{ ($__t - 1) / 6 * 100 }}%">{{ $__t }}</span>@endforeach
        </div>
    </div>
    <button type="button" class="rs-clear">{{ __('levelscheme.rs_clear') }}</button>
</div>
