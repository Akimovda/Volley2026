<?php

namespace Tests\Feature;

use App\Services\NotificationDeliverySender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsGameEvents;
use Tests\Support\PgsqlTestCase;

/** Дайджест со ссылками [название](url): Telegram/MAX — <a>, VK — «название + ссылка строкой», остальным — чистый текст. */
class NotifLinksDeliveryTest extends PgsqlTestCase
{
    use BuildsGameEvents;

    private const BODY = "На этой неделе в Москве 1 игра:\n\n• 15.12 19:00 — [Классика игра <1>](https://volleyplay.club/events/367?occurrence=12592) (Школа)";

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.vk.community_token' => 'vk-token', 'services.max.bot_token' => 'max-token', 'services.max.api_base_url' => 'https://max.test', 'services.telegram.bot_token' => 'tg-token']);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response(['ok' => true, 'response' => 1], 200)]);
    }

    private function delivery(string $channel, array $userAttrs): int
    {
        $u = $this->makeUser($userAttrs);

        return (int) DB::table('notification_deliveries')->insertGetId([
            'user_id' => $u->id, 'type' => 'weekly_digest', 'channel' => $channel, 'status' => 'pending',
            'dedupe_key' => 'lnk-' . $channel . '-' . uniqid(), 'attempts' => 0, 'scheduled_at' => now(),
            'payload' => json_encode(['template_code' => 'weekly_digest', 'occurrence_date' => null, 'occurrence_time' => null, 'title' => '🏐 На этой неделе 1 игра рядом с вами', 'body' => self::BODY, 'format' => 'plain']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_telegram_gets_html_anchor_and_escaped_text(): void
    {
        $id = $this->delivery('telegram', ['telegram_notify_chat_id' => '777']);
        app(NotificationDeliverySender::class)->sendById($id);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'sendMessage')
            && ($r['parse_mode'] ?? null) === 'HTML'
            && str_contains($r['text'], '<b><a href="https://volleyplay.club/events/367?occurrence=12592">Классика игра &lt;1&gt;</a></b>')
            && ($r['disable_web_page_preview'] ?? null) === true);
        $this->assertSame('sent', DB::table('notification_deliveries')->where('id', $id)->value('status'));
    }

    public function test_max_gets_html_format(): void
    {
        $id = $this->delivery('max', ['max_chat_id' => '555']);
        app(NotificationDeliverySender::class)->sendById($id);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/messages')
            && ($r['format'] ?? null) === 'html'
            && str_contains($r['text'], '<a href="https://volleyplay.club/events/367?occurrence=12592">Классика игра &lt;1&gt;</a>'));
    }

    public function test_vk_gets_plain_title_and_link_line(): void
    {
        $id = $this->delivery('vk', ['vk_notify_user_id' => '123']);
        app(NotificationDeliverySender::class)->sendById($id);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'messages.send')
            && str_contains($r['message'], "Классика игра <1> (Школа)\n   ↳ https://volleyplay.club/events/367?occurrence=12592")
            && !str_contains($r['message'], ']('));
    }
}
