<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Куда вести пользователя после входа — одно правило для всех способов (пароль, VK, Яндекс, Google, Apple, Telegram, MAX, TMA, биометрия).
 *
 * Порядок: явный адрес возврата (?return=) → intended (его кладёт Authenticate, когда гостя не пустили на страницу) → адрес по умолчанию.
 * Адрес по умолчанию — /events; с флагом config('auth.login_default_profile') (env LOGIN_DEFAULT_TO_PROFILE) — /profile (дашборд).
 * Новых игроков с незаполненной анкетой каждый способ по-прежнему ведёт на /profile/complete — это решает сам контроллер.
 * Пропускаются только наши адреса (относительные пути или наш хост), не служебные: /login, /logout, /auth/*, /api/* и т.п.
 */
class LoginRedirect
{
    /** Служебные пути, куда после входа возвращать нельзя (петли, callback-и, JSON-эндпоинты). */
    private const BLOCKED = '#^/(login|logout|register|forgot-password|reset-password|two-factor-challenge|user/confirm-password|email/verify|oauth|auth|api|broadcasting|sanctum|lang)(/|$)#i';

    /**
     * Общие страницы — НЕ адрес возврата после входа (лента, главная, справочные): вход оттуда ведёт на адрес по умолчанию.
     * Возврат — только на конкретные страницы: мероприятие, запись/действие, закрытая страница (intended).
     */
    private const GENERAL = '#^/(events|about|help|rules)?/?$#';

    public static function defaultUrl(): string
    {
        return url(config('auth.login_default_profile') ? '/profile' : '/events');
    }

    /** Безопасный абсолютный адрес нашего сайта или null, если адрес пустой, чужой или служебный. */
    public static function sanitize(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $url)) {
            return null;
        }

        if ($url[0] === '/') {
            if (str_starts_with($url, '//')) {
                return null; // протокол-относительный адрес чужого хоста
            }
            $parts = parse_url($url);
        } else {
            $parts = parse_url($url);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = strtolower((string) ($parts['host'] ?? ''));
            if (!in_array($scheme, ['http', 'https'], true) || $host === '' || !empty($parts['user']) || !empty($parts['pass'])) {
                return null;
            }
            $own = array_filter([
                strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
                strtolower((string) request()->getHost()),
            ]);
            if (!in_array($host, $own, true)) {
                return null;
            }
        }

        if ($parts === false) {
            return null;
        }
        $path = (string) ($parts['path'] ?? '/');
        if ($path === '' || $path[0] !== '/' || preg_match(self::BLOCKED, $path) || preg_match(self::GENERAL, $path)) {
            return null;
        }

        return url($path . (isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : ''));
    }

    /** Предыдущая страница как адрес возврата: корень сайта («referer» не пришёл — Laravel подставляет «/») адресом возврата не считаем. */
    public static function sanitizeReferrer(?string $url): ?string
    {
        $safe = self::sanitize($url);

        return ($safe === null || rtrim((string) parse_url($safe, PHP_URL_PATH), '/') === '') ? null : $safe;
    }

    /** Адрес возврата или адрес по умолчанию. */
    public static function resolve(?string $candidate): string
    {
        return self::sanitize($candidate) ?? self::defaultUrl();
    }

    /** intended из сессии (его кладёт Authenticate) без удаления. */
    public static function peekIntended(Request $request): ?string
    {
        return self::sanitize((string) $request->session()->get('url.intended', ''));
    }

    /** Куда вести сразу после входа: явный адрес → intended (забирается из сессии) → по умолчанию. */
    public static function afterLogin(Request $request, ?string $explicit = null): string
    {
        $intended = $request->hasSession() ? $request->session()->pull('url.intended') : null;

        return self::sanitize($explicit) ?? self::sanitize((string) $intended) ?? self::defaultUrl();
    }
}
