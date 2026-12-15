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

    public function test_platform_has_eight_levels_and_no_child_event_restriction(): void
    {
        $this->assertSame(range(1, 8), level_numbers());
        $this->assertFalse(function_exists('child_event_levels'));
    }

    // ── Подростки: общие правила рейтинга и уровня (решение 15.12) ──────────────

    private function teen(int $level, array $extra = []): \App\Models\User
    {
        $u = $this->makeUser(array_merge(['birth_date' => now()->subYears(15)->toDateString(), 'classic_level' => $level], $extra));
        if (!array_key_exists('classic_rating', $extra)) {
            \App\Services\PlayerRatingService::setFromLevel($u, 'classic', $level, 'self', $u);
        }
        // «опытный» игрок (5+ матчей): надёжная сила = рейтинг; тесты проверяют потолок подростка отдельно от допуска по надёжной силе
        $u->forceFill(['classic_rating_games' => 5])->save();

        return $u->fresh();
    }

    private function adult(int $level): \App\Models\User
    {
        $u = $this->makeUser(['birth_date' => now()->subYears(30)->toDateString(), 'classic_level' => $level]);
        \App\Services\PlayerRatingService::setFromLevel($u, 'classic', $level, 'self', $u);
        $u->forceFill(['classic_rating_games' => 5])->save();

        return $u->fresh();
    }

    private function minClassic(int $min): \App\Models\EventOccurrence
    {
        $occ = $this->classic42();
        $occ->event->forceFill(['classic_rating_min' => \App\Services\LevelScaleService::platformRange($min)['from'] ?? null])->save();

        return $occ->fresh(['event.gameSettings']);
    }

    public function test_teen_level_counts_in_full_like_adult(): void
    {
        $u = $this->teen(6);
        $this->assertSame(6, S::effectiveLevel($u, 'classic'), 'потолка «Средний» у подростка нет');
        $this->assertSame(6, (int) $u->classic_level);
        $this->assertSame(S::effectiveLevel($this->adult(6), 'classic'), S::effectiveLevel($u, 'classic'));
    }

    public function test_teen_with_strong_level_joins_middle_plus_game_immediately(): void
    {
        $occ = $this->minClassic(5); // «от Средний+»
        $teen = $this->teen(6);
        $this->joinHttp($teen, $occ, 'outside')->assertSuccessful();
        $this->assertTrue($this->isActive($occ, $teen));
    }

    public function test_adult_with_same_level_passes_immediately(): void
    {
        $occ = $this->minClassic(5);
        $adult = $this->adult(6);
        $this->joinHttp($adult, $occ, 'outside')->assertSuccessful();
        $this->assertTrue($this->isActive($occ, $adult));
    }

    public function test_rating_service_self_reset_and_organizer_confirm(): void
    {
        $P = \App\Services\PlayerRatingService::class;
        $org = $this->ratingActor();
        $u = $this->teen(3, ['classic_rating' => 2.25, 'classic_rating_confirmed_at' => now()]);

        // подросток сам выбирает «Сильный» (как и взрослый)
        $P::setFromLevel($u, 'classic', 6, 'self', $u);

        // правка рейтинга организатором подтверждает
        $P::set($u->fresh(), 'classic', 5.50, 'organizer', $org);
        $this->assertNotNull($u->fresh()->classic_rating_confirmed_at);
        $this->assertSame($org->id, (int) $u->fresh()->classic_rating_confirmed_by);
    }

    public function test_confirm_endpoint_requires_organizer_and_confirms(): void
    {
        $teen = $this->teen(6);
        $plain = $this->makeUser();
        $this->actingAs($plain)->post(route('users.confirm-level', $teen), ['direction' => 'classic'])->assertForbidden();
        $this->assertNull($teen->fresh()->classic_rating_confirmed_at);

        $this->actingAs($this->ratingActor())->post(route('users.confirm-level', $teen), ['direction' => 'classic'])->assertRedirect();
        $this->assertNotNull($teen->fresh()->classic_rating_confirmed_at);
    }

    public function test_city_notification_filter_includes_teen_like_adult(): void
    {
        $teen = $this->teen(6, ['city_id' => null]);
        $adult = $this->adult(6);
        $q = \App\Models\User::query()->whereIn('id', [$teen->id, $adult->id]);
        \App\Jobs\NotifyCityAboutNewEventJob::applyLevelRange($q, 'classic', '3.50', null, false);
        $this->assertEqualsCanonicalizing([$teen->id, $adult->id], $q->pluck('id')->all());
    }

    public function test_event_forms_have_rating_range_fields(): void
    {
        $res = $this->actingAs($this->organizer())->get('/events/create');
        $res->assertOk();
        foreach (['classic_rating_min', 'classic_rating_max', 'beach_rating_min', 'beach_rating_max'] as $name) {
            $this->assertStringContainsString('name="' . $name . '"', $res->getContent(), "$name нет в форме");
        }
    }
}
