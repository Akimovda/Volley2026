@php
	$__invT = ['send' => __('invite_window.send', ['n' => ':n']), 'zero' => __('invite_window.send_zero'), 'radius' => __('invite_window.radius', ['n' => ':n']), 'loading' => __('invite_window.loading'), 'error' => __('invite_window.error')];
	$__invTz = \App\Support\DateTime::effectiveUserTz(auth()->user());
	$__invStart = $occurrence->starts_at ? $occurrence->starts_at->copy()->setTimezone($__invTz) : null;
@endphp
<style>
	.invw-line { margin: 0 0 1rem; opacity: .85; }
	.invw-radius { margin: 1rem 0; }
	.invw-radius label { display: block; margin-bottom: .4rem; }
	.invw-radius input[type=range] { width: 100%; min-height: 4.4rem; }
	.invw-list { max-height: 48rem; overflow-y: auto; margin: .6rem 0 1rem; }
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
	<div id="invw-hidden"></div>
	<button type="submit" id="invite-submit-btn" class="btn btn-primary w-100" disabled>{{ __('invite_window.send_zero') }}</button>
</form>
<script>
(function () {
	var form = document.getElementById('invite-player-form');
	if (!form || !window.jQuery) return;
	var $ = window.jQuery, selected = {}, timer = null, seq = 0;
	var T = @json($__invT);
	var $list = $('#invw-list'), $btn = $('#invite-submit-btn'), $hidden = $('#invw-hidden');

	function updateBtn() {
		var n = Object.keys(selected).length;
		$btn.prop('disabled', n === 0).text(n ? T.send.replace(':n', n) : T.zero);
		$hidden.empty();
		Object.keys(selected).forEach(function (id) { $hidden.append($('<input type="hidden" name="to_user_ids[]">').val(id)); });
	}
	function load() {
		var my = ++seq;
		$list.text(T.loading);
		$.ajax({ url: form.dataset.listUrl, method: 'GET', xhrFields: { withCredentials: true },
			data: { occurrence_id: form.dataset.occ, radius: $('#invw-radius').val(), q: $('#invw-q').val(), city: $('#invw-city').val(), geo_only: $('#invw-geo').is(':checked') ? 1 : 0 } })
		.done(function (r) {
			if (my !== seq) return;
			$list.html(r.html);
			$list.find('.invw-chk').each(function () { if (selected[this.value]) this.checked = true; });
		}).fail(function () { if (my === seq) $list.text(T.error); });
	}
	function later() { clearTimeout(timer); timer = setTimeout(load, 350); }

	$('#invw-radius').on('input', function () { $('#invw-radius-label').text(T.radius.replace(':n', this.value)); later(); });
	$('#invw-q').on('input', later);
	$('#invw-city').on('change', later);
	$('#invw-geo').on('change', later);
	$('#invw-city-clear').on('click', function () { $('#invw-city').val(''); load(); });
	$list.on('change', '.invw-chk', function () {
		if (this.checked) selected[this.value] = $(this).data('name'); else delete selected[this.value];
		updateBtn();
	});
	form.addEventListener('submit', function (e) { if (!Object.keys(selected).length) e.preventDefault(); });

	// список подгружается, когда блок виден (после записи блок показывается скриптом страницы)
	var block = document.getElementById('invite-players-block');
	var loaded = false;
	function maybeLoad() { if (!loaded && block && block.offsetParent !== null) { loaded = true; load(); } }
	maybeLoad();
	if (block && !loaded) { new MutationObserver(maybeLoad).observe(block, { attributes: true, attributeFilter: ['style'] }); }
})();
</script>
