{{-- Блок «Ваш уровень и рейтинг» на форме редактирования профиля (вместо карусели уровней и двух секций классика/пляж).
     Источник правды для сервера — скрытые <select name="classic_level|beach_level"> (как и раньше); сегменты шкалы только выставляют их значение.
     Ждёт из profile/complete: $user, $levelScope, $lockedClassic, $lockedBeach, $currentClassicLevel, $currentBeachLevel, $levels,
     $ageRestrictionMessage, $availableLevels, $lockHint, $posMap, $classicPrimary, $classicAll, $beachModeCurrent, $isEditingOther, $mode. --}}
@php
	$__ctx = ['scope' => $levelScope];
	$__nums = \App\Services\LevelScaleService::levelNumbers();
	$__otherEdit = $isEditingOther && in_array($mode, ['admin_other', 'organizer_other'], true);
	$__need = \App\Services\PlayerRatingService::reliableMatches();

	$__levels = [];
	foreach ($__nums as $__n) {
		$__it = \App\Services\LevelScaleService::itemForLevel($__n, $__ctx);
		$__levels[$__n] = [
			'name' => level_name($__n, $levelScope),
			'range' => level_range_text($__n),
			'from' => \App\Services\LevelScaleService::platformRange($__n)['from'],
			'to' => \App\Services\LevelScaleService::platformRange($__n)['to'],
			'color' => \App\Services\LevelScaleService::color($__n, $__ctx),
			'text' => !empty($__it['text_color']) ? $__it['text_color'] : '#ffffff',
			'desc' => [
				'classic' => (string) level_tooltip_description($__n, 'classic'),
				'beach' => (string) level_tooltip_description($__n, 'beach'),
			],
		];
	}

	$__dirs = [];
	foreach (['classic', 'beach'] as $__d) {
		$__locked = $__d === 'classic' ? $lockedClassic : $lockedBeach;
		$__cur = $__d === 'classic' ? $currentClassicLevel : $currentBeachLevel;
		$__confirmed = \App\Services\PlayerRatingService::isConfirmed($user, $__d);
		// сам игрок выбирает уровень только при первом заполнении; дальше — организатор/админ и система по играм
		$__frozen = (bool) $__locked;
		$__r = \App\Services\PlayerRatingService::rating($user, $__d);
		$__dirs[$__d] = [
			'selected' => $__cur !== null && $__cur !== '' ? (int) $__cur : null,
			'stored' => $user->{$__d . '_level'} !== null ? (int) $user->{$__d . '_level'} : null,
			'rating' => $__r !== null ? number_format($__r, 2, '.', '') : null,
			'confirmed' => $__confirmed,
			'pending' => \App\Services\LevelScaleService::needsConfirmation($user, $__d),
			'games' => (int) ($user->{$__d . '_rating_games'} ?? 0),
			'manual' => $__confirmed && (int) ($user->{$__d . '_rating_games'} ?? 0) < $__need,
			'frozen' => $__frozen,
		];
	}

	$__cfg = [
		'levels' => $__levels,
		'dirs' => $__dirs,
		'mid' => \App\Services\PlayerRatingService::MID,
		'cap' => \App\Services\PlayerRatingService::UNCONFIRMED_CAP,
		'minor' => \App\Services\LevelScaleService::isMinor($user),
		'need' => $__need,
		'noBirth' => (string) __('profile.cp_age_msg_no_birth'),
		'under18' => (string) __('profile.cp_age_msg_under_18'),
		'scopes' => level_scope_names(),
		'scope' => $levelScope,
		'tr' => [
			'rating' => __('profile.lvb_rating'),
			'prelim' => __('profile.lvb_badge_prelim'),
			'confirmed' => __('profile.lvb_badge_confirmed'),
			'pending' => __('profile.lvb_badge_pending'),
			'prelimNote' => __('profile.lvb_prelim_note', ['need' => ':need', 'n' => ':n']),
			'confGames' => __('profile.lvb_confirmed_games', ['n' => ':n']),
			'confManual' => __('profile.lvb_confirmed_manual'),
			'none' => __('profile.lvb_none'),
			'noneDesc' => __('profile.lvb_none_desc'),
			'levelOf' => __('profile.lvb_level_of', ['name' => ':name', 'range' => ':range']),
		],
	];

	$__tabDefault = ($errors->has('beach_level') || $errors->has('beach_rating')) && !$errors->has('classic_level') ? 'beach' : 'classic';
	$__extraNow = array_values(array_diff((array) old('classic_extra_positions', $classicAll), [(string) old('classic_primary_position', $classicPrimary)]));
	$__primaryNow = old('classic_primary_position', $classicPrimary);
	$__beachNow = old('beach_mode', $beachModeCurrent);
