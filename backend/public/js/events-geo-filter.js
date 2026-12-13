/* Гео-фильтр /events (поп-ап): страна (с флагами) → город (с поиском) → локация. Данные — data-fgx на #fgxGeo. */
(function () {
	'use strict';
	var root = document.getElementById('fgxGeo');
	if (!root) return;
	var D;
	try { D = JSON.parse(root.getAttribute('data-fgx')); } catch (e) { return; }
	var tree = D.tree || [], T = D.i18n || {};
	var st = { country: D.country || 'all', city: String(D.city || 'all'), location: D.location || '' };

	function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
	function norm(s) { return String(s || '').toLowerCase().replace(/ё/g, 'е'); }
	function byCode(c) { for (var i = 0; i < tree.length; i++) if (tree[i].code === c) return tree[i]; return null; }
	function cityInfo(id) {
		for (var i = 0; i < tree.length; i++) for (var j = 0; j < tree[i].cities.length; j++)
			if (String(tree[i].cities[j].id) === String(id)) return { c: tree[i], city: tree[i].cities[j] };
		return null;
	}
	function flagImg(url) { return url ? '<img class="fgx-flag" src="' + esc(url) + '" alt="" width="24" height="16" loading="lazy">' : '<span class="fgx-flag fgx-flag--none"></span>'; }

	var dds = {};
	['country', 'city', 'location'].forEach(function (n) {
		var el = root.querySelector('[data-fgx-dd="' + n + '"]');
		dds[n] = { el: el, btn: el.querySelector('.fgx-btn'), list: el.querySelector('.fgx-list'), input: root.querySelector('input[name="' + n + '"]'), q: '' };
	});

	function items(name) {
		var out = [], i, j;
		if (name === 'country') {
			out.push({ v: 'all', label: T.all, flag: '' });
			tree.forEach(function (c) { out.push({ v: c.code, label: c.name, flag: c.flag }); });
		} else if (name === 'city') {
			out.push({ v: 'all', label: T.all });
			var list = [];
			tree.forEach(function (c) {
				if (st.country !== 'all' && c.code !== st.country) return;
				c.cities.forEach(function (ct) { list.push({ v: String(ct.id), label: ct.name, sub: ct.sub, flag: st.country === 'all' ? c.flag : '' }); });
			});
			if (st.country === 'all') list.sort(function (a, b) { return norm(a.label) < norm(b.label) ? -1 : 1; });
			out = out.concat(list);
		} else {
			out.push({ v: '', label: T.all });
			var seen = {}, names = [];
			tree.forEach(function (c) {
				if (st.country !== 'all' && c.code !== st.country) return;
				c.cities.forEach(function (ct) {
					if (st.city !== 'all' && String(ct.id) !== st.city) return;
					ct.locs.forEach(function (l) { if (!seen[l]) { seen[l] = 1; names.push(l); } });
				});
			});
			names.sort(function (a, b) { return norm(a) < norm(b) ? -1 : 1; });
			names.forEach(function (l) { out.push({ v: l, label: l }); });
		}
		return out;
	}
	function cur(name) { return name === 'country' ? st.country : name === 'city' ? st.city : st.location; }

	function renderBtn(name) {
		var v = cur(name), all = items(name), it = null;
		for (var i = 0; i < all.length; i++) if (all[i].v === v) { it = all[i]; break; }
		if (!it) { it = all[0]; }
		var flag = '';
		if (name === 'country') { var c = byCode(v); flag = c ? flagImg(c.flag) : ''; }
		dds[name].btn.innerHTML = flag + '<span class="fgx-btn-t">' + esc(it.label) + '</span><svg class="fgx-chev" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>';
		dds[name].input.value = v;
	}
	function renderList(name) {
		var d = dds[name], all = items(name), v = cur(name), html = '';
		var showSearch = name === 'city' || all.length > 9;
		var q = norm(d.q);
		if (showSearch) html += '<div class="fgx-search"><input type="text" autocomplete="off" placeholder="' + esc(T.search) + '" value="' + esc(d.q) + '"></div>';
		var shown = 0;
		all.forEach(function (it, idx) {
			if (q && idx > 0 && norm(it.label + ' ' + (it.sub || '')).indexOf(q) === -1) return;
			if (q && idx === 0) return;
			shown++;
			html += '<button type="button" class="fgx-opt' + (it.v === v ? ' is-sel' : '') + '" role="option" data-v="' + esc(it.v) + '">' + (name === 'country' && it.v !== 'all' ? flagImg(it.flag) : (it.flag ? flagImg(it.flag) : '')) +
				'<span class="fgx-opt-t">' + esc(it.label) + (it.sub ? ' <small>' + esc(it.sub) + '</small>' : '') + '</span></button>';
		});
		if (!shown) html += '<div class="fgx-empty">' + esc(T.empty) + '</div>';
		d.list.innerHTML = html;
	}
	function closeAll(except) {
		Object.keys(dds).forEach(function (n) {
			if (n === except) return;
			dds[n].list.hidden = true; dds[n].btn.setAttribute('aria-expanded', 'false'); dds[n].el.classList.remove('is-open');
		});
	}
	function open(name) {
		var d = dds[name];
		if (!d.list.hidden) { closeAll(); return; }
		closeAll(name);
		d.q = '';
		renderList(name);
		d.list.hidden = false; d.btn.setAttribute('aria-expanded', 'true'); d.el.classList.add('is-open');
		var inp = d.list.querySelector('.fgx-search input');
		if (inp && !('ontouchstart' in window)) inp.focus();
		var sel = d.list.querySelector('.is-sel');
		if (sel && d.list.scrollTo) d.list.scrollTop = Math.max(0, sel.offsetTop - 60);
	}
	function refreshAll() { ['country', 'city', 'location'].forEach(renderBtn); }

	function pick(name, v) {
		if (name === 'country') { st.country = v; st.city = 'all'; st.location = ''; }
		else if (name === 'city') {
			st.city = v; st.location = '';
			if (v !== 'all') { var inf = cityInfo(v); if (inf) st.country = inf.c.code; }
		} else { st.location = v; }
		refreshAll(); closeAll();
	}

	Object.keys(dds).forEach(function (n) {
		var d = dds[n];
		d.btn.addEventListener('click', function (e) { e.preventDefault(); open(n); });
		d.list.addEventListener('click', function (e) {
			var b = e.target.closest('.fgx-opt');
			if (b) { e.preventDefault(); pick(n, b.getAttribute('data-v')); }
		});
		d.list.addEventListener('input', function (e) {
			if (!e.target.closest('.fgx-search')) return;
			d.q = e.target.value;
			var pos = e.target.selectionStart;
			renderList(n);
			var inp = d.list.querySelector('.fgx-search input');
			if (inp) { inp.focus(); try { inp.setSelectionRange(pos, pos); } catch (x) {} }
		});
	});
	document.addEventListener('click', function (e) { if (!e.target.closest('.fgx-dd')) closeAll(); });
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAll(); });

	// страна/город из данных, которых нет в дереве (удалены): сбрасываем на «Все»
	if (st.country !== 'all' && !byCode(st.country)) st.country = 'all';
	if (st.city !== 'all' && !cityInfo(st.city)) st.city = 'all';
	refreshAll();
})();
