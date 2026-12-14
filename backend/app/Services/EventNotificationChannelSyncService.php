<?php

namespace App\Services;

use App\Models\Event;
use App\Models\UserNotificationChannel;

class EventNotificationChannelSyncService
{
    public function sync(Event $event, array $payload, int $ownerUserId): void
    {
        $channelIds = collect($payload['channel_ids'] ?? [])
            ->map(fn ($v) => (int) $v)
            ->filter(fn ($v) => $v > 0)
            ->unique()
            ->values();

        $allowedChannelIds = UserNotificationChannel::availableForOrganizer($ownerUserId)
            ->whereIn('id', $channelIds->all())
            ->filter(fn ($c) => $c->sharedBlockReason($event) === null)
            ->pluck('id');

        $event->notificationChannels()->delete();

        foreach ($allowedChannelIds as $channelId) {
            $event->notificationChannels()->create([
                'channel_id' => (int) $channelId,
                'notification_type' => 'registration_open',
                'use_private_link' => (bool) ($payload['use_private_link'] ?? false),
                'silent' => (bool) ($payload['silent'] ?? false),
                'update_message' => (bool) ($payload['update_message'] ?? true),
                'include_image' => (bool) ($payload['include_image'] ?? true),
                'include_registered_list' => (bool) ($payload['include_registered_list'] ?? true),
                'include_description' => array_key_exists('include_description', $payload) ? (bool) $payload['include_description'] : null,
                'repeat_interval_days' => in_array((int) ($payload['repeat_interval_days'] ?? 0), \App\Models\EventNotificationChannel::REPEAT_DAYS, true) ? (int) $payload['repeat_interval_days'] : null,
            ]);
        }
    }
}
