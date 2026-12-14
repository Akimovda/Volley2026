<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserNotificationChannel extends Model
{
    protected $fillable = [
        'user_id',
        'platform',
        'title',
        'chat_id',
        'is_verified',
        'verified_at',
        'meta',
        'bot_type',
        'user_bot_token',
        'user_bot_username',
        'user_bot_verified_at',
        'is_platform',
        'platform_enabled',
    ];

    protected $casts = [
        'is_verified'          => 'boolean',
        'verified_at'          => 'datetime',
        'user_bot_verified_at' => 'datetime',
        'meta'                 => 'array',
        'is_platform'          => 'boolean',
        'platform_enabled'     => 'boolean',
    ];

    /**
     * Расшифрованный токен персонального бота (или null — использовать системного).
     * Персональный бот — функция Организатор Pro: без активной подписки владельца канала
     * анонсы уходят через системного бота, сам бот и токен остаются подключёнными.
     */
    public function resolveToken(): ?string
    {
        if ($this->bot_type !== 'user' || empty($this->user_bot_token)) {
            return null;
        }
        if (!$this->user?->isOrganizerPro()) {
            return null;
        }
        return \Illuminate\Support\Facades\Crypt::decryptString($this->user_bot_token);
    }

    public function isPersonalBot(): bool
    {
        return $this->bot_type === 'user';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bindRequests(): HasMany
    {
        return $this->hasMany(ChannelBindRequest::class, 'channel_id');
    }

    public function eventChannels(): HasMany
    {
        return $this->hasMany(EventNotificationChannel::class, 'channel_id');
    }

    public function eventMessages(): HasMany
    {
        return $this->hasMany(EventChannelMessage::class, 'channel_id');
    }

    public function scopeVerified($query)
    {
        return $query->where('is_verified', true);
    }

    // ── Общий канал платформы ────────────────────────────────────────────────

    /** Организатору запрещён общий канал (админка → «Общий канал»). */
    public static function platformBanned(int $userId): bool
    {
        return $userId > 0
            && \App\Support\SchemaCache::hasTable('platform_channel_bans')
            && \Illuminate\Support\Facades\DB::table('platform_channel_bans')->where('user_id', $userId)->exists();
    }

    /**
     * Каналы, из которых организатор выбирает анонсы: свои + включённые общие каналы платформы
     * (если организатору не запрещены и такой же чат не подключён у него самого — иначе пост ушёл бы дважды).
     */
    public static function availableForOrganizer(int $userId): \Illuminate\Support\Collection
    {
        $own = static::query()->verified()->where('user_id', $userId)->get();

        $shared = collect();
        if (\App\Support\SchemaCache::hasColumn('user_notification_channels', 'is_platform') && !static::platformBanned($userId)) {
            $ownKeys = $own->map(fn ($c) => $c->platform . ':' . $c->chat_id)->all();
            $shared = static::query()->verified()
                ->where('is_platform', true)->where('platform_enabled', true)
                ->where('user_id', '!=', $userId)
                ->get()
                ->reject(fn ($c) => in_array($c->platform . ':' . $c->chat_id, $ownKeys, true));
        }

        return $own->concat($shared)->sortBy(fn ($c) => [$c->platform, (string) $c->title])->values();
    }

    /** Канал — чужой общий (не свой у организатора): на него действуют выключатель, запрет и правила видимости. */
    public function isSharedFor(?int $organizerId): bool
    {
        return (bool) $this->is_platform && (int) $this->user_id !== (int) $organizerId;
    }

    /** Почему общий канал нельзя использовать для этого мероприятия (null — можно). */
    public function sharedBlockReason(Event $event): ?string
    {
        if (!$this->isSharedFor($event->organizer_id)) {
            return null;
        }
        if (!$this->platform_enabled) {
            return 'platform_disabled';
        }
        if (static::platformBanned((int) $event->organizer_id)) {
            return 'organizer_banned';
        }
        if ($event->is_private || (string) ($event->visibility ?? 'public') !== 'public') {
            return 'private_event'; // приватное/закрытое мероприятие в общий публичный канал не публикуем
        }

        return null;
    }

    /** Ссылка на пост: публичный канал — t.me/username/id, закрытый (-100…) — t.me/c/id/id. */
    public static function postUrl(string $platform, string $chatId, ?string $username, string|int|null $messageId): ?string
    {
        if ($platform !== 'telegram' || !$messageId) {
            return null;
        }
        if ($username) {
            return 'https://t.me/' . ltrim($username, '@') . '/' . $messageId;
        }
        if (str_starts_with($chatId, '-100')) {
            return 'https://t.me/c/' . substr($chatId, 4) . '/' . $messageId;
        }

        return null;
    }
}
