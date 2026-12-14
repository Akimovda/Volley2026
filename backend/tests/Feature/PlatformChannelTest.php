<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventNotificationChannel;
use App\Models\UserNotificationChannel as Ch;
use App\Services\EventNotificationChannelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsGameEvents;
use Tests\Support\PgsqlTestCase;

/** Общий канал платформы для анонсов: видимость организаторам, запрет, выключатель, приватные мероприятия, админка. */
class PlatformChannelTest extends PgsqlTestCase
{
    use BuildsGameEvents;

    private const CHAT = '-1001254514242';

    private function platformChannel(int $ownerId, bool $enabled = true): Ch
    {
        return Ch::query()->create([
            'user_id' => $ownerId, 'platform' => 'telegram', 'chat_id' => self::CHAT, 'title' => 'VolleyPlay.Club',
            'is_verified' => true, 'bot_type' => 'system', 'is_platform' => true, 'platform_enabled' => $enabled,
        ]);
    }

    public function test_organizer_sees_enabled_shared_channel_but_not_when_disabled_or_banned(): void
    {
        $owner = $this->makeUser(['role' => 'admin']);
        $org = $this->makeUser();
        $c = $this->platformChannel($owner->id);

        $this->assertTrue(Ch::availableForOrganizer($org->id)->contains('id', $c->id));

        $c->update(['platform_enabled' => false]);
        $this->assertFalse(Ch::availableForOrganizer($org->id)->contains('id', $c->id));

        $c->update(['platform_enabled' => true]);
        DB::table('platform_channel_bans')->insert(['user_id' => $org->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse(Ch::availableForOrganizer($org->id)->contains('id', $c->id));
        // владелец канала видит свою строку всегда
        $this->assertTrue(Ch::availableForOrganizer($owner->id)->contains('id', $c->id));
    }

    public function test_same_chat_connected_by_organizer_is_not_duplicated(): void
    {
        $owner = $this->makeUser(['role' => 'admin']);
        $org = $this->makeUser();
        $shared = $this->platformChannel($owner->id);
        $own = Ch::query()->create(['user_id' => $org->id, 'platform' => 'telegram', 'chat_id' => self::CHAT, 'title' => 'Мой', 'is_verified' => true, 'bot_type' => 'system']);

        $ids = Ch::availableForOrganizer($org->id)->pluck('id')->all();
        $this->assertSame([$own->id], $ids);
        $this->assertNotContains($shared->id, $ids);
    }

    public function test_store_channels_skips_shared_for_private_event_and_is_off_by_default(): void
    {
        $owner = $this->makeUser(['role' => 'admin']);
        $shared = $this->platformChannel($owner->id);
        $occ = $this->classic42();
        $event = $occ->event;
        $svc = app(EventNotificationChannelService::class);
        $mk = fn () => Request::create('/x', 'POST', ['channels' => [$shared->id]]);

        // публичное: попадает, только если организатор поставил галку
        $svc->storeChannels($event, Request::create('/x', 'POST', []));
        $this->assertSame(0, EventNotificationChannel::where('event_id', $event->id)->count());

        $svc->updateChannels($event, $mk());
        $this->assertSame(1, EventNotificationChannel::where('event_id', $event->id)->where('channel_id', $shared->id)->count());

        // приватное и закрытое — не попадает
        foreach ([['is_private' => true, 'visibility' => 'public'], ['is_private' => false, 'visibility' => 'private']] as $attrs) {
            $event->forceFill($attrs)->save();
            $svc->updateChannels($event->fresh(), $mk());
            $this->assertSame(0, EventNotificationChannel::where('event_id', $event->id)->count(), json_encode($attrs));
        }
    }

    public function test_block_reasons(): void
    {
        $owner = $this->makeUser(['role' => 'admin']);
        $shared = $this->platformChannel($owner->id);
        $event = $this->classic42()->event;
        $this->assertNull($shared->sharedBlockReason($event));

        $shared->update(['platform_enabled' => false]);
        $this->assertSame('platform_disabled', $shared->fresh()->sharedBlockReason($event));

        $shared->update(['platform_enabled' => true]);
        DB::table('platform_channel_bans')->insert(['user_id' => $event->organizer_id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('organizer_banned', $shared->fresh()->sharedBlockReason($event));

        // владелец канала публикует в свой канал без ограничений общего режима
        $ownerEvent = $event->replicate(); $ownerEvent->organizer_id = $owner->id;
        $this->assertNull($shared->fresh()->sharedBlockReason($ownerEvent));
    }

    public function test_post_url(): void
    {
        $this->assertSame('https://t.me/c/1254514242/77', Ch::postUrl('telegram', self::CHAT, null, 77));
        $this->assertSame('https://t.me/volleyclub/5', Ch::postUrl('telegram', '-1001', 'volleyclub', 5));
        $this->assertNull(Ch::postUrl('vk', '1', null, 5));
    }

    public function test_admin_page_toggle_ban_and_access(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $org = $this->makeUser();
        $c = $this->platformChannel($admin->id, false);

        $this->actingAs($org)->get('/admin/platform-channel')->assertForbidden();

        $this->actingAs($admin)->get('/admin/platform-channel')->assertOk()->assertSee('Общий канал платформы');
        $this->actingAs($admin)->post("/admin/platform-channel/{$c->id}/toggle", ['enabled' => 1])->assertRedirect();
        $this->assertTrue((bool) $c->fresh()->platform_enabled);

        $this->actingAs($admin)->post('/admin/platform-channel/ban', ['user' => (string) $org->id, 'reason' => 'спам'])->assertRedirect();
        $this->assertTrue(Ch::platformBanned($org->id));
        $this->actingAs($admin)->delete("/admin/platform-channel/ban/{$org->id}")->assertRedirect();
        $this->assertFalse(Ch::platformBanned($org->id));
    }

    public function test_channels_state_signature_changes_when_a_channel_is_bound(): void
    {
        $user = $this->makeUser();
        $sig = fn () => $this->actingAs($user)->getJson('/user/profile/notification-channels/state')->assertOk()->json('sig');

        $before = $sig();
        $this->assertSame($before, $sig());
        Ch::query()->create(['user_id' => $user->id, 'platform' => 'max', 'chat_id' => '-1', 'title' => 'x', 'is_verified' => true, 'bot_type' => 'system']);
        $this->assertNotSame($before, $sig());
        $this->getJson('/user/profile/notification-channels/state')->assertOk(); // та же сессия
    }
}
