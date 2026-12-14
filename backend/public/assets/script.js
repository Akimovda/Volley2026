
//$('input, select, textarea').attr('autocomplete', 'off');
$("input.phone").mask("+7 (999) 999 - 9999",{placeholder: "_", completed:function(){}});
$('.anima').each(function() {
	// Получаем текст (без тегов)
	$(this).css('opacity','1');
	var text = $(this).text();       
	// Разбиваем на слова
	var words = text.split(/\s+/).filter(function(word) {
		return word.length > 0;
	});        
	// data-narrow-hide="слово" — это слово скрывается на узких экранах (короткий заголовок), см. .anima-narrow-hide
	var narrowHide = $(this).attr('data-narrow-hide') || null;
	// Оборачиваем каждое слово в span
	var wrapped = '';
	words.forEach(function(word, index) {
		wrapped += '<span ' + (narrowHide && word.toLowerCase() === narrowHide.toLowerCase() ? 'class="anima-narrow-hide" ' : '') +
		'data-aos="fade-down" ' +
		'data-aos-delay="' + (index * 100) + '" ' +
		'data-aos-duration="400">' + 
		word + '</span> ';
	});       
	// Заменяем содержимое
	$(this).html(wrapped);
});


/* =========================
	КЭШ ЭЛЕМЕНТОВ
========================= */
const $userBtn    = $('.fix-header-btn-user, .fix-header-user');
const $hammBtn    = $('.fix-header-btn-hamm');
const $mailBtn    = $('.fix-header-btn-mail');

const $mailMenu   = $('.fix-header-menu-1');
const $userMenu   = $('.fix-header-menu-2');
const $hammMenu   = $('.fix-header-menu-3');

const allMenus    = $('.fix-header-menu');
const allButtons  = $('.fix-header-btn-user, .fix-header-btn-hamm, .fix-header-user, .fix-header-btn-mail');


/* =========================
	BREAKPOINT
========================= */
function isDesktop() {
	return window.matchMedia('(min-width: 768px)').matches;
}

let isDesktopState = isDesktop();


/* =========================
	СБРОС СОСТОЯНИЯ
========================= */
function resetMenus() {
	// Убираем inline-стили от jQuery
	allMenus.removeAttr('style');
	
	// Убираем классы состояний
	allMenus.removeClass('open');
	allButtons.removeClass('active');
}


/* =========================
	ЗАКРЫТИЕ ВСЕХ МЕНЮ
========================= */
function closeAll() {
	allMenus.removeClass('open');
	if (!isDesktop()) {
		allMenus
		.stop(true, true)
		.slideUp(300, function () {
			// чистим display после анимации
			$(this).css('display', '');
		});
	}
	allButtons.removeClass('active');
}


/* =========================
	ОТКРЫТИЕ МЕНЮ
========================= */
function openMenu($button, $menu) {
	
	// если это меню уже активно — закрываем всё
	if ($button.hasClass('active')) {
		closeAll();
		return;
	}
	
	closeAll();
	$button.addClass('active');
	$menu.addClass('open');
	if (!isDesktop()) {
		$menu
		.stop(true, true)
		.slideDown(300);
	}
}


/* =========================
	ОБРАБОТЧИКИ КНОПОК
========================= */
$userBtn.on('click', function (e) {
	e.stopPropagation();
	openMenu($userBtn, $userMenu);
});

$hammBtn.on('click', function (e) {
	e.stopPropagation();
	openMenu($hammBtn, $hammMenu);
});
$mailBtn.on('click', function (e) {
	e.stopPropagation();
	openMenu($mailBtn, $mailMenu);
});	

/* =========================
	КЛИК ВНЕ ШАПКИ
========================= */
$(document).on('click', function (e) {
	if (!$(e.target).closest('.fix-header').length) {
		closeAll();
	}
});


/* =========================
	КЛИК ВНУТРИ МЕНЮ
========================= */
allMenus.on('click', function (e) {
	e.stopPropagation();
});


/* =========================
	ESC — ЗАКРЫТЬ
========================= */
$(document).on('keyup', function (e) {
	if (e.key === 'Escape') {
		closeAll();
	}
});


/* =========================
	КЛИК ПО ССЫЛКЕ В МЕНЮ
========================= */
/*
	$('.fix-header-menu a').on('click', function () {
	closeAll();
	});
*/

/* =========================
	RESIZE (КЛЮЧЕВОЙ МОМЕНТ)
========================= */
$(window).on('resize', function () {
	const nowDesktop = isDesktop();

	// сбрасываем ТОЛЬКО при смене режима
	if (nowDesktop !== isDesktopState) {
		resetMenus();
		isDesktopState = nowDesktop;
	}
});

function margin() {	
	// Проверяем видимую ширину окна
	if (window.innerWidth >= 992) {
		$("main").css({'margin-bottom': $("footer").height()});
		} else {
		$("main").css({'margin-bottom': 0});
	}
	
	// ДОБАВЛЯЕМ это сюда же - управление фоном
	const footer = $("footer");
	const bgEffects = $(".bg-effects");
	const windowHeight = $(window).height();
	const scrollTop = $(window).scrollTop();
	const documentHeight = $(document).height();
	
	// Футер появился? (с запасом 50px)
	const footerVisible = (scrollTop + windowHeight) >= (documentHeight - footer.height() - 50);
	
	if (footerVisible) {
		bgEffects.css({'opacity': '0'});
		} else {
		bgEffects.css({'opacity': '1'});
	}
}				
margin();

$(window).on('resize', function() {
	setTimeout(margin, 50);
});

// ДОБАВЛЯЕМ еще и скролл
$(window).on('scroll', function() {
	requestAnimationFrame(margin);
});



$('[data-href]').on('click', function() {
	// Ссылки <a href> переходят сами. Раньше тут срабатывал ещё и window.location.href — одна кнопка входа запускала ДВЕ навигации
	// (у кнопок провайдеров — два запроса /auth/*/redirect: state перезаписывался, провайдер видел вдвое больше попыток входа)
	if (this.tagName === 'A' && this.getAttribute('href') && this.getAttribute('href') !== '#') return;
	// повторные нажатия, пока переход ещё идёт, игнорируем
	if (this._navLock) return;
	this._navLock = true;
	setTimeout(() => { this._navLock = false; }, 3000);
	const url = $(this).data('href');
	if (url) {
		window.location.href = url;
	}
});

