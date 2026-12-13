<?php

namespace Tests\Feature;

use Tests\Support\PgsqlTestCase;

/** /profile/settings (бывший /user/profile) и 301 со старых адресов. */
class ProfileSettingsTest extends PgsqlTestCase
{
    private function player(): \App\Models\User
    {
        return $this->makeUser(['profile_completed_at' => now()]);
    }

    public function test_old_profile_url_redirects_301_keeping_query(): void
    {
        $this->get('/user/profile?highlight=city_notify')
            ->assertStatus(301)
            ->assertRedirect('/profile/settings?highlight=city_notify');
        $this->get('/user/profile')->assertStatus(301)->assertRedirect('/profile/settings');
    }

    public function test_old_player_dashboard_redirects_301_to_stats(): void
    {
        $u = $this->player();
        $this->actingAs($u)->get('/player/dashboard?x=1')->assertStatus(301)->assertRedirect('/profile/stats?x=1');
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/profile/settings')->assertRedirect();
    }

    public function test_settings_page_has_all_sections_and_anchor_targets(): void
    {
        $u = $this->player();
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/profile/settings')->assertOk()->getContent();
        foreach (['account', 'logins', 'notifications', 'privacy', 'app', 'game', 'delete'] as $k) {
            $this->assertStringContainsString('id="pset-' . $k . '"', $html, $k);
            $this->assertStringContainsString('href="#pset-' . $k . '"', $html, $k);
        }
        // цели якорей и подсветки со старых ссылок
        foreach (['id="providers"', 'id="delete-account"', 'id="notif-setting-new_event_in_city"'] as $anchor) {
            $this->assertStringContainsString($anchor, $html, $anchor);
        }
        // раздела «Организатор» (заявка) больше нет; «Оплаты» у игрока тоже нет
        $this->assertStringNotContainsString('id="pset-organizer"', $html);
        $this->assertStringNotContainsString('id="pset-payment"', $html);
        $this->assertStringContainsString('Настройки профиля', $html);
    }

    public function test_menu_links_to_settings_and_stats(): void
    {
        $u = $this->player();
        $html = $this->actingAs($u)->get('/profile/settings')->assertOk()->getContent();
        $this->assertStringContainsString('href="' . url('/profile/settings') . '"', $html);
        $this->assertStringContainsString('href="' . url('/profile/stats') . '"', $html);
        $this->assertStringNotContainsString('/player/dashboard', $html);
        $this->assertStringNotContainsString('href="' . url('/user/profile') . '"', $html);
    }

    public function test_notification_unsubscribe_link_points_to_settings(): void
    {
        $this->assertSame(url('/profile/settings?highlight=city_notify'), route('profile.settings', ['highlight' => 'city_notify']));
    }

    public function test_skills_block_removed_from_settings_but_rating_window_works_elsewhere(): void
    {
        $u = $this->player();
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/profile/settings')->assertOk()->getContent();
        $this->assertStringNotContainsString('Навыки в волейболе', $html);
        // команды, школы, тренер, Premium переехали на дашборд; в настройках остался только «Промо»
        $this->assertStringNotContainsString('Команды, школы, Premium', $html);
        $this->assertStringContainsString('id="pset-game"', $html);
        $this->assertStringContainsString('Блок «Промо»', $html);
        $this->assertStringNotContainsString('Мои команды', $html);
        $this->assertStringNotContainsString('Premium подписка', $html);

        $this->actingAs($u)->get('/players/rating')->assertOk()->assertSee('rating-rules-modal', false);
        $this->actingAs($u)->get(route('users.show', $u))->assertOk()->assertSee('rating-rules-modal', false);
    }

    public function test_account_card_name_meta_line_and_phone_format(): void
    {
        $u = $this->makeUser(['profile_completed_at' => now(), 'first_name' => 'Иван', 'last_name' => 'Петров', 'gender' => 'm', 'phone' => '89163641814', 'birth_date' => now()->subYears(21)->subDays(5)->toDateString()]);
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/profile/settings')->assertOk()->getContent();
        $this->assertStringContainsString('Личные данные', $html);
        $this->assertStringContainsString('Петров Иван', $html);
        $plain = preg_replace('~\s+~u', ' ', preg_replace('~<[^>]+>~', '', $html));
        $this->assertStringContainsString('Мужчина · 21 год', $plain);
        $this->assertStringContainsString('+7 916 364-18-14', $html);
        foreach (['Фамилия Имя:', 'Город:', 'Возраст:', 'Пол:', 'Телефон:', 'Почта:'] as $label) {
            $this->assertStringNotContainsString($label, $html);
        }
        // кнопки — круглые иконки справа с aria-label и title
        $this->assertStringContainsString('class="pdash-ibtn" href="' . url('/profile/complete') . '" aria-label="Редактировать профиль" title="Редактировать профиль"', $html);
        $this->assertStringContainsString('aria-label="Редактировать фото" title="Редактировать фото"', $html);
        $this->assertStringNotContainsString('btn btn-small btn-outline">Редактировать фото', $html);
    }

    public function test_account_card_without_phone_and_empty_fields_hides_lines(): void
    {
        $u = $this->makeUser(['profile_completed_at' => now(), 'gender' => null, 'phone' => null, 'birth_date' => null]);
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/profile/settings')->assertOk()->getContent();
        $this->assertStringContainsString('pdash-name', $html);
        $this->assertStringNotContainsString('pset-acc-meta', $html);
    }

    public function test_account_age_declension_and_gender_icon(): void
    {
        foreach ([[1, 'f', 'Девушка · 1 год'], [47, 'f', 'Девушка · 47 лет'], [48, 'f', 'Женщина · 48 лет'], [23, 'm', 'Мужчина · 23 года'], [35, 'f', 'Девушка · 35 лет'], [11, 'm', 'Мужчина · 11 лет']] as [$age, $g, $expect]) {
            $u = $this->makeUser(['profile_completed_at' => now(), 'gender' => $g, 'birth_date' => now()->subYears($age)->subDays(3)->toDateString()]);
            $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/profile/settings')->assertOk()->getContent();
            $plain = preg_replace('~<[^>]+>~', '', $html);
            $plain = preg_replace('~\s+~u', ' ', $plain);
            $this->assertStringContainsString($expect, $plain);
        }
    }
}
