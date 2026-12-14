<?php

namespace Tests\Feature;

use App\Services\OccurrenceAnnouncementMessageBuilder;
use Tests\Support\BuildsGameEvents;
use Tests\Support\PgsqlTestCase;

/** Строка «Уровень» в анонсе: сокращённые названия и цветной кружок у каждого конца диапазона. */
class AnnouncementLevelLineTest extends PgsqlTestCase
{
    use BuildsGameEvents;

    private function levelLine(?string $min, ?string $max): string
    {
        $occ = $this->classic42();
        $occ->event->forceFill(['classic_rating_min' => $min, 'classic_rating_max' => $max])->save();
        $msg = app(OccurrenceAnnouncementMessageBuilder::class)->build($occ->fresh('event'), ['platform' => 'telegram', 'include_image' => false, 'include_registered_list' => false]);
        preg_match('/📈 Уровень: ([^\n]+)/u', $msg->text, $m);

        return $m[1] ?? '';
    }

    public function test_both_ends_have_emoji_and_short_names(): void
    {
        $this->assertSame('🟠 Ср- — 🟣 Ср+', $this->levelLine('2.00', '3.99'));
    }

    public function test_same_level_is_single_label(): void
    {
        $this->assertSame('🟠 Ср-', $this->levelLine('2.00', '2.49'));
    }

    public function test_no_limits_show_full_scale(): void
    {
        $this->assertSame('⚪️ Нач — ⚫ Проф', $this->levelLine(null, null));
    }
}