$('.fix-header-btn-theme').click(function(e) {
	e.preventDefault();
	
	// 1. Добавляем класс, отключающий ВСЕ анимации
	$('body').addClass('no-transitions');
	
	// 2. Переключаем тему
	$('body').toggleClass('dark');
	
	// 3. Сохраняем в localStorage
	const isDark = $('body').hasClass('dark');
	if (isDark) {
		localStorage.setItem('theme', 'dark');
		} else {
		localStorage.removeItem('theme');
	}
	
	// 4. Через минимальную задержку убираем класс (после перерисовки)
	setTimeout(() => {
		$('body').removeClass('no-transitions');
	}, 50); // 50ms обычно достаточно
	
	// 5. Эффект нажатия на кнопку (опционально)
	$(this).css('transform', 'scale(0.95)');
	setTimeout(() => {
		$(this).css('transform', '');
	}, 100);
});

// Добавляем эффект нажатия для ВСЕХ кнопок в header
$('.fix-header-btn-user, .fix-header-btn-hamm, .fix-header-btn-theme, .fix-header-btn-mail').on('click', function() {
	const $btn = $(this);
	$btn.css({
		'transform': 'scale(0.95)',
		'transition': 'transform 0.1s ease'
	});
	
	setTimeout(() => {
		$btn.css({
			'transform': '',
			'transition': ''
		});
	}, 100);
});	

// paralax
const $image = $('.top-section-img img');
const $container = $('.top-section-img');



// Функция обновления
function updateSmoothParallax() {
	const containerHeight = $container.outerHeight();
	const windowHeight = $(window).height();	
	const scrollTop = $(window).scrollTop();
	const windowBottom = scrollTop + windowHeight;
	const containerBottom = $container.offset().top + containerHeight;
	
	// Если картинка еще в зоне видимости
	if (windowBottom > $container.offset().top) {
		// Вычисляем прогресс скролла относительно картинки (0-1)
		const progress = Math.min(scrollTop / containerHeight, 1);
		
		// Параллакс эффект (движение вниз)
		const parallaxValue = progress * containerHeight * 0.38;
		
		// Эффект scale (увеличение)
		const scaleValue = 1 + progress * -0.15; // Увеличиваем до 110%
		
		
		// Применяем все сразу
		$image.css({
			'transform': `translateY(${parallaxValue}px) scale(${scaleValue})`
		});
	}
}

// Оптимизация скролла
let ticking = false;
$(window).on('scroll', function() {
	if (!ticking) {
		requestAnimationFrame(function() {
			updateSmoothParallax();
			ticking = false;
		});
		ticking = true;
	}
});

// При ресайзе
$(window).on('resize', function() {
	requestAnimationFrame(updateSmoothParallax);
});

// Инициализация
updateSmoothParallax();



// 1. Сначала объявляем функцию для таблиц
function initTableScroll() {
	$('.table-scrollable').each(function() {
		var $tableWrapper = $(this);
		
		// Проверяем, нужен ли скролл вообще
		function checkIfScrollable() {
			// Если элемент не виден - пропускаем
			if (!$tableWrapper.is(':visible')) {
				$tableWrapper.removeClass('scrollable');
				return false;
			}
			var isScrollable = $tableWrapper[0].scrollWidth > $tableWrapper[0].clientWidth;
			$tableWrapper.toggleClass('scrollable', isScrollable);
			return isScrollable;
		}
		
		var isDragging = false;
		var startX, scrollLeft;
		var velocity = 0;
		var lastX = 0;
		var animationId;
		var isHorizontalScroll = false;
		
		// Универсальное получение координаты X
		function getPageX(e) {
			if (e.pageX !== undefined) return e.pageX;
			if (e.originalEvent && e.originalEvent.touches) {
				return e.originalEvent.touches[0].pageX;
			}
			return 0;
		}
		
		// Drag-скролл мышью
		function startDrag(e) {
			$tableWrapper.addClass('hide-indicator');
			if (!checkIfScrollable()) return;
			
			isDragging = true;
			$tableWrapper.addClass('dragging');
			startX = getPageX(e);
			scrollLeft = $tableWrapper.scrollLeft();
			lastX = startX;
			velocity = 0;
			isHorizontalScroll = false;
		}
		
		function doDrag(e) {
			if (!isDragging) return;
			
			var x = getPageX(e);
			if (!x) return;
			
			var deltaX = startX - x;
			
			if (!isHorizontalScroll) {
				var deltaY;
				if (e.movementY !== undefined) {
					deltaY = Math.abs(e.movementY);
					} else if (e.originalEvent && e.originalEvent.touches) {
					var touch = e.originalEvent.touches[0];
					deltaY = Math.abs(touch.pageY - startX);
					} else {
					deltaY = 0;
				}
				
				if (Math.abs(deltaX) > Math.abs(deltaY) * 1.5) {
					isHorizontalScroll = true;
					e.preventDefault();
				}
			}
			
			if (isHorizontalScroll) {
				var walk = deltaX * 1.5;
				$tableWrapper.scrollLeft(scrollLeft + walk);
				
				velocity = (x - lastX) * 16;
				lastX = x;
			}
		}
		
		function endDrag() {
			if (!isDragging) return;
			
			isDragging = false;
			$tableWrapper.removeClass('dragging');
			
			if (isHorizontalScroll && Math.abs(velocity) > 1) {
				cancelAnimationFrame(animationId);
				
				var inertiaScroll = function() {
					velocity *= 0.92;
					
					if (Math.abs(velocity) > 0.5) {
						$tableWrapper.scrollLeft($tableWrapper.scrollLeft() - velocity);
						animationId = requestAnimationFrame(inertiaScroll);
						} else {
						cancelAnimationFrame(animationId);
					}
				};
				
				animationId = requestAnimationFrame(inertiaScroll);
			}
		}
		
		// События для мыши
		$tableWrapper.on('mousedown', startDrag);
		$(document).on('mousemove', doDrag);
		$(document).on('mouseup', function() {
			endDrag();
			$(document).off('mousemove', doDrag);
		});
		
		$tableWrapper.on('mousedown', function() {
			$(document).on('mousemove', doDrag);
		});
		
		// События для touch-устройств
		$tableWrapper.on('touchstart', function(e) {
			$tableWrapper.addClass('hide-indicator');
		});
		
		
		// Отмена контекстного меню при drag
		$tableWrapper.on('contextmenu', function(e) {
			if (isDragging) {
				e.preventDefault();
				return false;
			}
		});
		
		// Инициализация
		setTimeout(function() {
			checkIfScrollable();
		}, 100);
		
		// Обновляем при изменении размера окна
		$(window).on('resize', function() {
			checkIfScrollable();
		});
		
		// Отменяем drag если клик был на ссылке или кнопке внутри таблицы
		$tableWrapper.on('mousedown touchstart', 'a, button, .clickable', function(e) {
			e.stopPropagation();
		});
	});
}
// Таблицы
initTableScroll();

