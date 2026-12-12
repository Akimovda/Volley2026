{{-- Общий JS графика рейтинга (дашборд /profile и /profile/rating): window.PdashChart.load(cb) подгружает Chart.js, .draw(data, canvas) рисует и возвращает экземпляр --}}
<script>
(function () {
			var CHART_SRC = '/assets/vendor/chart-4.4.0.umd.min.js';   // локальная копия Chart.js (без CDN: у части игроков jsdelivr недоступен)
			var errText = @json(__('dashboard.chart_error'));
			var waiting = null;

			// Chart.js — локальный файл (тот же, что на /user/{id}); подгружаем при первом открытии окна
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

			function drawChart(data, canvas) {
				if (!canvas || !data.points.length) return null;
				var dark = document.body.classList.contains('dark');
				var txt = dark ? '#e6e6e6' : '#333';
				var cardBg = dark ? '#222333' : '#fff';
				var xs = data.points.map(function (p) { return p.x; });
				var lo = Math.min.apply(null, xs), hi = Math.max.apply(null, xs);
				var span = Math.max(hi - lo, 7 * 86400000);
				// Кусочно-линейная ось Y: рабочая зона [wl, wh] (по данным игрока) занимает основную высоту, уровни выше и ниже
				// сжаты в тонкие полоски у краёв (по 12.5% высоты на каждую существующую). Значения переводятся функцией T,
				// деления и подсказки показывают РЕАЛЬНЫЕ значения рейтинга.
				var wl = data.y_min, wh = data.y_max;
				var lowStrip = wl > 1.0001 ? 12.5 : 0, highStrip = wh < 6.9999 ? 12.5 : 0;
				var work = 100 - lowStrip - highStrip;
				function T(v) {
					if (v <= wl) return lowStrip * Math.max(0, v - 1) / Math.max(1e-9, wl - 1);
					if (v >= wh) return lowStrip + work + highStrip * Math.min(6, v - wh) / Math.max(1e-9, 7 - wh);
					return lowStrip + work * (v - wl) / (wh - wl);
				}
				var pts = data.points.map(function (p) { var q = {}; for (var k in p) q[k] = p[k]; q.ty = T(p.y); return q; });
				// деления: края шкалы (1.00 / 7.00, если есть сжатые полоски) и деления рабочей зоны с шагом data.y_step
				var tickVals = [];
				if (lowStrip) tickVals.push(1);
				var step = data.y_step || 0.25;
				for (var tv = Math.ceil(wl / step - 1e-9) * step; tv <= wh + 1e-9; tv += step) tickVals.push(Math.round(tv * 100) / 100);
				if (highStrip) tickVals.push(7);
				var tickPos = [], tickMap = {};
				tickVals.forEach(function (v) {
					var t = T(v);
					if (tickPos.length && Math.abs(t - tickPos[tickPos.length - 1]) < 5) return;   // не налезаем подписями
					tickPos.push(t); tickMap[t.toFixed(3)] = v.toFixed(2);
				});
				// полосы уровней: один цвет уровня, одинаковая прозрачность у всех; подпись — по центру полосы слева
				var bands = {
					id: 'pdBands',
					beforeDatasetsDraw: function (c) {
						var a = c.chartArea, y = c.scales.y, x = c.ctx;
						data.bands.forEach(function (b) {
							var top = Math.max(a.top, y.getPixelForValue(T(Math.min(b.to, 7))));
							var bot = Math.min(a.bottom, y.getPixelForValue(T(Math.max(b.from, 1))));
							if (bot <= top) return;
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
				var chart = new Chart(canvas, {
					type: 'line',
					plugins: [bands, levelLabels],
					data: { datasets: [{
						data: pts, parsing: { xAxisKey: 'x', yAxisKey: 'ty' },
						borderColor: '#E7612F', borderWidth: 2, tension: 0.25, fill: false,
						pointStyle: function (c) { var k = kindOf(c); return k === 'adjust' ? 'rectRot' : (k === 'recalc' ? 'triangle' : (k === 'revert' ? 'crossRot' : (k === 'confirm' ? 'rect' : 'circle'))); },
						pointRadius: function (c) { var k = kindOf(c); return (k === 'game' && !isLevel(c)) ? 2.5 : ((k === 'adjust' || k === 'recalc') ? 7 : 6); },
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
							y: {
								min: 0, max: 100,
								afterBuildTicks: function (axis) { axis.ticks = tickPos.map(function (t) { return { value: t }; }); },
								ticks: { callback: function (v) { return tickMap[Number(v).toFixed(3)] || ''; }, font: { size: 10 } },
								grid: { color: dark ? 'rgba(255,255,255,.08)' : 'rgba(0,0,0,.06)' }
							},
							x: { type: 'linear', min: lo - span * 0.3, max: hi + span * 0.04, ticks: { maxTicksLimit: 5, font: { size: 10 }, callback: function (v) { return fmtDate(v); } }, grid: { display: false } }
						}
					}
				});
				return chart;
			}

			// вместо пустой области — сообщение об ошибке
			function showError(canvas) {
				var box = canvas && canvas.parentNode;
				if (!box) return;
				box.style.height = 'auto';
				box.innerHTML = '';
				var p = document.createElement('p');
				p.className = 'pdash-chart-empty';
				p.textContent = errText;
				box.appendChild(p);
			}

			// подгрузить Chart.js и нарисовать; при ошибке загрузки или отрисовки — сообщение. onReady(chart) — для destroy при закрытии окна
			function show(data, canvas, onReady) {
				loadChart(function (err) {
					if (err || !window.Chart) { showError(canvas); return; }
					try {
						var c = drawChart(data, canvas);
						if (onReady) onReady(c);
					} catch (e) { showError(canvas); }
				});
			}

			window.PdashChart = { load: loadChart, draw: drawChart, show: show };
})();
</script>
