<?php

namespace Tests\Feature;

use App\Services\NotifyPromptService;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** Подсказка «Подключите MAX или Telegram»: карточка, «Не сейчас», строка после записи, источник подключения. */
class NotifyPromptTest extends PgsqlTestCase
{
    private function player(array $attrs = []): \App\Models\User
    {
        return $this->makeUser(array_merge(['profile_completed_at' => now()], $attrs));
    }

    public function test_card_shown_without_channel_and_hidden_with_channel(): void
    {
        $svc = app(NotifyPromptService::class);
        $this->assertTrue($svc->shouldShowCard($this->player()));
        $this->assertFalse($svc->shouldShowCard($this->player(['max_chat_id' => '123', 'max_notifications_enabled' => true])));
        $this->assertFalse($svc->shouldShowCard($this->player(['telegram_notify_chat_id' => '456'])));
    }

    public function test_dismiss_hides_14_days_and_stops_after_third(): void
    {
        $svc = app(NotifyPromptService::class);
        $u = $this->player();
        $this->actingAs($u)->postJson('/profile/notify-prompt/dismiss')->assertOk();
        $u->refresh();
        $this->assertSame(1, (int) $u->notify_card_dismiss_count);
        $this->assertFalse($svc->shouldShowCard($u));
        $this->assertTrue($u->notify_card_hidden_until->between(now()->addDays(13), now()->addDays(14)->addMinute()));

        $u->forceFill(['notify_card_hidden_until' => now()->subMinute()])->save();
        $this->assertTrue($svc->shouldShowCard($u->fresh()));

        $u->forceFill(['notify_card_dismiss_count' => 3, 'notify_card_hidden_until' => now()->subDay()])->save();
        $this->assertFalse($svc->shouldShowCard($u->fresh()));
    }

    public function test_line_not_more_than_once_per_7_days(): void
    {
        $svc = app(NotifyPromptService::class);
        $u = $this->player();
        $this->assertTrue($svc->consumeLine($u));
        $this->assertFalse($svc->consumeLine($u->fresh()));
        $u->forceFill(['notify_line_shown_at' => now()->subDays(8)])->save();
        $this->assertTrue($svc->consumeLine($u->fresh()));
        $this->assertFalse($svc->consumeLine($this->player(['max_chat_id' => '1', 'max_notifications_enabled' => true])));
    }

    public function test_generate_link_stores_source_with_token(): void
    {
        config(['services.max.bot_id' => 'testbot', 'services.telegram.bot_username' => 'testbot']);
        $u = $this->player();
        $this->actingAs($u)->postJson('/profile/max/generate-link', ['kind' => 'personal', 'source' => 'card'])->assertOk();
        $meta = json_decode((string) DB::table('max_bindings')->where('user_id', $u->id)->value('meta'), true);
        $this->assertSame('card', $meta['source']);

        $this->actingAs($u)->postJson('/profile/telegram/generate-link', ['source' => 'after_signup'])->assertOk();
        $this->assertSame('after_signup', DB::table('telegram_notify_bindings')->where('user_id', $u->id)->value('source'));

        $this->actingAs($u)->postJson('/profile/telegram/generate-link', ['source' => 'junk'])->assertOk();
        $this->assertSame('settings', DB::table('telegram_notify_bindings')->where('user_id', $u->id)->whereNull('used_at')->value('source'));
    }

    public function test_events_page_has_card_buttons_in_order_max_then_telegram(): void
    {
        $html = $this->actingAs($this->player())->withHeader('Accept-Language', 'ru')->get('/events')->assertOk()->getContent();
        $this->assertStringContainsString('Напомнить об игре? Подключите MAX или Telegram.', $html);
        $this->assertLessThan(strpos($html, 'data-vpn-connect="telegram"'), strpos($html, 'data-vpn-connect="max"'));

        $html = $this->actingAs($this->player(['max_chat_id' => '9', 'max_notifications_enabled' => true]))->get('/events')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="vpn-card"', $html);
    }
}
