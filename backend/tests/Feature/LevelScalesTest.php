<?php

namespace Tests\Feature;

use App\Services\LevelLabelService;
use App\Services\LevelScaleService as S;
use Tests\Support\PgsqlTestCase;

/**
 * Шкалы уровней (рейтинг 1.00–7.00): платформа, регионы, организатор, валидация, 8 уровней, дети 1–4.
 * Запуск: tools/test-pgsql.sh --filter LevelScalesTest
 */
class LevelScalesTest extends PgsqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        S::forget();
    }

    protected function tearDown(): void
    {
        S::forget();
        parent::tearDown();
    }

    private function org(int $id, int $n = 8): void
    {
        $rows = [];
        foreach (range(1, $n) as $l) {
            $rows[$l] = ['name_ru' => "О$id-$l", 'name_en' => null, 'short_ru' => null, 'short_en' => null, 'color' => '#112233', 'text_color' => null];
        }
        LevelLabelService::save('organizer', $id, $rows);
    }

    public function test_platform_scale_has_eight_levels_with_boundaries(): void
    {
        $items = S::platform()['items'];
        $this->assertCount(S::PLATFORM_LEVELS, $items);
        $this->assertSame(['1.00', '1.50', '2.00', '2.50', '3.50', '4.00', '5.00', '6.00'], array_column($items, 'rating_from'));
        $this->assertSame('Сильный', $items[5]['name_ru']);
        $this->assertSame('Полупрофи', level_name(7));
        $this->assertSame('Профи', level_name(8));
        $this->assertSame('—', level_name(9));
    }

    public function test_rating_to_level_boundaries_are_inclusive_and_top_is_included(): void
    {
        $this->assertSame(1, S::platformLevelForRating('1.00'));
        $this->assertSame(1, S::platformLevelForRating('1.49'));
        $this->assertSame(2, S::platformLevelForRating('1.50'));
        $this->assertSame(4, S::platformLevelForRating('3.49'));
        $this->assertSame(5, S::platformLevelForRating('3.50'));
        $this->assertSame(6, S::platformLevelForRating('4.00'));
        $this->assertSame(8, S::platformLevelForRating('6.00'));
        $this->assertSame(8, S::platformLevelForRating('7.00'));
    }

    public function test_region_scales_follow_boundaries(): void
    {
        $this->assertSame('Medium+', level_name(5, 'spb'));
        $this->assertSame('Medium+', level_name(6, 'spb'));
        $this->assertSame('Hard', level_name(7, 'spb'));
        $this->assertSame('Профи', level_name(8, 'spb'));
        $this->assertSame('Продвинутый', level_name(7, 'intl'));
    }

    public function test_organizer_scale_has_priority_over_region(): void
    {
        $this->org(901);
        $this->assertSame('О901-3', level_name(3, 'spb', 901));
        $this->assertSame('О901-8', level_name(8, 'standard', 901));
        $this->assertSame('#112233', level_color(2, 'standard', 901));
        $this->assertSame('Lite+', level_name(3, 'spb', 902), 'у другого организатора — шкала региона');
    }

    public function test_validation_rejects_bad_scales(): void
    {
        $ok = [['rating_from' => '1.00', 'name_ru' => 'a'], ['rating_from' => '6.99', 'name_ru' => 'b']];
        S::validateItems($ok);
        $bad = [
            [['rating_from' => '1.50', 'name_ru' => 'a'], ['rating_from' => '2.00', 'name_ru' => 'b']],
            [['rating_from' => '1.00', 'name_ru' => 'a'], ['rating_from' => '2.00', 'name_ru' => 'b'], ['rating_from' => '2.00', 'name_ru' => 'c']],
            [['rating_from' => '1.00', 'name_ru' => 'a'], ['rating_from' => '2.005', 'name_ru' => 'b']],
            [['rating_from' => '1.00', 'name_ru' => 'a'], ['rating_from' => '7.00', 'name_ru' => 'b']],
            [['rating_from' => '1.00', 'name_ru' => 'a']],
            [['rating_from' => '1.00', 'name_ru' => 'a'], ['rating_from' => '2.00', 'name_ru' => ' ']],
        ];
        foreach ($bad as $i => $items) {
            try {
                S::validateItems($items);
                $this->fail("Шкала #$i должна быть отклонена");
            } catch (\InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_save_writes_change_log_and_resets_cache(): void
    {
        $this->org(903);
        $this->assertSame(1, \DB::table('level_scale_changes')->count());
        $this->assertSame('О903-1', level_name(1, 'standard', 903));
        LevelLabelService::save('organizer', 903, []);
        $this->assertSame('Начальный', level_name(1, 'standard', 903));
    }

    public function test_api_payload_has_eight_levels_with_rating_from(): void
    {
        $p = LevelLabelService::payload(null);
        $this->assertCount(8, $p['levels']);
        $this->assertFalse($p['custom']);
        $this->assertSame(4.0, $p['levels'][5]['rating_from']);
        $this->assertArrayHasKey('name_ru', $p['levels'][0]);
        $this->assertArrayHasKey('text_color', $p['levels'][0]);
    }

    public function test_minors_can_pick_only_levels_one_to_four(): void
    {
        $this->assertSame([1, 2, 3, 4], child_levels());
        $this->assertSame(range(1, 8), level_numbers());
    }
}
