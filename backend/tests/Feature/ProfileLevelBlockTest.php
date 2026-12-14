<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Support\PgsqlTestCase;

/** Блок «Ваш уровень и рейтинг» в редактировании профиля: рендер и серверная защита подтверждённого уровня. */
class ProfileLevelBlockTest extends PgsqlTestCase
{
    private function adult(array $a = []): User
    {
        return $this->makeUser(array_merge(['phone' => '+7999' . random_int(1000000, 9999999), 'profile_completed_at' => now(), 'birth_date' => now()->subYears(30)->toDateString()], $a));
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

    public function test_first_fill_is_selectable_and_saves(): void
    {
        $u = $this->adult(['classic_level' => null, 'classic_rating' => null]);
        $html = $this->actingAs($u)->get('/profile/complete')->assertOk()->getContent();
        $this->assertStringNotContainsString('Уровень меняется по рейтинговым играм', $html);
        $this->assertStringContainsString('level-test?sport=classic', $html);
        $this->assertStringContainsString('class="lvb-step"', $html);

        $this->actingAs($u)->post(route('profile.extra.update'), ['classic_level' => 5])->assertSessionHasNoErrors();
        $this->assertSame(5, (int) $u->refresh()->classic_level);
    }

    public function test_level_not_saved_without_birth_date(): void
    {
        $u = $this->adult(['classic_level' => null, 'classic_rating' => null, 'birth_date' => null]);
        $this->actingAs($u)->post(route('profile.extra.update'), ['classic_level' => 5]);
        $this->assertNull($u->refresh()->classic_level);

        // дата рождения указана в этом же запросе — уровень сохраняется
        $this->actingAs($u)->post(route('profile.extra.update'), ['birth_date' => '1992-04-04', 'classic_level' => 5]);
        $this->assertSame(5, (int) $u->refresh()->classic_level);
    }

    public function test_after_first_fill_player_cannot_change_level_provisional_or_confirmed(): void
    {
        foreach ([2, 7] as $games) {
            $u = $this->adult(['beach_level' => 3, 'beach_rating' => 2.25, 'beach_rating_source' => 'self', 'classic_rating' => 4.50, 'classic_level' => 6, 'classic_rating_games' => $games, 'classic_rating_source' => $games >= 5 ? 'games' : 'self']);
            $html = $this->actingAs($u)->get('/profile/complete')->assertOk()->getContent();
            $this->assertStringContainsString('Уровень меняется по рейтинговым играм', $html);
            $this->assertStringNotContainsString('level-test?sport=', $html);
            $this->assertStringNotContainsString('class="lvb-step"', $html);
            $this->assertStringContainsString('style="display:none" disabled>', $html);

            $this->actingAs($u)->post(route('profile.extra.update'), ['classic_level' => 2])->assertSessionHasNoErrors();
            $u->refresh();
            $this->assertSame(6, (int) $u->classic_level);
            $this->assertEquals(4.50, (float) $u->classic_rating);
        }
    }

    public function test_admin_changes_level_in_other_profile(): void
    {
        $p = $this->adult(['classic_rating' => 4.50, 'classic_level' => 6, 'classic_rating_games' => 7, 'classic_rating_source' => 'games']);
        $admin = $this->makeUser(['role' => 'admin']);
        $html = $this->actingAs($admin)->get('/profile/complete?user_id=' . $p->id)->assertOk()->getContent();
        $this->assertStringNotContainsString('Уровень меняется по рейтинговым играм', $html);
        $this->actingAs($admin)->post(route('profile.extra.update'), ['user_id' => $p->id, 'classic_level' => 3])->assertSessionHasNoErrors();
        $this->assertSame(3, (int) $p->refresh()->classic_level);
    }
}
