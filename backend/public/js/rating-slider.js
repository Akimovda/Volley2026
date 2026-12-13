/* Двойной ползунок диапазона рейтинга 1.00–7.00 (без библиотек, pointer events).
   Разметка: components/rating-slider.blade.php. Реальные поля формы — два input[type=text] (min/max):
   пустое значение = нет границы с этой стороны. Шаг ручек 0.05, точно (0.01) — вводом.
   Над каждым мячом — пилюля уровня (<x-level-pill>, полное название + рейтинг); при сближении правая поднимается выше. */
(function () {
    'use strict';
    var LO = 100, HI = 700, STEP = 5; // в сотых
    var ROW = 28, TAIL = 16, GAP = 6, MAGNET = 5;

    function fmt(c) { return (c / 100).toFixed(2); }
    function clampC(c) { return Math.max(LO, Math.min(HI, c)); }
    function parse(v) {
        v = String(v || '').replace(',', '.').trim();
        if (v === '' || isNaN(parseFloat(v))) return null;
        var c = Math.round(parseFloat(v) * 100);
        return (c >= LO && c <= HI) ? c : null;
    }

    // все ползунки на странице: пересчёт позиций пилюль при показе окна/блока (fancybox, скрытые секции)
    var layouts = [];
    function relayoutAll() {
        layouts = layouts.filter(function (l) { return l.root.isConnected; });
        layouts.forEach(function (l) { l.fn(); });
    }
    function relayoutSoon() { relayoutAll(); requestAnimationFrame(relayoutAll); setTimeout(relayoutAll, 350); }
    document.addEventListener('DOMContentLoaded', function () {
        if (window.jQuery) { window.jQuery(document).on('onActivate.fb afterShow.fb onComplete.fb', relayoutSoon); }
    });
    document.addEventListener('transitionend', function (e) { if (e.target && e.target.closest && e.target.closest('.fancybox-container')) relayoutAll(); }, true);
    document.addEventListener('animationend', function (e) { if (e.target && e.target.closest && e.target.closest('.fancybox-container')) relayoutAll(); }, true);
    document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('summary,[data-toggle],[data-bs-toggle]')) setTimeout(relayoutAll, 50); }, true);

    function init(root) {
        if (root.__rs) return; root.__rs = true;
        var items = []; try { items = JSON.parse(root.getAttribute('data-scale') || '[]'); } catch (e) {}
        if (!items.length) return;
        var T = {}; try { T = JSON.parse(root.getAttribute('data-i18n') || '{}'); } catch (e) {}
        var inMin = root.querySelector('[data-rs-min]'), inMax = root.querySelector('[data-rs-max]');
        var stage = root.querySelector('.rs-stage'), track = root.querySelector('.rs-track');
        var pills = root.querySelector('.rs-pills');
        var hMin = root.querySelector('.rs-h-min'), hMax = root.querySelector('.rs-h-max');
        var pwMin = root.querySelector('.rs-pw-min'), pwMax = root.querySelector('.rs-pw-max');
        var namesEl = root.querySelector('.rs-names'), fineBtn = root.querySelector('.rs-fine-btn');
        var fineBox = root.querySelector('.rs-fine-fields'), clearBtn = root.querySelector('.rs-clear');
        var fineVal = fineBtn.querySelector('.rs-fine-val');

        var ranges = items.map(function (it, i) {
            var from = Math.round(parseFloat(it.from) * 100);
            var next = items[i + 1] ? Math.round(parseFloat(items[i + 1].from) * 100) - 1 : HI;
            return { from: from, to: next, name: it.name, short: it.short || it.name, color: it.color, text: it.text || '#fff' };
        });
        function levelOf(c) { var k = 0; for (var i = 0; i < ranges.length; i++) if (c >= ranges[i].from) k = i; return k; }

        var st = { lo: parse(inMin.value), hi: parse(inMax.value), unlimited: false };
        st.unlimited = st.lo === null && st.hi === null;
        function eff() { return { lo: st.lo === null ? LO : st.lo, hi: st.hi === null ? HI : st.hi }; }
        var span = HI - LO;
        function pct(c) { return ((c - LO) / span * 100); }

        // трек: цвета уровней; внутри диапазона насыщеннее, вне — приглушены
        function paintTrack(lo, hi, muted) {
            var cuts = [LO, HI + 1];
            ranges.forEach(function (r) { cuts.push(r.from); });
            cuts.push(lo, hi + 1);
            cuts = cuts.filter(function (c) { return c >= LO && c <= HI + 1; }).sort(function (a, b) { return a - b; })
                .filter(function (c, i, a) { return i === 0 || c !== a[i - 1]; });
            var stops = [];
            for (var i = 0; i < cuts.length - 1; i++) {
                var a = cuts[i], b = cuts[i + 1], r = ranges[levelOf(a)];
                var inside = !muted && a >= lo && b <= hi + 1;
                var col = r.color + (inside ? 'e6' : '40');
                var pa = ((a - LO) / span * 100).toFixed(3), pb = ((b - LO) / span * 100).toFixed(3);
                stops.push(col + ' ' + pa + '%', col + ' ' + pb + '%');
            }
            track.style.background = 'linear-gradient(90deg,' + stops.join(',') + ')';
        }

        var useShort = false;
        function setPill(pw, c, muted) {
            var r = ranges[levelOf(c)], p = pw.querySelector('.rs-pill');
            p.textContent = (useShort ? r.short : r.name) + ' · ' + fmt(c);
            p.style.background = r.color; p.style.color = r.text; p.style.borderColor = r.color; p.style.textShadow = 'none';
            pw.setAttribute('data-color', r.color);
            pw.classList.toggle('rs-muted', !!muted);
        }

        // Пилюли всегда в один ряд: по центру над своим мячом; при пересечении раздвигаются от середины между мячами
        // (зазор GAP), не выходя за края; если не помещаются — короткие названия. Хвостик — ломаная к своему мячу.
        function layoutPills() {
            var e = eff(), sw = pills.clientWidth, tr = track.getBoundingClientRect(), sr = pills.getBoundingClientRect();
            // окно fancybox открывается с масштабом (zoom-in-out): rect-ы уменьшены, а offsetWidth — нет → приводим к вёрстке
            var k = (pills.offsetWidth && sr.width) ? sr.width / pills.offsetWidth : 1;
            if (!sw || !(k > 0)) return; // блок скрыт (display:none) — посчитаем при показе
            var xs = [(tr.left - sr.left + pct(e.lo) / 100 * tr.width) / k, (tr.left - sr.left + pct(e.hi) / 100 * tr.width) / k];
            var pws = [pwMin, pwMax];
            var cs = [e.lo, e.hi];
            function place() {
                var w = [pwMin.offsetWidth, pwMax.offsetWidth];
                var left = [xs[0] - w[0] / 2, xs[1] - w[1] / 2];
                if (left[0] + w[0] + GAP > left[1]) {
                    var mid = (xs[0] + xs[1]) / 2;
                    left[0] = mid - GAP / 2 - w[0]; left[1] = mid + GAP / 2;
                }
                // не выходить за края блока, сохраняя зазор
                if (left[0] < 0) { var d = -left[0]; left[0] += d; left[1] = Math.max(left[1], left[0] + w[0] + GAP); }
                if (left[1] + w[1] > sw) { var d2 = left[1] + w[1] - sw; left[1] -= d2; left[0] = Math.min(left[0], left[1] - GAP - w[0]); }
                return { w: w, left: left, fits: left[0] >= -0.5 && left[1] + w[1] <= sw + 0.5 };
            }
            var res = place();
            if (!res.fits && !useShort) { useShort = true; setPill(pwMin, cs[0], st.unlimited); setPill(pwMax, cs[1], st.unlimited); res = place(); }
            else if (res.fits && useShort) {
                // вдруг полные названия уже помещаются (экран шире / мячи разошлись) — пробуем вернуть
                useShort = false; setPill(pwMin, cs[0], st.unlimited); setPill(pwMax, cs[1], st.unlimited);
                var r2 = place();
                if (r2.fits) res = r2; else { useShort = true; setPill(pwMin, cs[0], st.unlimited); setPill(pwMax, cs[1], st.unlimited); res = place(); }
            }
            var H = ROW + TAIL;
            pills.style.height = H + 'px';
            var lines = [root.querySelector('.rs-t-min'), root.querySelector('.rs-t-max')];
            for (var j = 0; j < 2; j++) {
                pws[j].style.left = res.left[j] + 'px'; pws[j].style.top = '0px';
                var col = pws[j].getAttribute('data-color') || '#888', R = ROW / 2;
                // прямая вертикаль строго вниз: x = центр мяча, но не дальше края скругления пилюли
                var lx = Math.max(res.left[j] + R, Math.min(res.left[j] + res.w[j] - R, xs[j]));
                lines[j].setAttribute('points', lx + ',' + (ROW - 2) + ' ' + lx + ',' + (H + 3));
                lines[j].setAttribute('stroke', col);
                lines[j].style.opacity = st.unlimited ? .55 : 1;
            }
        }

        function names() {
            if (st.unlimited) { namesEl.textContent = T.none || '—'; fineVal.textContent = '1.00 … 7.00'; return; }
            var e = eff(), a = levelOf(e.lo), b = levelOf(Math.max(e.lo, e.hi));
            namesEl.textContent = a === b ? ranges[a].name : (ranges[a].name + ' — ' + ranges[b].name);
            fineVal.textContent = fmt(e.lo) + ' … ' + fmt(e.hi);
        }
        function validate() {
            var a = parse(inMin.value), b = parse(inMax.value);
            var bad = a !== null && b !== null && a > b;
            inMax.setCustomValidity(bad ? (T.order || 'min ≤ max') : '');
            root.classList.toggle('rs-invalid', bad);
        }
        function paint() {
            var e = eff();
            hMin.style.left = pct(e.lo) + '%'; hMax.style.left = pct(e.hi) + '%';
            hMin.setAttribute('aria-valuenow', fmt(e.lo)); hMax.setAttribute('aria-valuenow', fmt(e.hi));
            root.classList.toggle('rs-unlimited', st.unlimited);
            paintTrack(e.lo, Math.max(e.lo, e.hi), st.unlimited);
            setPill(pwMin, e.lo, st.unlimited); setPill(pwMax, e.hi, st.unlimited);
            names(); layoutPills(); validate();
        }
        // в поля: граница на краю шкалы = «нет границы» (иначе игроки без рейтинга отсекались бы)
        function writeInputs() {
            var e = eff();
            inMin.value = (st.unlimited || e.lo <= LO) ? '' : fmt(e.lo);
            inMax.value = (st.unlimited || e.hi >= HI) ? '' : fmt(e.hi);
            paint();
            root.dispatchEvent(new CustomEvent('rs:change', { bubbles: true, detail: { min: inMin.value, max: inMax.value } }));
        }

        // ---- перетаскивание (pointer events: палец, мышь, WKWebView/Safari) ----
        function toC(clientX, isMin) {
            var r = track.getBoundingClientRect();
            var x = Math.max(0, Math.min(1, (clientX - r.left) / r.width));
            var c = clampC(Math.round((LO + x * span) / STEP) * STEP);
            // магнит к границам уровней (±0.05): нижняя ручка — к «от», верхняя — к «до» уровня
            var best = null, bd = MAGNET + 1;
            ranges.forEach(function (rg) {
                var b = isMin === false ? rg.to : rg.from, dd = Math.abs(c - b);
                if (dd < bd) { bd = dd; best = b; }
            });
            return best !== null && bd <= MAGNET ? clampC(best) : c;
        }
        function release() { if (st.unlimited) { st.unlimited = false; st.lo = LO; st.hi = HI; } }
        function keys(handle, isMin) {
            handle.addEventListener('keydown', function (ev) {
                var d = (ev.key === 'ArrowLeft' || ev.key === 'ArrowDown') ? -STEP : ((ev.key === 'ArrowRight' || ev.key === 'ArrowUp') ? STEP : 0);
                if (!d) return; ev.preventDefault(); release();
                if (isMin) st.lo = clampC(Math.min(eff().lo + d, eff().hi)); else st.hi = clampC(Math.max(eff().hi + d, eff().lo));
                writeInputs();
            });
        }
        keys(hMin, true); keys(hMax, false);

        // Единая точка входа для пальца/мыши: какая ручка двигается — решает БЛИЖАЙШИЙ центр к точке касания
        // (когда мячи рядом, зоны нажатия перекрываются и «верхний» по слою перехватывал бы обе).
        // Касание вдали от ручки (по треку) — ближайшая ручка прыгает туда и дальше тянется.
        stage.addEventListener('pointerdown', function (ev) {
            if (ev.button !== undefined && ev.button > 0) return;
            var tr = track.getBoundingClientRect();
            if (Math.abs(ev.clientY - (tr.top + tr.height / 2)) > 26) return;      // только полоса шкалы с мячами
            if (ev.clientX < tr.left - 24 || ev.clientX > tr.right + 24) return;
            var e = eff(), xMin = tr.left + pct(e.lo) / 100 * tr.width, xMax = tr.left + pct(e.hi) / 100 * tr.width;
            var dMin = Math.abs(ev.clientX - xMin), dMax = Math.abs(ev.clientX - xMax);
            var isMin = dMin < dMax || (dMin === dMax && ev.clientX < xMin);
            var handle = isMin ? hMin : hMax;
            ev.preventDefault();
            try { stage.setPointerCapture(ev.pointerId); } catch (er) {}
            handle.classList.add('rs-active');
            var apply = function (clientX) {
                release(); var c = toC(clientX, isMin), cur = eff();
                if (isMin) st.lo = Math.min(c, cur.hi); else st.hi = Math.max(c, cur.lo);
                writeInputs();
            };
            if ((isMin ? dMin : dMax) > 22 || st.unlimited) apply(ev.clientX);       // прыжок к точке касания
            var move = function (e2) { if (e2.pointerId === ev.pointerId) apply(e2.clientX); };
            var up = function (e2) {
                if (e2 && e2.pointerId !== undefined && e2.pointerId !== ev.pointerId) return;
                try { stage.releasePointerCapture(ev.pointerId); } catch (er) {}
                handle.classList.remove('rs-active');
                stage.removeEventListener('pointermove', move);
                stage.removeEventListener('pointerup', up);
                stage.removeEventListener('pointercancel', up);
                stage.removeEventListener('lostpointercapture', up);
            };
            stage.addEventListener('pointermove', move);
            stage.addEventListener('pointerup', up);
            stage.addEventListener('pointercancel', up);
            stage.addEventListener('lostpointercapture', up);
        });

        if (clearBtn) clearBtn.addEventListener('click', function () { st.lo = null; st.hi = null; st.unlimited = true; writeInputs(); });

        // ---- тонкая настройка: два поля (запятая → точка делает общий обработчик .vp-rr-input) ----
        fineBtn.addEventListener('click', function () {
            var open = fineBox.classList.toggle('hidden') === false;
            fineBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        function fromInputs() {
            var a = parse(inMin.value), b = parse(inMax.value);
            st.lo = a; st.hi = b; st.unlimited = a === null && b === null;
            paint(); // поля не перезаписываем, пока пользователь печатает
        }
        [inMin, inMax].forEach(function (el) { el.addEventListener('input', fromInputs); el.addEventListener('blur', fromInputs); });

        window.addEventListener('resize', layoutPills);
        layouts.push({ root: root, fn: layoutPills });
        fromInputs();
        // шрифты/раскладка могут догрузиться позже
        setTimeout(layoutPills, 150);
        if (window.ResizeObserver) { try { new ResizeObserver(layoutPills).observe(stage); } catch (e) {} }
    }

    // поля .vp-rr-input (в т.ч. «тонкая настройка»): запятая → точка, два знака, 1.00–7.00
    function clean(v) {
        v = String(v).replace(',', '.').replace(/[^0-9.]/g, '');
        var p = v.split('.');
        if (p.length > 2) v = p[0] + '.' + p.slice(1).join('');
        if (v.indexOf('.') >= 0) { var q = v.split('.'); v = q[0] + '.' + q[1].slice(0, 2); }
        return v;
    }
    function okv(v) { var n = parseFloat(v); return v !== '' && !isNaN(n) && n >= 1 && n <= 7; }
    document.addEventListener('input', function (e) {
        var el = e.target; if (!el.classList || !el.classList.contains('vp-rr-input')) return;
        var v = clean(el.value); if (el.value !== v) el.value = v;
    }, true);
    document.addEventListener('focusout', function (e) {
        var el = e.target; if (!el.classList || !el.classList.contains('vp-rr-input')) return;
        var v = clean(el.value);
        if (v !== '' && okv(v)) el.value = parseFloat(v).toFixed(2);
        else if (v !== '') el.value = v; // вне 1.00–7.00: игнорируется ползунком, ошибку покажет сервер/валидатор
    }, true);

    function boot() { document.querySelectorAll('.rs-root').forEach(init); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
    window.VPRatingSlider = { init: init, boot: boot };
})();
