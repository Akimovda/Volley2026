{{-- resources/views/profile/dashboard.blade.php — /profile: «Профиль игрока» (дашборд) --}}
@php
	$cal = $d['calendar'];
	$calHasEvents = collect($cal)->contains(fn ($day) => !empty($day['items']));
	$ratingsAny = $d['ratings']['classic'] || $d['ratings']['beach'];
	$dirNames = ['classic' => __('dashboard.dir_classic'), 'beach' => __('dashboard.dir_beach')];
@endphp
<x-voll-layout body_class="profile-page">
	<x-slot name="title">{{ __('dashboard.title') }}</x-slot>
	<x-slot name="description">{{ __('dashboard.hero_sub') }}</x-slot>
	<x-slot name="canonical">{{ route('profile.dashboard') }}</x-slot>
	<x-slot name="breadcrumbs">
		<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
			<a href="{{ route('profile.dashboard') }}" itemprop="item"><span itemprop="name">{{ __('profile.menu_my_profile') }}</span></a>
			<meta itemprop="position" content="2">
		</li>
	</x-slot>
	<x-slot name="h1">{{ __('dashboard.title') }}</x-slot>
	<x-slot name="t_description">{{ __('dashboard.hero_sub') }}</x-slot>

	<div class="container">
		<div class="row">
			<div class="col-lg-4 col-xl-3 order-2 d-none d-lg-block">
				<div class="sticky"><div class="card-ramka">
					@include('profile._menu', ['menuUser' => $user, 'activeMenu' => 'dashboard'])
				</div></div>
			</div>
			<div class="col-lg-8 col-xl-9 order-1">

				{{-- 1. Шапка --}}
				<div class="ramka pdash-head">
					<img src="{{ $user->profile_photo_url }}" alt="" class="pdash-ava">
					<div class="pdash-who">
						<div class="pdash-name">{{ trim(($user->last_name ?? '') . ' ' . ($user->first_name ?? '')) ?: $user->name }}</div>
						@if($user->city?->name)
							<div class="pdash-city"><x-ico name="pin" /> {{ $user->city->name }}</div>
						@endif
					</div>
					<div class="pdash-icons">
						<a class="pdash-ibtn" href="{{ route('profile.complete') }}" aria-label="{{ __('dashboard.edit_profile') }}" title="{{ __('dashboard.edit_profile') }}"><x-ico name="pencil" /></a>
						<a class="pdash-ibtn" href="{{ route('users.show', $user->id) }}" aria-label="{{ __('dashboard.public_profile') }}" title="{{ __('dashboard.public_profile') }}"><x-ico name="eye" /></a>
					</div>
				</div>

				{{-- 2. Рейтинг --}}
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="ball" size="1.2em" /> {{ __('dashboard.my_rating') }} <x-rating-info-button /></h2>
					<div class="pdash-rgrid">
						@foreach(['classic', 'beach'] as $dk)
							@php $r = $d['ratings'][$dk]; @endphp
							<div class="pdash-rcard">
								@if($r)
									<button type="button" class="pdash-stretch js-pdash-chart" data-url="{{ route('profile.rating.chart', ['dir' => $dk]) }}" aria-label="{{ __('dashboard.rating_history') }}"></button>
									<div class="pdash-rtop">
										<span class="pdash-dir">{{ $dirNames[$dk] }}</span>
										<span class="pdash-rval">
											<x-info-tip :text="$r['hint']"><span class="pdash-rnumber level-{{ $r['level'] }}" style="color: {{ $r['color'] }}">{{ $r['num'] }}@if($r['pending']) <svg class="lvlpill-pend" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>@endif</span></x-info-tip>
											<x-rating-delta :user-id="$user->id" :dir="$dk" />
										</span>
									</div>
									<div class="pdash-rrow"><span class="levelmark lvlpill pdash-pill level-{{ $r['level'] }}" style="{{ level_pill_style($r['level'], null) }}">{{ $r['name'] }}</span></div>
									@if($r['next'] && $r['left'] !== null)
										<div class="pdash-bar level-{{ $r['level'] }}" style="--pd-c: {{ $r['color'] }}"><span style="width: {{ (int) $r['pct'] }}%"></span></div>
										<div class="pdash-bar-cap">{{ __('dashboard.to_next', ['level' => $r['next'], 'left' => $r['left']]) }}</div>
									@endif
								@else
									<div class="pdash-rtop"><span class="pdash-dir">{{ $dirNames[$dk] }}</span></div>
									<div class="pdash-rnone">{{ __('dashboard.level_none') }}</div>
									<a class="btn btn-small" href="{{ route('profile.complete') }}#levels-{{ $dk }}">{{ __('dashboard.level_set') }}</a>
								@endif
							</div>
						@endforeach
					</div>
				</div>

				{{-- 3. Приглашения и запросы (пусто — блока нет) --}}
				@if($d['invites']->isNotEmpty())
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="users" size="1.2em" /> {{ __('dashboard.invites') }} <span class="pdash-badge">{{ $d['invites']->count() }}</span></h2>
					<div class="pdash-inv">
						@foreach($d['invites'] as $inv)
							<div class="pdash-inv-row">
								<div>
									<b>{{ $inv['title'] }}</b>
									<div class="f-13">@if($inv['event'])<a href="{{ $inv['event'] }}">{{ $inv['sub'] }}</a>@else<span class="text-muted">{{ $inv['sub'] }}</span>@endif</div>
									@if($inv['view'])<div class="f-13"><a href="{{ $inv['view'] }}">{{ __('dashboard.inv_open_team') }}</a></div>@endif
								</div>
								<div class="pdash-inv-act">
									<form method="POST" action="{{ $inv['accept'] }}" class="pdash-act-form">@csrf<button type="submit" class="btn btn-small">{{ $inv['accept_label'] ?? __('dashboard.inv_accept') }}</button></form>
									@if($inv['kind'] !== 'sub' || !empty($inv['decline']))
										<form method="POST" action="{{ $inv['decline'] }}" class="pdash-act-form">@csrf<button type="submit" class="btn btn-secondary btn-small">{{ __('dashboard.inv_decline') }}</button></form>
									@endif
								</div>
							</div>
						@endforeach
					</div>
				</div>
				@endif

				{{-- 4. Календарь на 7 дней --}}
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="calendar" size="1.2em" /> {{ __('dashboard.calendar') }}</h2>
					@if($calHasEvents)
						<div class="pdash-cal">
							@foreach($cal as $day)
								<div class="pdash-day {{ $day['today'] ? 'is-today' : '' }} {{ empty($day['items']) ? 'is-empty' : '' }}">
									<div class="pdash-day-h"><b>{{ __('dashboard.weekdays')[$day['date']->dayOfWeekIso - 1] }}</b> {{ $day['date']->format('j') }}</div>
									<div>
										@forelse($day['items'] as $it)
											<a href="{{ $it['url'] }}" class="pdash-ev"><span class="pdash-ev-t">{{ $it['time'] }}</span>{{ $it['title'] }}</a>
										@empty
											<span class="pdash-free">—</span>
										@endforelse
									</div>
								</div>
							@endforeach
						</div>
					@else
						<p class="pdash-all-empty">{{ __('dashboard.cal_empty') }}</p>
						<a class="btn btn-small" href="{{ route('events.index') }}">{{ __('dashboard.cal_find') }}</a>
					@endif
				</div>

				{{-- 5. Плитки (только существующие у игрока) --}}
				@if(!empty($d['tiles']))
				<div class="ramka">
					<div class="pdash-tiles">
						@foreach($d['tiles'] as $t)
							<a href="{{ $t['url'] }}" class="pdash-tile"><span class="pdash-tile-i"><x-ico :name="$t['icon']" /></span><span class="pdash-tile-t">{{ $t['title'] }}</span><span class="pdash-tile-s">{{ $t['sub'] }}</span></a>
						@endforeach
					</div>
				</div>
				@endif

				{{-- 6. Организатору --}}
				@if($d['organizer'])
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="clipboard-check" size="1.2em" /> {{ __('dashboard.org_title') }}</h2>
					<div class="pdash-tiles">
						@foreach($d['organizer']['tiles'] as $t)
							<a href="{{ $t['url'] }}" class="pdash-tile"><span class="pdash-tile-i"><x-ico :name="$t['icon']" /></span><span class="pdash-tile-t">{{ $t['title'] }}@if(!empty($t['badge'])) <span class="pdash-badge">{{ $t['badge'] }}</span>@endif</span><span class="pdash-tile-s">{{ $t['sub'] }}</span></a>
						@endforeach
					</div>
				</div>
				@endif

			</div>
		</div>
	</div>
	<x-slot name="script">
		<script src="/assets/fas.js"></script>
		<script>
		(function () {
			var CHART_SRC = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js';
			var waiting = null, busy = false, chart = null;
			var errText = @json(__('dashboard.chart_error'));

			// Chart.js — тот же, что на /user/{id}; подгружаем при первом открытии окна
			function loadChart(cb) {
				if (window.Chart) { cb(false); return; }
				if (waiting) { waiting.push(cb); return; }
				waiting = [cb];
				var s = document.createElement('script');
				s.src = CHART_SRC;
				s.onload = function () { var q = waiting; waiting = null; q.forEach(function (f) { f(false); }); };
				s.onerror = function () { var q = waiting; waiting = null; q.forEach(function (f) { f(true); }); };
				document.head.appendChild(s);
			}

			function pad(n) { return (n < 10 ? '0' : '') + n; }
			function fmtDate(ms) { var d = new Date(ms); return pad(d.getDate()) + '.' + pad(d.getMonth() + 1); }

			function drawChart(data) {
				var canvas = document.getElementById('pdash-chart-canvas');
				if (!canvas || !data.points.length) return;
				var dark = document.body.classList.contains('dark');
				var txt = dark ? '#e6e6e6' : '#333';
				var cardBg = dark ? '#222333' : '#fff';
				var xs = data.points.map(function (p) { return p.x; });
				var lo = Math.min.apply(null, xs), hi = Math.max.apply(null, xs);
				var span = Math.max(hi - lo, 7 * 86400000);
				var yMin = data.y_min, yMax = data.y_max;
				// полосы уровней: один цвет уровня, одинаковая прозрачность у всех; подпись — по центру полосы слева
				var bands = {
					id: 'pdBands',
					beforeDatasetsDraw: function (c) {
						var a = c.chartArea, y = c.scales.y, x = c.ctx;
						data.bands.forEach(function (b) {
							if (b.to <= yMin || b.from >= yMax) return;
							var top = Math.max(a.top, y.getPixelForValue(Math.min(b.to, yMax)));
							var bot = Math.min(a.bottom, y.getPixelForValue(Math.max(b.from, yMin)));
							x.save();
							x.globalAlpha = dark ? 0.2 : 0.14;
							x.fillStyle = dark ? b.dark : b.color;
							x.fillRect(a.left, top, a.right - a.left, bot - top);
							if (bot - top >= 13) {
								x.globalAlpha = 1;
								x.fillStyle = txt;
								x.font = '600 10px sans-serif';
								x.textBaseline = 'middle';
								x.fillText(b.name, a.left + 6, (top + bot) / 2);
							}
							x.restore();
						});
					}
				};
				// подписи смены уровня прямо на графике («→ Сильный»), без тапа
				var levelLabels = {
					id: 'pdLevelLabels',
					afterDatasetsDraw: function (c) {
						var a = c.chartArea, x = c.ctx, meta = c.getDatasetMeta(0);
						x.save();
						x.font = '700 11px sans-serif';
						x.textBaseline = 'alphabetic';
						var drawn = [];
						data.points.forEach(function (p, i) {
							if (!p.lt || !meta.data[i]) return;
							var el = meta.data[i], w = x.measureText(p.lt).width;
							var tx = Math.min(Math.max(el.x - w / 2, a.left + 2), a.right - w - 2);
							var ty = el.y - 11 < a.top + 10 ? el.y + 20 : el.y - 11;
							// при колебании на границе уровня подписи могут налезать друг на друга — пропускаем пересекающиеся
							var box = { l: tx - 2, r: tx + w + 2, t: ty - 12, b: ty + 3 };
							var clash = drawn.some(function (d) { return box.l < d.r && box.r > d.l && box.t < d.b && box.b > d.t; });
							if (clash) return;
							drawn.push(box);
							x.lineWidth = 3; x.strokeStyle = cardBg; x.strokeText(p.lt, tx, ty);
							x.fillStyle = dark ? p.ld : p.lc; x.fillText(p.lt, tx, ty);
						});
						x.restore();
					}
				};
				// маркеры: старт — кольцо, корректировка — ромб, отмена — крест, подтверждение — квадрат, смена уровня — точка цвета нового уровня
				function kindOf(c) { return c.raw ? c.raw.k : ''; }
				function isLevel(c) { return !!(c.raw && c.raw.lv); }
				function isMs(c) { return !!(c.raw && c.raw.ms); }
				Chart.defaults.color = txt;
				chart = new Chart(canvas, {
					type: 'line',
					plugins: [bands, levelLabels],
					data: { datasets: [{
						data: data.points, parsing: { xAxisKey: 'x', yAxisKey: 'y' },
						borderColor: '#E7612F', borderWidth: 2, tension: 0.25, fill: false,
						pointStyle: function (c) { var k = kindOf(c); return k === 'adjust' ? 'rectRot' : (k === 'revert' ? 'crossRot' : (k === 'confirm' ? 'rect' : 'circle')); },
						pointRadius: function (c) { var k = kindOf(c); return (k === 'game' && !isLevel(c)) ? 2.5 : (k === 'adjust' ? 7 : 6); },
						pointHoverRadius: function (c) { return (isMs(c) || isLevel(c)) ? 8 : 5; },
						pointHitRadius: 16,
						pointBackgroundColor: function (c) {
							if (isLevel(c)) return dark ? c.raw.ld : c.raw.lc;
							var k = kindOf(c);
							return (k === 'start' || k === 'revert' || k === 'confirm') ? cardBg : '#E7612F';
						},
						pointBorderColor: function (c) { return isLevel(c) ? cardBg : '#E7612F'; },
						pointBorderWidth: function (c) { return isLevel(c) ? 2 : 2; }
					}] },
					options: {
						responsive: true, maintainAspectRatio: false, animation: false,
						interaction: { mode: 'nearest', intersect: false },
						plugins: {
							legend: { display: false },
							tooltip: {
								displayColors: false,
								callbacks: {
									title: function (items) { return items.length ? items[0].raw.d : ''; },
									label: function (c) {
										var p = c.raw;
										if (p.ms) return p.ms.split('\n');
										return p.ev ? [p.ev, Number(p.y).toFixed(2)] : [Number(p.y).toFixed(2)];
									}
								}
							}
						},
						scales: {
							y: { min: yMin, max: yMax, ticks: { stepSize: (yMax - yMin) > 3 ? 1 : 0.5, callback: function (v) { return Number(v).toFixed(2); }, font: { size: 10 } }, grid: { color: dark ? 'rgba(255,255,255,.08)' : 'rgba(0,0,0,.06)' } },
							x: { type: 'linear', min: lo - span * 0.3, max: hi + span * 0.04, ticks: { maxTicksLimit: 5, font: { size: 10 }, callback: function (v) { return fmtDate(v); } }, grid: { display: false } }
						}
					}
				});
			}

			$(document).on('click', '.js-pdash-chart', function () {
				if (busy) return;
				busy = true;
				fetch(this.getAttribute('data-url'), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
					.then(function (r) { if (!r.ok) throw new Error('http'); return r.json(); })
					.then(function (res) {
						busy = false;
						jQuery.fancybox.open({
							src: '<div class="pdash-chart-modal">' + res.html + '</div>',
							type: 'html',
							opts: {
								hideScrollbar: false, touch: false, toolbar: false, smallBtn: true, autoFocus: false,
								animationEffect: 'zoom-in-out', transitionEffect: 'zoom-in-out',
								baseClass: 'level-info-fancybox pdash-chart-fancybox',
								afterShow: function () { if (res.chart.games > 0) loadChart(function (err) { if (!err) drawChart(res.chart); }); },
								afterClose: function () { if (chart) { chart.destroy(); chart = null; } }
							}
						});
					})
					.catch(function () { busy = false; if (window.salert) { window.salert(errText); } else { alert(errText); } });
			});
		})();
		</script>
	</x-slot>
</x-voll-layout>