// Дополнительно при ресайзе
$(window).on('resize', function() {
	setTimeout(initTableScroll, 100);
});	

// Глобальная функция для обновления подсветки
window.updateAllTabHighlights = function() {
	$('.tabs-content').each(function() {
		var $container = $(this);
		// Ищем .tabs ТОЛЬКО внутри этого контейнера
		var $tabsContainer = $container.find('.tabs');
		
		// Если нет .tabs, возможно табы лежат просто в родителе (как в твоем случае)
		if ($tabsContainer.length === 0) {
			// Ищем родителя табов (первый общий контейнер для всех .tab)
			var $firstTab = $container.find('.tab').first();
			if ($firstTab.length) {
				$tabsContainer = $firstTab.parent();
			}
		}
		
		if (!$tabsContainer || !$tabsContainer.length) return;
		
		var $highlight = $tabsContainer.find('.tab-highlight');
		var $activeTab = $tabsContainer.find('.tab.active');
		
		if ($activeTab.length) {
			var tabPosition = $activeTab.position();
			var tabWidth = $activeTab.outerWidth();
			var tabHeight = $activeTab.outerHeight();
			
			if (!$highlight.length) {
				$highlight = $('<div class="tab-highlight"></div>');
				$tabsContainer.append($highlight);
			}
			
			$highlight.css({
				width: tabWidth + 'px',
				height: tabHeight + 'px',
				transform: 'translate(' + tabPosition.left + 'px, ' + tabPosition.top + 'px)',
				opacity: 1
			});
		}
	});
};

// Функция для инициализации табов (почти без изменений)
function initTabSet($container) {
	// Ищем ТОЛЬКО непосредственных детей для табов и панелей
	// Это защищает от вложенных табов
	var $tabs = $container.children('.tabs').children('.tab');
	var $panes = $container.children('.tab-panes').children('.tab-pane');
	
	// Если нет структуры .tbs/.tab-panes, ищем глубже (для твоего случая)
	if ($tabs.length === 0) {
		$tabs = $container.find('.tab');
		// Фильтруем, чтобы не захватывать вложенные табы
		$tabs = $tabs.filter(function() {
			// Проверяем, что таб находится в том же контейнере, что и панели
			return $(this).closest('.tabs-content').is($container);
		});
	}
	
	if ($panes.length === 0) {
		$panes = $container.find('.tab-pane');
		$panes = $panes.filter(function() {
			return $(this).closest('.tabs-content').is($container);
		});
	}
	
	if ($tabs.length > 0 && $tabs.filter('.active').length === 0) {
		var $firstTab = $tabs.first();
		var firstTabId = $firstTab.data('tab');
		
		$firstTab.addClass('active');
		$panes.filter('#' + firstTabId).addClass('active');
	}
	
	$tabs.off('click').on('click', function() {
		if ($(this).hasClass('no-highlight')) return;
		var tabId = $(this).data('tab');
		
		$tabs.removeClass('active');
		$(this).addClass('active');
		
		$panes.removeClass('active');
		$panes.filter('#' + tabId).addClass('active');
		
		window.updateAllTabHighlights();
		
		setTimeout(initTableScroll, 100);
	});
}

// Инициализация табов
$('.tabs-content').each(function() {
	initTabSet($(this));
});

// Первичная инициализация подсветки
window.updateAllTabHighlights();

// Обновление при ресайзе
var resizeTimer;
$(window).on('resize', function() {
	clearTimeout(resizeTimer);
	resizeTimer = setTimeout(window.updateAllTabHighlights, 250);
});




// Функция для создания кастомного селекта
function createCustomSelect($select) {
	// Создаём обёртку
	const $wrapper = $('<div>', {
		class: 'form-select-wrapper',
		'data-select-id': $select.attr('id') || 'select-' + Math.random().toString(36).substr(2, 9)
	});
	
	// Создаём кастомный элемент
	const $customSelect = $('<div>', {
		class: 'form-select-custom' + ($select.is(':disabled') ? ' form-select-custom--disabled' : '')
	});
	
	// Создаём отображаемое значение
	const $valueSpan = $('<span>', {
		class: 'form-select-value'
	});
	
	// Стрелка (SVG)
	const $arrow = $('<span>', {
		class: 'form-select-arrow',
		html: `<svg viewBox="0 0 24 24">
		<polyline points="6 9 12 15 18 9"></polyline>
		</svg>`
	});
	
	// Добавляем в кастомный селект
	$customSelect.append($valueSpan, $arrow);
	
const $dropdown = $('<div>', {
	class: 'form-select-dropdown' + ($select.hasClass('dropdown-up') ? ' dropdown-up' : '')
});

	
	// Собираем опции из оригинального селекта
	$select.find('option').each(function() {
		const $option = $(this);
		
		// Проверяем, есть ли у опции атрибут hidden или style="display: none"
		const isHidden = $option.is('[hidden]') || $option.css('display') === 'none';
		
		const $customOption = $('<div>', {
			class: 'form-select-option' + 
			($option.is(':selected') ? ' form-select-option--selected' : '') +
			($option.is(':disabled') ? ' form-select-option--disabled' : ''),
			'data-value': $option.val(),
			html: $option.text()
		});
		
		// Если опция скрыта, добавляем класс и скрываем
		if (isHidden) {
			$customOption.addClass('form-select-option--hidden').hide();
		}
		
		// Обработчик клика на опцию
		$customOption.on('click', function(e) {
			if ($option.is(':disabled') || $select.is(':disabled')) return;
			
			e.stopPropagation();
			
			// Обновляем значение в оригинальном селекте
			$select.val($option.val());
			
			// Принудительно вызываем все возможные события для стороннего кода
			$select.trigger('change');
			$select.trigger('input');
			$select.trigger('custom-change');
			
			// Если используется нативный change, пробуем и его
			if (typeof Event === 'function') {
				const nativeEvent = new Event('change', { bubbles: true });
				$select[0].dispatchEvent(nativeEvent);
			}
			
			// Обновляем отображаемое значение
			updateCustomSelect($select, $wrapper);

			// Закрываем dropdown
			$customSelect.removeClass('form-select-custom--active');
			$dropdown.removeClass('form-select-dropdown--active');
			$wrapper.closest('.ramka, .card-ramka, .top-section').removeClass('select-dropdown-open');
		});

		$dropdown.append($customOption);
	});

	// Собираем всё вместе
	$wrapper.append($customSelect, $dropdown);

	// Вставляем перед оригинальным селектом
	$select.before($wrapper);

	// Обновляем отображение
	updateCustomSelect($select, $wrapper);

	// Обработчики событий для кастомного селекта
	$customSelect.on('click', function(e) {
		if ($select.is(':disabled')) return;

		e.stopPropagation();

		const willOpen = !$customSelect.hasClass('form-select-custom--active');

		// Закрываем другие открытые селекты (и опускаем их ramka обратно)
		$('.form-select-custom--active').not($customSelect).removeClass('form-select-custom--active');
		$('.form-select-dropdown--active').not($dropdown).removeClass('form-select-dropdown--active');
		$('.ramka.select-dropdown-open, .card-ramka.select-dropdown-open').not($wrapper.closest('.ramka, .card-ramka, .top-section')).removeClass('select-dropdown-open');

		// Переключаем состояние текущего
		$customSelect.toggleClass('form-select-custom--active');
		$dropdown.toggleClass('form-select-dropdown--active');
		// Поднимаем свою ramka над соседними на время открытого dropdown —
		// без этого дропдаун уходит под следующую ramka (backdrop-filter создаёт
		// свой stacking context, см. style.css рядом с .select-dropdown-open)
		$wrapper.closest('.ramka, .card-ramka, .top-section').toggleClass('select-dropdown-open', willOpen);
	});

	// Закрытие при клике вне
	$(document).on('click', function(e) {
		if (!$wrapper.is(e.target) && $wrapper.has(e.target).length === 0) {
			$customSelect.removeClass('form-select-custom--active');
			$dropdown.removeClass('form-select-dropdown--active');
			$wrapper.closest('.ramka, .card-ramka, .top-section').removeClass('select-dropdown-open');
		}
	});
	
	// Слушаем изменения оригинального селекта
	$select.on('change', function() {
		updateCustomSelect($(this), $wrapper);
	});
	
	return $wrapper;
}

