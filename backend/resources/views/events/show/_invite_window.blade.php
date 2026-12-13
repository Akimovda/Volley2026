@php
	$__invT = ['send' => __('invite_window.send', ['n' => ':n']), 'zero' => __('invite_window.send_zero'), 'radius' => __('invite_window.radius', ['n' => ':n']), 'loading' => __('invite_window.loading'), 'error' => __('invite_window.error'), 'empty' => __('invite_window.empty'), 'avail' => __('invite_window.avail', ['n' => ':n']), 'copied' => __('invite_window.copied')];
	$__invTz = \App\Support\DateTime::effectiveUserTz(auth()->user());
	$__invStart = $occurrence->starts_at ? $occurrence->starts_at->copy()->setTimezone($__invTz) : null;
@endphp
<style>
	/* окно приглашения — не галерея: без панели fancybox и стрелок (закрытие и «Поделиться» — в шапке окна) */
	.invw-fb .fancybox-toolbar, .invw-fb .fancybox-navigation, .invw-fb .fancybox-infobar, .invw-fb .fancybox-button--close { display: none !important; }
	#invite-modal { --invw-ok: #247f1c; --invw-ok-bg: rgba(36,127,28,.09); --invw-line: rgba(0,0,0,.1); }
	body.dark #invite-modal { --invw-ok: #8bde9b; --invw-ok-bg: rgba(139,222,155,.12); --invw-line: rgba(255,255,255,.14); }
	.invw-head { display: grid; grid-template-columns: 4.4rem 1fr 4.4rem; align-items: center; gap: .4rem; margin: -.6rem 0 .8rem; }
	.invw-title { margin: 0; text-align: center; font-size: 2rem; line-height: 1.2; }
	.invw-hbtn { width: 4.4rem; height: 4.4rem; display: inline-flex; align-items: center; justify-content: center; background: none; border: 0; padding: 0; color: inherit; cursor: pointer; border-radius: 50%; }
	.invw-toast { text-align: center; font-size: 1.3rem; color: var(--invw-ok); margin: -.4rem 0 .6rem; }
	.invw-line { margin: 0 0 1rem; opacity: .85; font-size: 1.4rem; }
	#invite-player-form { display: flex; flex-direction: column; max-height: calc(100vh - 18rem); max-height: calc(100dvh - 18rem); min-height: 0; }
	.invw-search { position: relative; flex: none; }
	.invw-search > svg { position: absolute; left: 1.2rem; top: 50%; transform: translateY(-50%); opacity: .55; pointer-events: none; }
	#invite-player-form .invw-search input { padding-left: 4.6rem; padding-right: 4.6rem; }
	.invw-search .invw-sx { position: absolute; right: 0; top: 0; width: 4.4rem; height: 100%; background: none; border: 0; color: inherit; opacity: .6; font-size: 2.2rem; cursor: pointer; }
	.invw-scroll { flex: 1 1 auto; min-height: 0; overflow-y: auto; -webkit-overflow-scrolling: touch; }
	.invw-radius { margin: .6rem 0 .2rem; }
	#invite-player-form .invw-radius label { display: block; margin-bottom: .2rem; font-size: 1.4rem; font-weight: 600; }
	.invw-radius input[type=range] { width: 100%; min-height: 3.6rem; }
	.invw-city { display: flex; align-items: center; gap: .6rem; margin-top: .8rem; }
	#invite-player-form .invw-city label { flex: none; margin: 0; font-size: 1.4rem; }
	.invw-city select { flex: 1; min-width: 0; }
	.invw-x { min-width: 4.4rem; min-height: 4.4rem; font-size: 2.2rem; background: none; border: 0; color: inherit; cursor: pointer; }
	.invw-geo { display: flex; align-items: center; gap: .8rem; min-height: 4.4rem; margin-top: .4rem; }
	.invw-geo input { width: 2.2rem; height: 2.2rem; }
	.invw-meta { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin: .8rem 0 .2rem; font-size: 1.4rem; }
	.invw-meta span { opacity: .75; }
	.invw-reset { min-height: 4.4rem; padding: 0 .4rem; background: none; border: 0; color: inherit; font: inherit; text-decoration: underline; cursor: pointer; }
	.invw-reset[hidden] { display: none; }
	.invw-list { margin: .2rem 0 1rem; min-height: 6rem; }
	#invite-player-form .invw-row { position: relative; display: flex; margin-bottom: .2rem; font-size: inherit; font-weight: inherit; align-items: center; gap: 1.2rem; min-height: max(6rem, 60px); margin: .2rem 0; padding: .6rem 1rem; cursor: pointer; border: 2px solid transparent; border-radius: 1.2rem; -webkit-tap-highlight-color: transparent; }
	#invite-player-form .invw-row.is-sel { border-color: var(--invw-ok); background: var(--invw-ok-bg); }
	.invw-row input { position: absolute; opacity: 0; width: 1px; height: 1px; pointer-events: none; }
	.invw-ava { width: max(4.4rem, 44px); height: max(4.4rem, 44px); min-width: max(4.4rem, 44px); border-radius: 50%; object-fit: cover; flex: none; }
	.invw-main { display: flex; flex-direction: column; min-width: 0; flex: 1; }
	.invw-name { display: block; font-size: 1.6rem; font-weight: 600; line-height: 1.25; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
	.invw-cap { display: block; font-size: 1.3rem; line-height: 1.3; color: #8a8d98; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
	.invw-pill { flex: none; margin-left: auto; display: inline-flex; align-items: center; gap: .4rem; }
	.invw-state, .invw-empty { opacity: .7; padding: 1rem 0; }
	.invw-foot { flex: none; padding-top: 1rem; border-top: 1px solid var(--invw-line); }
	.invw-hint { margin: .8rem 0 0; font-size: 1.2rem; line-height: 1.4; opacity: .65; text-align: center; }
</style>
<form class="form w-100" method="POST" action="{{ $inviteAction }}" id="invite-player-form" data-list-url="{{ route('events.invite.candidates', ['event' => $event->id]) }}" data-occ="{{ $occurrence->id }}">
	@csrf
	<input type="hidden" name="occurrence_id" value="{{ $occurrence->id }}">
	<div class="invw-scroll">
	<p class="invw-line">{{ __('invite_window.game_line', ['title' => $event->title, 'date' => $__invStart?->format('d.m') ?? '', 'time' => $__invStart?->format('H:i') ?? '']) }}</p>
	@php
		$__invEventCity = (int) ($event->location?->city_id ?? 0);
		$__invCities = \Illuminate\Support\Facades\Cache::remember('invite_window_cities_v1', 600, fn () => \Illuminate\Support\Facades\DB::table('users as u')
			->join('cities as c', 'c.id', '=', 'u.city_id')->whereNull('u.deleted_at')->groupBy('c.id', 'c.name')->orderByRaw('COUNT(*) DESC')->limit(60)->pluck('c.name', 'c.id')->all());
		if ($__invEventCity && !isset($__invCities[$__invEventCity])) { $__invCities[$__invEventCity] = (string) \Illuminate\Support\Facades\DB::table('cities')->where('id', $__invEventCity)->value('name'); }
	@endphp
	<div class="invw-search">
		<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><line x1="16.5" y1="16.5" x2="21" y2="21"/></svg>
		<input type="text" id="invw-q" autocomplete="off" class="form-control" placeholder="{{ __('invite_window.search_ph') }}">
		<button type="button" class="invw-sx" id="invw-q-clear" aria-label="{{ __('invite_window.search_clear') }}" hidden>×</button>
	</div>
	<div class="invw-city">
		<label for="invw-city">{{ __('invite_window.city_label') }}</label>
		<select id="invw-city" class="form-select">
			<option value="">{{ __('invite_window.city_any') }}</option>
			@foreach($__invCities as $__cid => $__cn)
			<option value="{{ $__cid }}" @selected((int) $__cid === $__invEventCity)>{{ $__cn }}</option>
			@endforeach
		</select>
		<button type="button" id="invw-city-clear" class="invw-x" aria-label="{{ __('invite_window.city_any') }}">×</button>
	</div>
	@if(config('geo.sharing_enabled'))
	<label class="invw-geo"><input type="checkbox" id="invw-geo"> <span>{{ __('invite_window.geo_only') }}</span></label>
	@endif
	<div class="invw-radius">
		<label for="invw-radius" id="invw-radius-label">{{ __('invite_window.radius', ['n' => \App\Services\InviteCandidatesService::DEFAULT_RADIUS]) }}</label>
		<input type="range" id="invw-radius" min="1" max="{{ \App\Services\InviteCandidatesService::MAX_RADIUS }}" step="1" value="{{ \App\Services\InviteCandidatesService::DEFAULT_RADIUS }}">
	</div>
	<div class="invw-meta"><span id="invw-avail"></span><button type="button" class="invw-reset" id="invw-reset" hidden>{{ __('invite_window.reset') }}</button></div>
	<div class="invw-list" id="invw-list" aria-live="polite"></div>
	</div>
	<div class="invw-foot">
		<div id="invw-hidden"></div>
		<button type="submit" id="invite-submit-btn" class="btn btn-primary w-100" disabled>{{ __('invite_window.send_zero') }}</button>
		<p class="invw-hint">{{ __('events.show_pl_invite_game_hint') }}</p>
	</div>
</form>
<script>
(function () {
	// Без jQuery при инициализации: он подключается в конце страницы (lib.js), а этот скрипт выполняется раньше.
	function init() {
		var form = document.getElementById('invite-player-form');
		if (!form) return;
		var selected = {}, timer = null, seq = 0, loadedOnce = false, toastTimer = null;
		var T = @json($__invT);
		var modal = document.getElementById('invite-modal');
		var list = document.getElementById('invw-list'), btn = document.getElementById('invite-submit-btn'), hidden = document.getElementById('invw-hidden');
		var radius = document.getElementById('invw-radius'), q = document.getElementById('invw-q'), city = document.getElementById('invw-city'), geo = document.getElementById('invw-geo');
		var avail = document.getElementById('invw-avail'), reset = document.getElementById('invw-reset'), qClear = document.getElementById('invw-q-clear');

		function state(text) { list.innerHTML = ''; var p = document.createElement('p'); p.className = 'invw-state'; p.textContent = text; list.appendChild(p); avail.textContent = ''; }
		function updateBtn() {
			var ids = Object.keys(selected);
			btn.disabled = ids.length === 0;
			btn.textContent = ids.length ? T.send.replace(':n', ids.length) : T.zero;
			reset.hidden = ids.length === 0;
			hidden.innerHTML = '';
			ids.forEach(function (id) { var i = document.createElement('input'); i.type = 'hidden'; i.name = 'to_user_ids[]'; i.value = id; hidden.appendChild(i); });
		}
		function mark(row, on) { row.classList.toggle('is-sel', !!on); }
		function load() {
			var my = ++seq;
			loadedOnce = true;
			state(T.loading);
			var params = new URLSearchParams({ occurrence_id: form.dataset.occ, radius: radius.value, q: q.value, city: city.value, geo_only: (geo && geo.checked) ? 1 : 0 });
			fetch(form.dataset.listUrl + '?' + params.toString(), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
				.then(function (r) { if (!r.ok) throw new Error('http ' + r.status); return r.json(); })
				.then(function (r) {
					if (my !== seq) return;
					if (!r || typeof r.html !== 'string') throw new Error('bad response');
					list.innerHTML = r.html;
					if (!list.children.length) { state(T.empty); return; }
					avail.textContent = T.avail.replace(':n', list.querySelectorAll('.invw-row').length);
					list.querySelectorAll('.invw-chk').forEach(function (c) { if (selected[c.value]) { c.checked = true; mark(c.closest('.invw-row'), true); } });
				})
				.catch(function () { if (my === seq) state(T.error); });
		}
		function later() { clearTimeout(timer); timer = setTimeout(load, 350); }

		radius.addEventListener('input', function () { document.getElementById('invw-radius-label').textContent = T.radius.replace(':n', radius.value); later(); });
		q.addEventListener('input', function () { qClear.hidden = q.value === ''; later(); });
		qClear.addEventListener('click', function () { q.value = ''; qClear.hidden = true; load(); q.focus(); });
		city.addEventListener('change', later);
		if (geo) geo.addEventListener('change', later);
		document.getElementById('invw-city-clear').addEventListener('click', function () { city.value = ''; load(); });
		// выбор — нажатием на строку (чекбокс внутри строки скрыт, но остаётся для формы и доступности)
		list.addEventListener('change', function (e) {
			var c = e.target; if (!c.classList || !c.classList.contains('invw-chk')) return;
			if (c.checked) selected[c.value] = c.getAttribute('data-name'); else delete selected[c.value];
			mark(c.closest('.invw-row'), c.checked);
			updateBtn();
		});
		reset.addEventListener('click', function () {
			selected = {};
			list.querySelectorAll('.invw-chk').forEach(function (c) { c.checked = false; mark(c.closest('.invw-row'), false); });
			updateBtn();
		});
		form.addEventListener('submit', function (e) { if (!Object.keys(selected).length) e.preventDefault(); });

		// закрыть и «Поделиться» (navigator.share; где нет — копирование ссылки)
		document.getElementById('invw-close').addEventListener('click', function () { if (window.jQuery && jQuery.fancybox) jQuery.fancybox.close(); });
		function toast() {
			var t = document.getElementById('invw-toast'); t.hidden = false; clearTimeout(toastTimer); toastTimer = setTimeout(function () { t.hidden = true; }, 2200);
		}
		function copy(text) {
			if (navigator.clipboard && navigator.clipboard.writeText) { return navigator.clipboard.writeText(text); }
			return new Promise(function (ok, no) {
				try { var a = document.createElement('textarea'); a.value = text; a.setAttribute('readonly', ''); a.style.position = 'fixed'; a.style.opacity = '0'; document.body.appendChild(a); a.select(); var r = document.execCommand('copy'); a.remove(); r ? ok() : no(); } catch (e) { no(e); }
			});
		}
		document.getElementById('invw-share').addEventListener('click', function () {
			var url = modal.dataset.shareUrl, title = modal.dataset.shareTitle;
			if (navigator.share) { navigator.share({ title: title, url: url }).catch(function () {}); return; }
			copy(url).then(toast).catch(function () {});
		});

		// открытие окна: fancybox inline без галереи (без стрелок), список грузится при первом открытии
		document.addEventListener('click', function (e) {
			if (!(e.target.closest && e.target.closest('#invite-open-link'))) return;
			e.preventDefault();
			if (window.jQuery && jQuery.fancybox) {
				jQuery.fancybox.open({ src: '#invite-modal', type: 'inline' }, { baseClass: 'invw-fb', hideScrollbar: false, touch: false, toolbar: false, smallBtn: false, arrows: false, infobar: false, animationEffect: 'zoom-in-out', transitionEffect: 'zoom-in-out' });
			}
			if (!loadedOnce) load();
		});
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
</script>
