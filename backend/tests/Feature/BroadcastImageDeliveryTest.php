<?php

namespace Tests\Feature;

use App\Services\NotificationDeliverySender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsGameEvents;
use Tests\Support\PgsqlTestCase;

/** Картинка рассылки в VK (загрузка фото + attachment) и MAX (вложение image с payload url). */
class BroadcastImageDeliveryTest extends PgsqlTestCase
{
    use BuildsGameEvents;

    private const IMG = 'https://volleyplay.club/storage/broadcasts/2026/12/x.jpg';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.vk.community_token' => 'vk-token', 'services.max.bot_token' => 'max-token', 'services.max.api_base_url' => 'https://max.test']);
    }

    private function delivery(string $channel, array $userAttrs, string $body = 'Текст'): int
    {
        $u = $this->makeUser($userAttrs);

        return (int) DB::table('notification_deliveries')->insertGetId([
            'user_id' => $u->id, 'type' => 'admin_broadcast', 'channel' => $channel, 'status' => 'pending',
            'dedupe_key' => 'bc-img-' . $channel . '-' . uniqid(), 'attempts' => 0, 'scheduled_at' => now(),
            'payload' => json_encode(['template_code' => 'admin_broadcast', 'occurrence_date' => null, 'occurrence_time' => null, 'title' => 'Рейтинг', 'body' => $body, 'image_url' => self::IMG, 'button_text' => 'Мой рейтинг', 'button_url' => 'https://volleyplay.club/profile']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function vkFake(bool $uploadServerOk = true): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory()); // в базовом тесте уже есть общий Http::fake — берём свежую фабрику
        Http::fake([
            self::IMG => Http::response('JPEG-DATA-BYTES', 200),
            'api.vk.com/method/photos.getMessagesUploadServer' => $uploadServerOk
                ? Http::response(['response' => ['upload_url' => 'https://upload.vk.test/u']])
                : Http::response(['error' => ['error_code' => 27, 'error_msg' => 'Group authorization failed']]),
            'upload.vk.test/*' => Http::response(['server' => 1, 'photo' => '[{}]', 'hash' => 'h']),
            'api.vk.com/method/photos.saveMessagesPhoto' => Http::response(['response' => [['owner_id' => -5, 'id' => 77, 'access_key' => 'ak']]]),
            'api.vk.com/method/messages.send' => Http::response(['response' => 1]),
        ]);
    }

    public function test_vk_gets_the_photo_attachment(): void
    {
        $this->vkFake();
        $id = $this->delivery('vk', ['vk_notify_user_id' => '123']);
        app(NotificationDeliverySender::class)->sendById($id);
        foreach (Http::recorded() as $p) { fwrite(STDERR, 'REC: ' . $p[0]->url() . ' ' . substr(json_encode($p[0]->data(), JSON_UNESCAPED_UNICODE), 0, 160) . ' => ' . substr($p[1]->body(), 0, 80) . "\n"); }
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'messages.send') && ($r['attachment'] ?? null) === 'photo-5_77_ak' && ($r['peer_id'] ?? null) == 123);
        $this->assertSame('sent', DB::table('notification_deliveries')->where('id', $id)->value('status'));
    }

    public function test_vk_falls_back_to_text_when_photo_upload_is_not_allowed(): void
    {
        $this->vkFake(false);
        $id = $this->delivery('vk', ['vk_notify_user_id' => '123']);
        app(NotificationDeliverySender::class)->sendById($id);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'messages.send') && !isset($r['attachment']));
        $this->assertSame('sent', DB::table('notification_deliveries')->where('id', $id)->value('status'));
    }

    public function test_max_sends_image_by_url_payload(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['max.test/*' => Http::response(['message' => ['body' => ['mid' => 'm']]], 200)]);
        $id = $this->delivery('max', ['max_chat_id' => '555']);
        app(NotificationDeliverySender::class)->sendById($id);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/messages') && (($r['attachments'][0]['type'] ?? '') === 'image') && (($r['attachments'][0]['payload']['url'] ?? '') === self::IMG));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/uploads'));
        $this->assertSame('sent', DB::table('notification_deliveries')->where('id', $id)->value('status'));
    }

    public function test_telegram_long_text_is_one_message_with_image_preview_above(): void
    {
        config(['services.telegram.bot_token' => 'tg-token']);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []], 200)]);
        $id = $this->delivery('telegram', ['telegram_notify_chat_id' => '777'], str_repeat('Длинный текст рассылки. ', 60));
        app(NotificationDeliverySender::class)->sendById($id);
        Http::assertSent(function (Request $r) {
            $lp = json_decode((string) ($r['link_preview_options'] ?? ''), true);

            return str_contains($r->url(), 'sendMessage') && mb_strlen((string) $r['text']) > 1024 && isset($r['reply_markup'])
                && ($lp['url'] ?? '') === self::IMG && ($lp['show_above_text'] ?? false) === true;
        });
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'sendPhoto'));
        $this->assertSame('sent', DB::table('notification_deliveries')->where('id', $id)->value('status'));
    }

    public function test_telegram_long_text_falls_back_to_photo_plus_message_when_preview_rejected(): void
    {
        config(['services.telegram.bot_token' => 'tg-token']);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function (Request $r) {
            if (str_contains($r->url(), 'sendMessage') && isset($r['link_preview_options'])) {
                return Http::response(['ok' => false, 'description' => 'Bad Request: wrong link preview'], 400);
            }

            return Http::response(['ok' => true, 'result' => []], 200);
        });
        $id = $this->delivery('telegram', ['telegram_notify_chat_id' => '777'], str_repeat('Длинный текст рассылки. ', 60));
        app(NotificationDeliverySender::class)->sendById($id);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'sendPhoto') && !isset($r['caption']));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'sendMessage') && !isset($r['link_preview_options']) && isset($r['reply_markup']));
        $this->assertSame('sent', DB::table('notification_deliveries')->where('id', $id)->value('status'));
    }

    public function test_telegram_short_text_keeps_caption(): void
    {
        config(['services.telegram.bot_token' => 'tg-token']);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []], 200)]);
        $id = $this->delivery('telegram', ['telegram_notify_chat_id' => '777']);
        app(NotificationDeliverySender::class)->sendById($id);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'sendPhoto') && isset($r['caption']) && isset($r['reply_markup']));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'sendMessage'));
    }

    public function test_app_notifications_api_returns_image_url_for_broadcast(): void
    {
        $u = $this->makeUser([]);
        $with = \App\Models\UserNotification::query()->create(['user_id' => $u->id, 'type' => 'admin_broadcast', 'title' => 'Рейтинг', 'body' => 'Текст',
            'payload' => ['image_url' => self::IMG, 'button_text' => 'Мой рейтинг', 'button_url' => 'https://volleyplay.club/profile']]);
        $bad = \App\Models\UserNotification::query()->create(['user_id' => $u->id, 'type' => 'admin_broadcast', 'title' => 'X', 'body' => 'Y',
            'payload' => ['image_url' => 'javascript:alert(1)']]);
        $data = collect($this->actingAs($u)->getJson('/api/notifications')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame(self::IMG, $data[$with->id]['image_url']);
        $this->assertSame('Мой рейтинг', $data[$with->id]['button_text']);
        $this->assertNull($data[$bad->id]['image_url']);
    }
}
