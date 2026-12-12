<x-voll-layout body_class="admin-level-scales">
    <x-slot name="title">{{ $title }} — {{ __('levelscales.title') }}</x-slot>
    <x-slot name="h1">{{ $title }}</x-slot>
    <x-slot name="breadcrumbs">@include('admin.level_scales._crumbs', ['crumb' => $title])</x-slot>

    @php
        $__items = old('items', $items);
        $__items = collect($__items)->values()->map(fn ($i) => [
            'rating_from' => number_format((float) ($i['rating_from'] ?? 1), 2, '.', ''),
            'name_ru' => $i['name_ru'] ?? '', 'name_en' => $i['name_en'] ?? '',
            'short_ru' => $i['short_ru'] ?? '', 'short_en' => $i['short_en'] ?? '',
            'color' => $i['color'] ?? '#9E9E9E', 'text_color' => $i['text_color'] ?? '',
        ])->all();
        $__labels = ['from' => __('levelscales.th_from'), 'ru' => __('levelscales.th_ru'), 'en' => __('levelscales.th_en'), 'short' => __('levelscales.th_short'), 'shortEn' => __('levelscales.th_short_en'), 'color' => __('levelscales.th_color'), 'text' => __('levelscales.th_text'), 'view' => __('levelscales.th_view'), 'white' => __('levelscales.text_white'), 'dark' => __('levelscales.text_dark'), 'low' => __('levelscales.contrast_low')];
        $__bindText = old('bindings', collect($bindings)->map(fn ($b) => trim(($b['country_code'] ?: '') . ($b['region_name'] ? ' | ' . $b['region_name'] : '')))->implode("\n"));
    @endphp

    <div class="container">
        @if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
        @if(session('warning'))<div class="alert ls-warn">{{ session('warning') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

        <form method="POST" action="{{ route('admin.level_scales.update', ['type' => $type, 'ref' => $ref]) }}" class="form" id="ls-form">
            @csrf
            <div class="ramka">
                <p class="ls-note">{{ __('levelscales.lead') }}</p>
                @if($readonly)<p><b>{{ __('levelscales.readonly') }}</b></p>@endif
                <p class="f-13">{{ __('levelscales.strip') }}</p>
                <div class="ls-band" id="ls-band"></div>
                <div class="d-flex gap-1 flex-wrap" style="align-items:center">
                    <span>{{ __('levelscales.levels_count') }}: <b id="ls-count">0</b> <span class="ls-note">({{ __('levelscales.levels_range', ['min' => 2, 'max' => \App\Services\LevelScaleService::MAX_LEVELS]) }})</span></span>
                    @unless($readonly)
                        <button type="button" class="btn btn-secondary btn-small" id="ls-add">{{ __('levelscales.add_level') }}</button>
                        <button type="button" class="btn btn-secondary btn-small" id="ls-del">{{ __('levelscales.remove_level') }}</button>
                    @endunless
                </div>
            </div>

            <div class="ramka">
                <div class="ls-scroll">
                    <table class="ls-table">
                        <thead><tr><th>#</th><th>{{ __('levelscales.th_from') }}</th><th>{{ __('levelscales.th_ru') }}</th><th>{{ __('levelscales.th_en') }}</th><th>{{ __('levelscales.th_short') }}</th><th>{{ __('levelscales.th_short_en') }}</th><th>{{ __('levelscales.th_color') }}</th><th>{{ __('levelscales.th_text') }}</th><th>{{ __('levelscales.th_view') }}</th></tr></thead>
                        <tbody id="ls-rows"></tbody>
                    </table>
                </div>
                <div class="f-13 ls-warn" id="ls-dup" hidden>{{ __('levelscales.dup_warn_js') }}</div>
                <div class="f-13 ls-warn" id="ls-contrast" hidden>{{ __('levelscales.contrast_warn') }}</div>
            </div>

            <div class="ramka">
                <div>{{ __('levelscales.preview') }}</div>
                <p class="mt-1"><input type="number" id="ls-test" value="3.62" min="1" max="7" step="0.01" style="width:10rem"> → <span id="ls-test-out"></span></p>
                <div class="f-12 ls-note">{{ __('levelscales.as_player') }}</div>
                <div class="ls-pills" id="ls-player"></div>
            </div>

            @if($type === 'region')
                <div class="ramka">
                    <div class="card"><label>{{ __('levelscales.region_title') }}</label><input type="text" name="title" value="{{ old('title', $title) }}" maxlength="80"></div>
                    <div class="card">
                        <label>{{ __('levelscales.bindings_title') }}</label>
                        <textarea name="bindings" rows="4" placeholder="RU | Санкт-Петербург">{{ $__bindText }}</textarea>
                        <div class="f-12 ls-note">{{ __('levelscales.bindings_hint') }}</div>
                    </div>
                </div>
            @endif

            <div class="d-flex gap-1 flex-wrap">
                @unless($readonly)<button type="submit" class="btn">{{ __('levelscales.save') }}</button>@endunless
                <a href="{{ route('admin.level_scales.index') }}" class="btn btn-secondary">{{ __('levelscales.back') }}</a>
            </div>
        </form>

        @if(!$readonly && $custom)
            <form method="POST" action="{{ route('admin.level_scales.reset', ['type' => $type, 'ref' => $ref]) }}" class="mt-2" onsubmit="return confirm(@json(__('levelscales.reset_confirm')))">
                @csrf
                <button type="submit" class="btn btn-secondary" style="border-color:#c0392b;color:#c0392b">{{ __('levelscales.reset') }}</button>
            </form>
        @endif

        @if(!$readonly)
        <div class="ramka mt-2">
            <h2>{{ __('levelscales.journal') }}</h2>
            <div class="ls-journal">
                @forelse($changes as $c)
                    @php
                        $b = $c->before ? json_decode($c->before, true) : null; $a = $c->after ? json_decode($c->after, true) : null;
                        $who = trim(($c->last_name ?? '') . ' ' . ($c->first_name ?? '')) ?: '—';
                    @endphp
                    <div>
                        <span>{{ \Carbon\Carbon::parse($c->created_at)->format('d.m.Y H:i') }} · {{ $who }} ·
                            @if(!$b){{ __('levelscales.created') }}@elseif(!$a){{ __('levelscales.deleted') }}@else{{ __('levelscales.levels_change', ['a' => count($b), 'b' => count($a)]) }}@endif</span>
                        @if($b)
                            <form method="POST" action="{{ route('admin.level_scales.restore', ['type' => $type, 'ref' => $ref, 'change' => $c->id]) }}" onsubmit="return confirm(@json(__('levelscales.restore_confirm')))">
                                @csrf<button type="submit" class="btn btn-secondary btn-small">{{ __('levelscales.restore') }}</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <div>{{ __('levelscales.journal_empty') }}</div>
                @endforelse
            </div>
        </div>
        @endif
    </div>

    @include('admin.level_scales._css')
    <script>
    (function () {
        var LABELS = @json($__labels);
        var items = @json($__items), RO = @json($readonly), MAXL = {{ \App\Services\LevelScaleService::MAX_LEVELS }};
        var band = document.getElementById('ls-band'), rows = document.getElementById('ls-rows');
        var STEP = 0.05, WHITE = '#ffffff', DARK = '#1f2937';
        function rgb(h) { h = String(h || '').replace('#', ''); if (h.length === 3) h = h.replace(/./g, '$&$&'); var n = parseInt(h, 16); return isNaN(n) ? [255, 255, 255] : [(n >> 16) & 255, (n >> 8) & 255, n & 255]; }
        function dist(a, b) { return Math.pow(a[0] - b[0], 2) + Math.pow(a[1] - b[1], 2) + Math.pow(a[2] - b[2], 2); }
        function nearestText(c) { if (!c) return WHITE; var v = rgb(c); return dist(v, rgb(WHITE)) <= dist(v, rgb(DARK)) ? WHITE : DARK; }
        function lum(c) { var v = rgb(c).map(function (x) { x /= 255; return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4); }); return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2]; }
        function contrast(a, b) { var x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); }
        items.forEach(function (it) { it.text_color = nearestText(it.text_color); });
        function r2(v) { return Math.round(v * 100) / 100; }
        function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;'); }
        function textOn(i) { return items[i].text_color || '#ffffff'; }

        function sw(i, f, v, d) { return '<label class="ls-sw" style="background:' + esc(v) + '"><input type="color" name="items[' + i + '][' + f + ']" data-i="' + i + '" data-f="' + f + '" value="' + esc(v) + '"' + d + '></label>'; }
        function buildRows() {
            rows.innerHTML = '';
            items.forEach(function (it, i) {
                var tr = document.createElement('tr'), d = RO ? ' disabled' : '';
                var fld = function (f, type, extra) { return '<input type="' + type + '" name="items[' + i + '][' + f + ']" data-i="' + i + '" data-f="' + f + '" value="' + esc(it[f]) + '"' + d + (extra || '') + '>'; };
                var L = LABELS;
                tr.innerHTML = '<td class="ls-c-n" data-label="#">' + (i + 1) + '</td><td class="ls-c-from" data-label="' + L.from + '">' + (i === 0 ? '<input type="text" name="items[0][rating_from]" value="1.00" readonly data-i="0" data-f="rating_from" style="opacity:.6">' : fld('rating_from', 'number', ' step="0.01" min="1" max="6.99"')) + '</td>'
                    + '<td data-label="' + L.ru + '">' + fld('name_ru', 'text', ' maxlength="60" required') + '</td><td data-label="' + L.en + '">' + fld('name_en', 'text', ' maxlength="60"') + '</td>'
                    + '<td data-label="' + L.short + '">' + fld('short_ru', 'text', ' maxlength="20"') + '</td><td data-label="' + L.shortEn + '">' + fld('short_en', 'text', ' maxlength="20"') + '</td>'
                    + '<td class="ls-c-color" data-label="' + L.color + '">' + sw(i, 'color', it.color || '#9e9e9e', d) + '</td>'
                    + '<td class="ls-c-text" data-label="' + L.text + '"><div class="ls-seg2" role="group"><button type="button" class="' + (it.text_color === WHITE ? 'on' : '') + '" data-i="' + i + '" data-t="' + WHITE + '"' + d + '>' + L.white + '</button><button type="button" class="' + (it.text_color === DARK ? 'on' : '') + '" data-i="' + i + '" data-t="' + DARK + '"' + d + '>' + L.dark + '</button></div><input type="hidden" name="items[' + i + '][text_color]" data-i="' + i + '" data-t-input="1" value="' + esc(it.text_color) + '"></td>'
                    + '<td class="ls-c-view" data-label="' + L.view + '"><span class="ls-pill" data-view="' + i + '"></span><span class="ls-cw" data-cw="' + i + '" hidden>' + L.low + '</span></td>';
                rows.appendChild(tr);
            });
        }
        function renderBand() {
            band.innerHTML = '';
            items.forEach(function (it, i) {
                var from = parseFloat(it.rating_from), to = i < items.length - 1 ? parseFloat(items[i + 1].rating_from) : 7;
                var s = document.createElement('div'); s.className = 'ls-seg';
                s.style.cssText = 'width:' + ((to - from) / 6 * 100) + '%;background:' + (it.color || '#999') + ';color:' + textOn(i);
                s.textContent = it.short_ru || it.name_ru; band.appendChild(s);
                if (i > 0) {
                    var left = ((from - 1) / 6 * 100) + '%';
                    var h = document.createElement('div'); h.className = 'ls-hd'; h.style.left = left; h.textContent = from.toFixed(2); band.appendChild(h);
                    if (!RO) { var g = document.createElement('div'); g.className = 'ls-grip'; g.style.left = left; g.setAttribute('data-i', i); band.appendChild(g); }
                }
            });
            var g0 = band.querySelector('.ls-grip'), gw = g0 ? g0.offsetWidth : 0;
            Array.prototype.forEach.call(band.querySelectorAll('.ls-seg'), function (seg) {
                var t = seg.textContent; if (!t) return;
                var sp = document.createElement('span'); sp.textContent = t; seg.textContent = ''; seg.appendChild(sp);
                if (sp.offsetWidth + gw + 8 > seg.clientWidth) seg.textContent = '';
            });
            document.getElementById('ls-count').textContent = items.length;
            var add = document.getElementById('ls-add'), del = document.getElementById('ls-del');
            if (add) add.disabled = items.length >= MAXL; if (del) del.disabled = items.length <= 2;
            renderSide(); renderViews();
        }
        function levelFor(v) { var f = items[0]; items.forEach(function (it) { if (parseFloat(it.rating_from) <= v + 1e-9) f = it; }); return f; }
        function renderViews() {
            var any = false;
            items.forEach(function (it, i) {
                var pill = rows.querySelector('[data-view="' + i + '"]'), cw = rows.querySelector('[data-cw="' + i + '"]');
                if (pill) { pill.textContent = it.short_ru || it.name_ru || '—'; pill.style.background = it.color; pill.style.color = it.text_color; }
                var low = contrast(it.color || '#999999', it.text_color) < 3; if (cw) cw.hidden = !low; if (low) any = true;
                var btns = rows.querySelectorAll('.ls-seg2 button[data-i="' + i + '"]');
                Array.prototype.forEach.call(btns, function (b) { b.classList.toggle('on', b.getAttribute('data-t') === it.text_color); });
                var hid = rows.querySelector('input[data-t-input][data-i="' + i + '"]'); if (hid) hid.value = it.text_color;
            });
            document.getElementById('ls-contrast').hidden = !any;
        }
        function renderSide() {
            var v = parseFloat(document.getElementById('ls-test').value) || 1, it = levelFor(v), i = items.indexOf(it);
            var to = i < items.length - 1 ? r2(parseFloat(items[i + 1].rating_from) - 0.01) : 7;
            document.getElementById('ls-test-out').innerHTML = '<span class="ls-pill" style="background:' + esc(it.color) + ';color:' + esc(it.text_color || '#fff') + '">' + esc(it.name_ru) + '</span> <span class="ls-note">(' + parseFloat(it.rating_from).toFixed(2) + '–' + to.toFixed(2) + ')</span>';
            var seen = {}, html = '';
            items.forEach(function (x) { var k = x.name_ru + '|' + x.color; if (seen[k]) return; seen[k] = 1; html += '<span class="ls-pill" style="background:' + esc(x.color) + ';color:' + esc(x.text_color || '#fff') + '">' + esc(x.short_ru || x.name_ru) + '</span>'; });
            document.getElementById('ls-player').innerHTML = html;
            var dup = false; for (var j = 1; j < items.length; j++) if (items[j].name_ru.trim().toLowerCase() === items[j - 1].name_ru.trim().toLowerCase()) dup = true;
            document.getElementById('ls-dup').hidden = !dup;
        }
        rows.addEventListener('click', function (e) {
            var b = e.target.closest('.ls-seg2 button'); if (!b || RO) return;
            items[+b.getAttribute('data-i')].text_color = b.getAttribute('data-t'); renderBand();
        });
        rows.addEventListener('input', function (e) {
            var t = e.target, i = +t.getAttribute('data-i'), f = t.getAttribute('data-f'); if (f == null) return;
            items[i][f] = t.value; if (t.type === 'color' && t.parentNode) t.parentNode.style.background = t.value; renderBand();
        });
        document.getElementById('ls-test').addEventListener('input', renderSide);
        var add = document.getElementById('ls-add'), del = document.getElementById('ls-del');
        if (add) add.addEventListener('click', function () {
            if (items.length >= MAXL) return;
            var last = items[items.length - 1], from = parseFloat(last.rating_from), mid = Math.round(((from + 7) / 2) / STEP) * STEP;
            if (mid <= from + 0.001 || mid >= 7) { mid = r2(from + STEP); if (mid >= 7) return; }
            items.push({ rating_from: r2(mid).toFixed(2), name_ru: '', name_en: '', short_ru: '', short_en: '', color: last.color, text_color: last.text_color });
            buildRows(); renderBand();
        });
        if (del) del.addEventListener('click', function () { if (items.length > 2) { items.pop(); buildRows(); renderBand(); } });
        var drag = null;
        band.addEventListener('pointerdown', function (e) { var g = e.target.closest('.ls-grip'); if (!g) return; drag = +g.getAttribute('data-i'); g.setPointerCapture(e.pointerId); e.preventDefault(); });
        band.addEventListener('pointermove', function (e) {
            if (drag === null) return;
            var rect = band.getBoundingClientRect(), v = 1 + 6 * Math.min(1, Math.max(0, (e.clientX - rect.left) / rect.width));
            v = Math.round(v / STEP) * STEP;
            var lo = parseFloat(items[drag - 1].rating_from) + STEP, hi = (drag < items.length - 1 ? parseFloat(items[drag + 1].rating_from) : 7) - STEP;
            v = r2(Math.min(hi, Math.max(lo, v)));
            items[drag].rating_from = v.toFixed(2);
            var inp = rows.querySelector('[data-i="' + drag + '"][data-f="rating_from"]'); if (inp) inp.value = v.toFixed(2);
            var keep = drag; renderBand(); var g = band.querySelector('.ls-grip[data-i="' + keep + '"]'); if (g) g.setPointerCapture(e.pointerId);
        });
        band.addEventListener('pointerup', function () { drag = null; });
        band.addEventListener('pointercancel', function () { drag = null; });
        buildRows(); renderBand();
    })();
    </script>
</x-voll-layout>
