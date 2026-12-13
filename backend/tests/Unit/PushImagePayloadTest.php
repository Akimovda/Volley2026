<?php

namespace Tests\Unit;

use App\Services\NotificationDeliverySender;
use App\Services\Push\FcmChannel;
use Tests\TestCase;

/** Картинка в push: FCM notification.image и отбор типов/URL для image_url. */
class PushImagePayloadTest extends TestCase
{
    public function test_fcm_adds_notification_image_only_for_https(): void
    {
        $fcm = new FcmChannel();
        $m = $fcm->buildMessage('tok', 'T', 'B', ['type' => 'organizer_broadcast', 'image_url' => 'https://volleyplay.club/storage/a.jpg']);
        $this->assertSame('https://volleyplay.club/storage/a.jpg', $m['message']['notification']['image']);
        $this->assertSame('https://volleyplay.club/storage/a.jpg', $m['message']['data']['image_url']);

        $m = $fcm->buildMessage('tok', 'T', 'B', ['image_url' => 'http://insecure/a.jpg']);
        $this->assertArrayNotHasKey('image', $m['message']['notification']);

        $m = $fcm->buildMessage('tok', 'T', 'B', []);
        $this->assertArrayNotHasKey('image', $m['message']['notification']);
    }

    public function test_push_image_url_only_for_broadcast_types(): void
    {
        $s = new NotificationDeliverySender();
        $ref = new \ReflectionMethod($s, 'pushImageUrl');
        $ref->setAccessible(true);
        $img = 'https://volleyplay.club/storage/a.jpg';
        $this->assertSame($img, $ref->invoke($s, ['template_code' => 'organizer_broadcast', 'image_url' => $img]));
        $this->assertSame($img, $ref->invoke($s, ['template_code' => 'admin_broadcast', 'image_url' => $img]));
        $this->assertNull($ref->invoke($s, ['template_code' => 'event_reminder', 'image_url' => $img]));
        $this->assertNull($ref->invoke($s, ['template_code' => 'organizer_broadcast', 'image_url' => 'http://x/a.jpg']));
        $this->assertNull($ref->invoke($s, ['template_code' => 'organizer_broadcast']));
    }
}
