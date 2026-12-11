{{-- МАКЕТ: статическое меню профиля с тремя новыми пунктами (реальный profile/_menu.blade.php — на шаге а) --}}
@php $u = auth()->user(); @endphp
<div class="profile-avatar mb-1 f-0 text-center"><img src="{{ $u->profile_photo_url }}" alt="avatar" class="avatar"/></div>
<div class="text-center mb-1"><div class="b-600 cd mt-2">{{ $u->name }}</div></div>
<nav class="menu-nav sidebar-menu">
	@foreach([
		['/mockup/profile', 'user', 'Профиль игрока', 'dash'],
		['/profile/complete', 'pencil', 'Редактировать профиль', ''],
		['/mockup/profile/settings', 'settings', 'Настройки профиля', 'settings'],
		['/user/photos', 'image', 'Мои фотографии', ''],
		['/notifications', 'bell', 'Уведомления', ''],
		['/subscriptions/my', 'id-card', 'Мои абонементы', ''],
		['/coupons/my', 'ticket', 'Мои купоны', ''],
		['/my/bookings', 'calendar', 'Мои записи', ''],
		['/player/dashboard', 'chart', 'Моя статистика', ''],
		['/friends', 'users', 'Друзья', ''],
	] as [$href, $ico, $label, $key])
		<a href="{{ $href }}" class="menu-item {{ ($active ?? '') === $key && $key !== '' ? 'active' : '' }}">
			@if(($active ?? '') === $key && $key !== '')<strong class="cd menu-text"><x-ico :name="$ico" /> {{ $label }}</strong>@else<span class="menu-text"><x-ico :name="$ico" /> {{ $label }}</span>@endif
		</a>
	@endforeach
</nav>
