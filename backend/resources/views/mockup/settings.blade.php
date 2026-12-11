{{-- МАКЕТ /profile/settings (статика). Оглавление-якоря + раскрывающиеся разделы (на 375 закрыты, на десктопе открыты) --}}
@php
	$sections = [
		['account', 'user', 'Аккаунт', 'Имя, почта, телефон, пароль'],
		['logins', 'link', 'Входы и безопасность', 'Привязки соцсетей, быстрый вход'],
		['notifications', 'bell', 'Уведомления', 'Каналы, события, организаторские'],
		['privacy', 'eye-off', 'Приватность', 'Кто видит контакты'],
		['payment', 'card', 'Оплата', 'Платёжные настройки'],
		['app', 'smartphone', 'Приложение', 'Иконка, датчики'],
		['organizer', 'clipboard-check', 'Организатор', 'Заявка на статус организатора'],
		['delete', 'trash', 'Удаление аккаунта', 'Необратимо'],
	];
@endphp
<x-voll-layout body_class="profile-page">
	<x-slot name="title">Настройки профиля</x-slot>
	<x-slot name="h1">Настройки профиля</x-slot>
	<x-slot name="t_description">Аккаунт, уведомления, приватность и безопасность</x-slot>
	<div class="container">
		<div class="row">
			<div class="col-lg-4 col-xl-3 order-2 d-none d-lg-block"><div class="sticky"><div class="card-ramka">@include('mockup._menu', ['active' => 'settings'])</div></div></div>
			<div class="col-lg-8 col-xl-9 order-1">

				<div class="ramka pset-toc-wrap">
					<nav class="pset-toc" aria-label="Разделы настроек">
						@foreach($sections as [$id, $ico, $t, $s])<a href="#{{ $id }}" class="pset-chip"><x-ico :name="$ico" /> {{ $t }}</a>@endforeach
					</nav>
				</div>

				<div class="ramka">
					@foreach($sections as [$id, $ico, $t, $s])
					<details class="pset" id="{{ $id }}" open>
						<summary class="pset-sum"><span class="pset-sum-i"><x-ico :name="$ico" /></span><span class="pset-sum-t">{{ $t }}<small>{{ $s }}</small></span></summary>
						<div class="pset-body">
							@if($id === 'account')
								<div class="form"><div class="row"><div class="col-md-6"><label class="form-label">Имя</label><input class="form-control" value="Иван" readonly></div><div class="col-md-6"><label class="form-label">Фамилия</label><input class="form-control" value="Петров" readonly></div></div>
								<label class="form-label">Почта</label><input class="form-control" value="ivan@example.com" readonly>
								<label class="form-label">Телефон</label><input class="form-control" value="+7 (900) 000-00-00" readonly>
								<div class="mt-1"><a class="btn btn-small" href="#">Сохранить</a> <a class="btn btn-secondary btn-small" href="#">Сменить пароль</a></div></div>
							@elseif($id === 'logins')
								<div class="pset-rows"><div class="pset-row"><span>Telegram</span><span class="text-muted">привязан</span></div><div class="pset-row"><span>VK</span><span class="text-muted">привязан</span></div><div class="pset-row"><span>Яндекс</span><a class="btn btn-secondary btn-small" href="#">Привязать</a></div><div class="pset-row"><span>Быстрый вход (Face ID)</span><a class="btn btn-secondary btn-small" href="#">Включить</a></div></div>
							@elseif($id === 'notifications')
								<div class="pset-rows"><div class="pset-row" id="city_notify"><span>Новые мероприятия в моём городе</span><span class="up-switch is-on"></span></div><div class="pset-row"><span>Telegram</span><span class="text-muted">подключён</span></div><div class="pset-row"><span>Канал уведомлений организатора</span><a class="btn btn-secondary btn-small" href="#">Настроить</a></div></div>
							@elseif($id === 'privacy')
								<div class="pset-rows"><div class="pset-row"><span>Телефон виден</span><span class="text-muted">друзьям</span></div><div class="pset-row"><span>Telegram виден</span><span class="text-muted">всем</span></div></div>
							@elseif($id === 'payment')
								<div class="pset-rows"><div class="pset-row"><span>Способ оплаты</span><a class="btn btn-secondary btn-small" href="#">Изменить</a></div></div>
							@elseif($id === 'app')
								<div class="pset-rows"><div class="pset-row"><span>Иконка приложения</span><a class="btn btn-secondary btn-small" href="#">Выбрать</a></div><div class="pset-row"><span>Датчики активности</span><a class="btn btn-secondary btn-small" href="#">Настроить</a></div></div>
							@elseif($id === 'organizer')
								<p class="f-14">Станьте организатором, чтобы создавать игры и турниры.</p><a class="btn btn-small" href="#">Подать заявку</a>
							@else
								<p class="f-14">Аккаунт и все данные будут удалены без возможности восстановления.</p><a class="btn btn-small pset-danger" href="#">Удалить аккаунт</a>
							@endif
						</div>
					</details>
					@endforeach
				</div>
			</div>
		</div>
	</div>
	<script>if (window.matchMedia('(max-width: 767px)').matches) document.querySelectorAll('details.pset').forEach(function (d, i) { if (i > 0) d.removeAttribute('open'); });
	document.addEventListener('click', function (e) { var a = e.target.closest('.pset-chip'); if (!a) return; var d = document.querySelector(a.getAttribute('href')); if (d) d.setAttribute('open', ''); });</script>
</x-voll-layout>
