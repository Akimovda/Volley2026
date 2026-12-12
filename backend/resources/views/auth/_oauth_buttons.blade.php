{{-- resources/views/auth/_oauth_buttons.blade.php --}}
{{-- Общий блок кнопок OAuth. Раньше был продублирован в login.blade.php и
     components/voll-layout.blade.php (попап шапки) — теперь единая точка,
     оба места подключают этот партиал. Принимает $returnUrl (по умолчанию —
     текущий URL); $isRussianIp приходит из общего view-composer (AppServiceProvider). --}}
@php
    $returnUrl = $returnUrl ?? url()->full();
    $ua = request()->userAgent() ?? '';
    $isAndroidUa = str_contains($ua, 'Android');
    $isNativeApp = preg_match('/VolleyPlayApp|SVSVolleyApp/', $ua) === 1;
    $isAppleUa   = str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') || str_contains($ua, 'Macintosh');
@endphp
<div class="social-auth{{ !$isRussianIp ? ' social-auth--foreign' : '' }}">
    @if(!$isRussianIp || config('services.apple.show_in_ru'))
    @unless($isAndroidUa)
    <!-- Кнопка Apple (обязательно первой по требованию Apple) -->
    <a href="{{ route('auth.apple.redirect', ['return' => $returnUrl]) }}" class="auth-btn auth-btn-apple">
        <span class="auth-icon-circle">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                <path d="M17.05 20.28c-.98.95-2.05.88-3.08.4-1.09-.5-2.08-.48-3.24 0-1.44.62-2.2.44-3.06-.4C2.79 15.25 3.51 7.59 9.05 7.31c1.35.07 2.29.74 3.08.8 1.18-.24 2.31-.93 3.57-.84 1.51.12 2.65.72 3.4 1.8-3.12 1.87-2.38 5.98.48 7.13-.57 1.5-1.31 2.99-2.54 4.09zM12.03 7.25c-.15-2.23 1.66-4.07 3.74-4.25.29 2.58-2.34 4.5-3.74 4.25z"/>
            </svg>
        </span>
        <span class="auth-text">{{ __('ui.auth_apple') }}</span>
    </a>
    @endunless
    @endif

    <!-- Кнопка VK -->
    <a href="{{ route('auth.vk.redirect', ['return' => $returnUrl]) }}" data-href="{{ route('auth.vk.redirect', ['return' => $returnUrl]) }}" class="auth-btn auth-btn-vk">
        <span class="auth-icon-circle">
            <span class="icon-vk"></span>
        </span>
        <span class="auth-text">{{ __('ui.auth_vk') }}</span>
    </a>

    <!-- Кнопка Яндекс -->
    <a href="{{ route('auth.yandex.redirect', ['return' => $returnUrl]) }}" data-href="{{ route('auth.yandex.redirect', ['return' => $returnUrl]) }}" class="auth-btn auth-btn-yandex">
        <span class="auth-icon-circle">
            <span class="icon-yandex"></span>
        </span>
        <span class="auth-text">{{ __('ui.auth_yandex') }}</span>
    </a>

    <!-- Кнопка MAX: вход через бота (без OAuth), страница внутри приложения/браузера -->
    <a href="{{ route('auth.max.page', ['return' => $returnUrl]) }}" class="auth-btn auth-btn-max">
        <span class="auth-icon-circle">
            <img src="/assets/img/max-icon.svg" alt="" width="40" height="40" class="auth-icon-img">
        </span>
        <span class="auth-text">{{ __('ui.auth_max') }}</span>
    </a>

    @if(!$isRussianIp)
    <a href="{{ route('auth.telegram.redirect', ['return' => $returnUrl]) }}" data-href="{{ route('auth.telegram.redirect', ['return' => $returnUrl]) }}" class="auth-btn auth-btn-telegram">
        <span class="auth-icon-circle">
            <span class="icon-tg"></span>
        </span>
        <span class="auth-text">{{ __('ui.auth_telegram') }}</span>
    </a>
    @endif

    @if(!$isRussianIp)
    @unless($isAppleUa)
    <!-- Кнопка Google (Android + desktop, не Apple) -->
    <a href="{{ route('auth.google.redirect', ['return' => $returnUrl]) }}" class="auth-btn auth-btn-google">
        <span class="auth-icon-circle">
            <img src="/assets/img/google-icon.svg" alt="" width="40" height="40" class="auth-icon-img">
        </span>
        <span class="auth-text">{{ __('ui.auth_google') }}</span>
    </a>
    @endunless
    @endif

    @if($isNativeApp && config('auth.review_login_link'))
    {{-- Вход по email/паролю — только в приложении и за флагом REVIEW_LOGIN_LINK (App Review). --}}
    <a href="{{ route('auth.review.show') }}" class="auth-email-link" style="display:block;text-align:center;margin-top:12px;font-size:.9rem;opacity:.75;">{{ __('auth.login_by_email') }}</a>
    @endif
</div>