@endphp

<div class="ramka lvb" id="levels-block" data-default-tab="{{ $__tabDefault }}">
	<h2 class="-mt-05 h2-ico" id="levels-classic"><x-ico name="ball" size="1.2em" /> {{ __('profile.lvb_title') }}</h2>
	<div class="f-16 b-500 lvb-sub" id="levels-beach">{{ __('profile.lvb_sub') }}</div>

	<div class="lvb-tabs" role="tablist" aria-label="{{ __('profile.lvb_tabs_label') }}">
		<button type="button" class="lvb-tab" role="tab" id="lvb-tab-classic" data-dir="classic" aria-controls="lvb-pane-classic" aria-selected="true"><x-ico name="ball" size="1.2em" /> {{ __('profile.lvb_tab_classic') }}</button>
		<button type="button" class="lvb-tab" role="tab" id="lvb-tab-beach" data-dir="beach" aria-controls="lvb-pane-beach" aria-selected="false" tabindex="-1"><x-ico name="sun" size="1.2em" /> {{ __('profile.lvb_tab_beach') }}</button>
	</div>

	@foreach(['classic', 'beach'] as $__d)
		@php
			$__s = $__dirs[$__d];
		@endphp
		<section class="lvb-pane" id="lvb-pane-{{ $__d }}" data-dir="{{ $__d }}" role="tabpanel" aria-labelledby="lvb-tab-{{ $__d }}" @if(!$loop->first) hidden @endif>
			{{-- Скрытый select — то, что уходит на сервер --}}
			<div class="lvb-hidesel" hidden>
				<select name="{{ $__d }}_level" id="{{ $__d }}_level_select" style="display:none" @disabled($__s['frozen'])>
					<option value="">{{ __('profile.cp_select_pick') }}</option>
					@foreach($levels as $__lvl)
						<option value="{{ $__lvl }}" @selected((string) $__s['selected'] === (string) $__lvl)>{{ $__lvl }}</option>
					@endforeach
				</select>
			</div>

			<div class="lvb-card" data-lvb="card">
				<div class="lvb-card-top">
					<div class="lvb-name" data-lvb="name"></div>
					<span class="lvb-chip" data-lvb="chip"></span>
				</div>
				<div class="lvb-rating">
					<span class="lvb-rating-l">{{ __('profile.lvb_rating') }} <b data-lvb="rating">—</b></span>
					<span class="lvb-badge" data-lvb="badge"></span>
				</div>
				<div class="lvb-note" data-lvb="note"></div>
				<p class="lvb-desc" data-lvb="desc"></p>
				<a href="/level_players" class="level-info-link lvb-more">{{ __('profile.lvb_more') }} →</a>
			</div>

			<div class="lvb-nobirth" hidden>
				<span>{{ __('profile.lvb_need_birth') }}</span>
				<a href="#birth_day" class="lvb-gobirth">{{ __('profile.lvb_need_birth_go') }}</a>
			</div>
			<div class="lvb-scale-box">
				<div class="lvb-scale" role="group" aria-label="{{ __('profile.lvb_scale_label') }}">
					@foreach($__nums as $__n)
						<button type="button" class="lvb-seg" data-level="{{ $__n }}"
							style="--lvb-c: {{ $__levels[$__n]['color'] }}"
							aria-label="{{ __('profile.lvb_level_of', ['name' => $__levels[$__n]['name'], 'range' => $__levels[$__n]['range']]) }}"
							aria-pressed="false" @disabled($__s['frozen'])><i></i></button>
					@endforeach
				</div>
				<div class="lvb-scale-cap">
					@if($__s['frozen'])
						<span aria-hidden="true">{{ __('profile.lvb_scale_start') }}</span><span aria-hidden="true">{{ __('profile.lvb_scale_pro') }}</span>
					@else
						<button type="button" class="lvb-step" data-step="-1" aria-label="{{ __('profile.lvb_lower') }}"><b aria-hidden="true">‹</b> {{ __('profile.lvb_scale_start') }}</button>
						<button type="button" class="lvb-step" data-step="1" aria-label="{{ __('profile.lvb_higher') }}">{{ __('profile.lvb_scale_pro') }} <b aria-hidden="true">›</b></button>
					@endif
				</div>
				@if($__s['frozen'])
					<div class="lvb-lock" role="note">{{ __('profile.lvb_locked_note') }}</div>
				@else
					<a class="lvb-testlink" href="{{ route('level_test', ['sport' => $__d]) }}">{{ __('profile.lvb_test_link') }}</a>
				@endif
			</div>

			<ul class="list f-16 mt-1 lvb-msgs">
				@error($__d . '_level')
					<li class="red b-600">{{ $message }}</li>
				@enderror
				<li class="level-mes lvb-age" @if(!$ageRestrictionMessage) style="display:none" @endif>{{ $ageRestrictionMessage }}</li>
			</ul>

			@if($__otherEdit)
				<div class="mt-1 vp-rating-edit" id="rating-{{ $__d }}" data-dir="{{ $__d }}">
					<label class="f-15 b-600">{{ __('levelscheme.rating_label') }}
						<input type="text" name="{{ $__d }}_rating" class="vp-rating-input" inputmode="decimal" autocomplete="off" maxlength="4" placeholder="0.00" value="{{ old($__d . '_rating', ($__r = \App\Services\PlayerRatingService::rating($user, $__d)) !== null ? number_format($__r, 2, '.', '') : '') }}" style="width:7em">
					</label>
					<div class="vp-rating-note">{{ __('levelscheme.rating_hint') }}</div>
					<div class="vp-rating-err red b-600 f-13"></div>
					@error($__d . '_rating')<div class="red b-600 f-13">{{ $message }}</div>@enderror
					@if(\App\Services\RatingAdjustAccess::canConfirm(auth()->user(), $user) && \App\Services\PlayerRatingService::rating($user, $__d) !== null)
						@php $__vOn = \App\Services\PlayerRatingService::isConfirmed($user, $__d); @endphp
						<div class="up-row mt-1" style="padding:0">
							<span class="up-row-l f-15 b-600">{{ __('levelscheme.rating_confirmed_label') }}<x-rating-badge :user="$user" :dir="$__d" /></span>
							<input type="hidden" name="{{ $__d }}_rating_confirmed" value="{{ $__vOn ? 1 : 0 }}">
							<button type="button" class="up-switch js-rating-confirm-switch {{ $__vOn ? 'is-on' : '' }}" role="switch" aria-checked="{{ $__vOn ? 'true' : 'false' }}" aria-label="{{ __('levelscheme.rating_confirmed_label') }}"><i></i></button>
						</div>
						<div class="vp-rating-note">{{ __('levelscheme.rating_confirmed_hint') }}</div>
					@endif
				</div>
			@endif

			<div class="lvb-params">
				@if($__d === 'classic')
					<div class="lvb-group" role="radiogroup" aria-labelledby="lvb-prim-l">
						<div class="lvb-group-l" id="lvb-prim-l">{{ __('profile.lvb_role_primary') }} <span>· {{ __('profile.lvb_role_primary_hint') }}</span></div>
						<div class="lvb-pills">
							@foreach($posMap as $__k => $__lab)
								<label class="lvb-pill">
									<input type="radio" name="classic_primary_position" value="{{ $__k }}" @checked($__primaryNow === $__k)>
									<span>{{ $__lab }}</span>
								</label>
							@endforeach
						</div>
					</div>
					<div class="lvb-group" role="group" aria-labelledby="lvb-extra-l">
						<div class="lvb-group-l" id="lvb-extra-l">{{ __('profile.lvb_role_extra') }} <span>· {{ __('profile.lvb_role_extra_hint') }}</span></div>
						<div class="lvb-pills" id="lvb-extra-pills">
							@foreach($posMap as $__k => $__lab)
								@php $__hide = $__primaryNow === $__k; @endphp
								<label class="lvb-pill lvb-pill--x" data-pos="{{ $__k }}" @if($__hide) hidden @endif>
									<input type="checkbox" name="classic_extra_positions[]" value="{{ $__k }}" @checked(in_array($__k, $__extraNow, true) && !$__hide) @disabled($__hide)>
									<span>{{ $__lab }}</span>
								</label>
							@endforeach
						</div>
					</div>
				@else
					<div class="lvb-group" role="radiogroup" aria-labelledby="lvb-zone-l">
						<div class="lvb-group-l" id="lvb-zone-l">{{ __('profile.lvb_zone') }}</div>
						<div class="lvb-pills">
							@foreach(['2' => __('profile.cp_beach_zone_2'), '4' => __('profile.cp_beach_zone_4'), 'universal' => __('profile.lvb_zone_universal')] as $__k => $__lab)
								<label class="lvb-pill">
									<input type="radio" name="beach_mode" value="{{ $__k }}" @checked((string) $__beachNow === (string) $__k)>
									<span>{{ $__lab }}</span>
								</label>
							@endforeach
						</div>
						<div class="f-15 lvb-hint">{{ __('profile.lvb_zone_hint') }}</div>
					</div>
				@endif
			</div>
		</section>
	@endforeach
