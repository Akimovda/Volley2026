@php
	$__invT = ['send' => __('invite_window.send', ['n' => ':n']), 'zero' => __('invite_window.send_zero'), 'radius' => __('invite_window.radius', ['n' => ':n']), 'loading' => __('invite_window.loading'), 'error' => __('invite_window.error'), 'empty' => __('invite_window.empty')];
	$__invTz = \App\Support\DateTime::effectiveUserTz(auth()->user());
	$__invStart = $occurrence->starts_at ? $occurrence->starts_at->copy()->setTimezone($__invTz) : null;
@endphp
<style>
	.invw-line { margin: 0 0 1rem; opacity: .85; }
	.invw-radius { margin: 1rem 0; }
	.invw-radius label { display: block; margin-bottom: .4rem; }
	.invw-radius input[type=range] { width: 100%; min-height: 4.4rem; }
	#invite-player-form { display: flex; flex-direction: column; max-height: calc(100vh - 16rem); max-height: calc(100dvh - 16rem); min-height: 0; }
	.invw-scroll { flex: 1 1 auto; min-height: 0; overflow-y: auto; -webkit-overflow-scrolling: touch; padding-right: .2rem; }
	.invw-list { margin: .6rem 0 1rem; min-height: 6rem; }
	.invw-foot { flex: none; padding-top: 1rem; border-top: 1px solid var(--border, rgba(0,0,0,.08)); background: inherit; }
	.invw-hint { margin: .8rem 0 0; font-size: 1.2rem; line-height: 1.4; opacity: .65; text-align: center; }
	.invw-state { opacity: .7; padding: 1rem 0; }
	.invw-row { display: flex; align-items: center; gap: 1rem; min-height: 4.8rem; padding: .6rem .2rem; cursor: pointer; border-bottom: 1px solid var(--border, rgba(0,0,0,.08)); }
	.invw-row input { width: 2.2rem; height: 2.2rem; flex: none; }
	.invw-ava { width: 4rem; height: 4rem; border-radius: 50%; object-fit: cover; flex: none; }
	.invw-main { display: flex; flex-direction: column; min-width: 0; flex: 1; }
	.invw-name { font-weight: 600; overflow-wrap: anywhere; }
	.invw-cap { font-size: 1.3rem; opacity: .7; }
	.invw-pill { flex: none; }
	.invw-empty { opacity: .7; padding: 1rem 0; }
	.invw-city { display: flex; align-items: center; gap: .6rem; margin-top: .8rem; }
	.invw-city label { flex: none; }
	.invw-city select { flex: 1; min-width: 0; }
	.invw-x { min-width: 4.4rem; min-height: 4.4rem; font-size: 2.2rem; background: none; border: 0; cursor: pointer; }
	.invw-geo { display: flex; align-items: center; gap: .8rem; min-height: 4.4rem; margin-top: .4rem; }
	.invw-geo input { width: 2.2rem; height: 2.2rem; }
	.invw-h3 { margin: 1.2rem 0 .2rem; font-weight: 600; }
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
	<input type="text" id="invw-q" autocomplete="off" class="form-control" placeholder="{{ __('invite_window.search_ph') }}">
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
	<p class="invw-h3">{{ __('invite_window.list_title') }}</p>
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
	// Без jQuery: он подключается в конце страницы (lib.js), а этот скрипт выполняется раньше.
	function init() {
		var form = document.getElementById('invite-player-form');
		if (!form) return;
		var selected = {}, timer = null, seq = 0, loadedOnce = false;
		var T = @json($__invT);
		var list = document.getElementById('invw-list'), btn = document.getElementById('invite-submit-btn'), hidden = document.getElementById('invw-hidden');
		var radius = document.getElementById('invw-radius'), q = document.getElementById('invw-q'), city = document.getElementById('invw-city'), geo = document.getElementById('invw-geo');

		function state(text) { list.innerHTML = ''; var p = document.createElement('p'); p.className = 'invw-state'; p.textContent = text; list.appendChild(p); }
		function updateBtn() {
			var ids = Object.keys(selected);
			btn.disabled = ids.length === 0;
			btn.textContent = ids.length ? T.send.replace(':n', ids.length) : T.zero;
			hidden.innerHTML = '';
			ids.forEach(function (id) { var i = document.createElement('input'); i.type = 'hidden'; i.name = 'to_user_ids[]'; i.value = id; hidden.appendChild(i); });
		}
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
					if (!list.children.length) state(T.empty);
					list.querySelectorAll('.invw-chk').forEach(function (c) { if (selected[c.value]) c.checked = true; });
				})
				.catch(function () { if (my === seq) state(T.error); });
		}
		function later() { clearTimeout(timer); timer = setTimeout(load, 350); }

		radius.addEventListener('input', function () { document.getElementById('invw-radius-label').textContent = T.radius.replace(':n', radius.value); later(); });
		q.addEventListener('input', later);
		city.addEventListener('change', later);
		if (geo) geo.addEventListener('change', later);
		document.getElementById('invw-city-clear').addEventListener('click', function () { city.value = ''; load(); });
		list.addEventListener('change', function (e) {
			var c = e.target; if (!c.classList || !c.classList.contains('invw-chk')) return;
			if (c.checked) selected[c.value] = c.getAttribute('data-name'); else delete selected[c.value];
			updateBtn();
		});
		form.addEventListener('submit', function (e) { if (!Object.keys(selected).length) e.preventDefault(); });

		// список грузится при первом открытии окна
		window.vpInviteOpen = function () { if (!loadedOnce) load(); };
		document.addEventListener('click', function (e) {
			if (e.target.closest && e.target.closest('#invite-open-link')) window.vpInviteOpen();
		});
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
</script>
