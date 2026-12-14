<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Support\PgsqlTestCase;

/** Блок «Ваш уровень и рейтинг» в редактировании профиля: рендер и серверная защита подтверждённого уровня. */
class ProfileLevelBlockTest extends PgsqlTestCase
{
    private function adult(array $a = []): User
    {
        return $this->makeUser(array_merge(['profile_completed_at' => now(), 'birth_date' => now()->subYears(30)->toDateString()], $a));
    }

    public function test_block_renders_instead_of_carousel(): void
    {
        $u = $this->adult(['classic_rating' => 3.12, 'classic_level' => 4, 'classic_rating_games' => 2, 'classic_rating_source' => 'self']);
        $html = $this->actingAs($u)->get('/profile/complete')->assertOk()->getContent();

        $this->assertStringContainsString('Ваш уровень и рейтинг', $html);
        $this->assertStringContainsString('name="classic_level"', $html);
        $this->assertStringContainsString('name="beach_level"', $html);
        $this->assertStringContainsString('name="classic_primary_position"', $html);
        $this->assertStringContainsString('name="beach_mode"', $html);
        $this->assertStringNotContainsString('levelmark-wrap-classic', $html);
        $this->assertStringNotContainsString('levelmark-wrap-beach', $html);
        // не подтверждён → карточка теста есть
        $this->assertStringContainsString('lvb-test', $html);
    }

    public function test_confirmed_rating_locks_level_ui_and_server(): void
    {
        $u = $this->adult(['classic_rating' => 4.50, 'classic_level' => 6, 'classic_rating_games' => 7, 'classic_rating_source' => 'games']);
        $html = $this->actingAs($u)->get('/profile/complete')->assertOk()->getContent();
        $this->assertStringContainsString('Изменить его вручную может только организатор', $html);
        $this->assertStringContainsString('style="display:none" disabled>', $html);

        $this->actingAs($u)->post(route('profile.extra.update'), ['classic_level' => 2])->assertSessionHasNoErrors();
        $u->refresh();
        $this->assertSame(6, (int) $u->classic_level);
        $this->assertEquals(4.50, (float) $u->classic_rating);
    }

    public function test_unconfirmed_level_still_changes_by_self(): void
    {
        $u = $this->adult(['classic_rating' => 3.00, 'classic_level' => 4, 'classic_rating_games' => 1, 'classic_rating_source' => 'self']);
        $this->actingAs($u)->post(route('profile.extra.update'), ['classic_level' => 5])->assertSessionHasNoErrors();
        $this->assertSame(5, (int) $u->refresh()->classic_level);
    }
}