// Функция обновления отображаемого значения
function updateCustomSelect($select, $wrapper) {
	const $valueSpan = $wrapper.find('.form-select-value');
	const $dropdown = $wrapper.find('.form-select-dropdown');
	
	const selectedValue = $select.val();
	const selectedText = $select.find('option:selected').text();
	
	// Обновляем отображаемое значение
	$valueSpan.text(selectedText);
	if (!selectedValue && $select.find('option[value=""]').length) {
		$valueSpan.addClass('form-select-placeholder');
		} else {
		$valueSpan.removeClass('form-select-placeholder');
	}
	
	// Обновляем выбранную опцию в dropdown
	$dropdown.find('.form-select-option').removeClass('form-select-option--selected');
	$dropdown.find(`.form-select-option[data-value="${selectedValue}"]`).addClass('form-select-option--selected');
	
	// НЕ обновляем видимость опций здесь, чтобы случайно не скрыть все
	// Видимость определяется только при создании
}

// Инициализация всех селектов в формах
function initCustomSelects() {
	$('.form select').each(function() {
		const $select = $(this);

		// Защита от двойной инициализации: если flag сброшен (например, после
		// removeData) но wrapper всё ещё в DOM — это не «новый» select, а тот же.
		// Без этой проверки повторный init создаст вторую обёртку рядом с первой.
		if ($select.prev('.form-select-wrapper').length) {
			$select.data('custom-initialized', true);
			return;
		}

		if ($select.data('custom-initialized')) return;

		createCustomSelect($select);
		$select.data('custom-initialized', true);
	});
}


initCustomSelects();


// Safari на Mac (десктоп, трекпад) — известный баг: элементы с position:absolute
// внутри предка с backdrop-filter (.ramka/.card-ramka, style.css
// @media(min-width:992px)) получают СЛОМАННЫЙ e.target для wheel-события —
// событие прилетает не на сам выпадающий список (.form-select-dropdown), а
// мимо (на предка/страницу), даже когда курсор физически над списком. Поэтому
// e.target.closest('.form-select-dropdown') в Safari может не найти список,
// хотя визуально курсор точно над ним — полагаться на e.target нельзя.
// Вместо этого проверяем геометрически: курсор (e.clientX/Y) внутри границ
// КАКОГО-ЛИБО активного (.form-select-dropdown--active) списка — эта проверка
// не зависит от того, что Safari считает "целью" события.
document.addEventListener('wheel', function(e) {
	var openDropdowns = document.querySelectorAll('.form-select-dropdown--active');
	if (!openDropdowns.length) return;
	for (var i = 0; i < openDropdowns.length; i++) {
		var dd = openDropdowns[i];
		var r = dd.getBoundingClientRect();
		if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) continue;
		if (dd.scrollHeight <= dd.clientHeight) return; // нечего скроллить — не вмешиваемся
		var atTop = dd.scrollTop <= 0;
		var atBottom = dd.scrollTop + dd.clientHeight >= dd.scrollHeight - 1;
		if ((e.deltaY < 0 && atTop) || (e.deltaY > 0 && atBottom)) return; // на границе — обычное поведение
		dd.scrollTop += e.deltaY;
		e.preventDefault();
		return;
	}
}, { passive: false });



// Публичные методы для использования извне
window.customSelect = {
	update: function(selectId) {
		const $select = $(`#${selectId}`);
		const $wrapper = $select.prev('.form-select-wrapper');
		if ($wrapper.length) {
			updateCustomSelect($select, $wrapper);
		}
	},
	
	destroy: function(selectId) {
		const $select = $(`#${selectId}`);
		const $wrapper = $select.prev('.form-select-wrapper');
		
		if ($wrapper.length) {
			$wrapper.remove();
			$select.removeData('custom-initialized');
		}
	},
	
	disable: function(selectId, disabled) {
		const $select = $(`#${selectId}`);
		const $wrapper = $select.prev('.form-select-wrapper');
		
		if ($wrapper.length) {
			const $customSelect = $wrapper.find('.form-select-custom');
			if (disabled) {
				$customSelect.addClass('form-select-custom--disabled');
				} else {
				$customSelect.removeClass('form-select-custom--disabled');
			}
		}
	}
};



// Отслеживаем движение мыши внутри .ramka и .card-ramka
$('.ramka, .card-ramka').on('mousemove', function(e) {
	
	// Координаты относительно текущего элемента
	const rect = this.getBoundingClientRect();
	const x = e.clientX - rect.left;
	const y = e.clientY - rect.top;
	
	// Устанавливаем CSS-переменные для этого элемента
	this.style.setProperty('--mouse-x', `${x}px`);
	this.style.setProperty('--mouse-y', `${y}px`);
});

