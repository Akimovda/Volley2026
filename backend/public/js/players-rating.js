/* «Рейтинг игроков»: шторка фильтра, выбор города/школы, поиск, счётчик «Показать N». */
(function () {
    'use strict';
    var form = document.getElementById('prf');
    if (!form) return;
    var $ = function (id) { return document.getElementById(id); };
    var sheet = $('prFilter'), backdrop = $('prBackdrop'), picker = $('prPicker');
    var data = {};
    try { data = JSON.parse(($('prPickData') || {}).textContent || '{}'); } catch (e) {}
    var wide = function () { return window.matchMedia('(min-width: 1024px)').matches; };

    function openSheet() {
        if (wide()) return;
        sheet.classList.add('is-open'); backdrop.hidden = false; document.body.classList.add('pr-lock');
    }
    function closeSheet() {
        closePicker();
        sheet.classList.remove('is-open'); backdrop.hidden = true; document.body.classList.remove('pr-lock');
    }
    $('prFilterBtn') && $('prFilterBtn').addEventListener('click', openSheet);
    $('prFilterClose') && $('prFilterClose').addEventListener('click', closeSheet);
    backdrop && backdrop.addEventListener('click', closeSheet);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { if (!picker.hidden) closePicker(); else closeSheet(); } });

    // вкладки сортировки: затухание у правого края, пока есть что прокручивать
    var tabs = document.querySelector('.pr-tabs'), wrap = tabs && tabs.parentNode;
    if (tabs && wrap) {
        var chk = function () { wrap.classList.toggle('is-end', tabs.scrollLeft + tabs.clientWidth >= tabs.scrollWidth - 4); };
        tabs.addEventListener('scroll', chk, { passive: true }); window.addEventListener('resize', chk); chk();
        var on = tabs.querySelector('.is-on'); if (on && tabs.scrollWidth > tabs.clientWidth) tabs.scrollLeft = Math.max(0, on.offsetLeft - 24);
    }

    var sBtn = $('prSearchBtn'), sBox = $('prSearch');
    sBtn && sBtn.addEventListener('click', function () {
        var open = sBox.classList.toggle('is-open');
        sBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) { var i = sBox.querySelector('input'); i && i.focus(); }
    });

    // ───── выбор города / школы ─────
    var cur = null;
    function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function items(kind) {
        var d = data[kind]; if (!d) return [];
        var list = d.items.slice();
        if (kind === 'school') {
            var city = parseInt($('prCityVal').value, 10) || 0;
            if (city) list.sort(function (a, b) { return ((b.city_id === city) - (a.city_id === city)) || a.name.localeCompare(b.name, 'ru'); });
        }
        return list;
    }
    function render(q) {
        var d = data[cur], val = parseInt($(cur === 'city' ? 'prCityVal' : 'prSchoolVal').value, 10) || 0, box = $('prPickList');
        q = (q || '').trim().toLowerCase();
        var html = '';
        if (!q) html += '<button type="button" class="pr-pick-item' + (val === 0 ? ' is-on' : '') + '" data-id="0">' + esc(d.any) + '</button>';
        var n = 0;
        items(cur).forEach(function (it) {
            if (q && it.name.toLowerCase().indexOf(q) === -1) return;
            n++;
            html += '<button type="button" class="pr-pick-item' + (val === it.id ? ' is-on' : '') + '" data-id="' + it.id + '">' + esc(it.name) + '</button>';
        });
        if (q && !n) html = '<div class="pr-pick-none">' + esc(box.getAttribute('data-none')) + '</div>';
        box.innerHTML = html;
    }
    function openPicker(kind) {
        if (!data[kind]) return;
        cur = kind; $('prPickTitle').textContent = data[kind].title; $('prPickSearch').value = '';
        render(''); picker.hidden = false;
        if (!wide()) setTimeout(function () { $('prPickSearch').focus(); }, 60);
    }
    function closePicker() { if (picker) picker.hidden = true; cur = null; }
    document.querySelectorAll('[data-pick]').forEach(function (b) { b.addEventListener('click', function () { openPicker(b.getAttribute('data-pick')); }); });
    $('prPickBack') && $('prPickBack').addEventListener('click', closePicker);
    $('prPickSearch') && $('prPickSearch').addEventListener('input', function () { render(this.value); });
    $('prPickList') && $('prPickList').addEventListener('click', function (e) {
        var b = e.target.closest('.pr-pick-item'); if (!b || !cur) return;
        var id = parseInt(b.getAttribute('data-id'), 10) || 0, d = data[cur];
        var hid = $(cur === 'city' ? 'prCityVal' : 'prSchoolVal'), lbl = $(cur === 'city' ? 'prCityLbl' : 'prSchoolLbl');
        hid.value = id || (cur === 'city' ? 0 : '');
        lbl.textContent = id ? (d.items.filter(function (x) { return x.id === id; })[0] || {}).name : d.any;
        if (cur === 'city') { $('prSchoolVal').value = ''; $('prSchoolLbl').textContent = data.school.any; }   // школа другого города не нужна
        closePicker(); scheduleCount();
    });
    document.querySelectorAll('[data-open-filter]').forEach(function (b) {
        b.addEventListener('click', function () {
            var k = b.getAttribute('data-open-filter');
            openSheet();
            if (k === 'school') openPicker('school'); else if (k === 'period') { var s = $('prSeason'); s && s.focus(); }
        });
    });

    // ───── «Показать N игроков» ─────
    var timer = null, seq = 0, btn = $('prShow');
    function params() {
        var fd = new FormData(form), sp = new URLSearchParams();
        fd.forEach(function (v, k) { if (v !== '' || k === 'city') sp.append(k, v); });
        sp.delete('sort'); sp.delete('search');
        return sp;
    }
    function scheduleCount() {
        clearTimeout(timer);
        timer = setTimeout(function () {
            var my = ++seq;
            fetch(form.getAttribute('data-count-url') + '?' + params().toString(), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) { if (my === seq && btn) btn.textContent = btn.getAttribute('data-tpl').replace(':n', j.n); })
                .catch(function () {});
        }, 300);
    }
    form.addEventListener('change', scheduleCount);
    form.addEventListener('rs:change', scheduleCount);
    form.addEventListener('submit', function () {
        form.querySelectorAll('input[name],select[name]').forEach(function (el) {
            if (el.name === 'city' || el.name === 'direction' || el.name === 'sort') return;
            if ((el.type === 'radio' || el.type === 'checkbox') && !el.checked) return;
            if (el.value === '') el.disabled = true;
        });
    });
    $('prReset') && $('prReset').addEventListener('click', function (e) { /* обычная ссылка: сброс всех фильтров, город — «все» */ });
})();
