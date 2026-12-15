/* «Связки и команды»: окна «Совместные игры» и «Состав» (fancybox inline без панели fancybox, свой крестик). Данные — JSON #ptData. */
(function () {
    'use strict';
    var el = document.getElementById('ptData');
    if (!el) return;
    var D = {}; try { D = JSON.parse(el.textContent || '{}'); } catch (e) { return; }
    var T = D.i18n || {}, modals = D.modals || {}, games = D.games || {};
    var $ = function (id) { return document.getElementById(id); };
    function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
    function ava(url, ini, cls) { return url ? '<img class="pt-av ' + (cls || '') + '" src="' + esc(url) + '" alt="" loading="lazy">' : '<span class="pt-av pr-ini ' + (cls || '') + '">' + esc(ini || '·') + '</span>'; }
    function open(id) {
        if (!(window.jQuery && jQuery.fancybox)) return;
        jQuery.fancybox.open({ src: '#' + id, type: 'inline', opts: { hideScrollbar: false, touch: false, toolbar: false, infobar: false, arrows: false, smallBtn: false,
            animationEffect: 'zoom-in-out', transitionEffect: 'zoom-in-out', baseClass: 'events-filter-fancybox pr-filter-fancybox pt-fancybox' } });
    }
    function rowOf(key) { return document.querySelector('.pt-row[data-key="' + (window.CSS && CSS.escape ? CSS.escape(key) : key) + '"]'); }
    function stats(key) {
        var r = rowOf(key), g = r ? parseInt(r.getAttribute('data-m'), 10) || 0 : 0, w = r ? parseInt(r.getAttribute('data-w'), 10) || 0 : 0;
        return { g: g, w: w, l: Math.max(0, g - w), p: g ? Math.round(w / g * 100) : 0 };
    }
    function head(m) {
        var av = (m.size === 2 && !m.avatar && m.players && m.players.length === 2) ? m.players.map(function (p) { return ava(p.avatar, p.ini1 || p.ini, 'pt-av--lg'); }).join('') : ava(m.avatar, (m.title || '?').charAt(0).toUpperCase(), 'pt-av--lg');
        var sub = [D.dirLabel, m.scheme_label, String(T.playersN).replace(':n', m.size)].filter(Boolean).join(' · ');
        return '<div class="pt-mh-ava">' + av + '</div><div class="pt-mh-t"><b>' + esc(m.title) + '</b><small>' + esc(sub) + '</small></div>';
    }
    function tiles(items) { return items.map(function (t) { return '<div class="pt-tile"><b' + (t.cls ? ' class="' + t.cls + '"' : '') + '>' + esc(t.v) + '</b><small>' + esc(t.l) + '</small></div>'; }).join(''); }
    function foot(m, other) {
        var h = '<button type="button" class="btn btn-outline" data-pt-go="' + other.go + '" data-key="' + esc(other.key) + '">' + esc(other.label) + '</button>';
        if (m.url) h += '<a class="btn" href="' + esc(m.url) + '">' + esc(T.teamPage) + '</a>';
        return h;
    }

    // ───── «Совместные игры» ─────
    var shown = 0, cur = [];
    function renderGames() {
        var html = '', medals = { 1: 'pt-pl1', 2: 'pt-pl2', 3: 'pt-pl3' };
        cur.slice(0, shown).forEach(function (g) {
            var meta = [g.date, g.city, g.venue].filter(Boolean).join(' · ');
            var res = g.place ? '' : '<span class="pt-chip-res">' + esc(String(T.resChip).replace(':w', g.wins).replace(':m', g.matches)) + '</span>';
            html += '<div class="pt-trn' + (g.place ? '' : ' pt-trn--nop') + '">' + (g.place ? '<span class="pt-place ' + (medals[g.place] || '') + '">' + esc(g.place) + '</span>' : '') + '<div class="pt-trn-t"><a href="' + esc(g.url) + '" title="' + esc(T.open) + '">' + esc(g.title) + '</a>' +
                '<small>' + esc(meta) + '</small>' + (g.place ? '<small>' + esc(String(T.row).replace(':m', g.matches).replace(':w', g.wins)) + '</small>' : '') + '</div>' + res + '</div>';
        });
        $('ptGamesList').innerHTML = html || '<div class="pt-empty">' + esc(T.empty) + '</div>';
        $('ptGamesMore').hidden = shown >= cur.length;
    }
    function openGames(key) {
        var m = modals[key]; if (!m) return;
        var s = stats(key);
        $('ptGamesHead').innerHTML = head(m);
        $('ptGamesTiles').innerHTML = tiles([{ v: s.g, l: T.gamesTogether }, { v: s.w + '–' + s.l, l: T.matches }, { v: s.p + '%', l: T.winrate, cls: 'pt-green' }]);
        cur = games[key] || []; shown = Math.min(10, cur.length); renderGames();
        $('ptGamesFoot').innerHTML = foot(m, { go: 'roster', key: key, label: T.btnRoster });
        open('ptGamesModal');
    }
    var more = $('ptGamesMore');
    more && more.querySelector('button').addEventListener('click', function () { shown = Math.min(cur.length, shown + 10); renderGames(); });

    // ───── «Состав» ─────
    function openRoster(key) {
        var m = modals[key]; if (!m) return;
        var s = stats(key);
        $('ptRosterHead').innerHTML = head(m);
        $('ptRosterTiles').innerHTML = tiles([{ v: s.g, l: T.gamesTogether }, { v: s.p + '%', l: T.winrate, cls: 'pt-green' }, { v: m.avg || '—', l: T.avg }]);
        var html = '';
        (m.players || []).forEach(function (p) {
            html += '<a class="pt-pl" href="' + esc(p.url) + '">' + ava(p.avatar, p.ini) +
                '<span class="pt-pl-n"><b>' + esc(p.name) + '</b>' + ((p.position || p.captain) ? '<small>' + esc([p.captain ? T.captain : '', p.position].filter(Boolean).join(' · ')) + '</small>' : '') + '</span>' +
                '<span class="pt-pl-r">' + (p.rating ? '<i class="pr-dot" style="background:' + esc(p.color) + '"></i><b>' + esc(p.rating) + '</b>' : '<small>' + esc(T.unrated) + '</small>') + '</span></a>';
        });
        $('ptRosterList').innerHTML = html;
        $('ptRosterFoot').innerHTML = foot(m, { go: 'games', key: key, label: String(T.btnGames).replace(':n', s.g) });
        open('ptRosterModal');
    }

    document.addEventListener('click', function (e) {
        var t = e.target; if (!t.closest) return;
        var close = t.closest('[data-pt-close]'); if (close) { e.preventDefault(); jQuery.fancybox.close(); return; }
        var go = t.closest('[data-pt-go]');
        if (go) { e.preventDefault(); var k = go.getAttribute('data-key'), g = go.getAttribute('data-pt-go'); jQuery.fancybox.close(true); setTimeout(function () { g === 'roster' ? openRoster(k) : openGames(k); }, 60); return; }
        var n = t.closest('.pt-name-link'), g2 = t.closest('.pt-games-link');
        if (n) { e.preventDefault(); e.stopPropagation(); openRoster(n.getAttribute('data-roster')); return; }
        if (g2) { e.preventDefault(); e.stopPropagation(); openGames(g2.getAttribute('data-games')); return; }
        var row = t.closest('.pt-row[data-key]');
        if (row && !t.closest('a')) openGames(row.getAttribute('data-key'));
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        var row = e.target.closest && e.target.closest('.pt-row[data-key]');
        if (row && e.target === row) openGames(row.getAttribute('data-key'));
    });
})();