// Опционально: убираем свечение, когда мышь уходит с родителя
$('.ramka, .card-ramka').on('mouseleave', function() {
	// Можно оставить как есть, а можно убрать переменные
	// this.style.removeProperty('--mouse-x');
	// this.style.removeProperty('--mouse-y');
	// Оставляем как есть — свечение гаснет через transition
});	

$('.ufilter-btn').on('click', function() {
	$('.users-filter').toggleClass('open');
	$('.top-section-img').toggleClass('mhide');
});

// Тултипы карточки мероприятия (уровни, подтип игры, гендерная политика) —
// тап открывает/закрывает, тап вне закрывает. Не hover — должно работать в WKWebView.
// .event-card/.card-ramka создают свою stacking context (backdrop-filter) — открытый
// тултип нужно поднимать вместе с родительской карточкой, иначе соседняя карточка
// (позже в DOM) перекрывает всплывающее окно (тот же приём, что у select-dropdown-open).
$(document).on('click', '.js-info-tip > .info-tip-trigger', function(e) {
	e.stopPropagation();
	// подсказка внутри карточки-ссылки (<a>): тап не должен открывать ссылку
	if ($(this).closest('a').length) e.preventDefault();
	const $tip = $(this).closest('.info-tip');
	const wasOpen = $tip.hasClass('is-open');
	$('.info-tip.is-open').find('.info-tip-content').css('transform', '');
	$('.info-tip.is-open').removeClass('is-open');
	$('.card-ramka.info-tip-open').removeClass('info-tip-open');
	if (!wasOpen) {
		$tip.addClass('is-open');
		$tip.closest('.card-ramka').addClass('info-tip-open');
		// Контент центрирован на триггере (left:50%+translateX(-50%)) — у пилюль
		// близко к краю экрана (первая пилюля в ряду часто у самого левого края
		// карточки) это уводит тултип за пределы вьюпорта, часть текста не видна
		// и не скроллится (position:absolute, скролла нет). Сдвигаем вправо/влево
		// на недостающее расстояние, не трогая саму разметку/CSS-центрирование.
		const content = $tip.find('.info-tip-content')[0];
		if (content) {
			const margin = 12;
			const rect = content.getBoundingClientRect();
			let shift = 0;
			if (rect.left < margin) {
				shift = margin - rect.left;
			} else if (rect.right > window.innerWidth - margin) {
				shift = (window.innerWidth - margin) - rect.right;
			}
			if (shift !== 0) {
				content.style.transform = 'translateX(calc(-50% + ' + shift + 'px))';
			}
		}
	}
});
// тап по тексту открытой подсказки внутри ссылки — ничего не открывает; закрывается тапом мимо / повторным тапом по значку
$(document).on('click', '.info-tip-content', function(e) {
	e.stopPropagation();
	if ($(this).closest('a').length) e.preventDefault();
});
$(document).on('click', function() {
	$('.info-tip.is-open').removeClass('is-open');
	$('.card-ramka.info-tip-open').removeClass('info-tip-open');
});

// Уровень мероприятия на карточке — поп-ап (fancybox), а не inline-тултип:
// при диапазоне 3+ уровней описание не помещается и не скроллится на экране
// внутри position:absolute блока, а .fancybox-content уже умеет overflow:auto.
function handleOpenLevelInfo(e) {
	e.preventDefault();
	const targetId = $(this).data('target');
	if (!targetId || !window.jQuery) return;
	if (!jQuery.fancybox) {
		// fancybox живёт в /assets/fas.js и подключается не на всех страницах — догружаем по первому тапу
		jQuery.ajax({ url: '/assets/fas.js', dataType: 'script', cache: true }).done(function() {
			if (jQuery.fancybox) openLevelInfoModal(targetId);
		});
		return;
	}
	openLevelInfoModal(targetId);
}
$(document).on('click', '.js-open-level-info', handleOpenLevelInfo);
// Меню шапки гасят всплытие клика (allMenus.on('click', stopPropagation)) — до document делегирование не доходит,
// поэтому пункты меню с окном (напр. «Создать мероприятие» → окно организатора) привязываем напрямую.
allMenus.find('.js-open-level-info').on('click', handleOpenLevelInfo);
function openLevelInfoModal(targetId) {
	jQuery.fancybox.open({
		src: '#' + targetId,
		type: 'inline',
		opts: {
			hideScrollbar: false, touch: false, toolbar: false, smallBtn: true, autoFocus: false,
			animationEffect: 'zoom-in-out', transitionEffect: 'zoom-in-out',
			// baseClass — см. CLAUDE.md "Надёжный способ задать размер fancybox-модалки":
			// без явного max-height на .fancybox-content длинный контент (3+ уровня)
			// раздувал модалку выше вьюпорта, verticalAlign:middle-центрирование fancybox
			// толкало верх карточки (и close-кнопку) ЗА пределы экрана (под статус-бар
			// в .is-app), а .fancybox-slide{overflow:auto} не давал реально скроллить.
			baseClass: 'level-info-fancybox'
		}
	});
}



document.addEventListener('DOMContentLoaded', function() {
	AOS.init({
		duration: 800,
		once: true,
		offset: 100,
		initClassName: 'aos-init', // Класс применяется сразу
		//disableMutationObserver: true // ← Важно! Отключаем наблюдение
		disable: 'mobile' // Отключаем на мобилках для производительности
	});
});

/**
	* Универсальный скрипт подтверждения действий
	* Использование: 
	* <button class="btn-alert" data-title="Удалить?" data-text="Точно?">Действие</button>
	* <form>...</form> с такой кнопкой внутри
	* <a href="..." class="btn-alert" data-method="DELETE">Удалить</a>
*/

