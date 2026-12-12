<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** Самоназначение организатором вместо заявки: окно, согласие, роль, уведомление админам, отзыв. */
class OrganizerBecomeTest extends PgsqlTestCase
{
    private function player(array $attrs = []): User
    {
        return $this->makeUser(array_merge([
            'profile_completed_at' => now(),
            'birth_date'           => now()->subYears(30)->toDateString(),
        ], $attrs));
    }

    private function admin(): User
    {
        $a = $this->makeUser(['profile_completed_at' => now()]);
        $a->forceFill(['role' => 'admin'])->save();

        return $a->fresh();
    }

    public function test_guest_is_sent_to_login_then_window_via_intended(): void
    {
        $this->get('/events/create')->assertRedirect();
        $this->assertStringContainsString('login', (string) $this->get('/events/create')->headers->get('Location'));
    }

    public function test_player_create_event_shows_window_instead_of_settings_request(): void
    {
        $u = $this->player();
        $this->actingAs($u)->get('/events/create')->assertRedirect(route('organizer.become'));
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/organizer/become')->assertOk()->getContent();
        $this->assertStringContainsString('Хотите стать организатором?', $html);
        $this->assertStringContainsString('Да, хочу!', $html);
        $this->assertStringContainsString('Не сейчас', $html);
        $this->assertStringContainsString('#organizer-rules', $html);
    }

    public function test_adult_with_checkbox_becomes_organizer_and_admins_are_notified(): void
    {
        $admin1 = $this->admin();
        $admin2 = $this->admin();
        $u = $this->player();

        $this->actingAs($u)->post('/organizer/become', ['accept_rules' => '1'])->assertRedirect(route('events.create'));

        $u = $u->fresh();
        $this->assertSame('organizer', $u->role);
        $this->assertNotNull($u->organizer_rules_accepted_at);
        // побочный эффект UserObserver: уведомления о записях включены
        $this->assertTrue((bool) $u->notify_player_registrations);

        foreach ([$admin1, $admin2] as $a) {
            $n = DB::table('user_notifications')->where('user_id', $a->id)->where('type', 'organizer_self_assigned')->first();
            $this->assertNotNull($n, 'уведомление админу #' . $a->id);
            $this->assertStringContainsString((string) $u->id, (string) $n->title);
            $this->assertStringContainsString(route('admin.users.show', $u), (string) $n->payload);
            $this->assertStringContainsString('Открыть профиль игрока', (string) $n->payload);
            $this->assertStringNotContainsString('http', (string) $n->body, 'в тексте нет ссылки — только кнопка');
        }

        $audit = DB::table('admin_audits')->where('action', 'user.role.self_assign')->where('target_id', (string) $u->id)->first();
        $this->assertNotNull($audit);
        $this->assertStringContainsString('самоназначение организатором', (string) $audit->meta);
    }

    public function test_without_checkbox_role_is_not_granted(): void
    {
        $u = $this->player();
        $this->actingAs($u)->post('/organizer/become')->assertSessionHasErrors('accept_rules');
        $this->assertSame('user', $u->fresh()->role);
        $this->assertNull($u->fresh()->organizer_rules_accepted_at);
    }

    public function test_minor_has_no_button_and_cannot_self_assign(): void
    {
        $u = $this->player(['birth_date' => now()->subYears(15)->toDateString()]);
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/organizer/become')->assertOk()->getContent();
        $this->assertStringNotContainsString('Да, хочу!', $html);
        $this->assertStringContainsString('младше 18 назначается вручную', $html);
        $this->assertStringContainsString(route('help'), $html);

        $this->actingAs($u)->post('/organizer/become', ['accept_rules' => '1'])->assertRedirect(route('organizer.become'));
        $this->assertSame('user', $u->fresh()->role);
    }

    public function test_without_birth_date_asked_to_fill_it(): void
    {
        $u = $this->player(['birth_date' => null]);
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/organizer/become')->assertOk()->getContent();
        $this->assertStringNotContainsString('Да, хочу!', $html);
        $this->assertStringContainsString('укажите дату рождения', $html);
        $this->actingAs($u)->post('/organizer/become', ['accept_rules' => '1'])->assertRedirect(route('organizer.become'));
        $this->assertSame('user', $u->fresh()->role);
    }

    public function test_organizer_goes_straight_to_event_creation(): void
    {
        $u = $this->player();
        $u->forceFill(['role' => 'organizer'])->save();
        $this->actingAs($u)->get('/organizer/become')->assertRedirect(route('events.create'));
        $this->actingAs($u)->post('/organizer/become', ['accept_rules' => '1'])->assertRedirect(route('events.create'));
    }

    public function test_admin_can_revoke_role_from_user_card_with_audit(): void
    {
        $admin = $this->admin();
        $u = $this->player();
        $this->actingAs($u)->post('/organizer/become', ['accept_rules' => '1']);

        $html = $this->actingAs($admin)->get(route('admin.users.show', $u))->assertOk()->getContent();
        $this->assertStringContainsString('Отозвать роль организатора', $html);

        $this->actingAs($admin)->post(route('admin.users.role.update', $u), ['role' => 'user', 'note' => 'отзыв роли организатора'])->assertRedirect();
        $this->assertSame('user', $u->fresh()->role);
        $this->assertTrue(DB::table('admin_audits')->where('action', 'user.role.update')->where('target_id', (string) $u->id)->exists());
    }

    public function test_settings_has_no_organizer_request_section_and_old_post_redirects(): void
    {
        $u = $this->player();
        $html = $this->actingAs($u)->get('/profile/settings')->assertOk()->getContent();
        $this->assertStringNotContainsString('organizer-request', $html);
        $this->actingAs($u)->post('/organizer/request')->assertRedirect(route('organizer.become'));
    }

    public function test_player_gets_popup_modal_on_any_page_organizer_does_not(): void
    {
        $u = $this->player();
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/events')->assertOk()->getContent();
        $this->assertStringContainsString('id="organizer-become-modal"', $html);
        $this->assertStringContainsString('data-target="organizer-become-modal"', $html);
        $this->assertStringContainsString('Да, хочу!', $html);

        $u->forceFill(['role' => 'organizer'])->save();
        $html = $this->actingAs($u->fresh())->get('/events')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="organizer-become-modal"', $html);
    }

    public function test_modal_states_minor_and_no_birth_date(): void
    {
        $minor = $this->player(['birth_date' => now()->subYears(15)->toDateString()]);
        $html = $this->actingAs($minor)->withHeader('Accept-Language', 'ru')->get('/events')->getContent();
        $this->assertStringContainsString('id="organizer-become-modal"', $html);
        $this->assertStringContainsString('младше 18 назначается вручную', $html);

        $nobd = $this->player(['birth_date' => null]);
        $html = $this->actingAs($nobd)->withHeader('Accept-Language', 'ru')->get('/events')->getContent();
        $this->assertStringContainsString('Заполнить профиль', $html);
    }

    public function test_notifications_breadcrumb_is_my_profile_and_links_to_settings(): void
    {
        $u = $this->player();
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/notifications')->assertOk()->getContent();
        $this->assertStringContainsString('Мой профиль', $html);
        $this->assertStringNotContainsString('Ваши профиль', $html);
        $this->assertStringNotContainsString('/user/profile"', $html);
    }
}
