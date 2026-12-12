{{-- resources/views/profile/settings.blade.php — /profile/settings (бывший /user/profile) --}}

<x-voll-layout body_class="profile-page">
    
    <x-slot name="title">
        {{ __('profile.menu_settings') }}
	</x-slot>
    
    <x-slot name="description">{{ __('profile.show_description_prefix') }} 
        @php
		$user = auth()->user();
        @endphp
        @if(!empty($user->first_name) || !empty($user->last_name))
		{{ trim($user->first_name . ' ' . $user->last_name) }}
        @else
		{{ __('profile.show_user_n', ['id' => $user->id]) }}
        @endif
	</x-slot>
    
    <x-slot name="canonical">
        {{ route('profile.settings') }}
	</x-slot> 
    
	
	
    <x-slot name="breadcrumbs">
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <a href="{{ route('profile.settings') }}" itemprop="item">
                <span itemprop="name">{{ __('profile.menu_settings') }}</span>
			</a>
            <meta itemprop="position" content="2">
		</li>
	</x-slot>
    
    <x-slot name="h1">{{ __('profile.menu_settings') }}</x-slot>
    
    <x-slot name="h2">
        @php
		$user = auth()->user();
        @endphp
        @if(!empty($user->first_name) || !empty($user->last_name))
		{{ trim($user->first_name . ' ' . $user->last_name) }}
        @else
		{{ __('profile.show_user_n', ['id' => $user->id]) }}
        @endif
	</x-slot>
    
    <x-slot name="t_description">
        {{ __('profile.show_t_description') }}
	</x-slot>
    
    
    {{-- FLASH --}}
    @if (session('status'))
	<div class="container">	
		<div class="ramka">
			<div class="alert alert-success">
				{{ session('status') }}
			</div>
		</div>
	</div>
    @endif
    
    @if (session('error'))
	<div class="container">
		<div class="ramka">
			<div class="alert alert-error">
				{{ session('error') }}
			</div>
		</div>
	</div>
    @endif

    @if (session('duplicate_user_id'))
    @php $dupeUser = \App\Models\User::find(session('duplicate_user_id')); @endphp
    @if ($dupeUser)
	<div class="container">
		<div class="ramka" style="border-left: 4px solid #f59e0b; background: #fffbeb;">
			<div class="f-16">
				<strong>{{ __('profile.dupe_title') }}</strong><br>
				{{ __('profile.dupe_text_lead') }}
				<strong>{{ $dupeUser->name ?: __('profile.dupe_user_id_prefix').$dupeUser->id }}</strong>
				({{ $dupeUser->email }}).
				{{ __('profile.dupe_text_action') }}
				<a href="/admin/users/duplicates">{{ __('profile.dupe_link_text') }}</a> {{ __('profile.dupe_text_admin') }}
			</div>
		</div>
	</div>
    @endif
    @endif
    
    @php
    /** @var \App\Models\User $u */
    $u = auth()->user();
	$u->refresh();
	
    $u->loadMissing(['city', 'classicPositions', 'beachZones']);
    $levelScope = level_terminology_scope_for_user($u);

    $posMap = __('profile.pos_long');
    
    $classicPrimary = optional($u->classicPositions)->firstWhere('is_primary', true)?->position;
    $classicExtras  = optional($u->classicPositions)
    ?->where('is_primary', false)
    ->pluck('position')->values()->all() ?? [];
    
    $beachPrimary = optional($u->beachZones)->firstWhere('is_primary', true)?->zone;
    $beachExtras  = optional($u->beachZones)
    ?->where('is_primary', false)
    ->pluck('zone')->values()->all() ?? [];
    
    $age   = method_exists($u, 'ageYears') ? $u->ageYears() : null;
    $birth = $u->birth_date ? $u->birth_date->format('Y-m-d') : '—';
    
    
    $hasTg = !empty($u?->telegram_id);
    $hasVk = !empty($u?->vk_id);
    $hasYa = !empty($u?->yandex_id);
    $hasApple = !empty($u?->apple_id);
    $hasGoogle = !empty($u?->google_id);
    $hasMaxLogin = !empty($u?->max_user_id); // вход через MAX (max_chat_id — отдельно, личные уведомления)
	// персональные уведомления
    $hasMaxNotify = !empty($u?->max_chat_id);
    $hasTelegramNotify = !empty($u?->telegram_notify_chat_id);
    $hasVkNotify = !empty($u?->vk_notify_user_id);
    
    // provider in session: telegram|vk|yandex|null
    $provider = session('auth_provider');
    $providerId = (string) session('auth_provider_id', '');
    
    if (!$provider && $providerId !== '') {
	if ($hasTg && (string) $u->telegram_id === $providerId) {
	$provider = 'telegram';
	} elseif ($hasVk && (string) $u->vk_id === $providerId) {
	$provider = 'vk';
	} elseif ($hasYa && (string) $u->yandex_id === $providerId) {
	$provider = 'yandex';
	} elseif ($hasApple && (string) $u->apple_id === $providerId) {
	$provider = 'apple';
	} elseif ($hasGoogle && (string) $u->google_id === $providerId) {
	$provider = 'google';
	} elseif ($hasMaxLogin && (string) $u->max_user_id === $providerId) {
	$provider = 'max';
	}
    }

    // fallback 1: если в сессии ничего нет, но привязан только один вход
    if (!$provider) {
	$linkedProviders = array_filter([
	'telegram' => $hasTg,
	'vk' => $hasVk,
	'yandex' => $hasYa,
	'apple' => $hasApple,
	'google' => $hasGoogle,
	'max' => $hasMaxLogin,
	]);
    
	if (count($linkedProviders) === 1) {
	$provider = array_key_first($linkedProviders);
	}
    }
    
    // fallback 2: если определить нельзя — вход через email/пароль
    if (!$provider) {
	$provider = 'password';
    }

    $linkedCount = (int)$hasTg + (int)$hasVk + (int)$hasYa + (int)$hasApple + (int)$hasGoogle + (int)$hasMaxLogin;
    
    // “provider looks off” (после неуспешной привязки мог остаться мусор в сессии)
	
    
    // link urls
    $vkLinkUrl      = route('auth.vk.redirect', ['link' => 1]);
    $yandexLinkUrl  = route('auth.yandex.redirect', ['link' => 1]);
    $googleLinkUrl  = route('auth.google.redirect', ['link' => 1]);

    $allLinked = $hasTg && $hasVk && $hasYa && $hasApple && $hasGoogle && $hasMaxLogin;
    
    $tgBotUsername = config('services.telegram.bot_username');
    
    // can unlink only if more than one provider linked (чтобы не потерять доступ)
    $canUnlink = $linkedCount > 1;
    
	$hasPendingOrganizerRequest = (bool)($hasPendingOrganizerRequest ?? ($hasPendingRequest ?? false));
	
    // UI helpers
    $providerIcon = function (?string $p) {
    $p = $p ?: 'unknown';
    $base = 'provider-icon';
    $dot  = 'provider-dot';
    $txt  = 'provider-text';
	
	if ($p === 'vk') {
	return '<span class="'.$base.'"><span class="'.$dot.'" style="background:#2787F5;"></span><span class="'.$txt.'">VK</span></span>';
	}
	if ($p === 'telegram') {
	return '<span class="'.$base.'"><span class="'.$dot.'" style="background:#2AABEE;"></span><span class="'.$txt.'">Telegram</span></span>';
	}
	if ($p === 'yandex') {
	return '<span class="'.$base.'"><span class="'.$dot.'" style="background:#FF0000;"></span><span class="'.$txt.'">Yandex</span></span>';
	}
	if ($p === 'apple') {
	return '<span class="'.$base.'"><span class="'.$dot.'" style="background:#000000;"></span><span class="'.$txt.'">Apple</span></span>';
	}
	if ($p === 'google') {
	return '<span class="'.$base.'"><span class="'.$dot.'" style="background:#4285F4;"></span><span class="'.$txt.'">Google</span></span>';
	}
	if ($p === 'max') {
	return '<span class="'.$base.'"><span class="'.$dot.'" style="background:linear-gradient(135deg,#007aff,#8a2be2);"></span><span class="'.$txt.'">MAX</span></span>';
	}
	if ($p === 'password') {
	return '<span class="'.$base.'"><span class="'.$dot.'" style="background:#6B7280;"></span><span class="'.$txt.'">Успешный вход</span></span>';
	}
	return '<span class="'.$base.'"><span class="'.$dot.'" style="background:#9CA3AF;"></span><span class="'.$txt.'">'.e(__('profile.providers_unknown')).'</span></span>';
    };
    
    $badge = function (bool $ok) {
    if ($ok) {
    return '<span class="badge badge-success"></span>';
    }
    return '<span class="badge badge-muted"></span>';
    };
    
    $miniIcon = function (string $p) {
    $dot  = 'provider-dot';
    if ($p === 'vk') return '<span title="VK" class="'.$dot.'" style="background:#2787F5;"></span>';
    if ($p === 'telegram') return '<span title="Telegram" class="'.$dot.'" style="background:#2AABEE;"></span>';
    if ($p === 'yandex') return '<span title="Yandex" class="'.$dot.'" style="background:#FF0000;"></span>';
    if ($p === 'apple') return '<span title="Apple" class="'.$dot.'" style="background:#000000;"></span>';
    if ($p === 'google') return '<span title="Google" class="'.$dot.'" style="background:#4285F4;"></span>';
    if ($p === 'max') return '<span title="MAX" class="'.$dot.'" style="background:linear-gradient(135deg,#007aff,#8a2be2);"></span>';
    return '<span class="'.$dot.'" style="background:#9CA3AF;"></span>';
    };
    @endphp
	
	
	
    <div class="container">
        <div class="row">
			<div class="col-lg-4 col-xl-3 order-2 d-none d-lg-block">
				<div class="sticky">
					<div class="card-ramka">
						@include('profile._menu', [
						'menuUser'   => $user,
						'activeMenu' => 'settings',
						])
					</div>
				</div>
			</div>
			<div class="col-lg-8 col-xl-9 order-1">
				@php
					// Плашка «укажите уровень»: по уровню игрока работает точечная рассылка о новых турнирах/кемпах и допуск на мероприятия
					$__noClassic = is_null($u->classic_level);
					$__noBeach   = is_null($u->beach_level);
				@endphp
				@if(($__noClassic || $__noBeach) && !$u->is_bot && !$u->is_test)
				<div class="ramka">
					<div class="alert alert-info">
						<div class="alert-title b-700">{{ __('profile.level_notice_title') }}</div>
						<p class="mt-1 mb-1">
							{{ __('profile.level_notice_text', ['which' => implode(', ', array_filter([$__noClassic ? __('profile.level_notice_classic') : null, $__noBeach ? __('profile.level_notice_beach') : null]))]) }}
						</p>
						<a href="{{ url('/profile/complete#' . ($__noClassic ? 'levels-classic' : 'levels-beach')) }}" class="btn btn-small">{{ __('profile.level_notice_btn') }}</a>
					</div>
				</div>
				@endif

				@php
					$__psetShowPay = auth()->user()->isOrganizer() || auth()->user()->isAdmin();
					$__psetShowOrg = (($user->role ?? 'user') === 'user');
					$__psetToc = [
						['account', 'user'], ['logins', 'link'], ['notifications', 'bell'], ['privacy', 'eye-off'],
						$__psetShowPay ? ['payment', 'card'] : null, ['app', 'smartphone'], ['game', 'users'],
						$__psetShowOrg ? ['organizer', 'clipboard-check'] : null, ['delete', 'trash'],
					];
				@endphp
				<div class="ramka pset-toc-wrap">
					<nav class="pset-toc" aria-label="{{ __('profile.pset_toc') }}">
						@foreach(array_filter($__psetToc) as [$__k, $__i])<a href="#pset-{{ $__k }}" class="pset-chip"><x-ico :name="$__i" /> {{ __('profile.pset_'.$__k.'_t') }}</a>@endforeach
					</nav>
				</div>
				<div class="ramka pset-list">

				{{-- ===== раздел «account» ===== --}}
				<details class="pset" id="pset-account" open>
					<summary class="pset-sum"><span class="pset-sum-i"><x-ico name="user" /></span><span class="pset-sum-t">{{ __('profile.pset_account_t') }}<small>{{ __('profile.pset_account_s') }}</small></span></summary>
					<div class="pset-body">
				<div class="pset-sub">  
					{{-- Анкета игрока --}}
					
					<div class="row mb-0">
						<div class="col-sm-6 pb-0">
							<ul class="list mb-0">	
								<li><span class="b-600">{{ __('profile.pers_last_name') }}</span> {{ $u->last_name ?? '—' }}</li>
								<li><span class="b-600">{{ __('profile.pers_first_name') }}</span> {{ $u->first_name ?? '—' }}</li>
								<li><span class="b-600">{{ __('profile.pers_patronymic') }}</span> {{ $u->patronymic ?? '—' }}</li>
								<li><span class="b-600">{{ __('profile.pers_phone') }}</span> {{ $u->phone ?? '—' }}</li>
								<li><span class="b-600">{{ __('profile.pers_email') }}</span> <span style="overflow-wrap:anywhere">{{ $u->email ?? '—' }}</span></li>
							</ul>	
						</div>	
						<div class="col-sm-6 pb-0">
							<ul class="list mb-0">	
								<li>
									<span class="b-600">{{ __('profile.pers_gender') }}</span>		
									@if($u->gender === 'm') {{ __('profile.pers_gender_m') }}
									@elseif($u->gender === 'f') {{ __('profile.pers_gender_f') }}
									@else — @endif
									
								</li>
								<li>
									<span class="b-600">{{ __('profile.pers_height') }}</span>			
									
									{{ !empty($u->height_cm) ? ($u->height_cm.' '.__('profile.pers_height_unit')) : '—' }}
									
								</li>
								<li>
									<span class="b-600">{{ __('profile.pers_city') }}</span>		
									
									@if($u->city)
									{{ $u->city->name }}@if($u->city->region_display) ({{ $u->city->region_display }})@endif
									@else
									—
									@endif
									
								</li>
								<li><span class="b-600">{{ __('profile.pers_birth') }}</span> {{ $birth }} 					@if(!is_null($age))
									{{ __('profile.pers_age', ['age' => $age]) }}
								@endif</li>
							</ul>								
						</div>
					</div>
					
				</div>
						<p class="mt-1 mb-0"><a href="{{ url('/profile/complete') }}" class="btn btn-small">{{ __('profile.menu_edit_profile') }}</a></p>
					</div>
				</details>

				{{-- ===== раздел «logins» ===== --}}
				<details class="pset" id="pset-logins" open>
					<summary class="pset-sum"><span class="pset-sum-i"><x-ico name="link" /></span><span class="pset-sum-t">{{ __('profile.pset_logins_t') }}<small>{{ __('profile.pset_logins_s') }}</small></span></summary>
					<div class="pset-body">
				@php
    $providerCount = (int)!empty($u?->telegram_id) + (int)!empty($u?->vk_id) + (int)!empty($u?->yandex_id) + (int)!empty($u?->apple_id) + (int)!empty($u?->google_id) + (int)!empty($u?->max_user_id);