(function() {
	
	// await salert('ошибка');
	// Глобальная функция, которая возвращает Promise
	window.salert = function(message, callback) {
		return swal({
			title: message,
			icon: 'info',
			buttons: {
				confirm: {
					text: 'OK',
					value: true,
					visible: true,
					closeModal: true
				}
			}
			}).then(() => {
			if (callback && typeof callback === 'function') {
				callback();
			}
		});
	};		
	
    // Переопределяем глобальный alert на SweetAlert
	
    const originalAlert = window.alert;
	
    window.alert = function(message) {
        // Используем SweetAlert вместо нативного alert
        swal({
            title: message,
            icon: 'info',
            buttons: {
                confirm: {
                    text: 'OK',
                    value: true,
                    visible: true,
                    closeModal: true
				}
			}
		}).catch(swal.noop); // Игнорируем ошибки если пользователь закрыл без подтверждения
	};
	
    document.addEventListener('DOMContentLoaded', function() {
        // Находим все элементы с классом btn-alert
        document.querySelectorAll('.btn-alert').forEach(function(element) {
            element.addEventListener('click', function(e) {
				
                e.preventDefault();
				
				
                const target = this;
                
                // Получаем данные из атрибутов или используем значения по умолчанию
                const title = target.dataset.title || 'Подтвердите действие';
                const text = target.dataset.text || 'Вы уверены?';
                const icon = target.dataset.icon || 'warning';
                const confirmText = target.dataset.confirmText || 'Да, выполнить';
                const cancelText = target.dataset.cancelText || 'Отмена';
                
                // Определяем, что будем делать после подтверждения
                let action = null;
                let method = 'GET';
                let form = null;
                
                // Если это кнопка внутри формы
                if (target.tagName === 'BUTTON' && target.closest('form')) {
                    form = target.closest('form');
                    action = form.action;
                    method = form.method;
                    
                    // Проверяем, есть ли в форме скрытое поле _method (для DELETE/PUT)
                    const methodField = form.querySelector('input[name="_method"]');
                    if (methodField) {
                        method = methodField.value;
					}
				} 
                // Если это ссылка с data-method
                else if (target.tagName === 'A') {
                    action = target.href;
                    method = target.dataset.method || 'GET';
				}
                
                // Показываем SweetAlert
                swal({
                    title: title,
                    text: text,
                    icon: icon,
                    buttons: {
                        cancel: {
                            text: cancelText,
                            value: null,
                            visible: true,
                            className: '',
                            closeModal: true,
						},
                        confirm: {
                            text: confirmText,
                            value: true,
                            visible: true,
                            className: 'btn-danger',
                            closeModal: true
						}
					},
                    dangerMode: icon === 'warning',
					}).then((value) => {
                    if (value) {
                        // Подтверждено - выполняем действие
                        if (form) {
                            // Отправляем форму
                            form.submit();
							} else if (action) {
                            // Для ссылок создаём временную форму
                            const tempForm = document.createElement('form');
                            tempForm.method = 'POST';
                            tempForm.action = action;
                            tempForm.style.display = 'none';
                            
                            // Добавляем CSRF
                            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
                            if (csrfToken) {
                                const csrfInput = document.createElement('input');
                                csrfInput.type = 'hidden';
                                csrfInput.name = '_token';
                                csrfInput.value = csrfToken;
                                tempForm.appendChild(csrfInput);
							}
                            
                            // Добавляем метод если не GET
                            if (method !== 'GET') {
                                const methodInput = document.createElement('input');
                                methodInput.type = 'hidden';
                                methodInput.name = '_method';
                                methodInput.value = method;
                                tempForm.appendChild(methodInput);
							}
                            
                            document.body.appendChild(tempForm);
                            tempForm.submit();
						}
					}
				});
			});
		});
	});
	
	
	// === Функция обновления темы карты ===
	function updateMapTheme() {
		const theme = localStorage.getItem('theme') === 'dark' ? 'dark' : 'light';
		const maps = document.querySelectorAll('iframe.iframe-map');
		
		maps.forEach(iframe => {
			if (iframe.src && iframe.src.includes('yandex.ru')) {
				// Убираем старую тему из URL
				let baseSrc = iframe.src.split('&theme=')[0];
				// Добавляем новую
				iframe.src = baseSrc + '&theme=' + theme;
			}
		});
	}
	
	// === Ленивая загрузка карт ===
	const lazyMaps = document.querySelectorAll('iframe.lazy-map');
	
	if (lazyMaps.length && 'IntersectionObserver' in window) {
		const mapObserver = new IntersectionObserver((entries) => {
			entries.forEach(entry => {
				if (entry.isIntersecting) {
					const iframe = entry.target;
					const theme = localStorage.getItem('theme') === 'dark' ? 'dark' : 'light';
					
					// Загружаем карту с текущей темой
					iframe.src = iframe.dataset.src + '&theme=' + theme;
					
					iframe.classList.remove('lazy-map');
					mapObserver.unobserve(iframe);
				}
			});
			}, {
			rootMargin: '100px'
		});
		
		lazyMaps.forEach(map => mapObserver.observe(map));
		} else {
		// Fallback
		lazyMaps.forEach(iframe => {
			const theme = localStorage.getItem('theme') === 'dark' ? 'dark' : 'light';
			iframe.src = iframe.dataset.src + '&theme=' + theme;
		});
	}
	
	// === Переключатель темы (ваш существующий код) ===
	$('.fix-header-btn-theme').click(function(e) {
		setTimeout(() => {
			updateMapTheme();
		}, 150);
	});	
	
	
})();


document.addEventListener('DOMContentLoaded', function() {
    document.body.classList.add('loaded');
});

window.addEventListener('load', function() {
    document.body.classList.add('img-loaded');
});
$(document).ready(function() {
    var $menuCol = $('.col-lg-4.col-xl-3.d-none');
    var $menuSticky = $menuCol.find('.sticky');
    var $contentCol = $('.col-lg-8.col-xl-9');
    var $contentRamka = $contentCol.find('.ramka');
    var $moveLeft = $('.menu-move-left');
    var $moveRight = $('.menu-move-right');
    
    var STORAGE_KEY = 'menu_shifted_state';
    
    function getShiftAmount() {
        var menuWidth = $menuCol.outerWidth();
        var visiblePart = 100;
        return menuWidth - visiblePart;
    }
    
    function setMenuShifted(shifted, saveState = true) {
        if (shifted) {
            var shift = getShiftAmount();
            $menuSticky.css({
                'transform': 'translateX(' + shift + 'px)',
                'transition': 'transform 0.3s ease-in-out'
            });
            // Анимируем margin-right вместо width
            $contentRamka.css({
                'margin-right': '-' + shift + 'px',
                'transition': 'margin-right 0.3s ease-in-out'
            });
            $moveRight.hide();
            $moveLeft.show();
        } else {
            $menuSticky.css('transform', 'translateX(0)');
            $contentRamka.css({
                'margin-right': '',
                'transition': 'margin-right 0.3s ease-in-out'
            });
            $moveLeft.hide();
            $moveRight.show();
        }
        
        if (saveState) {
            localStorage.setItem(STORAGE_KEY, shifted ? '1' : '0');
        }
    }
    
    var savedState = localStorage.getItem(STORAGE_KEY);
    var isShifted = savedState === '1';
    
    $moveRight.on('click', function() { setMenuShifted(true); });
    $moveLeft.on('click', function() { setMenuShifted(false); });
    
    var resizeTimer;
    $(window).on('resize', function() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function() {
            var currentState = localStorage.getItem(STORAGE_KEY) === '1';
            if (currentState) {
                var shift = getShiftAmount();
                $menuSticky.css('transform', 'translateX(' + shift + 'px)');
                $contentRamka.css('margin-right', '-' + shift + 'px');
            }
        }, 150);
    });
    
    setMenuShifted(isShifted, false);
});
// ===== Единая утилита: нижняя граница фикс-шапки (.fix-header) =====
// Любой sticky/fixed-под-шапкой блок должен мерить реальный отступ через эту
// функцию, НЕ хардкодить top в rem/px. В .is-app высота шапки зависит от
// env(safe-area-inset-top) (notch/Dynamic Island) — разная на каждом
// устройстве, поэтому статичный CSS top всегда рано или поздно расходится
// с реальной высотой и прячет sticky-контент под шапку (регресс на /events
// 2026-08 — см. CLAUDE.md). Возвращает 0, если .fix-header нет на странице.
window.getFixedHeaderBottom = function(extra) {
	var header = document.querySelector(".fix-header");
	if (!header) return extra || 0;
	var rect = header.getBoundingClientRect();
	return Math.ceil(rect.bottom + (extra || 0));
};

