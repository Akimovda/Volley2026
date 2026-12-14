<?php

namespace App\Services;

use App\Data\ChannelMessageData;
use App\Models\Event;
use App\Models\EventChannelMessage;
use App\Models\EventOccurrence;
use App\Models\UserNotificationChannel;
use App\Services\Channels\ChannelPublisherFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PublishOccurrenceAnnouncementService
{
    public function __construct(
        private readonly OccurrenceAnnouncementMessageBuilder $builder,
        private readonly ChannelPublisherFactory $factory,
    ) {}

    /**
     * @param bool $refreshOnly  true = только обновить существующий анонс,
     *                           не отправлять новое сообщение если записи нет.
     *                           Используется при записи/отписке игрока.
     * @param int|null $repostChannelId  повтор анонса (кемпы/мастер-классы/турниры): отправить НОВОЕ сообщение только в этот
     *                           канал; запись переходит на новое сообщение, чтобы дальше обновлялось оно. Прежнее остаётся в канале.
     */
    /**
     * Публикация/обновление анонса тура. Выполняется под блокировкой по туру: два одновременных задания (например, при создании
     * мероприятия и его правке) раньше оба видели «записи ещё нет» и оба отправляли пост — второй пост оставался без записи в базе
     * (нарушение уникальности) и больше не обновлялся. Теперь второе задание ждёт первое, видит запись и просто обновляет/пропускает.
     */
    public function publish(EventOccurrence $occurrence, bool $refreshOnly = false, ?int $repostChannelId = null): void
    {
        $lock = \Illuminate\Support\Facades\Cache::lock('announce-publish:' . $occurrence->id, 120);
        try {
            $lock->block(90);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            Log::warning('PublishOccurrenceAnnouncement: lock timeout', ['occurrence_id' => $occurrence->id]);
            return;
        }

        try {
            $this->publishLocked($occurrence, $refreshOnly, $repostChannelId);
        } finally {
            $lock->release();
        }
    }

    private function publishLocked(EventOccurrence $occurrence, bool $refreshOnly = false, ?int $repostChannelId = null): void
    {
        $event = $occurrence->event()
            ->with([
                'notificationChannels.channel',
                'media',
                'location',
                'location.city',
                'organizer',
            ])
            ->firstOrFail();

        $seenChats = [];
        foreach ($event->notificationChannels as $link) {
            if ($repostChannelId !== null && (int) $link->channel_id !== $repostChannelId) {
                continue;
            }
            $channel = $link->channel;

            if (!$channel || !$channel->is_verified) {
                $this->log($event->id, $occurrence->id, $channel?->id ?? 0, $channel?->platform ?? '?', 'skip', [
                    'reason' => !$channel ? 'channel_missing' : 'not_verified',
                ]);
                continue;
            }

            // Общий канал платформы: выключен в админке / организатору запрещён / приватное или закрытое мероприятие — не публикуем
            if (($why = $channel->sharedBlockReason($event)) !== null) {
                $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'skip', ['reason' => 'platform_channel_' . $why]);
                continue;
            }

            // Один и тот же чат (свой канал организатора + общий канал могут указывать на один чат) — один пост, не два
            $chatKey = $channel->platform . ':' . $channel->chat_id . ':' . (\App\Support\TelegramTopic::normalize($link->message_thread_id ?? data_get($channel->meta, 'message_thread_id')) ?? '');
            if (isset($seenChats[$chatKey])) {
                $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'skip', ['reason' => 'duplicate_chat']);
                continue;
            }
            $seenChats[$chatKey] = true;

            $fallbackUrl = route('events.show', [
                'event'      => $event->id,
                'occurrence' => $occurrence->id,
            ]);

            $privateLink = null;
            if ($link->use_private_link || $event->is_private) {
                $privateLink = $this->resolvePrivateLink($event, $occurrence) ?: $fallbackUrl;
            }

            $threadId = \App\Support\TelegramTopic::normalize($link->message_thread_id ?? data_get($channel->meta, 'message_thread_id'));

            $message = $this->builder->build($occurrence, [
                'platform'                => $channel->platform,
                'use_private_link'        => (bool) $link->use_private_link,
                'private_link'            => $privateLink,
                'silent'                  => (bool) $link->silent,
                'include_image'           => (bool) $link->include_image,
                'include_registered_list' => (bool) $link->include_registered_list,
                'message_thread_id'       => $threadId ? (int) $threadId : null,
                'include_description'     => (bool) ($link->include_description ?? ((string) $event->format === 'camp')),
            ]);

            $isRich = count($message->imageUrls ?? []) > 1 || !empty($message->listText);
            $messageKind = $isRich ? 'rich' : ($message->imageUrl ? 'photo' : 'text');

            $hash = sha1(json_encode([
                'text'        => $message->text,
                'button_url'  => $message->buttonUrl,
                'button_text' => $message->buttonText,
                'image_url'   => $message->imageUrl,
                'silent'      => $message->silent,
                'image_urls'  => $message->imageUrls,
                'list_title'  => $message->listTitle,
                'list_text'   => $message->listText,
            ], JSON_UNESCAPED_UNICODE));

            $record = EventChannelMessage::query()->firstOrNew([
                'event_id'          => (int) $event->id,
                'occurrence_id'     => (int) $occurrence->id,
                'channel_id'        => (int) $channel->id,
                'notification_type' => 'registration_open',
            ]);

            $publisher = $this->factory->forChannel($channel);

            // ── Запись уже существует → пробуем обновить ─────────────────
            if ($record->exists) {
                // Мероприятие уже финализировано (markFinalized) — не перезаписывать
                // кнопку/текст обратно на «Записаться», даже если что-то триггернуло refresh
                // задним числом (например отмена регистрации на прошедшее мероприятие).
                if ($record->announcement_finalized_at !== null) {
                    $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'skip', [
                        'reason' => 'already_finalized',
                    ]);
                    continue;
                }

                // ── Повтор анонса: новое сообщение в канал, запись переезжает на него ──
                if ($repostChannelId !== null) {
                    try {
                        $result = $publisher->send((string) $channel->chat_id, $message);
                        $fellBackFrom = (int) ($result['meta']['thread_fallback_from'] ?? 0);
                        $prevMeta = (array) ($record->meta ?? []);

                        $record->update([
                            'external_chat_id'    => $result['external_chat_id'] ?? (string) $channel->chat_id,
                            'external_message_id' => $result['external_message_id'] ?? null,
                            'last_payload_hash'   => $hash,
                            'last_synced_at'      => now(),
                            'meta'                => array_merge(
                                $prevMeta,
                                ['message_kind' => $messageKind],
                                (array) ($result['meta'] ?? []),
                                [
                                    'message_thread_id' => ($threadId && !$fellBackFrom) ? (int) $threadId : null,
                                    'raw'               => $result['raw'] ?? [],
                                    'reposts'           => (int) ($prevMeta['reposts'] ?? 0) + 1,
                                    'last_repost_at'    => now('UTC')->toIso8601String(),
                                ],
                            ),
                        ]);

                        if ($fellBackFrom) {
                            $this->notifyTopicFallback($channel, $event, $occurrence, $fellBackFrom);
                        }

                        $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'repost', [
                            'external_message_id' => $result['external_message_id'] ?? null,
                            'reposts'             => (int) ($prevMeta['reposts'] ?? 0) + 1,
                        ]);
                    } catch (\Throwable $e) {
                        Log::warning('PublishOccurrenceAnnouncement: repost failed', ['channel' => $channel->platform, 'error' => $e->getMessage()]);
                        $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'fail', [
                            'action' => 'repost',
                            'error'  => $e->getMessage(),
                        ]);
                    }
                    continue;
                }

                // Тема (message_thread_id) изменилась с момента отправки → редактирование не
                // переносит сообщение между темами (Bot API не умеет), поэтому удаляем старое
                // и отправляем заново в актуальную тему. Для старых записей без сохранённой
                // темы (ключа нет в meta) ничего не делаем — неизвестно, где они лежат.
                $recMeta = (array) ($record->meta ?? []);
                if (
                    $channel->platform === 'telegram'
                    && array_key_exists('message_thread_id', $recMeta)
                    && (int) ($recMeta['message_thread_id'] ?? 0) !== (int) ($threadId ?: 0)
                    // анонс уже ушёл в главную из-за этой же недоступной темы — не пересылаем при каждом обновлении
                    && (int) ($recMeta['thread_fallback_from'] ?? 0) !== (int) ($threadId ?: 0)
                ) {
                    try {
                        if (!empty($record->external_message_id) && $publisher->supportsDelete()) {
                            try {
                                $publisher->delete((string) $channel->chat_id, (string) $record->external_message_id);
                            } catch (\Throwable $e) {
                                Log::warning('PublishOccurrenceAnnouncement: delete before thread resend failed', [
                                    'channel' => $channel->platform,
                                    'error'   => $e->getMessage(),
                                ]);
                            }
                        }

                        $result = $publisher->send((string) $channel->chat_id, $message);
                        $resendFellBack = (int) ($result['meta']['thread_fallback_from'] ?? 0);

                        $record->update([
                            'external_chat_id'    => $result['external_chat_id'] ?? (string) $channel->chat_id,
                            'external_message_id' => $result['external_message_id'] ?? null,
                            'last_payload_hash'   => $hash,
                            'sent_at'             => now(),
                            'last_synced_at'      => now(),
                            'meta'                => array_merge(
                                ['message_kind' => $messageKind],
                                (array) ($result['meta'] ?? []),
                                ['message_thread_id' => ($threadId && !$resendFellBack) ? (int) $threadId : null, 'raw' => $result['raw'] ?? []],
                            ),
                        ]);

                        if ($resendFellBack) {
                            $this->notifyTopicFallback($channel, $event, $occurrence, $resendFellBack);
                        }

                        $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'send', [
                            'external_message_id' => $result['external_message_id'] ?? null,
                            'reason'              => 'thread_changed',
                        ]);
                    } catch (\Throwable $e) {
                        Log::warning('PublishOccurrenceAnnouncement: thread resend failed', [
                            'channel' => $channel->platform,
                            'error'   => $e->getMessage(),
                        ]);
                        $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'fail', [
                            'action' => 'thread_resend',
                            'error'  => $e->getMessage(),
                        ]);
                    }
                    continue;
                }

                // Текст не изменился → ничего делать не нужно
                if ($record->last_payload_hash === $hash) {
                    $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'skip', [
                        'reason' => 'hash_unchanged',
                    ]);
                    continue;
                }

                // Платформа поддерживает редактирование и есть message_id → редактируем.
                // Раньше здесь ещё требовалось совпадение oldMessageKind===messageKind —
                // после введения kind='rich' (Rich Messages, 2026-08-28) это условие стало
                // ложным навсегда для ЛЮБОГО occurrence сразу после первой регистрации
                // (0 игроков ⇒ photo/text, 1+ игрок ⇒ rich, назад пути нет) — update()
                // переставал вызываться вообще, анонс замирал на старом составе навсегда.
                // Оба паблишера умеют сами обработать смену kind: TelegramChannelPublisher::
                // update() делает delete+resend при несовпадении kind, MaxChannelPublisher::
                // update() вообще не различает kind (просто редактирует текст/фото по факту) —
                // проверка равенства kind здесь была лишней и вредной.
                if (
                    $link->update_message &&
                    $publisher->supportsUpdate() &&
                    !empty($record->external_message_id)
                ) {
                    try {
                        $result = $publisher->update(
                            (string) $channel->chat_id,
                            (string) $record->external_message_id,
                            $message,
                            (array) ($record->meta ?? [])
                        );

                        $newMeta = array_merge(
                            (array) ($record->meta ?? []),
                            ['message_kind' => $messageKind],
                            (array) ($result['meta'] ?? []),
                            ['raw' => $result['raw'] ?? []],
                        );

                        $record->update([
                            'external_chat_id'    => $result['external_chat_id'] ?? $record->external_chat_id,
                            'external_message_id' => $result['external_message_id'] ?? $record->external_message_id,
                            'last_payload_hash'   => $hash,
                            'last_synced_at'      => now(),
                            'meta'                => $newMeta,
                        ]);

                        $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'update', [
                            'external_message_id' => $result['external_message_id'] ?? $record->external_message_id,
                        ]);
                    } catch (\Throwable $e) {
                        Log::warning(
                            'PublishOccurrenceAnnouncement: update failed',
                            ['channel' => $channel->platform, 'error' => $e->getMessage()]
                        );
                        $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'fail', [
                            'action' => 'update',
                            'error'  => $e->getMessage(),
                        ]);
                    }
                }

                // В любом случае НЕ отправляем новое сообщение если запись уже есть
                continue;
            }

            // ── Записи нет → отправляем первый анонс ──────────────────────
            // В режиме refreshOnly (обновление при записи игрока) — пропускаем
            if ($refreshOnly) {
                $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'skip', [
                    'reason' => 'refresh_only_no_record',
                ]);
                continue;
            }

            try {
                $result = $publisher->send((string) $channel->chat_id, $message);

                // тема оказалась недоступна — анонс ушёл в главную: запоминаем это (message_thread_id = null), чтобы после
                // исправления номера темы сработал пересыл в нужную тему, и предупреждаем организатора
                $fellBackFrom = (int) ($result['meta']['thread_fallback_from'] ?? 0);

                $newMeta = array_merge(
                    ['message_kind' => $messageKind],
                    (array) ($result['meta'] ?? []),
                    ['message_thread_id' => ($threadId && !$fellBackFrom) ? (int) $threadId : null, 'raw' => $result['raw'] ?? []],
                );

                if ($fellBackFrom) {
                    $this->notifyTopicFallback($channel, $event, $occurrence, $fellBackFrom);
                }

                $record->fill([
                    'platform'            => (string) $channel->platform,
                    'external_chat_id'    => $result['external_chat_id'] ?? (string) $channel->chat_id,
                    'external_message_id' => $result['external_message_id'] ?? null,
                    'last_payload_hash'   => $hash,
                    'sent_at'             => now(),
                    'last_synced_at'      => now(),
                    'meta'                => $newMeta,
                ])->save();

                $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'send', [
                    'external_message_id' => $result['external_message_id'] ?? null,
                    'message_kind'        => $messageKind,
                ]);
            } catch (\Throwable $e) {
                Log::warning(
                    'PublishOccurrenceAnnouncement: send failed',
                    ['channel' => $channel->platform, 'error' => $e->getMessage()]
                );
                $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'fail', [
                    'action' => 'send',
                    'error'  => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Сценарий A: occurrence отменена (is_cancelled=true), но ещё существует.
     * Редактирует уже отправленные анонсы, приклеивая баннер отмены сверху
     * оригинального (пересобранного заново, с актуальными данными) текста.
     * Публикатор без supportsUpdate() (VK) — пропускается с логом, не падает.
     */
    public function markCancelled(EventOccurrence $occurrence): void
    {
        $event = $occurrence->event()
            ->with(['notificationChannels.channel', 'media', 'location', 'location.city', 'organizer'])
            ->first();

        if (!$event) {
            return;
        }

        foreach ($event->notificationChannels as $link) {
            $channel = $link->channel;

            if (!$channel || !$channel->is_verified) {
                continue;
            }

            $record = EventChannelMessage::query()
                ->where('event_id', (int) $event->id)
                ->where('occurrence_id', (int) $occurrence->id)
                ->where('channel_id', (int) $channel->id)
                ->where('notification_type', 'registration_open')
                ->first();

            if (!$record || empty($record->external_message_id)) {
                // Анонс никогда не публиковался в этот канал — нечего помечать
                continue;
            }

            $publisher = $this->factory->forChannel($channel);

            if (!$publisher->supportsUpdate()) {
                $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'skip', [
                    'reason' => 'cancel_update_not_supported',
                ]);
                continue;
            }

            $fallbackUrl = route('events.show', [
                'event'      => $event->id,
                'occurrence' => $occurrence->id,
            ]);
            $privateLink = null;
            if ($link->use_private_link || $event->is_private) {
                $privateLink = $this->resolvePrivateLink($event, $occurrence) ?: $fallbackUrl;
            }
            $threadId = \App\Support\TelegramTopic::normalize($link->message_thread_id ?? data_get($channel->meta, 'message_thread_id'));

            // Пересобираем текст заново (актуальные дата/место/список и т.п.),
            // затем приклеиваем баннер отмены сверху — не трогаем сам builder.
            $original = $this->builder->build($occurrence, [
                'platform'                => $channel->platform,
                'use_private_link'        => (bool) $link->use_private_link,
                'private_link'            => $privateLink,
                'silent'                  => (bool) $link->silent,
                'include_image'           => (bool) $link->include_image,
                'include_registered_list' => (bool) $link->include_registered_list,
                'message_thread_id'       => $threadId ? (int) $threadId : null,
                'include_description'     => false, // у баннера отмены свой текст — описание не добавляем
            ]);

            $banner = __('events.channel_announcement_cancelled_banner', [], 'ru');
            $cancelledMessage = new ChannelMessageData(
                title:           $original->title,
                text:            $banner . "\n\n" . $original->text,
                buttonUrl:       $original->buttonUrl,
                buttonText:      $original->buttonText,
                imageUrl:        $original->imageUrl,
                silent:          $original->silent,
                messageThreadId: $original->messageThreadId,
                imageUrls:       $original->imageUrls,
                listTitle:       $original->listTitle,
                listText:        $original->listText,
                textShort:       $original->textShort !== null ? $banner . "\n\n" . $original->textShort : null,
            );

            try {
                $result = $publisher->update(
                    (string) $channel->chat_id,
                    (string) $record->external_message_id,
                    $cancelledMessage,
                    (array) ($record->meta ?? [])
                );

                $newMeta = array_merge(
                    (array) ($record->meta ?? []),
                    ['raw' => $result['raw'] ?? []],
                    ['cancelled_marked_at' => now()->toIso8601String()],
                );

                $record->update([
                    'external_chat_id'    => $result['external_chat_id'] ?? $record->external_chat_id,
                    'external_message_id' => $result['external_message_id'] ?? $record->external_message_id,
                    'last_payload_hash'   => sha1($cancelledMessage->text),
                    'last_synced_at'      => now(),
                    'meta'                => $newMeta,
                ]);

                $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'cancel_mark', []);
            } catch (\Throwable $e) {
                Log::warning('PublishOccurrenceAnnouncement: markCancelled update failed', [
                    'occurrence_id' => $occurrence->id,
                    'channel_id'    => $channel->id,
                    'platform'      => $channel->platform,
                    'error'         => $e->getMessage(),
                ]);
                $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'fail', [
                    'action' => 'cancel_mark',
                    'error'  => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Occurrence завершилась (ends_at < now): редактирует уже отправленные анонсы —
     * кнопка «Записаться!» → «🏁 Мероприятие завершено», строка «Осталось мест» →
     * «🏁 Мероприятие завершено!». Идемпотентно: пропускает канал, если
     * announcement_finalized_at уже проставлен (не редактирует повторно).
     * Отменённые occurrences не финализируются — у отмены своя семантика (markCancelled).
     * Публикатор без supportsUpdate() (VK) — пропускается с логом, не падает.
     */
    public function markFinalized(EventOccurrence $occurrence): void
    {
        if ($occurrence->isCancelled()) {
            return;
        }

        $event = $occurrence->event()
            ->with(['notificationChannels.channel', 'media', 'location', 'location.city', 'organizer'])
            ->first();

        if (!$event) {
            return;
        }

        foreach ($event->notificationChannels as $link) {
            $channel = $link->channel;

            if (!$channel || !$channel->is_verified) {
                continue;
            }

            $record = EventChannelMessage::query()
                ->where('event_id', (int) $event->id)
                ->where('occurrence_id', (int) $occurrence->id)
                ->where('channel_id', (int) $channel->id)
                ->where('notification_type', 'registration_open')
                ->first();

            if (!$record || empty($record->external_message_id)) {
                // Анонс никогда не публиковался в этот канал — нечего финализировать
                continue;
            }

            if ($record->announcement_finalized_at !== null) {
                // Уже финализировано ранее — не редактируем повторно
                continue;
            }

            $publisher = $this->factory->forChannel($channel);

            if (!$publisher->supportsUpdate()) {
                $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'skip', [
                    'reason' => 'finalize_update_not_supported',
                ]);
                continue;
            }

            $fallbackUrl = route('events.show', [
                'event'      => $event->id,
                'occurrence' => $occurrence->id,
            ]);
            $privateLink = null;
            if ($link->use_private_link || $event->is_private) {
                $privateLink = $this->resolvePrivateLink($event, $occurrence) ?: $fallbackUrl;
            }
            $threadId = \App\Support\TelegramTopic::normalize($link->message_thread_id ?? data_get($channel->meta, 'message_thread_id'));

            $finalMessage = $this->builder->build($occurrence, [
                'platform'                => $channel->platform,
                'use_private_link'        => (bool) $link->use_private_link,
                'private_link'            => $privateLink,
                'silent'                  => (bool) $link->silent,
                'include_image'           => (bool) $link->include_image,
                'include_registered_list' => (bool) $link->include_registered_list,
                'message_thread_id'       => $threadId ? (int) $threadId : null,
                'include_description'     => (bool) ($link->include_description ?? ((string) $event->format === 'camp')),
                'finalized'               => true,
            ]);

            try {
                $result = $publisher->update(
                    (string) $channel->chat_id,
                    (string) $record->external_message_id,
                    $finalMessage,
                    (array) ($record->meta ?? [])
                );

                $newMeta = array_merge(
                    (array) ($record->meta ?? []),
                    ['raw' => $result['raw'] ?? []],
                );

                $record->update([
                    'external_chat_id'          => $result['external_chat_id'] ?? $record->external_chat_id,
                    'external_message_id'       => $result['external_message_id'] ?? $record->external_message_id,
                    'last_payload_hash'         => sha1($finalMessage->text),
                    'last_synced_at'            => now(),
                    'announcement_finalized_at' => now(),
                    'meta'                      => $newMeta,
                ]);

                $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'finalize', []);
            } catch (\Throwable $e) {
                Log::warning('PublishOccurrenceAnnouncement: markFinalized update failed', [
                    'occurrence_id' => $occurrence->id,
                    'channel_id'    => $channel->id,
                    'platform'      => $channel->platform,
                    'error'         => $e->getMessage(),
                ]);
                $this->log($event->id, $occurrence->id, $channel->id, $channel->platform, 'fail', [
                    'action' => 'finalize',
                    'error'  => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Сценарий B: occurrence/событие физически удалены. Вызывается ПОСЛЕ каскадного
     * удаления event_channel_messages — принимает уже собранный до DELETE массив
     * примитивов (не Eloquent-модели, не occurrence: их к этому моменту уже нет в БД).
     * Каждый элемент: ['event_id','occurrence_id','channel_id','platform',
     * 'external_chat_id','external_message_id','event_title','starts_at_text'].
     * Пытается delete(), при неудаче — откатывается на update() с упрощённым текстом
     * (оригинал недоступен — occurrence уже удалена), при неудаче — Log::warning.
     */
    public function deletePosts(array $messages): void
    {
        foreach ($messages as $msg) {
            $eventId      = (int) ($msg['event_id'] ?? 0);
            $occurrenceId = (int) ($msg['occurrence_id'] ?? 0);
            $channelId  = (int) ($msg['channel_id'] ?? 0);
            $platform   = (string) ($msg['platform'] ?? '');
            $chatId     = (string) ($msg['external_chat_id'] ?? '');
            $messageId  = (string) ($msg['external_message_id'] ?? '');
            $eventTitle = (string) ($msg['event_title'] ?? '');
            $startsText = (string) ($msg['starts_at_text'] ?? '');

            if ($chatId === '' || $messageId === '') {
                continue;
            }

            $channel = $channelId ? UserNotificationChannel::find($channelId) : null;

            try {
                $publisher = $channel ? $this->factory->forChannel($channel) : $this->factory->for($platform);
            } catch (\Throwable $e) {
                Log::warning('PublishOccurrenceAnnouncement: deletePosts publisher resolve failed', [
                    'channel_id' => $channelId,
                    'platform'   => $platform,
                    'error'      => $e->getMessage(),
                ]);
                continue;
            }

            $handled = false;

            if ($publisher->supportsDelete()) {
                try {
                    $handled = $publisher->delete($chatId, $messageId);
                    if ($handled) {
                        $this->log($eventId, $occurrenceId, $channelId, $platform, 'delete', []);
                    }
                } catch (\Throwable $e) {
                    Log::warning('PublishOccurrenceAnnouncement: deletePosts delete failed, falling back to update', [
                        'platform'   => $platform,
                        'chat_id'    => $chatId,
                        'message_id' => $messageId,
                        'error'      => $e->getMessage(),
                    ]);
                }
            }

            if (!$handled && $publisher->supportsUpdate()) {
                try {
                    $fallbackText = __('events.channel_announcement_cancelled_deleted_fallback', [
                        'title' => $eventTitle,
                        'date'  => $startsText,
                    ], 'ru');

                    $publisher->update($chatId, $messageId, new ChannelMessageData(
                        title: $eventTitle,
                        text:  $fallbackText,
                    ), []);

                    $handled = true;
                    $this->log($eventId, $occurrenceId, $channelId, $platform, 'cancel_mark_fallback', []);
                } catch (\Throwable $e) {
                    Log::warning('PublishOccurrenceAnnouncement: deletePosts fallback update failed', [
                        'platform'   => $platform,
                        'chat_id'    => $chatId,
                        'message_id' => $messageId,
                        'error'      => $e->getMessage(),
                    ]);
                }
            }

            if (!$handled) {
                Log::warning('PublishOccurrenceAnnouncement: could not delete or mark post as cancelled', [
                    'platform'   => $platform,
                    'chat_id'    => $chatId,
                    'message_id' => $messageId,
                ]);
            }
        }
    }

    /** Постоянные ошибки Telegram: повторять отправку бессмысленно, пока организатор не исправит чат. (Нехватку прав, лимиты и тему не считаем: это лечится.) */
    private const PERMANENT_TELEGRAM_ERRORS = [
        'chat not found',
        'bot was kicked',
        'bot is not a member',
        'bot was blocked',
        'group chat was deleted',
        'chat was deleted',
        'group chat was upgraded to a supergroup',
    ];

    /**
     * Постоянная ошибка отправки: канал снимаем с подтверждения (публикация пропускает неподтверждённые — повторы прекращаются)
     * и один раз сообщаем организатору. Раньше такая ошибка повторялась каждую минуту до начала мероприятия.
     */
    private function disableChannelOnPermanentError(int $channelId, int $eventId, string $platform, string $error): void
    {
        if ($platform !== 'telegram' || $error === '') {
            return;
        }
        $matched = null;
        foreach (self::PERMANENT_TELEGRAM_ERRORS as $needle) {
            if (stripos($error, $needle) !== false) {
                $matched = $needle;
                break;
            }
        }
        if ($matched === null) {
            return;
        }
        try {
            $channel = \App\Models\UserNotificationChannel::find($channelId);
            if (!$channel || !$channel->is_verified) {
                return;
            }
            $meta = (array) ($channel->meta ?? []);
            $meta['disabled_reason'] = $matched;
            $meta['disabled_at'] = now()->toIso8601String();
            $channel->forceFill(['is_verified' => false, 'meta' => $meta])->save();

            $ownerId = (int) ($channel->user_id ?? 0);
            if ($ownerId > 0 && \Illuminate\Support\Facades\Cache::add("tg_channel_disabled_{$channelId}", 1, now()->addHours(24))) {
                $title = (string) (DB::table('events')->where('id', $eventId)->value('title') ?? '');
                $channelTitle = trim((string) ($channel->title ?? '')) ?: (string) $channel->chat_id;
                app(\App\Services\UserNotificationService::class)->create(
                    userId:  $ownerId,
                    type:    'channel_unavailable',
                    title:   __('channel_check.unavailable_title'),
                    body:    __('channel_check.unavailable_body', ['title' => $title, 'channel' => $channelTitle]),
                    payload: [
                        'event_id'    => $eventId,
                        'button_text' => __('channel_check.unavailable_button'),
                        'button_url'  => route('profile.notification_channels'),
                    ],
                    channels: ['in_app', 'telegram', 'vk', 'max'],
                );
            }
            Log::warning('PublishOccurrenceAnnouncement: channel disabled after permanent error', ['channel_id' => $channelId, 'reason' => $matched]);
        } catch (\Throwable $e) {
            Log::warning('PublishOccurrenceAnnouncement: disabling channel failed', ['error' => $e->getMessage()]);
        }
    }

    private function log(int $eventId, int $occurrenceId, int $channelId, string $platform, string $action, array $meta = []): void
    {
        if ($action === 'fail') {
            $this->disableChannelOnPermanentError($channelId, $eventId, $platform, (string) ($meta['error'] ?? ''));
        }
        try {
            DB::table('channel_publish_logs')->insert([
                'event_id'          => $eventId,
                'occurrence_id'     => $occurrenceId,
                'channel_id'        => $channelId,
                'platform'          => $platform,
                'action'            => $action,
                'notification_type' => 'registration_open',
                'error'             => $action === 'fail' ? ($meta['error'] ?? null) : null,
                'meta'              => json_encode($meta, JSON_UNESCAPED_UNICODE),
                'created_at'        => now(),
            ]);
        } catch (\Throwable) {
            // не прерываем основной поток
        }
    }

    private function resolvePrivateLink(Event $event, EventOccurrence $occurrence): ?string
    {
        if (!empty($event->public_token)) {
            return route('events.public', ['token' => $event->public_token]);
        }
        return null;
    }

    /**
     * Организатору: указанная тема Telegram недоступна, анонс ушёл в главную тему. Не чаще раза в 12 часов на тему канала.
     */
    private function notifyTopicFallback($channel, $event, $occurrence, int $thread): void
    {
        $ownerId = (int) ($channel->user_id ?? 0);
        if ($ownerId <= 0 || !\Illuminate\Support\Facades\Cache::add("tg_topic_fallback_{$channel->id}_{$thread}", 1, now()->addHours(12))) {
            return;
        }
        try {
            $title = (string) ($event->title ?? '');
            $channelTitle = trim((string) ($channel->title ?? '')) ?: (string) $channel->chat_id;
            app(\App\Services\UserNotificationService::class)->create(
                userId:  $ownerId,
                type:    'channel_topic_invalid',
                title:   __('channel_check.fallback_title'),
                body:    __('channel_check.fallback_body', ['title' => $title, 'channel' => $channelTitle, 'n' => $thread]),
                payload: [
                    'event_id'      => (int) $event->id,
                    'occurrence_id' => (int) $occurrence->id,
                    'button_text'   => __('channel_check.fallback_button'),
                    'button_url'    => route('profile.notification_channels'),
                ],
                channels: ['in_app', 'telegram', 'vk', 'max'],
            );
        } catch (\Throwable $e) {
            Log::warning('PublishOccurrenceAnnouncement: topic fallback notice failed', ['error' => $e->getMessage()]);
        }
    }
}
