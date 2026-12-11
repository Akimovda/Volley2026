{{-- МАКЕТ дашборда /profile (статика, без логики). Варианты: ?v=adult|teen|none, ?org=1 --}}
@php
	$v = $v ?? 'adult';
	$u = auth()->user();
	$cls = ['name' => 'Средний+', 'lvl' => 5, 'num' => '≈3.62', 'delta' => '+0.08', 'next' => 'Сильный', 'left' => '0.38', 'pct' => 32, 'hint' => 'Предварительный рейтинг — мало игр', 'pend' => false];
	$bea = ['name' => 'Средний', 'lvl' => 4, 'num' => '3.00', 'delta' => null, 'next' => 'Средний+', 'left' => '0.50', 'pct' => 0, 'hint' => 'Заявленный уровень — игр в рейтинге пока нет', 'pend' => false];
	if ($v === 'teen') { $cls = ['name' => 'Сильный', 'lvl' => 6, 'num' => '4.20', 'delta' => null, 'next' => 'Полупрофи', 'left' => '0.80', 'pct' => 20, 'hint' => 'Уровень ждёт подтверждения организатором', 'pend' => true]; $bea = null; }
	if ($v === 'none') { $cls = null; $bea = null; }
@endphp
<x-voll-layout body_class="profile-page">
	<x-slot name="title">Профиль игрока</x-slot>
	<x-slot name="h1">Профиль игрока</x-slot>
	<x-slot name="t_description">Ваш рейтинг, ближайшие события и всё важное в одном месте</x-slot>
	<div class="container">
		<div class="row">
			<div class="col-lg-4 col-xl-3 order-2 d-none d-lg-block"><div class="sticky"><div class="card-ramka">@include('mockup._menu', ['active' => 'dash'])</div></div></div>
			<div class="col-lg-8 col-xl-9 order-1">

				{{-- 1. Шапка --}}
				<div class="ramka pdash-head">
					<img src="{{ $u->profile_photo_url }}" alt="" class="pdash-ava">
					<div class="pdash-who">
						<div class="pdash-name">Иван Петров</div>
						<div class="pdash-city"><x-ico name="pin" /> Москва</div>
						<div class="pdash-links">
							<a class="btn btn-secondary btn-small" href="/profile/complete"><x-ico name="pencil" /> Редактировать профиль</a>
							<a class="btn btn-secondary btn-small" href="/user/{{ $u->id }}"><x-ico name="eye" /> Мой публичный профиль</a>
						</div>
					</div>
				</div>

				{{-- 2. Рейтинг --}}
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="ball" size="1.2em" /> Мой рейтинг <x-rating-info-button /></h2>
					<div class="pdash-rgrid">
						@foreach([['Классика', $cls, 'classic'], ['Пляж', $bea, 'beach']] as [$dirName, $r, $dk])
							<div class="pdash-rcard">
								<div class="pdash-rtop"><span class="pdash-dir">{{ $dirName }}</span></div>
								@if($r)
									<a class="pdash-stretch" href="/profile/rating?dir={{ $dk }}" aria-label="История рейтинга"></a>
									<div class="pdash-rnum">
										<x-info-tip :text="$r['hint']"><span class="levelmark lvlpill level-{{ $r['lvl'] }}" style="{{ level_pill_style($r['lvl'], null) }}">{{ $r['name'] }} · {{ $r['num'] }}@if($r['pend']) <svg class="lvlpill-pend" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>@endif</span></x-info-tip>
										@if($r['delta'])<span class="rdelta rdelta-up info-tip js-info-tip"><span class="info-tip-trigger">{{ $r['delta'] }}</span><span class="info-tip-content">За «Турнир 4×2 Hard», 06.12.2026</span></span>@endif
									</div>
									<div class="pdash-bar" style="--pd-c: {{ level_color($r['lvl']) }}"><span style="width: {{ $r['pct'] }}%"></span></div>
									<div class="pdash-bar-cap">до «{{ $r['next'] }}» — {{ $r['left'] }}</div>
								@else
									<div class="pdash-rnone">Уровень не указан</div>
									<a class="btn btn-small" href="/profile/complete#levels-{{ $dk }}">Указать уровень</a>
								@endif
							</div>
						@endforeach
					</div>
				</div>

				{{-- 5. Приглашения --}}
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="users" size="1.2em" /> Приглашения и запросы <span class="pdash-badge">3</span></h2>
					<div class="pdash-inv">
						<div class="pdash-inv-row"><div><b>В команду «Сириус»</b><div class="f-13 text-muted">Турнир 4×2 Hard · 20 декабря</div></div><div class="pdash-inv-act"><a class="btn btn-small" href="#">Принять</a><a class="btn btn-secondary btn-small" href="#">Отклонить</a></div></div>
						<div class="pdash-inv-row"><div><b>Приглашение записаться вместе</b><div class="f-13 text-muted">Игра в зале · 14 декабря, от Анны С.</div></div><div class="pdash-inv-act"><a class="btn btn-small" href="#">Принять</a><a class="btn btn-secondary btn-small" href="#">Отклонить</a></div></div>
						<div class="pdash-inv-row"><div><b>Замена в лиге</b><div class="f-13 text-muted">Нужно подтверждение · 18 декабря</div></div><div class="pdash-inv-act"><a class="btn btn-small" href="#">Подтвердить</a></div></div>
					</div>
				</div>

				{{-- 4. Календарь на 7 дней --}}
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="calendar" size="1.2em" /> Мои события на 7 дней</h2>
					<div class="pdash-cal">
						@foreach([
							['Пт', '12', ['19:00 Игра в зале · «Спортлэнд»'], true],
							['Сб', '13', [], false],
							['Вс', '14', ['11:00 Турнир 4×2 Hard', '16:00 Бронь площадки №2'], false],
							['Пн', '15', [], false],
							['Вт', '16', ['20:00 Тренировка с тренером'], false],
							['Ср', '17', [], false],
							['Чт', '18', ['19:30 Игра на песке'], false],
						] as [$wd, $dt, $items, $today])
							<div class="pdash-day {{ $today ? 'is-today' : '' }} {{ empty($items) ? 'is-empty' : '' }}">
								<div class="pdash-day-h"><b>{{ $wd }}</b> {{ $dt }}</div>
								@forelse($items as $it)<a href="#" class="pdash-ev">{{ $it }}</a>@empty<span class="pdash-free">—</span>@endforelse
							</div>
						@endforeach
					</div>
				</div>

				{{-- 6. Плитки --}}
				<div class="ramka">
					<div class="pdash-tiles">
						@foreach([
							['calendar', 'Мои записи', '3 ближайшие', '/my/bookings'],
							['building', 'Брони площадок', '1 активная', '/my/court-bookings'],
							['trophy', 'Мои команды', '2 команды', '/user/teams'],
							['chart', 'Моя статистика', '12 игр за месяц', '/mockup/stats'],
							['id-card', 'Абонементы', '1 действует', '/subscriptions/my'],
							['ticket', 'Купоны', '2 доступно', '/coupons/my'],
							['card', 'История оплат', 'последняя — 5 дек', '/profile/transactions'],
							['users', 'Друзья', '8', '/friends'],
							['user-check', 'Тренер', 'Мария К.', '/profile/complete?section=trainer'],
							['crown', 'Premium', 'до 12 января', '/premium'],
						] as [$ico, $t, $s, $h])
							<a href="{{ $h }}" class="pdash-tile"><span class="pdash-tile-i"><x-ico :name="$ico" /></span><span class="pdash-tile-t">{{ $t }}</span><span class="pdash-tile-s">{{ $s }}</span></a>
						@endforeach
					</div>
				</div>

				{{-- 7. Организатор --}}
				@if($org ?? false)
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="clipboard-check" size="1.2em" /> Организатору</h2>
					<div class="pdash-tiles">
						<a href="#" class="pdash-tile"><span class="pdash-tile-i"><x-ico name="megaphone" /></span><span class="pdash-tile-t">Мои мероприятия</span><span class="pdash-tile-s">5 активных</span></a>
						<a href="#" class="pdash-tile"><span class="pdash-tile-i"><x-ico name="user-check" /></span><span class="pdash-tile-t">Новые регистрации</span><span class="pdash-tile-s">7 за сутки</span></a>
						<a href="#" class="pdash-tile"><span class="pdash-tile-i"><x-ico name="shield-check" /></span><span class="pdash-tile-t">Подростки <span class="pdash-badge">2</span></span><span class="pdash-tile-s">ждут подтверждения</span></a>
						<a href="#" class="pdash-tile"><span class="pdash-tile-i"><x-ico name="chart" /></span><span class="pdash-tile-t">Кабинет организатора</span><span class="pdash-tile-s">аналитика, оплаты</span></a>
					</div>
				</div>
				@endif

			</div>
		</div>
	</div>
	<x-slot name="script"><script src="/assets/fas.js"></script></x-slot>
</x-voll-layout>
