<?php

namespace Tests\Unit;

use App\Support\NotifLinks;
use App\Support\RuCityCase;
use Tests\TestCase;

/** Ссылки в тексте уведомлений ([текст](url)) и предложный падеж города в дайджесте. */
class NotifLinksTest extends TestCase
{
    private const BODY = "• 15.12 19:00 — [Классика игра](https://volleyplay.club/events/367?occurrence=12592) (Школа)\n• 16.12 19:00 — [Чужая <b>](https://evil.example/x) (Зал)";

    public function test_strip_removes_markup_for_all_domains(): void
    {
        $this->assertSame("• 15.12 19:00 — Классика игра (Школа)\n• 16.12 19:00 — Чужая <b> (Зал)", NotifLinks::strip(self::BODY));
    }

    public function test_links_only_our_domain_in_order(): void
    {
        $l = NotifLinks::links(self::BODY);
        $this->assertCount(1, $l);
        $this->assertSame('Классика игра', $l[0]['text']);
        $this->assertSame('/events/367?occurrence=12592', NotifLinks::toPath($l[0]['url']));
        $this->assertTrue(NotifLinks::isOurUrl('https://m.volleyplay.club/a'));
        $this->assertFalse(NotifLinks::isOurUrl('https://volleyplay.club.evil.com/a'));
        $this->assertFalse(NotifLinks::isOurUrl('http://volleyplay.club/a'));
    }

    public function test_html_escapes_text_and_links_only_our_domain(): void
    {
        $h = NotifLinks::toHtml(self::BODY);
        $this->assertStringContainsString('<a href="https://volleyplay.club/events/367?occurrence=12592">Классика игра</a>', $h);
        $this->assertStringContainsString('Чужая &lt;b&gt;', $h);
        $this->assertStringNotContainsString('evil.example', $h);
        $this->assertStringNotContainsString('<b>', $h);
    }

    public function test_vk_gets_title_and_short_link_on_next_line(): void
    {
        $vk = NotifLinks::toVk(self::BODY);
        $this->assertStringContainsString("• 15.12 19:00 — Классика игра (Школа)\n   ↳ https://volleyplay.club/events/367?occurrence=12592", $vk);
        $this->assertStringNotContainsString('[', $vk);
    }

    public function test_link_builder_neutralizes_brackets(): void
    {
        $this->assertSame('[A (b)](https://volleyplay.club/x)', NotifLinks::link('A [b]', 'https://volleyplay.club/x'));
    }

    public function test_city_prepositional(): void
    {
        $this->assertSame('в Москве', RuCityCase::in('Москва'));
        $this->assertSame('в Химках', RuCityCase::in('Химки'));
        $this->assertSame('в Новосибирске', RuCityCase::in('Новосибирск'));
        $this->assertSame('в Дубне', RuCityCase::in('Дубна'));
        $this->assertSame('в городе Сестрорецк', RuCityCase::in('Сестрорецк'));
        $this->assertSame('в вашем городе', RuCityCase::in(null));
    }
}
