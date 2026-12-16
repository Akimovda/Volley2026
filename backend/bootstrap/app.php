<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            \Illuminate\Support\Facades\Route::group([], base_path('routes/broadcast.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->validateCsrfTokens(except: [
            'yookassa/webhook',
            'payments/yoomoney/webhook',
            'api/widget/rental-timeline/book',
            'auth/biometric-login',
            'auth/apple/callback',
            'auth/apple/native-callback',
        ]);
        $middleware->alias([
            'user.restricted'     => \App\Http\Middleware\EnsureUserNotRestricted::class,
            'track.view'          => \App\Http\Middleware\TrackPageView::class,
            'profile.completed'   => \App\Http\Middleware\EnsureProfileCompleted::class,
            'block.impersonation' => \App\Http\Middleware\BlockInImpersonation::class,
            'no-store-html'       => \App\Http\Middleware\NoStoreHtml::class,
            'abilities'           => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            'organizer.pro'       => \App\Http\Middleware\EnsureOrganizerPro::class,
            'broadcast.link'      => \App\Http\Middleware\BroadcastLinkAccess::class,
            'scorer.link'         => \App\Http\Middleware\ScorerLinkAccess::class,
            'location.manage'     => \App\Http\Middleware\EnsureCanManageLocation::class,
        ]);
        $middleware->append(\App\Http\Middleware\DetectBrand::class);
        $middleware->prependToGroup('web', \App\Http\Middleware\SkipSessionForBots::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\SetLocale::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\EnsureProfileCompleted::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\BrandOrganizerAccess::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\SavePushToken::class);
        $middleware->prependToGroup('api', \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class);
        // GlitchTip/Sentry — user.id в scope. Раньше был global (append()) — выполнялся
        // ДО StartSession группы 'web', поэтому $request->user() был всегда null (см.
        // CLAUDE.md). appendToGroup('web', ...) — после StartSession, $request->user()
        // уже резолвится из сессии (SessionGuard не требует отдельного auth-миддлвара).
        $middleware->appendToGroup('web', \App\Http\Middleware\SentryUserContext::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // 405 Method Not Allowed -> 404 (чтобы не палить внутренние роуты)
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException $e, \Illuminate\Http\Request $request) {
            abort(404);
        });

        // Понятные тексты вместо технических английских в JSON-ответах сайта (AJAX из браузера/WebView).
        // /api/* не трогаем — приложения могут разбирать ответы. Переводы — lang/ru.json (ключи = исходные английские фразы).
        $humanJson = function (\Illuminate\Http\Request $request): bool {
            return $request->expectsJson() && !$request->is('api/*');
        };
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, \Illuminate\Http\Request $request) use ($humanJson) {
            if ($humanJson($request)) return response()->json(['message' => __('Unauthenticated.')], 401);
        });
        // TokenMismatch/Authorization фреймворк превращает в HttpException (419/403) ДО наших обработчиков — ловим по коду и тексту
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e, \Illuminate\Http\Request $request) use ($humanJson) {
            if (!$humanJson($request)) return null;
            $map = [419 => 'CSRF token mismatch.', 403 => 'This action is unauthorized.'];
            $code = $e->getStatusCode();
            if (isset($map[$code]) && $e->getMessage() === $map[$code]) return response()->json(['message' => __($map[$code])], $code);
            return null;
        });
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, \Illuminate\Http\Request $request) use ($humanJson) {
            if ($humanJson($request)) return response()->json(['message' => __('Too Many Attempts.')], 429, $e->getHeaders());
        });

        // GlitchTip/Sentry: «ожидаемые» исключения не репортим. Формально уже входят
        // в $internalDontReport самого Laravel (Handler.php) — дублируем явно, чтобы
        // не зависеть от недокументированного дефолта фреймворка.
        $exceptions->dontReport([
            \Illuminate\Auth\AuthenticationException::class,
            \Illuminate\Validation\ValidationException::class,
            \Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class,
        ]);

        \Sentry\Laravel\Integration::handles($exceptions);
    })
    ->create();