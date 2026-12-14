/* Подсказка «Подключите MAX или Telegram»: подключение по ссылке, «Не сейчас», состояние push в приложении. */
(function () {
	if (window.__vpnInit) return;
	window.__vpnInit = true;

	var isApp = /VolleyPlayApp|SVSVolleyApp/.test(navigator.userAgent) && window.Capacitor;
	var isAndroid = /Android/i.test(navigator.userAgent);
	var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; };

	function post(url, data) {
		data = data || {};
		data._token = csrf();
		return window.jQuery.ajax({ url: url, method: 'POST', data: data, xhrFields: { withCredentials: true } });
	}

	function onReady(fn) {
		if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn);
	}

	onReady(function () {
		var $ = window.jQuery;
		if (!$) return;

		$(document).on('click', '[data-vpn-connect]', function () {
			var $b = $(this), kind = $b.data('vpn-connect'), source = $b.data('vpn-source') || 'card';
			var url = window.vpnUrls && window.vpnUrls[kind];
			if (!url || $b.prop('disabled')) return;
			var w = null;
			if (!isApp) { try { w = window.open('', '_blank'); } catch (e) { w = null; } }
			$b.prop('disabled', true);
			post(url, { kind: 'personal', source: source }).done(function (r) {
				if (r && r.ok && r.link) {
					if (w) { w.location.href = r.link; } else if (isApp) { window.open(r.link, '_blank', 'noopener'); } else { window.location.href = r.link; }
				} else {
					if (w) w.close();
					alert((r && r.message) || window.vpnTexts.error);
				}
			}).fail(function () {
				if (w) w.close();
				alert(window.vpnTexts.error);
			}).always(function () { $b.prop('disabled', false); });
		});

		$(document).on('click', '[data-vpn-dismiss]', function () {
			$('#vpn-card').remove();
			post(window.vpnUrls.dismiss);
		});

		// Приложение: push разрешён — карточку не показываем; запрещён — кнопка «Открыть настройки»; иначе обычная карточка
		var card = document.getElementById('vpn-card');
		if (card && isApp) {
			var P = window.Capacitor.Plugins && window.Capacitor.Plugins.PushNotifications;
			var show = function (denied) {
				card.classList.add('vpn-app-show');
				if (!denied) return;
				var hint = card.querySelector('[data-vpn-settings-hint]');
				var btn = card.querySelector('[data-vpn-settings]');
				// плагин AppSettings (сборки 1.3.0+): открывает настройки уведомлений приложения (iOS и Android)
				var AS = window.Capacitor.Plugins && window.Capacitor.Plugins.AppSettings;
				var hasAS = !!AS && typeof window.Capacitor.isPluginAvailable === 'function' && window.Capacitor.isPluginAvailable('AppSettings');
				if (hasAS) {
					btn.hidden = false;
					btn.addEventListener('click', function () { AS.openNotificationSettings().catch(function () {}); });
				} else if (isAndroid) {
					// старые сборки: нативного плагина нет — только подсказка
					hint.textContent = window.vpnTexts.hintAndroid;
					hint.hidden = false;
				} else {
					btn.hidden = false;
					hint.textContent = window.vpnTexts.hintIos;
					hint.hidden = false;
					btn.addEventListener('click', function () { window.location.href = 'app-settings:'; });
				}
			};
			if (P && P.checkPermissions) {
				P.checkPermissions().then(function (r) {
					if (r && r.receive === 'granted') { card.remove(); return; }
					show(r && r.receive === 'denied');
				}).catch(function () { show(false); });
			} else {
				show(false);
			}
		}
	});
})();
