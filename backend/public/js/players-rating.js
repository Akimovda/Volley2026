/* «Рейтинг игроков»: фильтр (окно fancybox inline на телефоне/планшете, панель слева от 1024px), выпадающие списки города и школы
   (разметка и стили fgx-*, как на /events), поиск, счётчик «Показать N». */
(function () {
    'use strict';
    var form = document.getElementById('prf');
    if (!form) return;
    var $ = function (id) { return document.getElementById(id); };
    var host = $('prFilter');
    var data = {};
    try { data = JSON.parse(($('prPickData') || {}).textContent || '{}'); } catch (e) {}
    var wide = function () { return window.matchMedia('(min-width: 1024px)').matches; };

    // поля фильтра при открытии в fancybox оказываются вне <form> — привязываем их к форме атрибутом form
    if (host) host.querySelectorAll('input, select, textarea, button[type=submit]').forEach(function (el) { el.setAttribute('form', 'prf'); });

    function openFilter(after) {
        if (wide() || !host) { after && after(); return; }
        if (!(window.jQuery && jQuery.fancybox)) { return; }
        jQuery.fancybox.open({
            src: '#prFilter', type: 'inline',
            opts: { hideScrollbar: false, touch: false, toolbar: false, infobar: false, arrows: false, smallBtn: false, animationEffect: 'zoom-in-out', transitionEffect: 'zoom-in-out',
                baseClass: 'events-filter-fancybox pr-filter-fancybox', afterShow: function () { after && after(); } }
        });
    }
    // свой крестик внутри окна (панель fancybox убрана); крестик живёт в панели слева на широком экране скрыт CSS
    document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('[data-pr-close]') && window.jQuery && jQuery.fancybox) { e.preventDefault(); jQuery.fancybox.close(); } });
    var fb = $('prFilterBtn'); fb && fb.addEventListener('click', function () { openFilter(); });

    // ───── поиск по имени ─────
    var sBtn = $('prSearchBtn'), sBox = $('prSearch');
    sBtn && sBtn.addEventListener('click', function () {
        var open = sBox.classList.toggle('is-open');
        sBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) { var i = sBox.querySelector('input'); i && i.focus(); }
    });

    // живой поиск (страница «Связки и команды»): без кнопки, применяется через паузу после ввода
    if (form.hasAttribute('data-live-search') && sBox) {
        var sIn = sBox.querySelector('input'), sTimer = null, sVal = sIn ? sIn.value : '';
        sIn && sIn.addEventListener('input', function () {
            clearTimeout(sTimer);
            sTimer = setTimeout(function () { if (sIn.value !== sVal) form.submit(); }, 700);
        });
    }

    // вкладки сортировки: затухание у правого края, пока есть что прокручивать
    var tabs = document.querySelector('.pr-tabs'), wrap = tabs && tabs.parentNode;
    if (tabs && wrap) {
        var chk = function () { wrap.classList.toggle('is-end', tabs.scrollLeft + tabs.clientWidth >= tabs.scrollWidth - 4); };
        tabs.addEventListener('scroll', chk, { passive: true }); window.addEventListener('resize', chk); chk();
        var on = tabs.querySelector('.is-on'); if (on && tabs.scrollWidth > tabs.clientWidth) tabs.scrollLeft = Math.max(0, on.offsetLeft - 24);
    }

    // ───── выпадающие списки «Город» / «Школа» (как fgx-dd на /events: список с поиском раскрывается на месте) ─────
    var T = data.i18n || {};
    var dds = {};
    function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
    function norm(s) { return String(s || '').toLowerCase().replace(/ё/g, 'е'); }
    function valOf(kind) { return parseInt($(kind === 'city' ? 'prCityVal' : 'prSchoolVal').value, 10) || 0; }
    function itemsOf(kind) {
        var d = data[kind]; if (!d) return [];
        var list = d.items.slice();
        if (kind === 'school') {
            var city = valOf('city');
            if (city) list.sort(function (a, b) { return ((b.city_id === city) - (a.city_id === city)) || a.name.localeCompare(b.name, 'ru'); });
        }
        return list;
    }
    function renderBtn(kind) {
        var d = data[kind], v = valOf(kind), it = null;
        (d.items || []).forEach(function (x) { if (x.id === v) it = x; });
        dds[kind].btn.innerHTML = '<span class="fgx-btn-t">' + esc(it ? it.name : d.any) + '</span><svg class="fgx-chev" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>';
    }
    function renderList(kind) {
        var dd = dds[kind], d = data[kind], v = valOf(kind), q = norm(dd.q), html = '';
        html += '<div class="fgx-search"><input type="text" autocomplete="off" placeholder="' + esc(T.search) + '" value="' + esc(dd.q) + '"></div>';
        var shown = 0;
        if (!q) { shown++; html += '<button type="button" class="fgx-opt' + (v === 0 ? ' is-sel' : '') + '" role="option" data-v="0"><span class="fgx-opt-t">' + esc(d.any) + '</span></button>'; }
        itemsOf(kind).forEach(function (it) {
            if (q && norm(it.name).indexOf(q) === -1) return;
            shown++;
            html += '<button type="button" class="fgx-opt' + (it.id === v ? ' is-sel' : '') + '" role="option" data-v="' + it.id + '"><span class="fgx-opt-t">' + esc(it.name) + '</span></button>';
        });
        if (!shown) html += '<div class="fgx-empty">' + esc(T.empty) + '</div>';
        dd.list.innerHTML = html;
    }
    function closeAll(except) {
        Object.keys(dds).forEach(function (k) {
            if (k === except) return;
            dds[k].list.hidden = true; dds[k].btn.setAttribute('aria-expanded', 'false'); dds[k].el.classList.remove('is-open');
        });
    }
    function openDD(kind) {
        var dd = dds[kind];
        if (!dd.list.hidden) { closeAll(); return; }
        closeAll(kind); dd.q = ''; renderList(kind);
        dd.list.hidden = false; dd.btn.setAttribute('aria-expanded', 'true'); dd.el.classList.add('is-open');
        var sel = dd.list.querySelector('.is-sel');
        if (sel) dd.list.scrollTop = Math.max(0, sel.offsetTop - 60);
    }
    ['city', 'school'].forEach(function (kind) {
        var el = document.querySelector('[data-pr-dd="' + kind + '"]');
        if (!el || !data[kind]) return;
        var dd = dds[kind] = { el: el, btn: el.querySelector('.fgx-btn'), list: el.querySelector('.fgx-list'), q: '' };
        renderBtn(kind);
        dd.btn.addEventListener('click', function (e) { e.preventDefault(); openDD(kind); });
        dd.list.addEventListener('click', function (e) {
            var b = e.target.closest('.fgx-opt'); if (!b) return;
            e.preventDefault();
            var id = parseInt(b.getAttribute('data-v'), 10) || 0;
            $(kind === 'city' ? 'prCityVal' : 'prSchoolVal').value = id || (kind === 'city' ? 0 : '');
            if (kind === 'city' && dds.school) { $('prSchoolVal').value = ''; renderBtn('school'); }   // школа другого города не нужна
            renderBtn(kind); closeAll(); scheduleCount();
        });
        dd.list.addEventListener('input', function (e) {
            if (!e.target.closest('.fgx-search')) return;
            dd.q = e.target.value; var pos = e.target.selectionStart;
            renderList(kind);
            var inp = dd.list.querySelector('.fgx-search input');
            if (inp) { inp.focus(); try { inp.setSelectionRange(pos, pos); } catch (x) {} }
        });
    });
    document.addEventListener('click', function (e) { if (!e.target.closest('.fgx-dd')) closeAll(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAll(); });

    // чипы «+ Школа» / период: открыть фильтр (на широком экране он уже на странице)
    document.querySelectorAll('[data-open-filter]').forEach(function (b) {
        b.addEventListener('click', function () {
            var k = b.getAttribute('data-open-filter');
            openFilter(function () {
                if (k === 'school' && dds.school) openDD('school');
                else if (k === 'period') { var s = $('prSeason'); s && s.focus(); }
            });
        });
    });

    // ───── «Показать N игроков» ─────
    var timer = null, seq = 0;
    function params() {
        var fd = new FormData(form), sp = new URLSearchParams();
        fd.forEach(function (v, k) { if (v !== '' || k === 'city') sp.append(k, v); });
        sp.delete('sort'); sp.delete('search'); sp.delete('dir');
        return sp;
    }
    function scheduleCount() {
        clearTimeout(timer);
        timer = setTimeout(function () {
            var my = ++seq, btn = $('prShow');
            fetch(form.getAttribute('data-count-url') + '?' + params().toString(), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) { if (my === seq && btn) btn.textContent = btn.getAttribute('data-tpl').replace(':n', j.n); })
                .catch(function () {});
        }, 300);
    }
    // окно фильтра живёт вне формы (fancybox) — слушаем документ
    function inFilter(e) { return e.target && e.target.closest && e.target.closest('#prFilter, #prf'); }
    document.addEventListener('change', function (e) { if (inFilter(e)) scheduleCount(); });
    document.addEventListener('rs:change', function (e) { if (inFilter(e)) scheduleCount(); });
    form.addEventListener('submit', function () {
        Array.prototype.forEach.call(form.elements, function (el) {
            if (!el.name || el.name === 'city' || el.name === 'direction' || el.name === 'sort' || el.name === 'dir') return;
            if ((el.type === 'radio' || el.type === 'checkbox') && !el.checked) return;
            if (el.value === '') el.disabled = true;
        });
    });
})();
