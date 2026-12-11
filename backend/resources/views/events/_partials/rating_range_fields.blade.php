{{-- Допуск по рейтингу: два текстовых поля (1.00–7.00, запятая → точка). Параметры: $dir (classic|beach), $min, $max.
     ПОЛЗУНОК (этап 3, шаг «б») заменит это содержимое тем же контрактом: поля {dir}_rating_min / {dir}_rating_max. --}}
@php
    $__d = ($dir ?? 'classic') === 'beach' ? 'beach' : 'classic';
    $__min = old($__d . '_rating_min', $min ?? null);
    $__max = old($__d . '_rating_max', $max ?? null);
    $__fmt = fn ($v) => ($v === null || $v === '') ? '' : number_format((float) str_replace(',', '.', (string) $v), 2, '.', '');
@endphp
<div class="row row2 vp-rr-fields" data-dir="{{ $__d }}">
    <div class="col-6">
        <label for="{{ $__d }}_rating_min">{{ __('events.level_from') }}</label>
        <input type="text" inputmode="decimal" autocomplete="off" maxlength="4" placeholder="1.00" class="vp-rr-input"
               name="{{ $__d }}_rating_min" id="{{ $__d }}_rating_min" value="{{ $__fmt($__min) }}">
        @error($__d . '_rating_min')<div class="text-xs text-red-600 mt-1">{{ $message }}</div>@enderror
    </div>
    <div class="col-6">
        <label for="{{ $__d }}_rating_max">{{ __('events.level_to') }}</label>
        <input type="text" inputmode="decimal" autocomplete="off" maxlength="4" placeholder="7.00" class="vp-rr-input"
               name="{{ $__d }}_rating_max" id="{{ $__d }}_rating_max" value="{{ $__fmt($__max) }}">
        @error($__d . '_rating_max')<div class="text-xs text-red-600 mt-1">{{ $message }}</div>@enderror
    </div>
</div>
@once
<script>
(function () {
    function clean(v) {
        v = String(v).replace(',', '.').replace(/[^0-9.]/g, '');
        var p = v.split('.');
        if (p.length > 2) v = p[0] + '.' + p.slice(1).join('');
        if (v.indexOf('.') >= 0) { var q = v.split('.'); v = q[0] + '.' + q[1].slice(0, 2); }
        return v;
    }
    function ok(v) { var n = parseFloat(v); return v !== '' && !isNaN(n) && n >= 1 && n <= 7; }
    document.addEventListener('input', function (e) {
        var el = e.target; if (!el.classList || !el.classList.contains('vp-rr-input')) return;
        var v = clean(el.value); if (el.value !== v) el.value = v;
        el.setCustomValidity(v === '' || ok(v) || v.length < 3 ? '' : @json(__('levelscheme.rating_range_err')));
    });
    document.addEventListener('focusout', function (e) {
        var el = e.target; if (!el.classList || !el.classList.contains('vp-rr-input')) return;
        var v = clean(el.value);
        if (v === '') { el.setCustomValidity(''); return; }
        if (ok(v)) { el.value = parseFloat(v).toFixed(2); el.setCustomValidity(''); }
        else el.setCustomValidity(@json(__('levelscheme.rating_range_err')));
    });
})();
</script>
@endonce
