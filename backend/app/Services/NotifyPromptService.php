<?php

namespace App\Services;

use App\Models\User;

/**
 * Подсказка «Подключите MAX или Telegram»: карточка на ленте и строка после записи.
 * Состояние хранится в колонках users (notify_card_hidden_until, notify_card_dismiss_count, notify_line_shown_at).
 */
class NotifyPromptService
{
    public const SOURCES = ['card', 'after_signup', 'settings'];
    public const CARD_HIDE_DAYS = 14;
    public const CARD_MAX_DISMISSALS = 3;
    public const LINE_INTERVAL_DAYS = 7;

    public static function normalizeSource(mixed $source): string
    {
        $s = is_string($source) ? $source : '';

        return in_array($s, self::SOURCES, true) ? $s : 'settings';
    }

    /** Есть ли у человека рабочий мессенджер-канал (MAX или Telegram). */
    public function hasChannel(User $user): bool
    {
        $tg = !empty($user->telegram_notify_chat_id) && $user->telegram_notifications_enabled !== false;
        $max = !empty($user->max_chat_id) && (bool) $user->max_notifications_enabled;

        return $tg || $max;
    }

    public function shouldShowCard(User $user): bool
    {
        if ($this->hasChannel($user)) {
            return false;
        }
        if ((int) $user->notify_card_dismiss_count >= self::CARD_MAX_DISMISSALS) {
            return false;
        }

        return $user->notify_card_hidden_until === null || $user->notify_card_hidden_until->isPast();
    }

    public function dismissCard(User $user): void
    {
        $user->forceFill([
            'notify_card_dismiss_count' => (int) $user->notify_card_dismiss_count + 1,
            'notify_card_hidden_until' => now()->addDays(self::CARD_HIDE_DAYS),
        ])->saveQuietly();
    }

    /** Строка после записи: true — показать (и сразу отметить показанной); не чаще раза в 7 дней. */
    public function consumeLine(User $user): bool
    {
        if ($this->hasChannel($user)) {
            return false;
        }
        if ($user->notify_line_shown_at !== null && $user->notify_line_shown_at->gt(now()->subDays(self::LINE_INTERVAL_DAYS))) {
            return false;
        }
        $user->forceFill(['notify_line_shown_at' => now()])->saveQuietly();

        return true;
    }
}
