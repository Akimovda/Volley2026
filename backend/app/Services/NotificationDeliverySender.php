<?php

namespace App\Services;

use App\Support\NotifLinks;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class NotificationDeliverySender
{
    /**
     * @param bool $isRetry true — вызов из notifications:retry-failed (инкрементит attempts).
     *                      false — исходная попытка из SendNotificationDeliveryJob
     *                      (attempts не трогаем — это ещё не "повтор").
     */
    public function sendById(int $deliveryId, bool $isRetry = false): void
    {
        $delivery = DB::table('notification_deliveries')
            ->where('id', $deliveryId)
            ->first();

        if (!$delivery) {
            return;
        }

        if (!in_array((string) $delivery->status, ['pending', 'failed'], true)) {
            return;
        }

        $payload = $this->decodePayload($delivery->payload);
        $user = User::query()->find((int) $delivery->user_id);

        if (!$user) {
            // find() выше уже исключает soft-deleted через SoftDeletingScope — если не нашли,
            // проверяем withTrashed(), чтобы отличить «удалён/смёржен» (не будет найден никогда,
            // ретраить бессмысленно) от «действительно нет такой строки» (по идее не должно
            // случаться, но на всякий случай оставляем старое поведение markFailed).
            $trashed = User::withTrashed()->find((int) $delivery->user_id);

            if ($trashed && ($trashed->trashed() || $trashed->merged_into_user_id !== null)) {
                $this->markSkipped($deliveryId, 'recipient deleted');
                return;
            }

            $this->markFailed($deliveryId, 'Пользователь не найден.', $isRetry);
            return;
        }

        try {
            $channel = (string) $delivery->channel;

            // Массовые рассылки о новых мероприятиях: один чат мессенджера — одно сообщение по событию
            // (чат могут быть привязан к нескольким аккаунтам — иначе человек получает «Новый кемп» дважды)
            if ($this->isDuplicateChatDelivery($delivery, $user)) {
                $this->markSkipped($deliveryId, 'duplicate chat: уже отправлено в этот чат другому аккаунту');
                return;
            }

            if ($channel === 'in_app') {
                $this->markSent($deliveryId);
                return;
            }

            if ($channel === 'telegram') {
                $this->sendTelegram($user, $payload);
                $this->markSent($deliveryId);
                return;
            }

            if ($channel === 'vk') {
                $this->sendVk($user, $payload);
                $this->markSent($deliveryId);
                return;
            }

            if ($channel === 'max') {
                $this->sendMax($user, $payload);
                $this->markSent($deliveryId);
                return;
            }

            if ($channel === 'push') {
                $this->sendPush($user, $payload);
                $this->markSent($deliveryId);
                return;
            }

            if ($channel === 'group') {
                $this->sendGroup($user, $payload);
                $this->markSent($deliveryId);
                return;
            }

            $this->markFailed($deliveryId, 'Неизвестный канал доставки.', $isRetry);
        } catch (\Throwable $e) {
            $this->markFailed($deliveryId, $e->getMessage(), $isRetry);
        }
    }

    /**
     * Уведомление организатору в выбранный им канал/группу (Telegram — с темой форума, MAX — чат).
     * Канал выбирается в профиле (users.registration_notify_channel_id); если он пропал — это сбой доставки.
     */
    private function sendGroup(User $user, array $payload): void
    {
        $channel = app(\App\Services\UserNotificationService::class)->registrationChannelFor($user);
        if (!$channel) {
            throw new \RuntimeException('Канал для уведомлений о записях не выбран или не подтверждён.');
        }

        if ($channel->platform === 'telegram') {
            // своя тема для уведомлений о записях (профиль); не задана — тема канала, как у анонсов; 1 = главная тема группы
            $custom = $user->registration_notify_thread_id;
            $thread = \App\Support\TelegramTopic::normalize($custom !== null ? $custom : (($channel->meta ?? [])['message_thread_id'] ?? null));
            $this->sendTelegram($user, $payload, (string) $channel->chat_id, $thread, $channel->resolveToken());
            return;
        }

        if ($channel->platform === 'max') {
            // бот канала: персональный бот организатора (Организатор Pro), иначе системный — как у анонсов
            $this->sendMax($user, $payload, (string) $channel->chat_id, $channel->resolveToken());
            return;
        }

        throw new \RuntimeException('Платформа канала не поддерживается: ' . $channel->platform);
    }

    /** Типы массовых рассылок, где в один и тот же чат нельзя слать дубль по одному событию. */
    private const DEDUPE_BY_CHAT_TYPES = ['new_event_broadcast', 'new_event_in_city'];

    /**
     * true — в тот же чат этого мессенджера уже ушла доставка того же типа по тому же событию (от другого аккаунта).
     * Чат берём из профиля получателя: telegram_notify_chat_id / max_chat_id / vk_notify_user_id.
     */
    private function isDuplicateChatDelivery(object $delivery, User $user): bool
    {
        $channel = (string) $delivery->channel;
        $type    = (string) $delivery->type;
        $column  = match ($channel) {
            'telegram' => 'telegram_notify_chat_id',
            'max'      => 'max_chat_id',
            'vk'       => 'vk_notify_user_id',
            default    => null,
        };
        if ($column === null || !in_array($type, self::DEDUPE_BY_CHAT_TYPES, true) || empty($delivery->event_id)) {
            return false;
        }
        $chat = trim((string) ($user->{$column} ?? ''));
        if ($chat === '') {
            return false;
        }

        return DB::table('notification_deliveries as d')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->where('d.event_id', (int) $delivery->event_id)
            ->where('d.type', $type)
            ->where('d.channel', $channel)
            ->where('d.status', 'sent')
            ->where('d.id', '<>', (int) $delivery->id)
            ->where('d.user_id', '<>', (int) $user->id)
            ->where('u.' . $column, $chat)
            ->exists();
    }

    private function sendPush(User $user, array $payload): void
    {
        $service = app(\App\Services\PushNotificationService::class);
        $result = $service->send(
            userId: (int) $user->id,
            title:  (string) ($payload['push_title'] ?? $payload['title'] ?? 'Уведомление'),
            body:   $this->cleanBodyForPush(NotifLinks::strip((string) ($payload['push_body'] ?? $payload['body'] ?? ''))),
            data:   array_filter([
                'type'          => $payload['template_code'] ?? null,
                'event_id'      => $payload['event_id'] ?? null,
                'occurrence_id' => $payload['occurrence_id'] ?? null,
                'button_url'    => $payload['button_url'] ?? null,
                // Картинка push — только у рассылок: Android (notification.image) и iOS (читает Notification Service Extension в будущей сборке)
                'image_url'     => $this->pushImageUrl($payload),
            ], fn ($v) => $v !== null)
        );

        // Ни одно устройство не приняло push из-за ошибки (не из-за устаревшего токена) —
        // это сбой доставки, а не «sent»: пусть сработает ретрай notifications:retry-failed.
        if (($result['sent'] ?? 0) === 0 && ($result['failed'] ?? 0) > 0) {
            throw new \RuntimeException('Push не доставлен: ошибка на ' . $result['failed'] . ' устр.');
        }
    }

    /** Картинка для push: только рассылки организатора/админа, только https. */
    private function pushImageUrl(array $payload): ?string
    {
        if (!in_array((string) ($payload['template_code'] ?? ''), ['organizer_broadcast', 'admin_broadcast', 'admin_broadcast_test'], true)) {
            return null;
        }
        $url = (string) ($payload['image_url'] ?? '');

        return preg_match('~^https://~i', $url) ? $url : null;
    }

    private function cleanBodyForPush(string $body): string
    {
        if ($body === '') return '';
        $lines = explode("\n", $body);
        $lines = array_filter($lines, function (string $line): bool {
            $line = trim($line);
            if ($line === '') return false;
            if (str_contains($line, 'http://') || str_contains($line, 'https://')) return false;
            if (str_contains($line, 'Открыть мероприятие')) return false;
            if (str_contains($line, 'Смотрите и делитесь')) return false;
            if (str_contains($line, 'Подробности')) return false;
            if (preg_match('/^[^:]{1,25}:\s*$/u', $line)) return false;
            return true;
        });
        return trim(implode("\n", $lines));
    }

    private function sendTelegram(User $user, array $payload, ?string $chatIdOverride = null, ?int $threadId = null, ?string $tokenOverride = null): void
    {
        // telegram_notify_chat_id — реальный chat_id личного диалога с ботом, появляется
        // только после /start notify_<token>. telegram_id (OAuth-логин) НЕ годится как
        // chat_id — Telegram не разрешает боту первым писать пользователю, который
        // никогда не открывал с ним чат: "chat not found"/"bot can't initiate conversation".
        $chatId = $chatIdOverride ?? (string) $user->telegram_notify_chat_id;
        if ($chatId === '') {
            throw new \RuntimeException('У пользователя не подключены Telegram-уведомления (telegram_notify_chat_id пуст).');
        }

        $token = $tokenOverride ?: (string) config('services.telegram.bot_token');
        if ($token === '') {
            throw new \RuntimeException('Не настроен services.telegram.bot_token.');
        }

        $rich = $this->buildRichPayload($payload);
        // Используем форматированный текст (без URL в теле — он идёт кнопкой)
        $parseMode = $this->telegramParseMode($rich['format']);
        $hasLinks  = $rich['format'] === 'plain' && NotifLinks::has($payload['body'] ?? null);
        if ($hasLinks) {
            // ссылки в тексте → HTML <a href> (весь остальной текст экранируется)
            $text      = NotifLinks::toHtml($this->buildFormattedText($payload, true), null, true); // ссылки жирным
            $parseMode = 'HTML';
        } else {
            $text = $this->buildFormattedText($payload);
        }

        $replyMarkup = null;
        if ($rich['button_url'] !== '') {
            $replyMarkup = [
                'inline_keyboard' => $this->urlButtonRows(
                    $rich['button_text'] !== '' ? $rich['button_text'] : 'Подробнее',
                    $rich['button_url'],
                    $payload,
                    'telegram'
                ),
            ];
        }

        if ($rich['image_url'] !== '') {
            // Подпись к фото в Telegram — не больше 1024 символов. Длинный текст (рассылки) шлём ОДНИМ сообщением:
            // картинка — превью ссылки над текстом (крупно), под ней весь текст и кнопка (лимит текста 4096).
            // Если Telegram превью не принял — запасной вариант: фото, затем текст отдельным сообщением.
            if (mb_strlen($text) > 1024) {
                $one = $this->postTelegram($token, 'sendMessage', array_filter([
                    'chat_id'             => $chatId,
                    'message_thread_id'   => $threadId,
                    'text'                => $text,
                    'parse_mode'          => $parseMode,
                    'link_preview_options' => json_encode([
                        'url' => $rich['image_url'], 'show_above_text' => true, 'prefer_large_media' => true,
                    ], JSON_UNESCAPED_SLASHES),
                    'reply_markup'        => $replyMarkup ? json_encode($replyMarkup, JSON_UNESCAPED_UNICODE) : null,
                ], fn ($v) => $v !== null));
                if ($one->ok() && ($one->json()['ok'] ?? false)) {
                    return;
                }
                \Illuminate\Support\Facades\Log::warning('NotificationDeliverySender: превью картинки над текстом в Telegram не принято, фото и текст идут отдельно', ['response' => substr($one->body(), 0, 300)]);

                $photo = $this->postTelegram($token, 'sendPhoto', array_filter([
                    'chat_id'           => $chatId,
                    'message_thread_id' => $threadId,
                    'photo'             => $rich['image_url'],
                ], fn ($v) => $v !== null));
                if (!$photo->ok() || !($photo->json()['ok'] ?? false)) {
                    throw new \RuntimeException('Telegram sendPhoto HTTP ' . $photo->status() . ': ' . $photo->body());
                }
                $image = '';
            } else {
                $image = $rich['image_url'];
            }
        } else {
            $image = '';
        }

        if ($image !== '') {
            $resp = $this->postTelegram($token, 'sendPhoto',
                array_filter([
                    'chat_id'      => $chatId,
                    'message_thread_id' => $threadId,
                    'photo'        => $rich['image_url'],
                    'caption'      => $text,
                    'parse_mode'   => $parseMode,
                    'reply_markup' => $replyMarkup ? json_encode($replyMarkup, JSON_UNESCAPED_UNICODE) : null,
                ], fn ($v) => $v !== null)
            );

            if (!$resp->ok()) {
                throw new \RuntimeException('Telegram sendPhoto HTTP ' . $resp->status() . ': ' . $resp->body());
            }

            $json = $resp->json();
            if (!is_array($json) || !($json['ok'] ?? false)) {
                throw new \RuntimeException('Telegram sendPhoto API error: ' . $resp->body());
            }

            return;
        }

        $resp = $this->postTelegram($token, 'sendMessage',
            array_filter([
                'chat_id'                  => $chatId,
                'message_thread_id'        => $threadId,
                'text'                     => $text,
                'parse_mode'               => $parseMode,
                'disable_web_page_preview' => $hasLinks,
                'reply_markup'             => $replyMarkup ? json_encode($replyMarkup, JSON_UNESCAPED_UNICODE) : null,
            ], fn ($v) => $v !== null)
        );

        if (!$resp->ok()) {
            throw new \RuntimeException('Telegram sendMessage HTTP ' . $resp->status() . ': ' . $resp->body());
        }

        $json = $resp->json();
        if (!is_array($json) || !($json['ok'] ?? false)) {
            throw new \RuntimeException('Telegram sendMessage API error: ' . $resp->body());
        }
    }

    /**
     * POST в Bot API с запасным вариантом для неверной темы: «message thread not found» / TOPIC_ID_INVALID / тема закрыта —
     * повторяем БЕЗ темы (в главную тему группы), чтобы уведомление не пропало.
     */
    private function postTelegram(string $token, string $method, array $params): \Illuminate\Http\Client\Response
    {
        $url  = \App\Services\TelegramApi::url($token, $method);
        $resp = \App\Services\TelegramApi::http(20)->post($url, $params);

        if ($resp->status() === 400 && !empty($params['message_thread_id'])) {
            $desc = strtolower((string) data_get($resp->json(), 'description', ''));
            if (str_contains($desc, 'thread not found') || str_contains($desc, 'topic_id_invalid') || str_contains($desc, 'topic_closed') || str_contains($desc, 'topic closed')) {
                \Illuminate\Support\Facades\Log::warning('NotificationDeliverySender: тема Telegram недоступна, отправляем без темы', [
                    'thread' => $params['message_thread_id'], 'error' => $desc,
                ]);
                unset($params['message_thread_id']);
                $resp = \App\Services\TelegramApi::http(20)->post($url, $params);
            }
        }

        return $resp;
    }

    private function sendVk(User $user, array $payload): void
    {
        $vkUserId = trim((string) ($user->vk_notify_user_id ?? ''));
        if ($vkUserId === '') {
            throw new \RuntimeException('У пользователя не привязан VK-бот (vk_notify_user_id пуст).');
        }

        $token = (string) config('services.vk.community_token');
        if ($token === '') {
            throw new \RuntimeException('Не настроен VK_COMMUNITY_TOKEN.');
        }

        $rich       = $this->buildRichPayload($payload);
        // VK не умеет гиперссылки в тексте: название остаётся текстом, ссылка — короткой строкой под ним
        $text       = NotifLinks::toVk($this->buildFormattedText($payload, true));
        $buttonUrl  = $rich['button_url'];
        $buttonText = $rich['button_text'] !== '' ? $rich['button_text'] : ($buttonUrl !== '' ? 'Подробнее' : '');

        $params = [
            'peer_id'      => (int) $vkUserId,
            'message'      => $text,
            'random_id'    => random_int(1, PHP_INT_MAX),
            'access_token' => $token,
            'v'            => config('services.vk.community_v', '5.199'),
        ];

        if ($buttonUrl !== '' && $buttonText !== '') {
            $params['keyboard'] = json_encode([
                'inline'  => true,
                'buttons' => $this->urlButtonRows($buttonText, $buttonUrl, $payload, 'vk'),
            ], JSON_UNESCAPED_UNICODE);
        }

        // Картинка (рассылки): загружаем фото на сервер сообщений VK и прикладываем; при любом сбое — шлём текст без неё
        if ($rich['image_url'] !== '' && ($photo = $this->vkUploadMessagePhoto($token, (int) $vkUserId, $rich['image_url'])) !== null) {
            $params['attachment'] = $photo;
        }

        $resp = Http::timeout(10)
            ->asForm()
            ->post('https://api.vk.com/method/messages.send', $params);

        $json = $resp->json();
        if (!empty($json['error'])) {
            throw new \RuntimeException('VK API error: ' . json_encode($json['error'], JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * Фото для личного сообщения сообщества VK: photos.getMessagesUploadServer → загрузка файла → photos.saveMessagesPhoto.
     * Возвращает строку вложения «photo{owner}_{id}_{access_key}» или null (нет прав у токена, сбой сети, нет файла).
     */
    private function vkUploadMessagePhoto(string $token, int $peerId, string $imageUrl): ?string
    {
        $v = config('services.vk.community_v', '5.199');
        try {
            $file = Http::timeout(30)->get($imageUrl);
            if (!$file->ok() || $file->body() === '') {
                throw new \RuntimeException('download HTTP ' . $file->status());
            }
            $srv = Http::timeout(15)->asForm()->post('https://api.vk.com/method/photos.getMessagesUploadServer', [
                'peer_id' => $peerId, 'access_token' => $token, 'v' => $v,
            ])->json();
            $uploadUrl = (string) data_get($srv, 'response.upload_url', '');
            if ($uploadUrl === '') {
                throw new \RuntimeException('upload server: ' . json_encode($srv['error'] ?? $srv, JSON_UNESCAPED_UNICODE));
            }
            $up = Http::timeout(30)->attach('photo', $file->body(), 'image.jpg', ['Content-Type' => 'image/jpeg'])->post($uploadUrl)->json();
            if (empty($up['photo']) || empty($up['server']) || empty($up['hash'])) {
                throw new \RuntimeException('upload: ' . json_encode($up, JSON_UNESCAPED_UNICODE));
            }
            $saved = Http::timeout(15)->asForm()->post('https://api.vk.com/method/photos.saveMessagesPhoto', [
                'photo' => $up['photo'], 'server' => $up['server'], 'hash' => $up['hash'],
                'access_token' => $token, 'v' => $v,
            ])->json();
            $p = data_get($saved, 'response.0');
            if (!is_array($p) || !isset($p['owner_id'], $p['id'])) {
                throw new \RuntimeException('save: ' . json_encode($saved['error'] ?? $saved, JSON_UNESCAPED_UNICODE));
            }

            return 'photo' . $p['owner_id'] . '_' . $p['id'] . (!empty($p['access_key']) ? '_' . $p['access_key'] : '');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('NotificationDeliverySender: фото в VK не отправлено, уходит текст', ['error' => $e->getMessage()]);

            return null;
        }
    }

    private function sendMax(User $user, array $payload, ?string $chatIdOverride = null, ?string $tokenOverride = null): void
    {
        if ($chatIdOverride === null && empty($user->max_chat_id)) {
            throw new \RuntimeException('У пользователя нет max_chat_id.');
        }

        $token = $tokenOverride ?: (string) config('services.max.bot_token');
        if ($token === '') {
            throw new \RuntimeException('Не настроен services.max.bot_token.');
        }

        $rich   = $this->buildRichPayload($payload);
        $chatId = $chatIdOverride ?? (string) $user->max_chat_id;

        if ($rich['image_url'] !== '') {
            $this->sendMaxImageByUrl($token, $chatId, $rich['image_url']);
        }

        // Форматированный текст без дублирования ссылки в теле
        $maxLinks = $rich['format'] === 'plain' && NotifLinks::has($payload['body'] ?? null);
        $text = $maxLinks
            ? NotifLinks::toHtml($this->buildFormattedText($payload, true))
            : $this->buildFormattedText($payload);

        $body = ['text' => $text];
        if ($maxLinks) {
            $body['format'] = 'html'; // MAX: format=html|markdown; весь текст выше экранирован, <a href> — только наши ссылки
        }

        // Inline-кнопка (как у Telegram)
        if ($rich['button_url'] !== '') {
            $buttonText = $rich['button_text'] !== '' ? $rich['button_text'] : 'Подробнее';
            $body['attachments'] = [[
                'type'    => 'inline_keyboard',
                'payload' => [
                    'buttons' => $this->urlButtonRows($buttonText, $rich['button_url'], $payload, 'max'),
                ],
            ]];
        }

        $resp = Http::timeout(20)
            ->withHeaders([
                'Authorization' => $token,
                'Content-Type'  => 'application/json',
            ])
            ->post(config('services.max.api_base_url') . '/messages?chat_id=' . urlencode($chatId), $body);

        if (!$resp->ok()) {
            throw new \RuntimeException('MAX HTTP ' . $resp->status() . ': ' . $resp->body());
        }
    }

    /**
     * Ряд кнопок-ссылок. Кнопку мероприятия не меняем по виду; если в payload есть player_profile_url
     * (только «новая запись») — сначала кнопка профиля, потом мероприятие.
     * VK умеет inline open_link, поэтому тоже кнопка, не URL в тексте.
     *
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function urlButtonRows(string $eventText, string $eventUrl, array $payload, string $kind): array
    {
        $event = $this->channelLinkButton($kind, $eventText, $eventUrl);
        $profileUrl = trim((string) ($payload['player_profile_url'] ?? ''));
        if ($profileUrl === '' || !str_starts_with($profileUrl, 'https://')) {
            return [[$event]];
        }
        $profileText = (string) __('notifications.player_profile_btn', [], 'ru');
        $profile = $this->channelLinkButton($kind, $profileText, $profileUrl);
        // Сначала профиль записавшегося, потом мероприятие. Длинные подписи — двумя рядами, короткий ряд — слева направо.
        if (mb_strlen($eventText) + mb_strlen($profileText) > 40) {
            return [[$profile], [$event]];
        }

        return [[$profile, $event]];
    }

    /** @return array<string, mixed> */
    private function channelLinkButton(string $kind, string $text, string $url): array
    {
        return match ($kind) {
            'vk'  => ['action' => ['type' => 'open_link', 'link' => $url, 'label' => mb_substr($text, 0, 40)]],
            'max' => ['type' => 'link', 'text' => $text, 'url' => $url],
            default => ['text' => $text, 'url' => $url],
        };
    }

    // -------------------------------------------------------------------------
    // Форматирование текста
    // -------------------------------------------------------------------------

    /**
     * Строит красиво оформленное сообщение с эмодзи из структурированных данных
     * (occurrence_datetime, location_full / location_address), которые теперь
     * сохраняются в payload доставки через UserNotificationService.
     *
     * URL намеренно НЕ добавляется в текст — он идёт отдельной кнопкой.
     */
    private function buildFormattedText(array $payload, bool $keepLinks = false): string
    {
        $text = $this->buildFormattedTextRaw($payload);

        // Ссылки [текст](url) каналы с поддержкой ссылок рисуют сами ($keepLinks); во всех остальных — чистый текст
        return $keepLinks ? $text : NotifLinks::strip($text);
    }

    private function buildFormattedTextRaw(array $payload): string
    {
        $rich = $this->buildRichPayload($payload);
        $type = (string) ($payload['template_code'] ?? '');

        // ---- Эмодзи по типу уведомления ----
        $emoji = match ($type) {
            'registration_created'                                       => '✅',
            'registration_cancelled',
            'registration_cancelled_by_organizer'                        => '❌',
            'event_reminder'                                             => '⏰',
            'event_cancelled', 'event_cancelled_quorum'                  => '🚫',
            'group_invite', 'tournament_team_invite'                     => '🤝',
            'event_invite'                                               => '🏐',
            'organizer_player_registered', 'organizer_registered_player' => '✅',
            'organizer_player_cancelled',  'organizer_cancelled_player'  => '⛔️',
            'organizer_deleted_player'                                   => '🗑',
            'organizer_player_auto_booked'                               => '✅',
            'organizer_player_waitlisted'                                => '🔄',
            'organizer_player_waitlist_left'                             => '❎',
            default                                                      => '📢',
        };

        if ($type === 'organizer_player_waitlisted') {
            return $this->buildOrganizerWaitlistText($payload);
        }

        if ($type === 'organizer_player_waitlist_left') {
            return $this->buildOrganizerWaitlistLeftText($payload);
        }

        // Организаторские уведомления о регистрации — структурированный формат
        $organizerPlayerTypes = [
            'organizer_player_registered', 'organizer_registered_player',
            'organizer_player_cancelled',  'organizer_cancelled_player',
            'organizer_deleted_player',
            'organizer_player_auto_booked',
        ];
        if (in_array($type, $organizerPlayerTypes, true)) {
            return $this->buildOrganizerPlayerText($emoji, $rich['title'], $payload, $type);
        }

        $lines = [];
        $lines[] = $this->withEmoji($emoji, (string) $rich['title']);

        // ---- Дата/время ----
        $datetime = trim((string) (
            $payload['occurrence_datetime']
            ?? $payload['event_datetime']
            ?? $payload['occurrence_date'] . ($payload['occurrence_time'] ? ' ' . $payload['occurrence_time'] : '')
            ?? ''
        ));
        if ($datetime !== '') {
            $lines[] = '📆 Дата: ' . $datetime;
        }

        // ---- Адрес ----
        $address = trim((string) ($payload['location_full'] ?? $payload['location_address'] ?? ''));
        if ($address !== '') {
            $lines[] = '📍 Адрес: ' . $address;
        }

        // ---- Дополнительный текст (для типов с body-сообщением, напр. group_invite) ----
        $extra = $this->extractExtraBody($rich['body'], $rich['button_url'], $type);
        if ($extra !== '') {
            $lines[] = '';
            $lines[] = $extra;
        }

        return implode("\n", $lines);
    }

    private function buildOrganizerPlayerText(string $emoji, string $title, array $payload, string $type): string
    {
        $eventTitle = trim((string) ($payload['event_title'] ?? ''));

        // Заголовок шаблона бывает пустым или равным названию мероприятия («{event_title}») — тогда подставляем понятную подпись по типу,
        // иначе название мероприятия выводилось бы дважды. Эмодзи шаблона («✅ Регистрация подтверждена») не дублируем.
        $plainTitle = trim((string) preg_replace('/^[\s\p{So}\p{Sk}\x{FE0F}\x{200D}]+/u', '', $title));
        if ($plainTitle === '' || mb_strtolower($plainTitle) === mb_strtolower($eventTitle)) {
            $title = match ($type) {
                'organizer_player_registered'  => 'Регистрация подтверждена',
                'organizer_player_cancelled'   => 'Бронь отменена',
                'organizer_player_auto_booked' => 'Авто-запись из листа ожидания',
                'organizer_registered_player'  => 'Вы записали игрока',
                'organizer_cancelled_player'   => 'Вы отменили запись игрока',
                'organizer_deleted_player'     => 'Вы удалили запись игрока',
                default                        => $title,
            };
        }

        $header = $this->withEmoji($emoji, $title);
        if ($eventTitle !== '') {
            $header .= ' 🏐 ' . $eventTitle;
        }

        $lines = [$header, ''];

        $eventDate    = trim((string) ($payload['event_date'] ?? ''));
        $eventTime    = trim((string) ($payload['event_time'] ?? ''));
        $locationFull = trim((string) ($payload['location_full'] ?? $payload['location_address'] ?? ''));

        $lines[] = 'Информация:';
        if ($eventDate !== '')    $lines[] = '📆: ' . $eventDate;
        if ($eventTime !== '')    $lines[] = '🕘: ' . $eventTime;
        if ($locationFull !== '') $lines[] = '📍: ' . $locationFull;
        $lines[] = '';

        $bookedCount    = trim((string) ($payload['booked_count'] ?? ''));
        $availableCount = trim((string) ($payload['available_count'] ?? ''));
        if ($bookedCount !== '' || $availableCount !== '') {
            $bookedLabel = is_numeric($bookedCount)
                ? trans_choice('notifications.seats_word', (int) $bookedCount, ['count' => (int) $bookedCount], 'ru')
                : $bookedCount;
            $lines[] = "Сейчас {$bookedLabel} забронировано, а {$availableCount} доступно.";
            $lines[] = '';
        }

        $playerName     = trim((string) ($payload['player_name'] ?? ''));
        $playerPhone    = trim((string) ($payload['player_phone'] ?? ''));
        $playerPosition = trim((string) ($payload['player_position'] ?? ''));

        if ($playerName !== '' || $playerPhone !== '' || $playerPosition !== '') {
            $detailsLabel = $type === 'organizer_player_auto_booked'
                ? 'Детали авто-записи:'
                : 'Детали записи:';
            $lines[] = $detailsLabel;
            $lines[] = '';
            if ($playerName !== '')     $lines[] = '👤 : ' . $playerName;
            if ($playerPhone !== '')    $lines[] = '☎️ : ' . $playerPhone;
            if ($playerPosition !== '') $lines[] = '✅ : ' . $playerPosition;
        }

        $lines[] = '';
        $lines[] = '--';
        $lines[] = config('app.notification_signature', 'VolleyClub');

        return implode("\n", $lines);
    }

    /** «эмодзи + заголовок»; если заголовок уже начинается со своего эмодзи — оставляем как есть (без дубля). */
    private function withEmoji(string $emoji, string $title): string
    {
        $title = trim($title);
        if ($title !== '' && preg_match('/^[\p{So}\p{Sk}]/u', $title)) {
            return $title;
        }

        return trim($emoji . ' ' . $title);
    }

    private function buildOrganizerWaitlistText(array $payload): string
    {
        $date           = trim((string) ($payload['event_date'] ?? ''));
        $time           = trim((string) ($payload['event_time'] ?? ''));
        $title          = trim((string) ($payload['event_title'] ?? ''));
        $playerName     = trim((string) ($payload['player_name'] ?? ''));
        $posLabel       = trim((string) ($payload['pos_label'] ?? 'все позиции'));
        $waitlistCount  = (int) ($payload['waitlist_count'] ?? 0);

        $datePart = implode(' ', array_filter([$date, $time]));

        $text = '🔄 На мероприятие';
        if ($datePart !== '') $text .= " {$datePart}";
        if ($title !== '')    $text .= " «{$title}»";
        if ($playerName !== '') $text .= " записался игрок {$playerName}";
        $text .= " в лист ожидания на позицию: {$posLabel}.";
        $text .= " В списке ожидания {$waitlistCount} " . $this->pluralPlayers($waitlistCount) . '.';

        return $text;
    }

    private function buildOrganizerWaitlistLeftText(array $payload): string
    {
        $date           = trim((string) ($payload['event_date'] ?? ''));
        $time           = trim((string) ($payload['event_time'] ?? ''));
        $title          = trim((string) ($payload['event_title'] ?? ''));
        $playerName     = trim((string) ($payload['player_name'] ?? ''));
        $posLabel       = trim((string) ($payload['pos_label'] ?? 'все позиции'));
        $waitlistCount  = (int) ($payload['waitlist_count'] ?? 0);

        $datePart = implode(' ', array_filter([$date, $time]));

        $text = '❎ Выход из листа ожидания';
        if ($playerName !== '') $text .= ": {$playerName}";
        $text .= ' — мероприятие';
        if ($datePart !== '') $text .= " {$datePart}";
        if ($title !== '')    $text .= " «{$title}»";
        $text .= " (позиции: {$posLabel}).";
        $text .= " В списке ожидания осталось {$waitlistCount} " . $this->pluralPlayers($waitlistCount) . '.';

        return $text;
    }

    private function pluralPlayers(int $n): string
    {
        $n = abs($n) % 100;
        $n1 = $n % 10;
        if ($n >= 11 && $n <= 19) return 'игроков';
        if ($n1 === 1) return 'игрок';
        if ($n1 >= 2 && $n1 <= 4) return 'игрока';
        return 'игроков';
    }

    /**
     * Извлекает «дополнительный» текст из body для типов, где body несёт
     * смысловую нагрузку (group_invite, tournament_team_invite и т.п.).
     * Для структурированных типов возвращает ''.
     *
     * Из body удаляются строки с URL и шаблонные строки типа "Дата: ...",
     * "Адрес: ...", "Открыть мероприятие:" — они формируются из структурных полей выше.
     */
    private function extractExtraBody(string $body, string $buttonUrl, string $type): string
    {
        // Для структурированных типов body полностью заменяем на поля выше
        $structuredTypes = [
            'registration_created',
            'registration_cancelled',
            'registration_cancelled_by_organizer',
            'event_cancelled',
            'event_cancelled_quorum',
            'event_reminder',
        ];

        if (in_array($type, $structuredTypes, true) || $body === '') {
            return '';
        }

        // Удаляем строки с URL
        if ($buttonUrl !== '') {
            $body = str_replace($buttonUrl, '', $body);
        }

        // Удаляем шаблонные строки, которые уже показаны выше
        $body = preg_replace('/^(Дата|Дата и время|Date)\s*:.*$/mu', '', $body ?? '');
        $body = preg_replace('/^(Адрес|Address)\s*:.*$/mu', '', $body ?? '');
        $body = preg_replace('/^(Открыть|Подробнее|открыть)[^\n]*/mu', '', $body ?? '');
        // Строки-действия с emoji (👉 Открыть ...), в т.ч. после вырезания URL
        $body = preg_replace('/^👉[^\n]*(Открыть|открыть|Принять|открыть страницу)[^\n]*/mu', '', $body ?? '');

        // Схлопываем пустые строки
        $body = preg_replace('/\n{3,}/', "\n\n", $body ?? '');

        return trim($body ?? '');
    }

    // -------------------------------------------------------------------------
    // Вспомогательные методы (без изменений)
    // -------------------------------------------------------------------------

    /**
     * Картинка в MAX отдельным сообщением. MAX принимает вложение image с payload {url} — ему достаточно публичной
     * ссылки (проверено на проде 12.12.2026). Прежний путь «загрузить файл через /uploads и передать photos»
     * отвечал 400 proto.payload «Can't deserialize body», поэтому картинки в MAX не доходили.
     */
    private function sendMaxImageByUrl(string $token, string $chatId, string $imageUrl): void
    {
        $send = fn () => Http::timeout(20)
            ->withHeaders([
                'Authorization' => $token,
                'Content-Type'  => 'application/json',
            ])
            ->post(config('services.max.api_base_url') . '/messages?chat_id=' . urlencode($chatId), [
                'attachments' => [[
                    'type'    => 'image',
                    'payload' => ['url' => $imageUrl],
                ]],
            ]);

        $resp = $send();
        if ($resp->ok()) {
            return;
        }

        // картинка ещё обрабатывается на стороне MAX — одна повторная попытка
        if (str_contains((string) $resp->body(), 'attachment.not.ready')) {
            usleep(1500000);
            $resp = $send();
            if ($resp->ok()) {
                return;
            }
        }

        throw new \RuntimeException('MAX image message HTTP ' . $resp->status() . ': ' . $resp->body());
    }

    private function buildRichPayload(array $payload): array
    {
        return [
            'title'      => trim((string) ($payload['title'] ?? 'Уведомление')),
            'body'       => trim((string) ($payload['body'] ?? '')),
            'image_url'  => trim((string) ($payload['image_url'] ?? '')),
            'button_text'=> trim((string) ($payload['button_text'] ?? '')),
            'button_url' => trim((string) ($payload['button_url'] ?? '')),
            'format'     => trim((string) ($payload['format'] ?? 'plain')),
        ];
    }

    private function telegramParseMode(string $format): ?string
    {
        return match (mb_strtolower($format)) {
            'html'                   => 'HTML',
            'markdown', 'markdownv2' => 'MarkdownV2',
            default                  => null,
        };
    }

    private function decodePayload(mixed $payload): array
    {
        if (is_array($payload)) {
            return $payload;
        }

        if (is_string($payload) && $payload !== '') {
            $decoded = json_decode($payload, true);
            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    private function markSent(int $deliveryId): void
    {
        DB::table('notification_deliveries')
            ->where('id', $deliveryId)
            ->update([
                'status'        => 'sent',
                'sent_at'       => now(),
                'error'         => null,
                'next_retry_at' => null,
                'updated_at'    => now(),
            ]);
    }

    /**
     * Получатель мягко удалён или смёржен в другой аккаунт — отправлять некому и незачем,
     * это не сбой (не 'failed', ретраить бессмысленно — recipient уже никогда не станет живым).
     */
    private function markSkipped(int $deliveryId, string $reason): void
    {
        DB::table('notification_deliveries')
            ->where('id', $deliveryId)
            ->update([
                'status'        => 'skipped',
                'error'         => $reason,
                'is_retryable'  => false,
                'next_retry_at' => null,
                'updated_at'    => now(),
            ]);
    }

    /**
     * @param bool $isRetry true — эта попытка уже была повтором (из notifications:retry-failed),
     *                       инкрементим attempts. false — исходная попытка, attempts не трогаем
     *                       (иначе "attempts=1" был бы уже на первой же неудаче, до всякого ретрая).
     */
    private function markFailed(int $deliveryId, string $error, bool $isRetry = false): void
    {
        $error = mb_substr($error, 0, 4000);
        $retryable = $this->classifyRetryable($error);

        $attempts = 0;
        if ($isRetry) {
            $attempts = 1 + (int) DB::table('notification_deliveries')->where('id', $deliveryId)->value('attempts');
        }

        // Backoff по количеству УЖЕ сделанных повторов: 0→+1мин, 1→+5мин, 2→+30мин.
        // На attempts=3 (третий повтор тоже упал) дальше не планируем — исчерпано.
        $backoffMinutes = [0 => 1, 1 => 5, 2 => 30][$attempts] ?? null;
        $nextRetryAt = ($retryable && $backoffMinutes !== null) ? now()->addMinutes($backoffMinutes) : null;

        DB::table('notification_deliveries')
            ->where('id', $deliveryId)
            ->update([
                'status'        => 'failed',
                'error'         => $error,
                'is_retryable'  => $retryable,
                'attempts'      => $attempts,
                'next_retry_at' => $nextRetryAt,
                'updated_at'    => now(),
            ]);

        Log::warning('Notification delivery failed', [
            'delivery_id' => $deliveryId,
            'error'       => $error,
            'retryable'   => $retryable,
            'attempts'    => $attempts,
        ]);

        if ($retryable && $backoffMinutes === null) {
            Log::warning('Notification delivery retries exhausted', [
                'delivery_id' => $deliveryId,
                'attempts'    => $attempts,
            ]);
        }

        if (!$retryable) {
            $this->deactivateChannelForDelivery($deliveryId);
        }
    }

    /**
     * Различает транзиентные (сеть — ответ от API не получен вообще) и постоянные
     * (конкретный отказ API: бот заблокирован, чат не существует, аккаунт удалён)
     * ошибки. Транзиентные ретраим, постоянные — нет (жечь лимиты API бессмысленно).
     * Неизвестное — считаем транзиентным (безопаснее дать пару попыток, чем
     * молча похоронить нераспознанную ошибку).
     */
    private function classifyRetryable(string $error): bool
    {
        // cURL error N — сбой на уровне сети/соединения, ответ от API не получен вообще
        if (preg_match('/^cURL error \d+/', $error) === 1) {
            return true;
        }

        // VK возвращает числовой error_code, а не текстовое описание — сигнатуры-подстроки
        // здесь не работают. Коды из документации VK API: 7 (нет прав), 15 (доступ запрещён),
        // 902 (нельзя отправить сообщение этому пользователю) — постоянные. Остальные
        // (6 — rate limit, 10 — внутренняя ошибка и т.п.) считаем транзиентными по умолчанию.
        if (str_contains($error, 'VK API error') && preg_match('/"error_code":\s*(\d+)/', $error, $m) === 1) {
            $vkPermanentCodes = [7, 15, 902];
            if (in_array((int) $m[1], $vkPermanentCodes, true)) {
                return false;
            }
        }

        $permanentSignatures = [
            'chat not found',  // Telegram: "Bad Request: chat not found"
            'chat.not.found',  // MAX: {"code":"chat.not.found",...} — формат с точками, не текст
            "bot can't initiate conversation",
            'user is deactivated',
            'bot was blocked by the user',
            'chat.denied',
            'dialog.suspended',
        ];

        foreach ($permanentSignatures as $signature) {
            if (stripos($error, $signature) !== false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Постоянная ошибка канала — дальнейшие попытки для этого пользователя
     * гарантированно провалятся. Выключаем канал флагом (НЕ трогая сам
     * telegram_id/vk_notify_user_id — они остаются рабочими идентификаторами,
     * бот может быть разблокирован пользователем в любой момент).
     */
    private function deactivateChannelForDelivery(int $deliveryId): void
    {
        $delivery = DB::table('notification_deliveries')->where('id', $deliveryId)->first(['channel', 'user_id']);
        if (!$delivery || !$delivery->user_id) {
            return;
        }

        $column = match ((string) $delivery->channel) {
            'telegram' => 'telegram_notifications_enabled',
            'vk'       => 'vk_notifications_enabled',
            'max'      => 'max_notifications_enabled',
            default    => null,
        };

        if ($column === null) {
            return;
        }

        DB::table('users')->where('id', (int) $delivery->user_id)->update([$column => false]);

        Log::warning('Notification channel deactivated after permanent failure', [
            'user_id' => (int) $delivery->user_id,
            'channel' => $delivery->channel,
        ]);
    }
}