// ===== Лайк мероприятия (events/_card.blade.php, .event-like-badge) =====
// Гостевая кнопка открывает поп-ап логина через делегированный хендлер
// .js-open-login-popup (auth/_login_popup.blade.php) — сюда попадают только
// авторизованные клики.
jQuery(document).on('click', '.js-like-toggle', function (e) {
	e.preventDefault();
	e.stopPropagation();

	var $btn = jQuery(this);
	if ($btn.prop('disabled')) return;

	var eventId      = $btn.data('event-id');
	var occurrenceId = $btn.data('occurrence-id');
	var $count       = $btn.find('[data-like-count]');
	var wasLiked     = $btn.hasClass('is-liked');
	var prevCount    = parseInt($count.text(), 10) || 0;

	$btn.prop('disabled', true);
	$btn.toggleClass('is-liked', !wasLiked);
	$count.text(Math.max(0, prevCount + (wasLiked ? -1 : 1)));

	jQuery.ajax({
		url: '/events/' + eventId + '/like',
		method: 'POST',
		data: { occurrence_id: occurrenceId },
		dataType: 'json',
		headers: { 'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') || {}).content },
	}).done(function (data) {
		$btn.toggleClass('is-liked', !!data.liked);
		if (typeof data.count !== 'undefined') $count.text(data.count);
	}).fail(function () {
		$btn.toggleClass('is-liked', wasLiked);
		$count.text(prevCount);
	}).always(function () {
		$btn.prop('disabled', false);
	});
});


/* ===== Карусель фото на карточке мероприятия (автосмена, до 3 фото) =====
   Разметка — events/_card.blade.php: .card-img-top[data-gallery] с основным <img data-src>
   и 1–2 доп. <img class="card-gal-extra" data-gallery-src>. Один общий таймер на страницу,
   меняются только карточки в зоне видимости; доп. фото подгружаются лениво при первом показе. */
(function () {
	window.initCardGalleries = function () {};   // заглушка, если галерея отключена (нет IO / reduced-motion / saveData)
	if (!('IntersectionObserver' in window)) return;
	if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
	var conn = navigator.connection || {};
	if (conn.saveData) return;

	var INTERVAL = 4500;   // пауза между сменами
	var JITTER   = 1500;   // разброс, чтобы карточки не менялись одновременно
	var PAUSE    = 7000;   // пауза после касания/наведения
	var TICK     = 500;

	var visible = new Set();
	var timer = null;

	function state(card) {
		if (!card._gal) {
			var imgs = Array.prototype.slice.call(card.querySelectorAll('img'));
			card._gal = { imgs: imgs, idx: 0, nextAt: 0, pausedUntil: 0, loaded: false };
		}
		return card._gal;
	}

	function mainHidden(g) {
		// «Скрыть все фото» на /events ставит display:none на все .card-img-top img
		return g.imgs[0].style.display === 'none' || g.imgs[0].offsetParent === null;
	}

	function loadExtras(g) {
		if (g.loaded) return;
		g.loaded = true;
		g.imgs.forEach(function (img) {
			var src = img.getAttribute('data-gallery-src');
			if (src) { img.src = src; img.removeAttribute('data-gallery-src'); }
		});
	}

	function ready(img) { return img.complete && img.naturalWidth > 1; }

	function advance(g) {
		var n = g.imgs.length;
		for (var step = 1; step < n; step++) {
			var next = (g.idx + step) % n;
			if (ready(g.imgs[next])) {
				g.imgs[g.idx].classList.add('card-gal-off');
				g.imgs[next].classList.remove('card-gal-off');
				g.idx = next;
				return;
			}
		}
	}

	function tick() {
		if (document.hidden) return;
		var now = Date.now();
		visible.forEach(function (card) {
			var g = state(card);
			if (mainHidden(g)) return;
			if (now < g.pausedUntil || now < g.nextAt) return;
			advance(g);
			g.nextAt = now + INTERVAL + Math.random() * JITTER;
		});
	}

	function startTimer() { if (!timer) timer = setInterval(tick, TICK); }
	function stopTimer()  { if (timer && !visible.size) { clearInterval(timer); timer = null; } }

	var io = new IntersectionObserver(function (entries) {
		entries.forEach(function (e) {
			var g = state(e.target);
			if (e.isIntersecting) {
				if (!mainHidden(g)) loadExtras(g);
				g.nextAt = Date.now() + INTERVAL + Math.random() * JITTER;
				visible.add(e.target);
			} else {
				visible.delete(e.target);
			}
		});
		if (visible.size) startTimer(); else stopTimer();
	}, { threshold: 0.4 });

	// вызывается при загрузке страницы и после динамической вставки карточек (радар /events); повторно карточки не берёт
	window.initCardGalleries = function (root) {
		(root || document).querySelectorAll('.card-img-top[data-gallery]').forEach(function (card) {
			if (card._galBound) return;
			card._galBound = true;
			var pause = function () { state(card).pausedUntil = Date.now() + PAUSE; };
			card.addEventListener('mouseenter', pause);
			card.addEventListener('mousemove', pause);
			card.addEventListener('touchstart', pause, { passive: true });
			io.observe(card);
		});
	};
	window.initCardGalleries(document);
})();

