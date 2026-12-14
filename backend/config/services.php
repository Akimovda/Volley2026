<?php

return [
    'openweather' => [
        'key' => env('OPENWEATHER_API_KEY'),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'bind' => [
        'secret' => env('BIND_WEBHOOK_SECRET'),
    ],

    // Heartbeat-пинги в Uptime Kuma (push-мониторы). Пустое значение = пинг
    // молча не отправляется (см. вызывающий код) — на dev URL-ы не задаются.
    'kuma' => [
        'scheduler' => env('KUMA_PUSH_SCHEDULER'),
        'queue' => env('KUMA_PUSH_QUEUE'),
        'retry_failed' => env('KUMA_PUSH_RETRY_FAILED'),
        'expand_recurring' => env('KUMA_PUSH_EXPAND_RECURRING'),
        // метрики сервера (ops:report-metrics)
        'disk' => env('KUMA_PUSH_DISK'),
        'memory' => env('KUMA_PUSH_MEMORY'),
        'load' => env('KUMA_PUSH_LOAD'),
        'queue_backlog' => env('KUMA_PUSH_QUEUE_BACKLOG'),
        'wal' => env('KUMA_PUSH_WAL'),
        // исходы входа через провайдеров (auth_login_events)
        'auth' => env('KUMA_PUSH_AUTH'),
    ],

    'vk' => [
        'token'           => env('VK_TOKEN'),
        'version'         => env('VK_API_VERSION', '5.199'),
        'bot_link'        => env('VK_BOT_LINK'),
        'bot_api_url'     => env('VK_BOT_API_URL'),
        'community_token' => env('VK_COMMUNITY_TOKEN'),
        'community_group' => env('VK_COMMUNITY_GROUP_ID'),
        'community_v'     => env('VK_COMMUNITY_API_VERSION', '5.199'),
    ],

    'max' => [
        'bot_api_url'  => env('MAX_BOT_API_URL'),
        'bot_link'     => env('MAX_BOT_LINK'),
        // Ник бота для поиска в MAX (в инструкциях показываем его, а не техническое имя из ссылки)
        'bot_nick'     => env('MAX_BOT_NICK', '@VolleyEvents'),
        'bot_id'       => env('MAX_BOT_ID'),
        'bot_token'    => env('MAX_BOT_TOKEN'),
        // Прямые вызовы MAX API (персональные боты) — миграция platform-api.max.ru →
        // platform-api2.max.ru до 2026-07-19. Дефолт — старый хост (безопасный fallback,
        // если .env не переопределён); переключение через MAX_API_BASE_URL в .env.
        'api_base_url' => env('MAX_API_BASE_URL', 'https://platform-api.max.ru'),
    ],

    'telegram' => [
        // Базовый адрес Bot API; при блокировке пути до api.telegram.org — адрес релея (см. docs/server-ops.md)
        'api_base' => env('TELEGRAM_API_BASE', 'https://api.telegram.org'),
        'bot_token'          => env('TELEGRAM_BOT_TOKEN'),
        'bot_username'       => env('TELEGRAM_BOT_USERNAME'),
        'admin_chat_id'      => env('TELEGRAM_ADMIN_CHAT_ID'),
        'oidc_client_id'     => env('TELEGRAM_OIDC_CLIENT_ID'),
        'oidc_client_secret' => env('TELEGRAM_OIDC_CLIENT_SECRET'),
        // Вход через Telegram (OIDC): обмен кода на токен и JWKS идут с сервера. Если сервер не достаёт до oauth.telegram.org —
        // true: ходим через релей (TELEGRAM_API_BASE + /oauth/token и /oauth/.well-known/jwks.json, маршруты есть в воркере tg-relay)
        'oidc_via_relay'     => (bool) env('TELEGRAM_OIDC_VIA_RELAY', false),
    ],

    'vk_wall' => [
        'client_id'     => env('VK_WALL_APP_ID'),
        'client_secret' => env('VK_WALL_APP_SECRET'),
        'redirect'      => env('VK_WALL_REDIRECT_URI'),
    ],

    'vkid' => [
        'client_id'      => env('VKID_CLIENT_ID'),
        'client_secret'  => env('VKID_CLIENT_SECRET'),
        'redirect'       => env('VKID_REDIRECT_URI'),
        'admin_token'    => env('VK_ADMIN_TOKEN'),
        'admin_peer_id'  => env('VK_ADMIN_PEER_ID'),
    ],

    'yandex_maps' => [
        'key' => env('YANDEX_MAPS_API_KEY'),
    ],

    'yandex' => [
        'client_id'     => env('YANDEX_CLIENT_ID'),
        'client_secret' => env('YANDEX_CLIENT_SECRET'),
        'redirect'      => env('YANDEX_REDIRECT_URI'),
    ],

    'apple' => [
        // Показывать кнопку Apple и для российских IP (по умолчанию скрыта) — на время тестов.
        'show_in_ru'  => (bool) env('APPLE_SHOW_IN_RU', false),
        'client_id'   => env('APPLE_CLIENT_ID'),
        // Допустимые aud нативных/web токенов: Services ID, bundle ID приложений (в т.ч. white-label).
        // Дополнительные — через APPLE_ALLOWED_AUDIENCES (через запятую).
        'allowed_audiences' => array_values(array_unique(array_filter(array_map('trim', array_merge(
            [env('APPLE_CLIENT_ID'), env('APN_BUNDLE_ID')],
            explode(',', (string) env('APPLE_ALLOWED_AUDIENCES', ''))
        ))))),
        'client_secret' => null,
        'team_id'     => env('APPLE_TEAM_ID'),
        'key_id'      => env('APPLE_KEY_ID'),
        'private_key' => base_path(env('APPLE_PRIVATE_KEY_PATH', '')),
        'redirect'    => env('APP_URL') . '/auth/apple/callback',
    ],

    'google' => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect'      => env('APP_URL') . '/auth/google/callback',
    ],
];
