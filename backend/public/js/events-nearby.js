/* «Игры рядом со мной» (радар на /events).
 * Позиция берётся из браузера/приложения, округляется до ~1 км и отправляется POST-ом только для сортировки;
 * не сохраняется, не попадает в URL и логи. Помним лишь вкл/выкл (localStorage), саму позицию — нет. */
(function () {
	'use strict';
	var btn = document.getElementById('btnNearMe');
	var wrap = document.getElementById('btnNearMeWrap');
	var feed = document.getElementById('nearbyFeed');
	if (!btn || !wrap || !feed) return;

	var cfg = window.NEARBY_CFG || {};
	var T = cfg.t || {};
	var LS_ON = 'nearby_on', LS_ASKED = 'nearby_asked';

	// Доступность геолокации: в браузере — navigator.geolocation; в приложении (Capacitor) — только с плагином
	var cap = window.Capacitor;
	var native = !!(cap && typeof cap.isNativePlatform === 'function' && cap.isNativePlatform());
	var nativeGeo = native && typeof cap.isPluginAvailable === 'function' && cap.isPluginAvailable('Geolocation');
	if (native && !nativeGeo) return;           // до сборки с плагином/ключами Info.plist кнопка скрыта
	if (!native && !navigator.geolocation) return;
	wrap.hidden = false;

	function lsGet(k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } }
	function lsSet(k, v) { try { window.localStorage.setItem(k, v); } catch (e) {} }

	// В режиме радара лента дней и блок «Скоро» скрыты, а пилюли дат (.days-nav-row) остаются и фильтруют список «рядом»
	var hideNodes = function () {
		return [].slice.call(document.querySelectorAll('#daysFeed, [data-upcoming-special]'));
	};
	var selDate = null;        // выбранная пилюля даты (Y-m-d) или null = все ближайшие дни
	var savedActive = null;    // какая пилюля была активной до включения радара
	function chips() { return [].slice.call(document.querySelectorAll('.day-chip[data-date]')); }
	function paintChips() {
		chips().forEach(function (c) { c.classList.toggle('active', !!selDate && c.getAttribute('data-date') === selDate); });
	}

	function toast(msg) {
		var el = document.createElement('div');
		el.className = 'upcoming-toast';
		el.textContent = msg;
		document.body.appendChild(el);
		setTimeout(function () { el.remove(); }, 6000);
	}

	function setActive(on) {
		btn.classList.toggle('is-active', on);
		btn.setAttribute('aria-pressed', on ? 'true' : 'false');
	}

	function showFeed(on) {
		hideNodes().forEach(function (n) {
			if (on) { if (!n.hasAttribute('data-nearby-hidden')) n.setAttribute('data-nearby-hidden', n.style.display || ''); n.style.display = 'none'; }
			else if (n.hasAttribute('data-nearby-hidden')) { n.style.display = n.getAttribute('data-nearby-hidden'); n.removeAttribute('data-nearby-hidden'); }
		});
		feed.hidden = !on;
		document.body.classList.toggle('nearby-mode', on);
		if (on) {
			if (savedActive === null) { var a = document.querySelector('.day-chip.active'); savedActive = a ? a.getAttribute('data-date') : ''; }
			paintChips();
		} else {
			feed.innerHTML = '';
			selDate = null;
			if (savedActive !== null) {
				var sa = savedActive;
				chips().forEach(function (c) { c.classList.toggle('active', c.getAttribute('data-date') === sa); });
				savedActive = null;
			}
		}
	}

	function getPosition() {
		return new Promise(function (resolve, reject) {
			if (nativeGeo) {
				var G = cap.Plugins && cap.Plugins.Geolocation;
				if (!G) return reject({ code: 0 });
				G.getCurrentPosition({ enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 })
					.then(function (p) { resolve(p.coords); })
					.catch(function (e) { reject({ code: /denied|permission/i.test(String(e && e.message)) ? 1 : 0 }); });
				return;
			}
			navigator.geolocation.getCurrentPosition(function (p) { resolve(p.coords); }, function (e) { reject(e || { code: 0 }); },
				{ enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 });
		});
	}

	function csrf() {
		var m = document.querySelector('meta[name="csrf-token"]');
		return m ? m.getAttribute('content') : '';
	}

	function load() {
		feed.hidden = false;
		feed.innerHTML = '<div class="nearby-empty">' + (T.loading || '') + '</div>';
		return getPosition().then(function (c) {
			// округление ~1 км (0.01°) — до отправки
			var body = new URLSearchParams();
			body.set('lat', (Math.round(c.latitude * 100) / 100).toFixed(2));
			body.set('lng', (Math.round(c.longitude * 100) / 100).toFixed(2));
			['direction', 'format', 'level', 'location', 'rating_min', 'rating_max'].forEach(function (k) {
				var v = new URLSearchParams(window.location.search).get(k);
				if (v) body.set(k, v);
			});
			if (selDate) body.set('date', selDate);
			var send = function (token) {
				return fetch(cfg.url, {
					method: 'POST', credentials: 'same-origin',
					headers: { 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
					body: body.toString(), cache: 'no-store'
				});
			};
			return send(csrf()).then(function (r) {
				if (r.status !== 419) return r;
				// у впервые зашедшего гостя сессия на сервере ещё не сохранена: перечитываем страницу (сессия создаётся) и берём свежий токен
				return fetch(window.location.pathname, { credentials: 'same-origin', cache: 'no-store' }).then(function (pg) { return pg.text(); }).then(function (html) {
					var m = html.match(/<meta name="csrf-token" content="([^"]+)"/);
					return m ? send(m[1]) : r;
				});
			});
		}).then(function (r) {
			if (!r.ok) throw { code: 0 };
			return r.json();
		}).then(function (j) {
			showFeed(true);
			feed.innerHTML = j.html || '';
			if (window.initEventCards) { try { window.initEventCards(feed); } catch (e) {} }
		});
	}

	function fail(e) {
		lsSet(LS_ON, '0');
		setActive(false);
		showFeed(false);
		toast(e && e.code === 1 ? (T.denied || '') : (T.error || ''));
	}

	function turnOn() {
		setActive(true);
		lsSet(LS_ON, '1');
		load().catch(fail);
	}

	function turnOff() {
		setActive(false);
		lsSet(LS_ON, '0');
		showFeed(false);
	}

	function ask() {
		var $ = window.jQuery;
		if (!$ || !$.fancybox) return turnOn();
		$.fancybox.open({ src: '#nearbyAskModal', type: 'inline',
			opts: { hideScrollbar: false, touch: false, toolbar: false, smallBtn: true, baseClass: 'invw-fb' } });
	}

	// Пилюли дат в режиме радара: выбрать день → показать только его игры (сортировка по расстоянию сохраняется); повторный тап — снова все дни
	chips().forEach(function (c) {
		c.addEventListener('click', function () {
			if (!btn.classList.contains('is-active')) return;
			var d = c.getAttribute('data-date');
			selDate = (selDate === d) ? null : d;
			paintChips();
			load().catch(fail);
		});
	});

	btn.addEventListener('click', function () {
		if (btn.classList.contains('is-active')) return turnOff();
		if (lsGet(LS_ASKED) === '1') return turnOn();
		ask();
	});
	var yes = document.getElementById('nearbyAskYes'), no = document.getElementById('nearbyAskNo');
	function closeAsk() { if (window.jQuery && window.jQuery.fancybox) window.jQuery.fancybox.close(); }
	if (yes) yes.addEventListener('click', function () { lsSet(LS_ASKED, '1'); closeAsk(); turnOn(); });
	if (no) no.addEventListener('click', closeAsk);

	// восстановление состояния: включено на этом устройстве → при открытии страницы сразу показываем
	// (только если разрешение уже выдано — иначе системный запрос без жеста пользователя не показываем)
	if (lsGet(LS_ON) === '1' && lsGet(LS_ASKED) === '1') {
		var restore = function () { setActive(true); load().catch(fail); };
		if (navigator.permissions && navigator.permissions.query && !native) {
			navigator.permissions.query({ name: 'geolocation' }).then(function (s) {
				if (s.state === 'granted') restore(); else { lsSet(LS_ON, '0'); }
			}).catch(function () { lsSet(LS_ON, '0'); });
		} else {
			restore();
		}
	}
})();