/* ---------------------------------------------------------------------------
 * Скачивание файлов (PDF/Excel/TXT/CSV) в нативных приложениях.
 * Ссылка с атрибутом data-file-download: в браузере работает как обычно, в приложении
 * (html.is-app / Capacitor) файл скачивается и отдаётся в системное «Поделиться / Сохранить в Файлы»
 * вместо открытия в WebView без кнопок «назад»/«сохранить».
 * Нет Web Share для файлов (часть Android WebView) → открываем через системный браузер, он скачивает сам.
 * ------------------------------------------------------------------------- */
(function () {
	function inApp() {
		return document.documentElement.classList.contains('is-app') || !!window.Capacitor;
	}
	function isAndroid() {
		return window.Capacitor && window.Capacitor.getPlatform && window.Capacitor.getPlatform() === 'android';
	}
	function fileNameFrom(resp, url) {
		var cd = resp.headers.get('Content-Disposition') || '';
		var m = /filename\*=UTF-8''([^;]+)/i.exec(cd) || /filename="?([^";]+)"?/i.exec(cd);
		if (m) { try { return decodeURIComponent(m[1]); } catch (e) { return m[1]; } }
		var ct = (resp.headers.get('Content-Type') || '').toLowerCase();
		var ext = ct.indexOf('pdf') >= 0 ? 'pdf' : ct.indexOf('spreadsheetml') >= 0 ? 'xlsx' : ct.indexOf('csv') >= 0 ? 'csv' : ct.indexOf('text/plain') >= 0 ? 'txt' : 'bin';
		return 'report-' + Date.now() + '.' + ext;
	}
	function fallbackOpen(url) {
		if (isAndroid()) { window.open(url, '_system'); } else { window.location.href = url; }
	}
	function shareFile(file) {
		return navigator.share({ files: [file], title: file.name });
	}
	function say(opts) {
		if (window.swal) { return window.swal(opts); }
		return Promise.resolve(window.confirm(opts.text || opts.title) ? true : null);
	}

	document.addEventListener('click', function (e) {
		var link = e.target.closest && e.target.closest('a[data-file-download]');
		if (!link || !inApp()) return;
		var url = link.href;
		if (!url || url.slice(-1) === '#') return;
		e.preventDefault();
		e.stopImmediatePropagation();
		if (link.getAttribute('aria-busy') === 'true') return;

		var canFiles = typeof navigator.canShare === 'function' && typeof navigator.share === 'function';
		if (!canFiles && !(window.Capacitor && window.Capacitor.Plugins && window.Capacitor.Plugins.Share)) {
			fallbackOpen(url);
			return;
		}

		link.setAttribute('aria-busy', 'true');
		link.style.opacity = '.6';
		fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
			.then(function (resp) {
				if (!resp.ok) throw new Error('HTTP ' + resp.status);
				return resp.blob().then(function (blob) { return { blob: blob, name: fileNameFrom(resp, url) }; });
			})
			.then(function (r) {
				var file = new File([r.blob], r.name, { type: r.blob.type || 'application/octet-stream' });
				if (!canFiles || !navigator.canShare({ files: [file] })) { fallbackOpen(url); return; }
				return shareFile(file).catch(function (err) {
					if (err && err.name === 'AbortError') return; // пользователь закрыл окно — не ошибка
					// Активация жеста истекла после загрузки — просим нажать ещё раз (жест нужен для share)
					return say({
						title: file.name,
						text: document.documentElement.lang === 'en' ? 'The file is ready.' : 'Файл готов.',
						icon: 'success',
						buttons: { cancel: { text: document.documentElement.lang === 'en' ? 'Close' : 'Закрыть', value: null }, ok: { text: document.documentElement.lang === 'en' ? 'Save / Share' : 'Сохранить', value: true } }
					}).then(function (v) {
						if (v) return shareFile(file).catch(function () { fallbackOpen(url); });
					});
				});
			})
			.catch(function () { fallbackOpen(url); })
			.then(function () {
				link.removeAttribute('aria-busy');
				link.style.opacity = '';
			});
	}, true);
})();

/*
|--------------------------------------------------------------------------
| Выбор способа оплаты (попап). Формы с data-pay-choices='[{"key","label"},...]'
| перед отправкой спрашивают способ и добавляют hidden payment_method.
| AJAX-запись на мероприятие (data-ajax-join) вызывает window.askPaymentMethod сама.
|--------------------------------------------------------------------------
*/
(function () {
	window.askPaymentMethod = function (choices, title) {
		return new Promise(function (resolve) {
			var buttons = { cancel: { text: 'Отмена', value: null } };
			choices.forEach(function (c) { buttons[c.key] = { text: c.label, value: c.key }; });
			swal({ title: title || 'Выберите способ оплаты', buttons: buttons }).then(function (v) {
				resolve(v || null);
			});
		});
	};

	document.addEventListener('submit', function (e) {
		var f = e.target;
		if (!f || !f.matches || !f.matches('form[data-pay-choices]') || f.hasAttribute('data-ajax-join')) return;
		if (f.querySelector('input[name="payment_method"]')) return;
		e.preventDefault();
		var choices;
		try { choices = JSON.parse(f.getAttribute('data-pay-choices')); } catch (err) { f.submit(); return; }
		window.askPaymentMethod(choices).then(function (method) {
			if (!method) return;
			var input = document.createElement('input');
			input.type = 'hidden'; input.name = 'payment_method'; input.value = method;
			f.appendChild(input);
			f.submit();
		});
	}, true);
})();

/* ===== Ползунки: заливка трека до ручки (--fill), см. input[type="range"] в style.css ===== */
(function () {
	function syncRangeFill(el) {
		var min = parseFloat(el.min); if (isNaN(min)) min = 0;
		var max = parseFloat(el.max); if (isNaN(max)) max = 100;
		var v = parseFloat(el.value); if (isNaN(v)) v = min;
		var p = max > min ? Math.min(1, Math.max(0, (v - min) / (max - min))) : 0;
		// центр ручки (22px) не доходит до краёв трека на 11px
		el.style.setProperty('--fill', 'calc(11px + (100% - 22px) * ' + p.toFixed(4) + ')');
	}
	window.syncRangeFill = syncRangeFill;
	function syncAll(root) {
		(root || document).querySelectorAll('input[type="range"]').forEach(syncRangeFill);
	}
	document.addEventListener('input', function (e) {
		if (e.target && e.target.type === 'range') syncRangeFill(e.target);
	}, true);
	document.addEventListener('change', function (e) {
		if (e.target && e.target.type === 'range') syncRangeFill(e.target);
	}, true);
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { syncAll(); });
	else syncAll();
	window.addEventListener('pageshow', function () { syncAll(); });
})();
