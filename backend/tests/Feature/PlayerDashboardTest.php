<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PlayerRatingService as P;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** Дашборд «Профиль игрока» (/profile). */
class PlayerDashboardTest extends PgsqlTestCase
{
    private function player(array $attrs = []): User
    {
        return $this->makeUser(array_merge([
            'profile_completed_at' => now(),
            'birth_date'           => now()->subYears(30)->toDateString(),
            'classic_level'        => null,
            'beach_level'          => null,
            'city_id'              => null,
        ], $attrs));
    }

    private function page(User $u): string
    {
        return $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/profile')->assertOk()->getContent();
    }

    private function register(User $u, $occ): void
    {
        DB::table('event_registrations')->insert([
            'event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'user_id' => $u->id,
            'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/profile')->assertRedirect();
        $this->assertStringContainsString('login', (string) $this->get('/profile')->headers->get('Location'));
    }

    public function test_newcomer_without_games_sees_empty_states_and_no_blocks(): void
    {
        $html = $this->page($this->player());
        $this->assertStringContainsString('Профиль игрока', $html);
        $this->assertStringContainsString('Уровень не указан', $html);
        $this->assertStringContainsString('На ближайшую неделю ничего нет', $html);
        $this->assertStringContainsString('Найти игру', $html);
        $this->assertStringNotContainsString('Приглашения и запросы', $html);
        $this->assertStringNotContainsString('Мои записи', $html);
        $this->assertStringNotContainsString('Организатору', $html);
        $this->assertStringNotContainsString('Premium', $html);
    }

    public function test_player_with_level_and_registration(): void
    {
        $u = $this->player();
        P::set($u, 'classic', 3.62, 'self', $u);
        $occ = $this->classic42(['title' => 'Игра в зале Дашборд']);
        $this->register($u, $occ);

        $html = $this->page($u->fresh());
        $this->assertStringContainsString('pdash-bar', $html);
        $this->assertStringContainsString('Игра в зале Дашборд', $html);
        $this->assertStringContainsString('Мои записи', $html);
        $this->assertStringNotContainsString('На ближайшую неделю ничего нет', $html);
        $this->assertStringContainsString('/profile/rating?dir=classic', $html);
    }

    public function test_teen_without_confirmation_gets_pending_clock(): void
    {
        $t = $this->player(['birth_date' => now()->subYears(16)->toDateString()]);
        P::set($t, 'classic', 4.0, 'self', $t);
        $html = $this->page($t->fresh());
        $this->assertStringContainsString('lvlpill-pend', $html);
    }

    public function test_group_invite_block_with_counter_and_event_link(): void
    {
        $u = $this->player();
        $from = $this->player(['first_name' => 'Анна', 'last_name' => 'Сидорова']);
        $occ = $this->classic42(['title' => 'Игра для приглашения']);
        $id = DB::table('event_registration_group_invites')->insertGetId([
            'event_id' => $occ->event_id, 'group_key' => 'tk', 'from_user_id' => $from->id, 'to_user_id' => $u->id,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $html = $this->page($u);
        $this->assertStringContainsString('Приглашения и запросы', $html);
        $this->assertStringContainsString('pdash-badge">1<', $html);
        $this->assertStringContainsString('Игра для приглашения', $html);
        $this->assertStringContainsString('/events/' . $occ->event_id, $html);
        $this->assertStringContainsString('/events/' . $occ->event_id . '/group/invites/' . $id . '/accept', $html);
        $this->assertStringContainsString('Анна С.', $html);
    }

    public function test_organizer_block_only_for_organizers(): void
    {
        $this->assertStringNotContainsString('Кабинет организатора', $this->page($this->player()));
        $org = $this->player(['role' => 'organizer']);
        $html = $this->page($org);
        $this->assertStringContainsString('Организатору', $html);
        $this->assertStringContainsString('Подростки', $html);
        $this->assertStringContainsString('Кабинет организатора', $html);
    }

    public function test_premium_tile_only_when_active(): void
    {
        $u = $this->player();
        $this->assertStringNotContainsString('Premium', $this->page($u));
        $this->makePremium($u);
        $this->assertStringContainsString('Premium', $this->page($u));
    }
}
