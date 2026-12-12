{{-- Общий JS графика рейтинга (дашборд /profile и /profile/rating): window.PdashChart.load(cb) подгружает Chart.js, .draw(data, canvas) рисует и возвращает экземпляр --}}
<script>
(function () {
			var CHART_SRC = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js';
			var waiting = null;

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

			function drawChart(data, canvas) {
				if (!canvas || !data.points.length) return null;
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
				var chart = new Chart(canvas, {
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
							y: { min: yMin, max: yMax, ticks: { stepSize: data.y_step || 0.5, callback: function (v) { return Number(v).toFixed(2); }, font: { size: 10 } }, grid: { color: dark ? 'rgba(255,255,255,.08)' : 'rgba(0,0,0,.06)' } },
							x: { type: 'linear', min: lo - span * 0.3, max: hi + span * 0.04, ticks: { maxTicksLimit: 5, font: { size: 10 }, callback: function (v) { return fmtDate(v); } }, grid: { display: false } }
						}
					}
				});
				return chart;
			}

			window.PdashChart = { load: loadChart, draw: drawChart };
})();
</script>