</div>

<script>
(function () {
	var CFG = @json($__cfg);
	var root = document.getElementById('levels-block');
	if (!root) return;
	var TAB_KEY = 'vp_lvb_tab';
	var scope = CFG.scope;
	var birth = document.querySelector('input[name="birth_date"]');

	function pane(d) { return document.getElementById('lvb-pane-' + d); }
	function sel(d) { return document.getElementById(d + '_level_select'); }
	function q(p, k) { return p.querySelector('[data-lvb="' + k + '"]'); }
	function lvName(n) {
		var names = CFG.scopes[scope] || CFG.scopes.standard || {};
		return names[n] || CFG.levels[n].name;
	}
	function birthState() {
		var v = birth ? birth.value : '';
		if (!v) return 'none';
		var b = new Date(v), t = new Date(), age = t.getFullYear() - b.getFullYear(), m = t.getMonth() - b.getMonth();
		if (m < 0 || (m === 0 && t.getDate() < b.getDate())) age--;
		return age < 18 ? 'minor' : 'adult';
	}

	function ratingFor(d, lvl) {
		var s = CFG.dirs[d];
		if (lvl && s.stored === lvl && s.rating !== null) return s.rating;
		return lvl ? Number(CFG.mid[lvl]).toFixed(2) : (s.rating !== null ? s.rating : null);
	}

	function render(d) {
		var p = pane(d), s = CFG.dirs[d], lvl = s.selected, L = lvl ? CFG.levels[lvl] : null;
		q(p, 'name').textContent = L ? lvName(lvl) : CFG.tr.none;
		var chip = q(p, 'chip');
		if (L) {
			chip.textContent = L.range; chip.hidden = false;
			chip.style.background = L.color; chip.style.color = L.text;
		} else { chip.hidden = true; }
		q(p, 'desc').textContent = L ? (L.desc[d] || '') : CFG.tr.noneDesc;

		var r = ratingFor(d, lvl);
		q(p, 'rating').textContent = r !== null ? r : '—';
		var badge = q(p, 'badge'), note = q(p, 'note');
		badge.className = 'lvb-badge';
		if (r === null) { badge.hidden = true; note.textContent = ''; }
		else {
			badge.hidden = false;
			var changed = lvl !== null && lvl !== s.stored;
			var pend = s.pending && !changed || (changed && CFG.minor && !s.confirmed && Number(CFG.mid[lvl]) > CFG.cap);
			if (s.confirmed) {
				badge.textContent = CFG.tr.confirmed; badge.classList.add('is-ok');
				note.textContent = s.manual ? CFG.tr.confManual : CFG.tr.confGames.replace(':n', s.games);
			} else if (pend) {
				badge.textContent = CFG.tr.pending; badge.classList.add('is-wait');
				note.textContent = CFG.tr.prelimNote.replace(':need', CFG.need).replace(':n', s.games);
			} else {
				badge.textContent = CFG.tr.prelim; badge.classList.add('is-prelim');
				note.textContent = CFG.tr.prelimNote.replace(':need', CFG.need).replace(':n', s.games);
			}
		}

		var state = birthState();
		p.querySelectorAll('.lvb-seg').forEach(function (b) {
			var on = Number(b.dataset.level) === lvl;
			b.classList.toggle('is-sel', on);
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
			b.setAttribute('aria-label', CFG.tr.levelOf.replace(':name', lvName(b.dataset.level)).replace(':range', CFG.levels[b.dataset.level].range));
			b.disabled = s.frozen || state === 'none';
		});
		p.querySelectorAll('.lvb-step').forEach(function (b) { b.disabled = s.frozen || state === 'none'; });
		// нет даты рождения — вместо шкалы подсказка со ссылкой к полю (первое заполнение)
		var nb = p.querySelector('.lvb-nobirth'), sb = p.querySelector('.lvb-scale-box');
		var needBirth = state === 'none' && !s.frozen;
		if (nb) nb.hidden = !needBirth;
		if (sb) sb.hidden = needBirth;

		var age = p.querySelector('.lvb-age');
		if (age) {
			var msg = state === 'none' ? CFG.noBirth : (state === 'minor' ? CFG.under18 : '');
			age.textContent = msg; age.style.display = msg ? '' : 'none';
		}
	}

	function setLevel(d, lvl, user) {
		var s = CFG.dirs[d];
		if (s.frozen || !CFG.levels[lvl]) return;
		s.selected = lvl;
		var sl = sel(d);
		sl.value = String(lvl);
		sl.dispatchEvent(new Event('change', { bubbles: true }));
		render(d);
		document.dispatchEvent(new CustomEvent('lvb:picked', { detail: { dir: d, level: lvl, user: !!user } }));
	}
	window.lvbSetLevel = function (d, lvl) { setLevel(d, Number(lvl), false); };

	// Прокрутка к полю даты рождения (rAF, отступ под липкой шапкой — не нативный smooth, он ломается в WKWebView)
	root.addEventListener('click', function (e) {
		var go = e.target.closest ? e.target.closest('.lvb-gobirth') : null;
		if (!go) return;
		e.preventDefault();
		var el = document.getElementById('birth_day');
		if (!el) return;
		var off = typeof window.getFixedHeaderBottom === 'function' ? window.getFixedHeaderBottom() : 80;
		var from = window.pageYOffset, to = Math.max(0, el.getBoundingClientRect().top + from - off - 16), t0 = null;
		function step(ts) {
			if (t0 === null) t0 = ts;
			var k = Math.min(1, (ts - t0) / 350), ease = 1 - Math.pow(1 - k, 3);
			window.scrollTo(0, from + (to - from) * ease);
			if (k < 1) requestAnimationFrame(step); else { try { el.focus({ preventScroll: true }); } catch (x) { el.focus(); } }
		}
		requestAnimationFrame(step);
	});

	root.addEventListener('click', function (e) {
		var seg = e.target.closest ? e.target.closest('.lvb-seg') : null;
		var st = e.target.closest ? e.target.closest('.lvb-step') : null;
		if (seg) { setLevel(seg.closest('.lvb-pane').dataset.dir, Number(seg.dataset.level), true); return; }
		if (st) {
			var d = st.closest('.lvb-pane').dataset.dir, cur = CFG.dirs[d].selected, mx = Object.keys(CFG.levels).length;
			var next = cur === null ? Math.ceil(mx / 2) : Math.max(1, Math.min(mx, cur + Number(st.dataset.step)));
			setLevel(d, next, true);
		}
	});

	// Вкладки «Классика / Пляж», последняя запоминается
	function showTab(d, focus) {
		root.querySelectorAll('.lvb-tab').forEach(function (t) {
			var on = t.dataset.dir === d;
			t.setAttribute('aria-selected', on ? 'true' : 'false');
			t.tabIndex = on ? 0 : -1;
			if (on && focus) t.focus();
		});
		['classic', 'beach'].forEach(function (x) { pane(x).hidden = x !== d; });
		try { localStorage.setItem(TAB_KEY, d); } catch (e) {}
	}
	root.querySelectorAll('.lvb-tab').forEach(function (t) {
		t.addEventListener('click', function () { showTab(t.dataset.dir, false); });
		t.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { showTab(t.dataset.dir === 'classic' ? 'beach' : 'classic', true); e.preventDefault(); }
		});
	});
	var tab = root.dataset.defaultTab;
	if (tab === 'classic') { try { var sv = localStorage.getItem(TAB_KEY); if (sv === 'classic' || sv === 'beach') tab = sv; } catch (e) {} }
	showTab(tab, false);

	// Основное амплуа ↔ дополнительные: основное в списке дополнительных не показываем и снимаем с него отметку
	function syncExtras() {
		var pr = root.querySelector('input[name="classic_primary_position"]:checked');
		var v = pr ? pr.value : null;
		root.querySelectorAll('#lvb-extra-pills .lvb-pill--x').forEach(function (l) {
			var inp = l.querySelector('input'), same = l.dataset.pos === v;
			l.hidden = same;
			inp.disabled = same;
			if (same) inp.checked = false;
		});
	}
	root.querySelectorAll('input[name="classic_primary_position"]').forEach(function (r) { r.addEventListener('change', syncExtras); });
	syncExtras();

	// Город меняет терминологию уровней (СПб и др.) — обновляем названия сразу
	document.addEventListener('city:selected', function (e) {
		scope = (e.detail && e.detail.scope) || 'standard';
		render('classic'); render('beach');
	});
	if (birth) birth.addEventListener('change', function () { render('classic'); render('beach'); });

	render('classic'); render('beach');
})();
</script>