@endphp

@if(session('show_providers_hint') || $providerCount < 4)
<div class="pset-sub" id="providers-hint">
    <div class="d-flex fvc gap-2">
        <x-ico name="shield-check" size="2.6rem" />
        <div>
            <div class="b-600 mb-05">
                @if($providerCount === 1)
                    {{ __('profile.phint_only_one') }}
                @elseif($providerCount === 2)
                    {{ __('profile.phint_two_of_three') }}
                @endif
            </div>
            <p>
                {{ __('profile.phint_lead') }}
                <a href="#providers" class="cd b-600">{{ __('profile.phint_link') }}</a>
            </p>
        </div>
    </div>
</div>
@endif
<div class="pset-sub" id="providers">  	
					
                    {{-- Привязка провайдеров --}}
					
					<h2 class="-mt-05 h2-ico"><x-ico name="link" size="1.2em" /> {{ __('profile.sec_providers') }}</h2>
					<p>{{ __('profile.providers_lead') }}</p>
					
					<p>
                        <span class="text-muted">{{ __('profile.providers_current') }}</span>
                        {!! $providerIcon($provider) !!}
					</p>
					
					@if($allLinked)
					<p>{{ __('profile.providers_all_linked') }}</p>
					@else
					<details class="providers-how">
						<summary>{{ __('profile.providers_how') }}</summary>
						<ul class="list">
							<li>{{ __('profile.providers_step_1') }}</li>
							<li>{{ __('profile.providers_step_2') }}</li>
							<li>{{ __('profile.providers_step_3') }}</li>
						</ul>
					</details>
					@endif					
					
					
					<div class="mt-2"> 
						
						<div class="row provider-cards fc">
							{{-- Группы: сверху уже привязанные входы, ниже ещё не подключённые (порядок задаёт style="order") --}}
							@if($linkedCount > 0)
							<div class="provider-group-title" style="order:0">{{ __('profile.providers_group_linked') }} · {{ $linkedCount }}</div>
							@endif
							@if($linkedCount < 6)
							<div class="provider-group-title" style="order:50">{{ __('profile.providers_group_unlinked') }} · {{ 6 - $linkedCount }}</div>
							@endif
							{{-- VK card --}}
							<div class="col-6 col-md-3 col-lg-6 col-xl-4" style="order:{{ $hasVk ? 1 : 51 }}">
								<div class="card">
									<div class="provider-card__header">
										<span class="provider-card__icon icon-vk"></span>
										<span class="provider-card__title">ВКонтакте</span>
									</div>
									
									<div class="provider-card__status">
										{!! $badge($hasVk) !!}
									</div>
									
									<div class="provider-card__actions">
										@if($hasVk)
										@if($canUnlink)
										<form method="POST" 
										action="{{ route('account.unlink.vk') }}" 
										onsubmit="return confirm('{{ __('profile.unlink_confirm_vk') }}');">
											@csrf
											{{-- btn-danger --}}
											<button type="submit" class="btn-alert w-100 btn btn-small btn-secondary"
											data-title="{{ __('profile.unlink_confirm_vk') }}"
											data-icon="warning"
											data-confirm-text="{{ __('profile.unlink_confirm_yes') }}"
											data-cancel-text="{{ __('profile.unlink_confirm_no') }}">{{ __('profile.providers_unlink_btn') }}</button>
										</form>
										@else
										<button class="w-100 btn btn-small btn-secondary" disabled>{{ __('profile.providers_cant_unlink') }}</button>
										@endif
										@else
										<a href="{{ $vkLinkUrl }}" class="w-100 btn btn-small">{{ __('profile.providers_link_btn') }}</a>
										@endif
									</div>
								</div>
							</div>
							{{-- Yandex card --}}
							<div class="col-6 col-md-3 col-lg-6 col-xl-4" style="order:{{ $hasYa ? 1 : 51 }}">
								<div class="card">
									<div class="provider-card__header">
										<span class="provider-card__icon icon-yandex"></span>
										<span class="provider-card__title">Yandex</span>
									</div>
									
									<div class="provider-card__status">
										{!! $badge($hasYa) !!}
									</div>
									
									<div class="provider-card__actions">
										@if($hasYa)
										@if($canUnlink)
										<form method="POST" 
										action="{{ route('account.unlink.yandex') }}" 
										onsubmit="return confirm('{{ __('profile.unlink_confirm_yandex') }}');">
											@csrf
											{{-- btn-danger --}}
											<button type="submit" class="w-100 btn btn-alert btn-small btn-secondary"
											data-title="{{ __('profile.unlink_confirm_yandex') }}"
											data-icon="warning"
											data-confirm-text="{{ __('profile.unlink_confirm_yes') }}"
											data-cancel-text="{{ __('profile.unlink_confirm_no') }}">{{ __('profile.providers_unlink_btn') }}</button>
										</form>
										@else
										<button class="w-100 btn btn-small btn-secondary" disabled>{{ __('profile.providers_cant_unlink') }}</button>
										@endif
										@else
										<a href="{{ $yandexLinkUrl }}" class="w-100 btn btn-small">{{ __('profile.providers_link_btn') }}</a>
										@endif
									</div>
								</div>
							</div>
							{{-- Telegram card --}}
							<div class="col-6 col-md-3 col-lg-6 col-xl-4" style="order:{{ $hasTg ? 1 : 51 }}">
								<div class="card">
									<div class="provider-card__header">
										<span class="provider-card__icon icon-tg"></span>
										<span class="provider-card__title">Telegram</span>
									</div>
									
									<div class="provider-card__status">
										{!! $badge($hasTg) !!}
									</div>
									
									<div class="provider-card__actions">
										@if($hasTg)
										@if($canUnlink)
										<form method="POST" 
										action="{{ route('account.unlink.telegram') }}" 
										onsubmit="return confirm('{{ __('profile.unlink_confirm_telegram') }}');">
											@csrf
											{{-- btn-danger --}}
											<button type="submit" class="btn-alert w-100 btn btn-small btn-secondary"
											data-title="{{ __('profile.unlink_confirm_telegram') }}"
											data-icon="warning"
											data-confirm-text="{{ __('profile.unlink_confirm_yes') }}"
											data-cancel-text="{{ __('profile.unlink_confirm_no') }}">{{ __('profile.providers_unlink_btn') }}</button>
										</form>
										@else
										<button class="w-100 btn btn-small btn-secondary" disabled>{{ __('profile.providers_cant_unlink') }}</button>
										@endif
										@else
										@if(empty($tgBotUsername))
										<div class="provider-error">
											{{ __('profile.tg_setup_error') }}
										</div>
										<button class="w-100 btn btn-disabled btn-small" disabled>
											{{ __('profile.providers_link_btn') }}
										</button>
										@else
										<a href="{{ route('auth.telegram.redirect', ['return' => url()->current()]) }}"
										   class="w-100 btn btn-small btn-tg">
											{{ __('profile.tg_button') }}
										</a>
										@endif
										@endif
									</div>
								</div>
							</div>
							@unless(str_contains(request()->userAgent() ?? '', 'Android'))
							{{-- Apple card --}}
							<div class="col-6 col-md-3 col-lg-6 col-xl-4" style="order:{{ $hasApple ? 1 : 51 }}">
								<div class="card">
									<div class="provider-card__header">
										<span class="provider-card__icon icon-apple"></span>
										<span class="provider-card__title">Apple</span>
									</div>

									<div class="provider-card__status">
										{!! $badge($hasApple) !!}
									</div>

									<div class="provider-card__actions">
										@if($hasApple)
										@if($canUnlink)
										<form method="POST"
										action="{{ route('account.unlink.apple') }}"
										onsubmit="return confirm('{{ __('profile.unlink_confirm_apple') }}');">
											@csrf
											<button type="submit" class="btn-alert w-100 btn btn-small btn-secondary"
											data-title="{{ __('profile.unlink_confirm_apple') }}"
											data-icon="warning"
											data-confirm-text="{{ __('profile.unlink_confirm_yes') }}"
											data-cancel-text="{{ __('profile.unlink_confirm_no') }}">{{ __('profile.providers_unlink_btn') }}</button>
										</form>
										@else
										<button class="w-100 btn btn-small btn-secondary" disabled>{{ __('profile.providers_cant_unlink') }}</button>
										@endif
										@else
										<a href="{{ route('auth.apple.redirect', ['link' => 1]) }}" class="w-100 btn btn-small">{{ __('profile.providers_link_btn') }}</a>
										@endif
									</div>
								</div>
							</div>
							@endunless
							{{-- Google card --}}
							<div class="col-6 col-md-3 col-lg-6 col-xl-4" style="order:{{ $hasGoogle ? 1 : 51 }}">
								<div class="card">
									<div class="provider-card__header">
										<span class="provider-card__icon" style="background: linear-gradient(90deg, #4285F4 0%, #EA4335 30%, #FBBC05 60%, #34A853 100%);">
											<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="display:inline-block;vertical-align:middle">
												<path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#fff"/>
												<path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#fff"/>
												<path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l3.66-2.84z" fill="#fff"/>
												<path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#fff"/>
											</svg>
										</span>
										<span class="provider-card__title">Google</span>
									</div>

									<div class="provider-card__status">
										{!! $badge($hasGoogle) !!}
									</div>

									<div class="provider-card__actions">
										@if($hasGoogle)
										@if($canUnlink)
										<form method="POST"
										action="{{ route('account.unlink.google') }}"
										onsubmit="return confirm('{{ __('profile.unlink_confirm_google') }}');">
											@csrf
											<button type="submit" class="btn-alert w-100 btn btn-small btn-secondary"
											data-title="{{ __('profile.unlink_confirm_google') }}"
											data-icon="warning"
											data-confirm-text="{{ __('profile.unlink_confirm_yes') }}"
											data-cancel-text="{{ __('profile.unlink_confirm_no') }}">{{ __('profile.providers_unlink_btn') }}</button>
										</form>
										@else
										<button class="w-100 btn btn-small btn-secondary" disabled>{{ __('profile.providers_cant_unlink') }}</button>
										@endif
										@else
										<a href="{{ $googleLinkUrl }}" class="w-100 btn btn-small">{{ __('profile.providers_link_btn') }}</a>
										@endif
									</div>
								</div>
							</div>
							{{-- MAX card: вход через бота MAX (код подтверждения), привязка и отвязка --}}
							<div class="col-6 col-md-3 col-lg-6 col-xl-4" style="order:{{ $hasMaxLogin ? 1 : 51 }}">
								<div class="card">
									<div class="provider-card__header">
										<span class="provider-card__icon icon-max"><img src="/assets/img/max-icon.svg" alt="" width="40" height="40" class="auth-icon-img"></span>
										<span class="provider-card__title">MAX</span>
									</div>

									<div class="provider-card__status">
										{!! $badge($hasMaxLogin) !!}
									</div>

									<div class="provider-card__actions">
										@if($hasMaxLogin)
										@if($canUnlink)
										<form method="POST"
										action="{{ route('account.unlink.max') }}"
										onsubmit="return confirm('{{ __('profile.unlink_confirm_max') }}');">
											@csrf
											<button type="submit" class="btn-alert w-100 btn btn-small btn-secondary"
											data-title="{{ __('profile.unlink_confirm_max') }}"
											data-icon="warning"
											data-confirm-text="{{ __('profile.unlink_confirm_yes') }}"
											data-cancel-text="{{ __('profile.unlink_confirm_no') }}">{{ __('profile.providers_unlink_btn') }}</button>
										</form>
										@else
										<button class="w-100 btn btn-small btn-secondary" disabled>{{ __('profile.providers_cant_unlink') }}</button>
										@endif
										@else
										<a href="{{ route('auth.max.page') }}" class="w-100 btn btn-small">{{ __('profile.providers_link_btn') }}</a>
										@endif
									</div>
								</div>
							</div>
						</div>						
					</div>
					
					
					@if(($hasTg || $hasVk || $hasYa) && !$canUnlink)
					<p class="mt-2">{{ __('profile.providers_only_left') }}</p>
					@endif
					
					
				</div>	
				<div class="pset-sub is-app-only" style="display:none">
					<h2 class="-mt-05 h2-ico"><x-ico name="shield-check" size="1.2em" /> {{ __('profile.sec_quick_login') }}</h2>
					<p>{{ __('profile.quick_login_lead') }}</p>
					<template id="bio-ico-ok"><x-ico name="check" size="1.5em" /></template>
					<template id="bio-ico-phone"><x-ico name="smartphone" size="2rem" /></template>
					<template id="bio-ico-del"><x-ico name="trash" size="2rem" /></template>
					<div id="biometric-status" class="mb-2"></div>
					<div id="biometric-devices" class="mb-2"></div>
					<button id="biometric-disable-btn" class="btn btn-secondary btn-small" style="display:none">
						{{ __('profile.face_disable_btn') }}
					</button>
					<button id="biometric-enable-btn" class="btn btn-small" style="display:none">
						{{ __('profile.face_enable_btn') }}
					</button>
				</div>
					</div>
				</details>

				{{-- ===== раздел «notifications» ===== --}}
				<details class="pset" id="pset-notifications" open>
					<summary class="pset-sum"><span class="pset-sum-i"><x-ico name="bell" /></span><span class="pset-sum-t">{{ __('profile.pset_notifications_t') }}<small>{{ __('profile.pset_notifications_s') }}</small></span></summary>
					<div class="pset-body">
				<div class="pset-sub" id="notifications">
                    <h2 class="-mt-05 h2-ico"><x-ico name="bell" size="1.2em" /> {{ __('profile.sec_notifications') }}</h2>

                    <p class="mb-15">
                        {{ __('profile.notif_lead') }}
					</p>
					<p class="mb-15 f-16" style="opacity:.75">{{ __('profile.notif_channels_hint') }}</p>

                    <div class="notif-tiles" id="notif-channels">
                        @php
                        $__chan = [
                            ['key' => 'telegram', 'name' => 'Telegram', 'icon' => 'icon-tg',  'on' => $hasTelegramNotify, 'off_url' => route('profile.telegram.disconnect'), 'confirm' => __('profile.notif_tg_disconnect_title')],
                            ['key' => 'max',      'name' => 'MAX',      'icon' => 'icon-max', 'on' => $hasMaxNotify,      'off_url' => route('profile.max.disconnect'),      'confirm' => __('profile.notif_max_disconnect_title')],
                            ['key' => 'vk',       'name' => 'VK',       'icon' => 'icon-vk',  'on' => $hasVkNotify,       'off_url' => route('profile.vk.disconnect'),       'confirm' => __('profile.notif_vk_disconnect_title')],
                        ];
                        @endphp
                        @foreach($__chan as $__c)
                        <div class="notif-tile">
                            <span class="provider-card__icon {{ $__c['icon'] }}">@if($__c['key'] === 'max')<img src="/assets/img/max-icon.svg" alt="" width="40" height="40" class="auth-icon-img">@endif</span>
                            <span class="notif-tile__name">{{ $__c['name'] }}</span>
                            <button type="button" class="up-switch {{ $__c['on'] ? 'is-on' : '' }}" role="switch" aria-checked="{{ $__c['on'] ? 'true' : 'false' }}"
                                aria-label="{{ __('profile.notif_channel_aria', ['name' => $__c['name']]) }}"
                                data-channel="{{ $__c['key'] }}" data-disconnect="{{ $__c['off_url'] }}" data-confirm="{{ $__c['confirm'] }}"><i></i></button>
                        </div>
                        @endforeach
                    </div>

                    {{-- Кнопки подключения скрыты: переключатель «включить» нажимает их (JS подключения ниже), инструкция раскрывается под плитками --}}
                    <button type="button" id="connect-telegram-btn" hidden></button>
                    <div id="connect-telegram-result" class="notif-connect hidden">
                        <ul class="list f-16">
                            <li>{{ __('profile.notif_tg_step_1') }}</li>
                            <li>{{ __('profile.notif_tg_step_2') }}</li>
                            <li>{!! __('profile.notif_tg_step_3') !!}</li>
                            <li>{{ __('profile.notif_tg_step_4') }}</li>
                        </ul>
                        <a style="word-break: break-all" id="connect-telegram-link" href="#" target="_blank" rel="noopener" class="f-16 b-600"></a>
                    </div>

                    <button type="button" id="connect-max-btn" hidden></button>
                    <div id="connect-max-result" class="notif-connect hidden">
                        <ul class="list f-16">
                            <li>{{ __('profile.notif_max_step_1') }}</li>
                            <li>{{ __('profile.notif_max_step_2') }}</li>
                            <li>{!! __('profile.notif_max_step_3') !!}</li>
                            <li>{{ __('profile.notif_max_step_4') }}</li>
                        </ul>
                        <a style="word-break: break-all" id="connect-max-link" href="#" target="_blank" rel="noopener" class="f-16 b-600"></a>
                    </div>

                    <button type="button" id="connect-vk-btn" hidden></button>
                    <div id="connect-vk-result" class="notif-connect hidden">
                        <ul class="list f-16">
                            <li>{{ __('profile.notif_vk_step_1') }}</li>
                            <li>{{ __('profile.notif_vk_step_2') }}</li>
                            <li>{{ __('profile.notif_vk_step_3') }}</li>
                            <li>{{ __('profile.notif_vk_step_4') }}</li>
                            <li>{{ __('profile.notif_vk_step_5') }}</li>
                        </ul>
                        <a style="word-break: break-all" id="connect-vk-link" href="#" target="_blank" rel="noopener" class="f-16 b-600"></a>
                        <div id="connect-vk-command-box" class="mt-1 hidden">
                            <div class="f-16 text-muted">{{ __('profile.notif_vk_command_label') }}</div>
                            <div style="overflow-wrap:break-word" id="connect-vk-command" class="f-16 b-600"></div>
                            <div id="connect-vk-copy-hint" class="f-14 text-muted mt-05 hidden"></div>
                        </div>
                    </div>

					{{-- Пользовательские настройки уведомлений: переключатели в стиле iOS, сохраняются сразу, без перезагрузки --}}
					<div class="notif-settings-list mt-2 pt-2" style="border-top:1px solid var(--border-color, #e0e0e0)">
						<div id="notif-setting-new_event_in_city" style="transition:box-shadow .4s ease; border-radius:8px;">
							<div class="up-row" style="border-top:0">
								<span class="up-row-l"><x-ico name="bell" /> <span>{{ __('profile.notif_new_events_city_label') }}</span></span>
								<button type="button" class="up-switch {{ $u->notify_new_events_in_city ? 'is-on' : '' }}" id="notif-toggle-new_event_in_city" role="switch"
									aria-checked="{{ $u->notify_new_events_in_city ? 'true' : 'false' }}" data-setting="notify_new_events_in_city"
									aria-label="{{ __('profile.notif_new_events_city_label') }}" {{ !$u->city_id ? 'disabled' : '' }}><i></i></button>
							</div>
							<p class="f-14 text-muted mt-05">
								{{ $u->city_id ? __('profile.notif_new_events_city_hint') : __('profile.notif_new_events_city_no_city') }}
								<span id="notif-setting-saved-new_event_in_city" style="color:#28a745; display:none;"><x-ico name="check" /> {{ __('profile.notif_setting_saved') }}</span>
							</p>
						</div>
					</div>

					@if(in_array((string)($u->role ?? 'user'), ['admin', 'organizer', 'staff'], true))
					<div class="mt-2 pt-2 form" style="border-top:1px solid var(--border-color, #e0e0e0)">
						<label>{{ __('profile.notif_org_label') }}</label>
						<p>
							{{ __('profile.notif_org_lead') }}
						</p>
						@php
							$__regChannels = \App\Models\UserNotificationChannel::query()
								->where('user_id', (int) $u->id)->where('is_verified', true)
								->whereIn('platform', ['telegram', 'max'])->orderBy('platform')->orderBy('title')->get();
							$__regSelected = (int) ($u->registration_notify_channel_id ?? 0);
						@endphp
						<form method="POST" action="{{ route('profile.notification_channels.settings') }}">
							@csrf
							<div class="up-row" style="border-top:0">
								<span class="up-row-l"><x-ico name="users" /> <span id="notif-reg-label">{{ $notifyPlayerRegistrations ? __('profile.notif_org_on') : __('profile.notif_org_off') }}</span></span>
								<input type="hidden" name="notify_player_registrations" id="notif-reg-value" value="{{ $notifyPlayerRegistrations ? 1 : 0 }}">
								<button type="button" class="up-switch {{ $notifyPlayerRegistrations ? 'is-on' : '' }}" id="notif-reg-switch" role="switch"
									aria-checked="{{ $notifyPlayerRegistrations ? 'true' : 'false' }}" aria-label="{{ __('profile.notif_org_label') }}"><i></i></button>
							</div>

							<div class="mt-2">
								<label for="registration_channel_id">{{ __('profile.notif_org_dest_label') }}</label>
								<select name="registration_channel_id" id="registration_channel_id" onchange="this.form.submit()">
									<option value="">{{ __('profile.notif_org_dest_dm') }}</option>
									@foreach($__regChannels as $__rc)
									@php
										$__rcThread = $__rc->platform === 'telegram' ? \App\Support\TelegramTopic::normalize(($__rc->meta ?? [])['message_thread_id'] ?? null) : null;
									@endphp
									<option value="{{ $__rc->id }}" {{ $__regSelected === (int) $__rc->id ? 'selected' : '' }}>
										{{ $__rc->title ?: $__rc->chat_id }} · {{ $__rc->platform === 'max' ? 'MAX' : 'Telegram' }}{{ $__rcThread ? ' · ' . __('profile.notif_org_dest_topic', ['n' => $__rcThread]) : '' }} · {{ $__rc->isPersonalBot() && $u->isOrganizerPro() ? __('profile.notif_org_dest_own_bot', ['bot' => '@' . ltrim((string) $__rc->user_bot_username, '@')]) : __('profile.notif_org_dest_sys_bot') }}
									</option>
									@endforeach
								</select>
								@error('registration_channel_id')<div class="f-14 mt-05" style="color:#d33;">{{ $message }}</div>@enderror
								<p class="f-14 mt-05" style="opacity:.7;">
									{{ $__regChannels->isEmpty() ? __('profile.notif_org_dest_none') : __('profile.notif_org_dest_hint') }}
								</p>
								{{-- Выбран канал с персональным ботом, а Организатор Pro не активен → отправка идёт через бота VolleyClub, которого в этом канале может не быть --}}
								@php $__regSel = $__regChannels->firstWhere('id', $__regSelected); @endphp
								@if($__regSel && $__regSel->isPersonalBot() && !$u->isOrganizerPro())
								<div class="alert alert-warning mt-1" style="max-width:520px">
									{{ __('profile.notif_org_pro_warn', ['bot' => '@' . ltrim((string) $__regSel->user_bot_username, '@')]) }}
									<a href="{{ route('organizer_pro.index') }}" class="b-600">{{ __('profile.notif_org_pro_warn_link') }}</a>
								</div>
								@endif
								{{-- Тема (топик) Telegram-группы для этих уведомлений — можно отдельную ветку, не ту, что у анонсов --}}
								@if($__regSel && $__regSel->platform === 'telegram')
								<div class="mt-1" style="max-width:520px">
									<label for="registration_thread_id">{{ __('profile.notif_org_thread_label') }}</label>
									<input type="number" min="1" name="registration_thread_id" id="registration_thread_id" value="{{ $u->registration_notify_thread_id }}" placeholder="{{ __('profile.notif_org_thread_ph') }}" style="width:200px" onchange="this.form.submit()">
									@error('registration_thread_id')<div class="f-14 mt-05" style="color:#d33;">{{ $message }}</div>@enderror
									<div class="text-muted f-12 mt-05">{{ __('profile.notif_org_thread_hint') }}</div>
									@include('partials.channel-check', ['channel' => $__regSel, 'threadInput' => '#registration_thread_id'])
								</div>
								@endif
								@if($__regSelected > 0 && $__regChannels->contains('id', $__regSelected))
								<label class="checkbox-item mt-1">
									<input type="hidden" name="registration_also_dm" value="0">
									<input type="checkbox" name="registration_also_dm" value="1" onchange="this.form.submit()" {{ $u->registration_notify_also_dm ? 'checked' : '' }}>
									<div class="custom-checkbox"></div>
									<span>{{ __('profile.notif_org_also_dm') }}</span>
								</label>
								@endif
							</div>
						</form>
					</div>
					@endif
				</div>
				@php
                $canManageNotificationChannels = in_array((string)($u->role ?? 'user'), ['admin', 'organizer', 'staff'], true);
                
                $notificationChannels = collect();
                
                if (
				$canManageNotificationChannels &&
				\Illuminate\Support\Facades\Schema::hasTable('user_notification_channels')
                ) {
				$notificationChannels = \Illuminate\Support\Facades\DB::table('user_notification_channels')
				->where('user_id', (int) $u->id)
				->orderBy('created_at')
				->get([
				'id',
				'title',
				'platform',
				'chat_id',
				'is_verified',
				]);
                }
                @endphp
				@if($canManageNotificationChannels)
                <div class="pset-sub">
                    <h2 class="-mt-05 h2-ico"><x-ico name="megaphone" size="1.2em" /> {{ __('profile.sec_channels') }}</h2>
					
                    @if($notificationChannels->isNotEmpty())
					<p><b><x-ico name="megaphone" /> {{ __('profile.channels_list_label') }}</b></p>
					<ol class="list">
						@foreach($notificationChannels as $channel)
						<li>
							{{ $channel->title ?: __('profile.channels_default_n', ['id' => $channel->id]) }}
							@if(!empty($channel->platform))
							<span class="text-muted">({{ strtoupper($channel->platform) }})</span>
							@endif
							@if(!(bool) $channel->is_verified)
							<span class="text-muted">{{ __('profile.channels_unverified') }}</span>
							@endif
						</li>
						@endforeach
					</ol>
                    @endif
					
                    <p>
                        {{ __('profile.channels_lead') }}
					</p>
					
                    <div class="mt-2 m-center">
                        <a href="{{ route('profile.notification_channels') }}" class="btn">
                            {{ __('profile.channels_manage_btn') }}
						</a>
					</div>
				</div>
				@endif
				
				
					</div>
				</details>

				{{-- ===== раздел «privacy» ===== --}}
				<details class="pset" id="pset-privacy" open>
					<summary class="pset-sum"><span class="pset-sum-i"><x-ico name="eye-off" /></span><span class="pset-sum-t">{{ __('profile.pset_privacy_t') }}<small>{{ __('profile.pset_privacy_s') }}</small></span></summary>
					<div class="pset-body">
				<div class="pset-sub">  	
					
					{{-- ✅ Приватность --}}
					
					
					<form class="form" method="POST" action="{{ route('profile.contact_privacy.update') }}" id="privacyForm">
						@csrf
						<input type="hidden" name="allow_user_contact" id="privacy-value" value="{{ (bool)($u->allow_user_contact ?? true) ? 1 : 0 }}">
						<div class="up-rows">
							<div class="up-row">
								<span class="up-row-l"><x-ico name="message" /> <span>{{ __('profile.privacy_allow_text') }}</span></span>
								<button type="button" class="up-switch {{ (bool)($u->allow_user_contact ?? true) ? 'is-on' : '' }}" id="privacy-switch" role="switch"
									aria-checked="{{ (bool)($u->allow_user_contact ?? true) ? 'true' : 'false' }}" aria-label="{{ __('profile.privacy_allow_text') }}"><i></i></button>
							</div>
						</div>
						<p class="mt-1">{{ __('profile.privacy_lead') }}</p>
					</form>
					<script>
					// Приватность: переключатель сохраняется сразу, без перезагрузки страницы
					(function () {
						var sw = document.getElementById('privacy-switch'), val = document.getElementById('privacy-value'), form = document.getElementById('privacyForm');
						if (!sw || !val || !form) return;
						sw.addEventListener('click', async function () {
							var want = !sw.classList.contains('is-on'), set = function (on) { sw.classList.toggle('is-on', on); sw.setAttribute('aria-checked', on ? 'true' : 'false'); val.value = on ? 1 : 0; };
							set(want); sw.disabled = true;
							try {
								var res = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
								if (!res.ok) set(!want);
							} catch (e) { set(!want); }
							sw.disabled = false;
						});
					})();
					</script>
				</div>	
					</div>
				</details>

				@if($__psetShowPay)
				{{-- ===== раздел «payment» ===== --}}
				<details class="pset" id="pset-payment" open>
					<summary class="pset-sum"><span class="pset-sum-i"><x-ico name="card" /></span><span class="pset-sum-t">{{ __('profile.pset_payment_t') }}<small>{{ __('profile.pset_payment_s') }}</small></span></summary>
					<div class="pset-body">
				
				@php $paymentSettings = \App\Models\PaymentSetting::where('organizer_id', auth()->id())->first(); @endphp
				<div class="pset-sub">
					
					{{-- Выбор назначения --}}
					<div class="card mb-2">
						<div class="f-15 b-600 mb-1">{{ __('profile.pay_setup_title') }}</div>
						<div class="tabs-content">
							<div class="tabs pay-tabs">
								<div class="tab active" data-tab="pay-events">{{ __('profile.pay_tab_events') }}</div>
								@if(auth()->user()->isAdmin())
								<div class="tab" data-tab="pay-premium">{{ __('profile.pay_tab_premium') }}</div>
								@endif
								<div class="tab-highlight"></div>
							</div>
							<div class="tab-panes">

								{{-- Вкладка: Мероприятия --}}
								<div class="tab-pane active" id="pay-events">
									<div class="mt-1">
										@if($paymentSettings?->yoomoney_verified)
										<div class="f-16 cs b-600">{{ __('profile.pay_yoo_ok') }}</div>
										<div class="f-15 mt-05 pay-link-value" style="opacity:.6" title="{{ $paymentSettings->yoomoney_shop_id }}">{{ __('profile.pay_shop_id') }} {{ $paymentSettings->yoomoney_shop_id }}</div>
										@elseif($paymentSettings && ($paymentSettings->tbank_link || $paymentSettings->sber_link))
										<div class="f-16 cd b-600">{{ __('profile.pay_link_ok') }}</div>
										@if($paymentSettings->tbank_link)
										<div class="f-15 mt-05 pay-link-value" style="opacity:.6" title="{{ $paymentSettings->tbank_link }}">{{ __('profile.pay_tbank_label') }} {{ $paymentSettings->tbank_link }}</div>
										@endif
										@if($paymentSettings->sber_link)
										<div class="f-15 mt-05 pay-link-value" style="opacity:.6" title="{{ $paymentSettings->sber_link }}">{{ __('profile.pay_sber_label') }} {{ $paymentSettings->sber_link }}</div>
										@endif
										@else
										<div class="f-15" style="opacity:.5"><x-ico name="warn" /> {{ __('profile.pay_not_setup') }}</div>
										@endif
										<div class="mt-2 pay-setup-btn-row">
											<a href="{{ route('profile.payment_settings') }}" class="btn btn-secondary"><x-ico name="sliders" /> {{ __('profile.pay_setup_btn') }}</a>
										</div>
									</div>
								</div>

								{{-- Вкладка: Premium и реклама (только Admin) --}}
								@if(auth()->user()->isAdmin())
								<div class="tab-pane" id="pay-premium">
									<div class="mt-1">
										@php
										$premiumPayment = \App\Models\PlatformPaymentSetting::first();
										@endphp
										@if($premiumPayment)
										<div class="f-16 b-600 mb-1">{{ __('profile.pay_method_current') }}
											<span class="cd">{{ match($premiumPayment->method) {
												'tbank_link' => __('profile.pay_method_tbank'),
												'sber_link'  => __('profile.pay_method_sber'),
												'yoomoney'   => __('profile.pay_method_yoo'),
												default       => $premiumPayment->method,
											} }}</span>
										</div>
										@else
										<div class="f-15" style="opacity:.5">{{ __('profile.pay_premium_not_setup') }}</div>
										@endif
										<div class="mt-2 pay-setup-btn-row">
											<a href="{{ route('admin.platform_payment_settings') }}" class="btn btn-secondary">{{ __('profile.pay_premium_setup_btn') }}</a>
										</div>
									</div>
								</div>
								@endif

							</div>
						</div>
					</div>
				</div>
					</div>
				</details>
				@endif

				{{-- ===== раздел «app» ===== --}}
				<details class="pset" id="pset-app" open>
					<summary class="pset-sum"><span class="pset-sum-i"><x-ico name="smartphone" /></span><span class="pset-sum-t">{{ __('profile.pset_app_t') }}<small>{{ __('profile.pset_app_s') }}</small></span></summary>
					<div class="pset-body">
				<div class="pset-sub is-app-only" style="display:none">
					<h2 class="-mt-05 h2-ico"><x-ico name="smartphone" size="1.2em" /> {{ __('profile.sec_app_icon') }}</h2>
					<p class="mb-15">{{ __('profile.app_icon_lead') }}</p>
					<div id="app-icon-gallery" class="app-icon-gallery">
						<button type="button" class="app-icon-option" data-icon="default">
							<img src="{{ asset('icons/app-logo.png') }}" alt="{{ __('profile.app_icon_default') }}">
						</button>
						@for ($i = 1; $i <= 12; $i++)
						<button type="button" class="app-icon-option" data-platform="android" data-icon="{{ $i }}" style="display:none">
							<img src="{{ asset('icons/app-icon-gallery/android-'.$i.'.png') }}" alt="{{ __('profile.app_icon_option', ['n' => $i]) }}">
						</button>
						@endfor
						@for ($i = 1; $i <= 14; $i++)
						<button type="button" class="app-icon-option" data-platform="ios" data-icon="{{ $i }}" style="display:none">
							<img src="{{ asset('icons/app-icon-gallery/ios-'.$i.'.png') }}" alt="{{ __('profile.app_icon_option', ['n' => $i]) }}">
						</button>
						@endfor
					</div>
				</div>
				<div class="pset-sub">
					<h2 class="-mt-05 h2-ico"><x-ico name="activity" size="1.2em" /> {{ __('activity.activity_sensors_settings') }}</h2>
					<p class="f-15 mb-2">{{ __('activity.connect_in_settings_hint') }}</p>
					<a href="{{ route('profile.athlete') }}" class="btn">
						{{ __('activity.activity_sensors_settings') }} →
					</a>
				</div>
					</div>
				</details>

				{{-- ===== раздел «game» ===== --}}
				<details class="pset" id="pset-game" open>
					<summary class="pset-sum"><span class="pset-sum-i"><x-ico name="users" /></span><span class="pset-sum-t">{{ __('profile.pset_game_t') }}<small>{{ __('profile.pset_game_s') }}</small></span></summary>
					<div class="pset-body">
				<div class="pset-sub">  	
					<h2 class="-mt-05 h2-ico"><x-ico name="ball" size="1.2em" /> {{ __('profile.sec_skills') }} <x-rating-info-button /></h2>
					<div class="row">
						<div class="col-md-6 col-lg-12 col-xl-6">
							<div class="card">
								<p class="b-600 mb-1">{{ __('profile.skill_classic') }}</p>
								
								<div class="level-wrap">
									<div class="level-levelmark levelmark level-{{ $u->classic_level ?? '—' }}">
										<div class="f-11">{{ __('levelscheme.rating_tile') }}</div>
										<div class="f-22 l-13"><x-rating-text :user="$u" dir="classic" /><x-rating-delta :user-id="$u->id" dir="classic" /></div>
										<div class="f-11">{{ level_name($u->classic_level, $levelScope) }}</div>
									</div>
										
									<div class="level-level">	
										<ul class="list">
											<li>
												<span class="b-600">{{ __('profile.skill_role') }}</span><br>
												
												@if($classicPrimary)
												{{ $posMap[$classicPrimary] ?? $classicPrimary }}
												@if(!empty($classicExtras))
												</li><li><span class="b-600">{{ __('profile.skill_role_extra') }}</span><br>{{ collect($classicExtras)->map(fn($p) => $posMap[$p] ?? $p)->join(', ') }}
												@endif
												@else
												—
												@endif
											</li>
										</ul>
									</div>
								</div>
								<div class="vp-lvl-pend">@if($__pend = level_pending_text($u, 'classic'))<span class="f-12 text-muted">{{ $__pend }}</span>@endif</div>
							</div>
						</div>
						<div class="col-md-6 col-lg-12 col-xl-6">
							<div class="card">
								<p class="b-600 mb-1">{{ __('profile.skill_beach') }}</p>
								
								
								<div class="level-wrap">
									<div class="level-levelmark levelmark level-{{ $u->beach_level ?? '—' }}">
										<div class="f-11">{{ __('levelscheme.rating_tile') }}</div>
										<div class="f-22 l-13"><x-rating-text :user="$u" dir="beach" /><x-rating-delta :user-id="$u->id" dir="beach" /></div>
										<div class="f-11">{{ level_name($u->beach_level, $levelScope) }}</div>
									</div>
										
									<div class="level-level">	
										<ul class="list">
											<li>
												<span class="b-600">{{ __('profile.skill_zone') }}</span><br>
												
												
												@if(!empty($u->beach_universal))
												{{ __('profile.skill_universal') }}
												@elseif(!is_null($beachPrimary))
												{{ __('profile.skill_zone_main') }} {{ $beachPrimary }}
												@if(!empty($beachExtras))
												{{ __('profile.skill_zone_extra') }} {{ collect($beachExtras)->join(', ') }}
												@endif
												@else
												—
												@endif
												
											</li>
										</ul>
									</div>
								</div>
								<div class="vp-lvl-pend">@if($__pend = level_pending_text($u, 'beach'))<span class="f-12 text-muted">{{ $__pend }}</span>@endif</div>								
							</div>
						</div>
					</div>
					
					
					
				</div>	
				
				{{-- ===== МОИ КОМАНДЫ ===== --}}
				@php $myUserTeams = \App\Models\UserTeam::where('user_id', auth()->id())->withCount('members')->orderByDesc('created_at')->limit(10)->get(); @endphp
				<div class="pset-sub">
					<div class="section-title-row section-title-row--inline">
						<h2 class="h2-ico"><x-ico name="users" size="1.2em" /> Мои команды</h2>
						<a href="{{ route('user.teams.create') }}" class="btn btn-small">{{ __('profile.my_teams_create') }}</a>
					</div>
					@if($myUserTeams->isNotEmpty())
					@foreach($myUserTeams as $ut)
					<div class="card mb-1 d-flex between fvc">
						<div>
							<div class="b-600">{{ $ut->name }}</div>
							<div class="f-14 mt-05" style="opacity:.6">
								{{ $ut->direction === 'beach' ? 'Пляжный' : 'Классический' }}
								@if($ut->subtype) · {{ $ut->subtype }}@endif
								· {{ $ut->members_count }} {{ $ut->members_count === 1 ? 'игрок' : ($ut->members_count < 5 ? 'игрока' : 'игроков') }}
							</div>
						</div>
						<div class="d-flex gap-1">
							<a href="{{ route('user.teams.edit', $ut->id) }}" class="btn btn-small btn-secondary">Изменить</a>
							<form method="POST" action="{{ route('user.teams.destroy', $ut->id) }}"
								onsubmit="return confirm('Удалить команду «{{ addslashes($ut->name) }}»?')">
								@csrf @method('DELETE')
								<button class="btn btn-small btn-danger"><x-ico name="x" /></button>
							</form>
						</div>
					</div>
					@endforeach
					@else
					<p class="f-15" style="opacity:.7">{{ __('profile.my_teams_empty') }}</p>
					@endif
				</div>

				@if(auth()->check() && (auth()->user()->isOrganizer() || auth()->user()->isAdmin()))
				@php
				$mySchools = \App\Models\VolleyballSchool::where('organizer_id', auth()->id())->get();
				$allSchools = auth()->user()->isAdmin()
				? \App\Models\VolleyballSchool::with('organizer:id,first_name,last_name')->orderBy('name')->get()
				: collect();
				@endphp
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="building" size="1.2em" /> {{ __('profile.sec_schools') }}</h2>
					
					@if(auth()->user()->isAdmin() && $allSchools->isNotEmpty())
					<div class="b-600 mb-1 f-16">{{ __('profile.schools_admin_all') }}</div>
					@foreach($allSchools as $s)
					<div class="d-flex between fvc mb-1 card">
						<div class="d-flex fvc gap-2">
							@php $sLogo = $s->getFirstMediaUrl('logo', 'thumb'); @endphp
							@if($sLogo)<img src="{{ $sLogo }}" alt="" style="width:3.2rem;height:3.2rem;border-radius:50%;object-fit:cover">@endif
							<div>
								<div class="b-600">{{ $s->name }}</div>
								<div class="f-14" style="opacity:.6">{{ trim($s->organizer?->first_name . ' ' . $s->organizer?->last_name) }} · <x-ico :name="$s->is_published ? 'check' : 'clock'" /></div>
							</div>
						</div>
						<div class="d-flex gap-1">
							<a href="{{ route('volleyball_school.show', $s->slug) }}" class="btn btn-small btn-secondary"><x-ico name="eye" /></a>
							<a href="{{ route('volleyball_school.edit') }}?id={{ $s->id }}" class="btn btn-small btn-secondary"><x-ico name="pencil" /></a>
						</div>
					</div>
					@endforeach
					<div class="mt-2">
						<a href="{{ route('volleyball_school.create') }}" class="btn btn-secondary">{{ __('profile.schools_admin_create_btn') }}</a>
					</div>
					
					@elseif($mySchools->isNotEmpty())
					@php $s = $mySchools->first(); $sLogo = $s->getFirstMediaUrl('logo', 'thumb'); @endphp
					<div class="d-flex fvc gap-2 mb-2">
						@if($sLogo)<img src="{{ $sLogo }}" alt="logo" style="width:4rem;height:4rem;border-radius:50%;object-fit:cover">@endif
						<div>
							<div class="b-600">{{ $s->name }}</div>
							<div class="f-14 mt-05" style="opacity:.6"><x-ico :name="$s->is_published ? 'check' : 'clock'" /> {{ $s->is_published ? __('profile.schools_published') : __('profile.schools_hidden') }}</div>
						</div>
					</div>
					<div class="d-flex gap-1">
						<a href="{{ route('volleyball_school.show', $s->slug) }}" class="btn btn-secondary">{{ __('profile.schools_open_btn') }}</a>
						<a href="{{ route('volleyball_school.edit') }}?id={{ $s->id }}" class="btn btn-secondary">{{ __('profile.schools_edit_btn') }}</a>
					</div>
					
					@else
					<p>{{ __('profile.schools_lead') }}</p>
					<a href="{{ route('volleyball_school.create') }}" class="btn">{{ __('profile.schools_create_btn') }}</a>
					@endif
				</div>
				@endif
				
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="user-check" size="1.2em" /> {{ __('trainers.profile_section_title') }}</h2>
					@php $myTrainerProfile = auth()->user()->trainerProfile; @endphp
					@php
						$trMemberships = auth()->user()->schoolMemberships()->with('school:id,name,slug')->get();
						$trPending = $trMemberships->where('status', \App\Models\SchoolTrainer::STATUS_PENDING);
						$trConfirmed = $trMemberships->where('status', \App\Models\SchoolTrainer::STATUS_CONFIRMED);
					@endphp
					@if($trPending->isNotEmpty())
					<h3 class="mb-1">{{ __('trainers.pending_invites_title') }}</h3>
					@foreach($trPending as $membership)
					<div class="card mb-1" style="height:auto;">
						<div class="d-flex fvc between" style="flex-wrap:wrap;gap:8px;">
							<div class="b-600">{{ $membership->school?->name ?? ('#' . $membership->school_id) }}</div>
							<div class="d-flex" style="gap:8px;">
								<form method="POST" action="{{ route('trainer.memberships.confirm', $membership) }}">@csrf
									<button type="submit" class="btn btn-small">{{ __('trainers.membership_confirm_btn') }}</button>
								</form>
								<form method="POST" action="{{ route('trainer.memberships.decline', $membership) }}">@csrf
									<button type="submit" class="btn btn-secondary btn-small">{{ __('trainers.membership_decline_btn') }}</button>
								</form>
							</div>
						</div>
					</div>
					@endforeach
					@endif
					@if($trConfirmed->isNotEmpty())
					<h3 class="mb-1">{{ __('trainers.my_schools_title') }}</h3>
					@foreach($trConfirmed as $membership)
					<div class="card mb-1" style="height:auto;">
						<div class="d-flex fvc between" style="flex-wrap:wrap;gap:8px;">
							<div class="b-600">{{ $membership->school?->name ?? ('#' . $membership->school_id) }}</div>
							@if($membership->can_view_analytics)
							<a href="{{ route('volleyball_school.trainers.analytics', [$membership->school_id, $membership->id]) }}" class="btn btn-secondary btn-small">{{ __('trainers.analytics_btn') }}</a>
							@endif
						</div>
					</div>
					@endforeach
					@endif
					@if($myTrainerProfile)
						<p>{{ __('trainers.profile_section_lead_exists') }}</p>
						<a href="{{ url('/profile/complete?section=trainer#trainer') }}" class="btn btn-secondary">{{ __('trainers.profile_section_btn_edit') }}</a>
					@else
						<p>{{ __('trainers.profile_section_lead_create') }}</p>
						<a href="{{ url('/profile/complete?section=trainer#trainer') }}" class="btn">{{ __('trainers.profile_section_btn_create') }}</a>
					@endif
				</div>
				
				<div class="ramka">
					@php $activePremium = auth()->user()->activePremium(); @endphp
					<h2 class="-mt-05 h2-ico"><x-ico name="crown" size="1.2em" /> {{ __('profile.sec_premium') }}</h2>
					<div class="card">
						@if($activePremium)
						<div class="d-flex between gap-1 fvc card-actions-row">
							<div class="card-actions-info">
								<div class="f-18 b-600" style="color:#f5c842;">{{ __('profile.premium_active') }}</div>
								<div class="f-15 mt-05" style="opacity:.6;">
									{{ __('profile.premium_until', ['date' => $activePremium->expires_at->format('d.m.Y')]) }}
									· {{ match($activePremium->plan) {
									'trial'   => __('profile.premium_plan_trial'),
									'month'   => __('profile.premium_plan_month'),
									'quarter' => __('profile.premium_plan_quarter'),
									'year'    => __('profile.premium_plan_year'),
									} }}
								</div>
							</div>
							<div class="d-flex gap-1 flex-wrap card-actions-buttons">
								<a href="{{ route('premium.settings') }}" class="btn btn-secondary">{{ __('profile.premium_settings_btn') }}</a>
								<a href="{{ route('premium.index') }}" class="btn btn-secondary">{{ __('profile.premium_renew_btn') }}</a>
							</div>
						</div>
						@else
						<div class="row row2">
							<div class="col-md-8">
								<div class="f-17 b-600 mb-1">{{ __('profile.premium_offer_title') }}</div>
								<ul class="list f-15">
									<li><x-ico name="crown" /> {{ __('profile.premium_offer_li_1') }}</li>
									<li><x-ico name="medal" /> {{ __('profile.premium_offer_li_2') }}</li>
									<li><x-ico name="users" /> {{ __('profile.premium_offer_li_3') }}</li>
									<li><x-ico name="chart" /> {{ __('profile.premium_offer_li_4') }}</li>
									<li><x-ico name="bell" /> {{ __('profile.premium_offer_li_5') }}</li>
									<li><x-ico name="zap" /> {{ __('profile.premium_offer_li_6') }}</li>
								</ul>
							</div>
							<div class="col-md-4 text-center" style="display:flex;flex-direction:column;justify-content:center;gap:1rem;">
								<a href="{{ route('premium.index') }}" class="btn"><x-ico name="crown" /> {{ __('profile.premium_subscribe_btn') }}</a>
								<div class="f-14" style="opacity:.5;">{{ __('profile.premium_price_from') }}</div>
							</div>
						</div>
						@endif
					</div>
				</div>
				
				@php
					$__upHidden = auth()->user()->upcoming_hidden_until && \Illuminate\Support\Carbon::parse(auth()->user()->upcoming_hidden_until)->isFuture();
					$__upDismissed = \Illuminate\Support\Facades\DB::table('upcoming_dismissals')->where('user_id', auth()->id())->count();
				@endphp
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="megaphone" size="1.2em" /> {{ __('profile.upcoming_sec_title') }}</h2>
					<div class="up-rows">
						<div class="up-row">
							<span class="up-row-l"><x-ico name="megaphone" /> <span>{{ __('profile.upcoming_show_label') }}</span></span>
							<button type="button" class="up-switch {{ !$__upHidden ? 'is-on' : '' }}" id="upcoming-visible" role="switch"
								aria-checked="{{ !$__upHidden ? 'true' : 'false' }}" aria-label="{{ __('profile.upcoming_show_label') }}"><i></i></button>
						</div>
					</div>
					<div class="mt-1">
						<button type="button" id="upcoming-reset" class="btn btn-secondary btn-small" @disabled($__upDismissed === 0)>{{ __('profile.upcoming_reset_btn') }} (<span id="upcoming-reset-n">{{ $__upDismissed }}</span>)</button>
					</div>
				</div>
				<script>
				(function () {
					var tok = function () { return document.querySelector('meta[name="csrf-token"]')?.content; };
					var post = function (url, body) { return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': tok() }, body: JSON.stringify(body || {}) }); };
					var vis = document.getElementById('upcoming-visible'), rst = document.getElementById('upcoming-reset');
					if (vis) vis.addEventListener('click', function () {
						var want = !vis.classList.contains('is-on'), set = function (on) { vis.classList.toggle('is-on', on); vis.setAttribute('aria-checked', on ? 'true' : 'false'); };
						set(want); vis.disabled = true;
						post(@json(route('upcoming.visible')), { enabled: want ? 1 : 0 })
							.then(function (res) { if (!res.ok) set(!want); })
							.catch(function () { set(!want); })
							.then(function () { vis.disabled = false; });
					});
					if (rst) rst.addEventListener('click', function () {
						rst.disabled = true;
						post(@json(route('upcoming.reset'))).then(function () { document.getElementById('upcoming-reset-n').textContent = '0'; });
					});
					try { localStorage.removeItem('upcoming_dismissed'); } catch (e) {}
				})();
				</script>

					</div>
				</details>

				@if($__psetShowOrg)
				{{-- ===== раздел «organizer» ===== --}}
				<details class="pset" id="pset-organizer" open>
					<summary class="pset-sum"><span class="pset-sum-i"><x-ico name="clipboard-check" /></span><span class="pset-sum-t">{{ __('profile.pset_organizer_t') }}<small>{{ __('profile.pset_organizer_s') }}</small></span></summary>
					<div class="pset-body">
				{{-- ========================= ORGANIZER REQUEST ========================= --}}
				<div class="pset-sub form" id="organizer-request">
					
					<p>{{ __('profile.org_request_lead') }}</p>
					
					@if (!empty($hasPendingOrganizerRequest))
					<div class="alert alert-info">{{ __('profile.org_request_pending') }}</div>
					@else
					<form method="POST" action="{{ route('organizer.request') }}">
						@csrf
						<div class="mb-1">
							<label>{{ __('profile.org_request_comment_label') }}</label>
							<textarea name="message" rows="3" placeholder="{{ __('profile.org_request_comment_ph') }}"></textarea>
						</div>
						<button type="submit" class="btn">{{ __('profile.org_request_submit') }}</button>
					</form>
					@endif
				</div>
					</div>
				</details>
				@endif

				{{-- ===== раздел «delete» ===== --}}
				<details class="pset" id="pset-delete" open>
					<summary class="pset-sum"><span class="pset-sum-i"><x-ico name="trash" /></span><span class="pset-sum-t">{{ __('profile.pset_delete_t') }}<small>{{ __('profile.pset_delete_s') }}</small></span></summary>
					<div class="pset-body">
				<div class="pset-sub" id="delete-account">


					<p class="f-15" style="opacity:.8">{!! __('profile.delete_lead_html', ['n' => $deletionDelay]) !!}</p>

					<form method="POST" action="{{ route('account.delete.request') }}" id="form-delete-account" style="display:none">
						@csrf
					</form>

					<button type="button" class="btn btn-danger" id="btn-delete-account">
						{{ __('profile.delete_btn') }}
					</button>

					<button type="button" class="btn btn-warning" id="btn-cancel-deletion" style="display:none">
						{!! __('profile.delete_cancel_btn_html') !!}
					</button>

				</div>
			</div>
					</div>
				</details>
				</div>
		</div>
	</div>	
	<script>
	// Разделы настроек: на узком экране раскрыт только первый, на десктопе все; раздел с целью якоря (#providers, #organizer-request,
	// #delete-account, ?highlight=city_notify) раскрывается всегда. Тап по чипу оглавления тоже раскрывает раздел.
	(function () {
		var secs = Array.prototype.slice.call(document.querySelectorAll('details.pset'));
		function openFor(el) { var d = el && el.closest ? el.closest('details.pset') : null; if (d) d.setAttribute('open', ''); return d; }
		if (window.matchMedia('(max-width: 767px)').matches) secs.forEach(function (d, i) { if (i > 0) d.removeAttribute('open'); });
		function fromHash() {
			var h = window.location.hash;
			if (!h || h.length < 2) return null;
			var t = null; try { t = document.getElementById(decodeURIComponent(h.slice(1))); } catch (e) {}
			var d = openFor(t);
			if (d && t !== d) setTimeout(function () { t.scrollIntoView({ block: 'start' }); }, 0);
			return d;
		}
		fromHash();
		window.addEventListener('hashchange', fromHash);
		if (new URLSearchParams(window.location.search).get('highlight') === 'city_notify') openFor(document.getElementById('notif-setting-new_event_in_city'));
		document.addEventListener('click', function (e) {
			var a = e.target.closest ? e.target.closest('.pset-chip, a[href^="#"]') : null;
			if (!a) return;
			var id = (a.getAttribute('href') || '').slice(1);
			if (id) openFor(document.getElementById(id));
		});
	})();
	</script>
	@if (session('organizer_request_notice'))
	<script>
	document.addEventListener('DOMContentLoaded', function () {
		var el = document.getElementById('organizer-request');
		if (el) el.scrollIntoView({ block: 'start' });
		swal({
			title: @json(__('profile.org_notice_title')),
			text: @json(!empty($hasPendingOrganizerRequest) ? __('profile.org_notice_text_pending') : __('profile.org_notice_text')),
			icon: 'info',
			button: @json(__('profile.org_notice_ok'))
		});
	});
	</script>
	@endif
	<script>
	(function () {
		var deleteBtn = document.getElementById('btn-delete-account');
		var cancelBtn = document.getElementById('btn-cancel-deletion');
		var countdownSpan = document.getElementById('countdown-seconds');
		var gracePeriodEl = document.getElementById('grace-period-display');
		var countdownTimer = null;
		var deletionDelay = parseInt(gracePeriodEl ? gracePeriodEl.textContent : '30', 10);

		if (!deleteBtn) return;

		deleteBtn.addEventListener('click', function () {
			swal({
				title: @json(__('profile.delete_swal_q_title')),
				text: @json(__('profile.delete_swal_q_text', ['n' => '_N_'])).replace('_N_', deletionDelay),
				icon: 'warning',
				dangerMode: true,
				buttons: {
					cancel: { text: @json(__('profile.delete_swal_cancel')), visible: true, closeModal: true },
					confirm: { text: @json(__('profile.delete_swal_confirm_q')), className: 'swal-button--danger' }
				}
			}).then(function (confirmed) {
				if (!confirmed) return;

				swal({
					title: @json(__('profile.delete_swal_w_title')),
					text: @json(__('profile.delete_swal_w_text')),
					dangerMode: true,
					content: {
						element: 'input',
						attributes: {
							placeholder: @json(__('profile.delete_confirm_word')),
							type: 'text',
							style: 'color:#333;border:1px solid #ccc;font-size:16px;padding:8px;width:100%;box-sizing:border-box;'
						}
					},
					buttons: {
						cancel: { text: @json(__('profile.delete_swal_cancel')), visible: true, closeModal: true },
						confirm: { text: @json(__('profile.delete_swal_confirm_btn')), className: 'swal-button--danger' }
					}
				}).then(function (value) {
					if (value === null) return;
					if (value !== @json(__('profile.delete_confirm_word'))) {
						swal({ title: @json(__('profile.delete_swal_wrong_title')), text: @json(__('profile.delete_swal_wrong_text')), icon: 'error', timer: 2000, buttons: false });
						return;
					}
					startCountdown();
				});
			});
		});

		cancelBtn.addEventListener('click', function () {
			if (countdownTimer) {
				clearInterval(countdownTimer);
				countdownTimer = null;
			}
			cancelBtn.style.display = 'none';
			deleteBtn.style.display = '';
			swal({ title: @json(__('profile.delete_swal_cancelled')), icon: 'info', timer: 1500, buttons: false });
		});

		function startCountdown() {
			var remaining = deletionDelay;
			deleteBtn.style.display = 'none';
			cancelBtn.style.display = '';
			countdownSpan.textContent = remaining;

			countdownTimer = setInterval(function () {
				remaining--;
				countdownSpan.textContent = remaining;
				if (remaining <= 0) {
					clearInterval(countdownTimer);
					countdownTimer = null;
					executeAccountDeletion();
				}
			}, 1000);
		}

		function executeAccountDeletion() {
			cancelBtn.style.display = 'none';

			jQuery.ajax({
				url: '/account/delete-request',
				method: 'POST',
				data: {
					_token: document.querySelector('meta[name="csrf-token"]').content
				},
				success: function() {
					document.cookie.split(';').forEach(function(c) {
						var name = c.split('=')[0].trim();
						document.cookie = name + '=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/';
						document.cookie = name + '=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/;domain=.volleyplay.club';
						document.cookie = name + '=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/;domain=volleyplay.club';
					});

					swal({
						title: @json(__('profile.delete_swal_done_title')),
						text: @json(__('profile.delete_swal_done_text')),
						icon: 'success',
						button: 'OK'
					}).then(function() {
						try { localStorage.clear(); } catch(e) {}
						try { sessionStorage.clear(); } catch(e) {}
						window.location.replace('/');
					});
				},
				error: function() {
					swal({ title: @json(__('profile.delete_swal_err_title')), text: @json(__('profile.delete_swal_err_text')), icon: 'error' });
					cancelBtn.style.display = 'none';
					deleteBtn.style.display = '';
				}
			});
		}
	})();
	</script>
	<script>
		document.addEventListener('DOMContentLoaded', function () {
			async function copyToClipboard(text) {
				if (!text) return false;
				
				if (navigator.clipboard && window.isSecureContext) {
					try {
						await navigator.clipboard.writeText(text);
						return true;
						} catch (e) {
						console.warn('Clipboard API copy failed', e);
					}
				}
				
				try {
					const textarea = document.createElement('textarea');
					textarea.value = text;
					textarea.setAttribute('readonly', '');
					textarea.style.position = 'fixed';
					textarea.style.left = '-9999px';
					textarea.style.top = '0';
					document.body.appendChild(textarea);
					textarea.focus();
					textarea.select();
					
					const ok = document.execCommand('copy');
					document.body.removeChild(textarea);
					return ok;
					} catch (e) {
					console.warn('Fallback copy failed', e);
					return false;
				}
			}
			
			function setupBindButton(buttonId, resultId, linkId, url, payload = {}, options = {}) {
				const button = document.getElementById(buttonId);
				if (!button) {
					console.warn('Bind button not found:', buttonId);
					return;
				}
				
				button.addEventListener('click', async function () {
					button.disabled = true;
					
					try {
						const res = await fetch(url, {
							method: 'POST',
							headers: {
								'X-CSRF-TOKEN': '{{ csrf_token() }}',
								'Accept': 'application/json',
								'Content-Type': 'application/json',
							},
							body: JSON.stringify(payload),
						});
						
						let data = null;
						try {
							data = await res.json();
							} catch (e) {
							console.error('Invalid JSON response', e);
							alert(@json(__('profile.bind_invalid_response')));
							return;
						}
						
						if (!res.ok || !data?.ok) {
							alert(data?.message || @json(__('profile.bind_link_error')));
							return;
						}
						
						const box = document.getElementById(resultId);
						const link = document.getElementById(linkId);
						
						if (link && data.link) {
							link.href = data.link;
							link.textContent = data.link;
						}
						
						if (options.commandBoxId && options.commandId) {
							const commandBox = document.getElementById(options.commandBoxId);
							const commandEl = document.getElementById(options.commandId);
							const copyHint = options.copyHintId
							? document.getElementById(options.copyHintId)
							: null;
							
							if (commandBox && commandEl && data.command) {
								commandEl.textContent = data.command;
								commandBox.classList.remove('hidden');
								
								const copied = await copyToClipboard(data.command);
								if (copied && copyHint) {
									copyHint.classList.remove('hidden');
								}
							}
						}
						
						if (box) {
							box.classList.remove('hidden');
						}
						
						if (options.autoOpenLink && data.link) {
							window.open(data.link, '_blank', 'noopener');
						}
						} catch (e) {
						console.error(e);
						alert(@json(__('profile.bind_request_error')));
						} finally {
						button.disabled = false;
					}
				});
			}
			
			setupBindButton(
			'connect-max-btn',
			'connect-max-result',
			'connect-max-link',
			'{{ route('profile.max.generate_link') }}',
			{ kind: 'personal' }
			);
			
			setupBindButton(
			'connect-telegram-btn',
			'connect-telegram-result',
			'connect-telegram-link',
			'{{ route('profile.telegram.generate_link') }}',
			{ kind: 'personal' }
			);
			
			setupBindButton(
			'connect-vk-btn',
			'connect-vk-result',
			'connect-vk-link',
			'{{ route('profile.vk.generate_link') }}',
			{ kind: 'personal' },
			{
				commandBoxId: 'connect-vk-command-box',
				commandId: 'connect-vk-command',
				copyHintId: 'connect-vk-copy-hint',
				autoOpenLink: false,
			}
			);
		});
	</script>

	<script>
	// Уведомления: переключатели без перезагрузки страницы
	(function () {
		var csrf = function () { return document.querySelector('meta[name="csrf-token"]')?.content; };
		var ON_REG = @json(__('profile.notif_org_on')), OFF_REG = @json(__('profile.notif_org_off'));
		function setSwitch(sw, on) { sw.classList.toggle('is-on', on); sw.setAttribute('aria-checked', on ? 'true' : 'false'); }

		// Каналы: выключить — подтверждение и отключение в фоне; включить — запускаем подключение (откроется бот, инструкция под плитками)
		document.querySelectorAll('#notif-channels .up-switch').forEach(function (sw) {
			sw.addEventListener('click', async function () {
				var ch = sw.dataset.channel;
				if (sw.classList.contains('is-on')) {
					if (!confirm(sw.dataset.confirm)) return;
					sw.disabled = true;
					try {
						var r = await fetch(sw.dataset.disconnect, { method: 'POST', credentials: 'same-origin',
							headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' } });
						if (!r.ok) throw new Error('http ' + r.status);
						setSwitch(sw, false);
						var box = document.getElementById('connect-' + ch + '-result'); if (box) box.classList.add('hidden');
					} catch (e) { alert(@json(__('profile.bind_request_error'))); }
					sw.disabled = false;
				} else {
					var b = document.getElementById('connect-' + ch + '-btn'); if (b) b.click();
				}
			});
		});

		// «Новые мероприятия в моём городе»
		var city = document.getElementById('notif-toggle-new_event_in_city');
		if (city) city.addEventListener('click', async function () {
			var want = !city.classList.contains('is-on'); setSwitch(city, want); city.disabled = true;
			try {
				var r = await fetch(@json(route('profile.notification_settings.update')), { method: 'POST', credentials: 'same-origin',
					headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
					body: new URLSearchParams({ setting: city.dataset.setting, value: want ? 1 : 0 }) });
				if (!r.ok) throw new Error('http ' + r.status);
				var lbl = document.getElementById('notif-setting-saved-new_event_in_city');
				if (lbl) { lbl.style.display = ''; setTimeout(function () { lbl.style.display = 'none'; }, 2000); }
			} catch (e) { setSwitch(city, !want); }
			city.disabled = false;
		});

		// Организатор: «Уведомления о записях игроков»
		var reg = document.getElementById('notif-reg-switch');
		if (reg) reg.addEventListener('click', async function () {
			var form = reg.closest('form'), val = document.getElementById('notif-reg-value'), lab = document.getElementById('notif-reg-label');
			var want = !reg.classList.contains('is-on'); setSwitch(reg, want); val.value = want ? 1 : 0; reg.disabled = true;
			try {
				var r = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
				if (!r.ok) throw new Error('http ' + r.status);
				if (lab) lab.textContent = want ? ON_REG : OFF_REG;
			} catch (e) { setSwitch(reg, !want); val.value = want ? 0 : 1; }
			reg.disabled = false;
		});

		// Deep-link из сообщения рассылки: /profile/settings?highlight=city_notify (старый /user/profile даёт 301 с сохранением query)
		if (new URLSearchParams(window.location.search).get('highlight') === 'city_notify') {
			var target = document.getElementById('notif-setting-new_event_in_city');
			if (target) setTimeout(function () {
				target.scrollIntoView({ behavior: 'smooth', block: 'center' });
				target.style.boxShadow = '0 0 0 3px rgba(40,167,69,.45)';
				setTimeout(function () { target.style.boxShadow = ''; }, 2200);
			}, 150);
		}
	})();
	</script>

	<script>
	(function() {
		if (!/VolleyPlayApp|SVSVolleyApp/.test(navigator.userAgent) || !window.Capacitor) return;

		document.querySelectorAll('.is-app-only').forEach(function(el) { el.style.display = ''; });

		(function() {
			var gallery = document.getElementById('app-icon-gallery');
			var wrap = gallery ? gallery.closest('.pset-sub') : null;
			var AppIcon = window.Capacitor.Plugins.AppIcon;
			var platform = window.Capacitor.getPlatform ? window.Capacitor.getPlatform() : null;

			if (!gallery || !AppIcon || (platform !== 'ios' && platform !== 'android')) {
				if (wrap) wrap.style.display = 'none';
				return;
			}

			gallery.querySelectorAll('.app-icon-option[data-platform="' + platform + '"]').forEach(function(btn) {
				btn.style.display = '';
			});

			function markActive(name) {
				gallery.querySelectorAll('.app-icon-option').forEach(function(btn) {
					btn.classList.toggle('active', btn.getAttribute('data-icon') === name);
				});
			}

			AppIcon.getIcon().then(function(res) {
				markActive(res && res.name ? res.name : 'default');
			}).catch(function() {
				markActive('default');
			});

			gallery.querySelectorAll('.app-icon-option').forEach(function(btn) {
				btn.addEventListener('click', function() {
					if (btn.classList.contains('active') || btn.disabled) return;
					var name = btn.getAttribute('data-icon');
					btn.disabled = true;
					AppIcon.setIcon({ name: name }).then(function() {
						markActive(name);
					}).catch(function() {
						swal({ title: @json(__('profile.app_icon_set_error')), icon: 'error', timer: 2000, buttons: false });
					}).finally(function() {
						btn.disabled = false;
					});
				});
			});
		})();

		var NativeBiometric = window.Capacitor.Plugins.NativeBiometric;
		if (!NativeBiometric) return;

		var statusEl     = document.getElementById('biometric-status');
		var disableBtn   = document.getElementById('biometric-disable-btn');
		var enableBtn    = document.getElementById('biometric-enable-btn');

		async function refreshStatus() {
			if (typeof loadDevices === 'function') loadDevices();
			try {
				var avail = await NativeBiometric.isAvailable();
				if (!avail.isAvailable) {
					if (statusEl) statusEl.textContent = @json(__('profile.face_unavailable'));
					return;
				}
				try {
					var creds = await NativeBiometric.getCredentials({ server: 'volleyplay.club' });
					if (creds && creds.password) {
						if (statusEl) {
							statusEl.innerHTML = '<span class="bio-ok"></span>';
							var okIco = document.getElementById('bio-ico-ok');
							if (okIco) statusEl.firstChild.appendChild(okIco.content.cloneNode(true));
							statusEl.firstChild.appendChild(document.createTextNode(@json(__('profile.face_enabled_status'))));
						}
						if (disableBtn) disableBtn.style.display = '';
						if (enableBtn) enableBtn.style.display = 'none';
						return;
					}
				} catch (e) { /* нет credentials */ }
				if (statusEl) statusEl.textContent = @json(__('profile.face_not_setup'));
				if (disableBtn) disableBtn.style.display = 'none';
				if (enableBtn) enableBtn.style.display = '';
			} catch (e) {
				if (statusEl) statusEl.textContent = @json(__('profile.face_status_error'));
			}
		}

		var devicesEl = document.getElementById('biometric-devices');
		var csrf = function () { return document.querySelector('meta[name="csrf-token"]')?.content; };
		async function myBiometricToken() {
			try { var c = await NativeBiometric.getCredentials({ server: 'volleyplay.club' }); return (c && c.password) || ''; } catch (e) { return ''; }
		}
		function fmtDate(iso) { try { return new Date(iso).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' }); } catch (e) { return iso; } }
		async function loadDevices() {
			if (!devicesEl) return;
			try {
				var r = await fetch('/api/biometric/devices', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
					credentials: 'same-origin',
					body: JSON.stringify({ biometric_token: await myBiometricToken() })
				});
				if (!r.ok) return;
				var list = (await r.json()).devices || [];
				devicesEl.innerHTML = '';
				if (!list.length) return;
				var h = document.createElement('div');
				h.style.fontWeight = '600';
				h.textContent = @json(__('profile.face_devices_title'));
				devicesEl.appendChild(h);
				list.sort(function (x, y) { return (y.current ? 1 : 0) - (x.current ? 1 : 0); });
				var tpl = function (id) { var t = document.getElementById(id); return t ? t.content.cloneNode(true) : document.createDocumentFragment(); };
				list.forEach(function (d) {
					var row = document.createElement('div'); row.className = 'bio-dev';
					var ico = document.createElement('div'); ico.className = 'bio-dev-ico'; ico.appendChild(tpl('bio-ico-phone'));
					var main = document.createElement('div'); main.className = 'bio-dev-main';
					var name = document.createElement('div'); name.className = 'bio-dev-name';
					name.textContent = (d.label && d.label !== 'Other') ? d.label : @json(__('profile.face_device_other'));
					if (d.current) { var cur = document.createElement('span'); cur.className = 'bio-dev-cur'; cur.textContent = @json(__('profile.face_device_current')); name.appendChild(cur); }
					var meta = document.createElement('div'); meta.className = 'bio-dev-meta';
					meta.textContent = d.last_used_at ? @json(__('profile.face_device_last')) + ' ' + fmtDate(d.last_used_at) : @json(__('profile.face_device_never_used'));
					main.appendChild(name); main.appendChild(meta);
					var b = document.createElement('button');
					b.type = 'button'; b.className = 'bio-dev-del';
					b.title = @json(__('profile.face_device_remove')); b.setAttribute('aria-label', @json(__('profile.face_device_remove')));
					b.appendChild(tpl('bio-ico-del'));
					b.addEventListener('click', async function () {
						b.disabled = true;
						try {
							await fetch('/api/biometric/devices/' + d.id, { method: 'DELETE', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() }, credentials: 'same-origin' });
							if (d.current) { await NativeBiometric.deleteCredentials({ server: 'volleyplay.club' }); }
							await refreshStatus();
						} catch (e) { b.disabled = false; }
					});
					row.appendChild(ico); row.appendChild(main); row.appendChild(b);
					devicesEl.appendChild(row);
				});
			} catch (e) { /* список — вспомогательный */ }
		}

		if (disableBtn) {
			disableBtn.addEventListener('click', async function() {
				disableBtn.disabled = true;
				try {
					var myToken = '';
					try { var c = await NativeBiometric.getCredentials({ server: 'volleyplay.club' }); myToken = (c && c.password) || ''; } catch (e) { /* нет credentials */ }
					await fetch('/api/biometric/revoke', {
						method: 'DELETE',
						headers: {
							'Content-Type': 'application/json',
							'Accept': 'application/json',
							'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content
						},
						credentials: 'same-origin',
						body: JSON.stringify({ biometric_token: myToken })
					});
					await NativeBiometric.deleteCredentials({ server: 'volleyplay.club' });
					await refreshStatus();
				} catch (e) {
					alert(@json(__('profile.face_disable_error')));
				} finally {
					disableBtn.disabled = false;
				}
			});
		}

		if (enableBtn) {
			enableBtn.addEventListener('click', async function() {
				enableBtn.disabled = true;
				try {
					var avail = await NativeBiometric.isAvailable();
					if (!avail.isAvailable) { alert(@json(__('profile.face_unavailable_alert'))); return; }

					var token = crypto.randomUUID();
					var resp = await fetch('/api/biometric/register', {
						method: 'POST',
						headers: {
							'Content-Type': 'application/json',
							'Accept': 'application/json',
							'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content
						},
						credentials: 'same-origin',
						body: JSON.stringify({ biometric_token: token })
					});

					if (resp.ok) {
						await NativeBiometric.setCredentials({
							username: 'volleyplay_user',
							password: token,
							server: 'volleyplay.club'
						});
						await refreshStatus();
					}
				} catch (e) {
					alert(@json(__('profile.face_enable_error')));
				} finally {
					enableBtn.disabled = false;
				}
			});
		}

		refreshStatus();
	})();
	</script>
</x-voll-layout>