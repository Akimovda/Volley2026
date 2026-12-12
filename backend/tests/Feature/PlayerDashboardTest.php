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
        $this->assertStringContainsString('/profile/rating/chart?dir=classic', $html);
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

    public function test_teams_trainer_premium_blocks_moved_from_settings(): void
    {
        $u = $this->player();
        $html = $this->page($u);
        $this->assertStringContainsString('Мои команды', $html);
        $this->assertStringContainsString('Premium подписка', $html);
        $this->assertStringContainsString('+ Создать команду', $html);
        $settings = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/profile/settings')->assertOk()->getContent();
        $this->assertStringNotContainsString('Мои команды', $settings);
        $this->assertStringNotContainsString('Premium подписка', $settings);
    }

    public function test_menus_have_my_profile_first_pointing_to_dashboard(): void
    {
        $u = $this->player();
        $html = $this->page($u);
        $this->assertStringContainsString('href="' . route('profile.dashboard') . '"', $html);
        // шапка/шторка: Мой профиль → Редактировать профиль → Настройки профиля
        $this->assertNotFalse(strpos($html, 'Настройки профиля'));
        $this->assertLessThan(strpos($html, 'Редактировать профиль'), strpos($html, 'Мой профиль'));
        $this->assertLessThan(strpos($html, 'Настройки профиля'), strpos($html, 'Редактировать профиль'));
    }

    public function test_breadcrumbs_my_profile_link_to_dashboard_not_settings(): void
    {
        $u = $this->player();
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/notifications')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~<a href="' . preg_quote(route('profile.dashboard'), '~') . '" itemprop="item">\s*<span itemprop="name">Мой профиль~', $html);
    }

    // ───────────── окно с графиком рейтинга ─────────────

    private function chart(User $u, string $dir = 'classic'): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($u)->withHeader('Accept-Language', 'ru')->getJson('/profile/rating/chart?dir=' . $dir);
    }

    private function game(User $u, $occ, float $before, float $after, int $minutes): void
    {
        DB::table('player_rating_history')->insert([
            'user_id' => $u->id, 'event_id' => $occ->event_id, 'match_id' => null,
            'mu_before' => \App\Services\RatingScale::toMu($before), 'mu_after' => \App\Services\RatingScale::toMu($after),
            'sigma_before' => 5.0, 'sigma_after' => 4.8, 'recorded_at' => now()->addMinutes($minutes), 'created_at' => now(),
        ]);
    }

    public function test_dashboard_card_opens_chart_via_button(): void
    {
        $u = $this->player();
        P::set($u, 'classic', 3.62, 'self', $u);
        $html = $this->page($u->fresh());
        $this->assertStringContainsString('js-pdash-chart', $html);
        $this->assertStringContainsString('/profile/rating/chart?dir=classic', $html);
    }

    public function test_chart_guest_and_no_rating(): void
    {
        $this->getJson('/profile/rating/chart?dir=classic')->assertStatus(401);
        $this->chart($this->player())->assertNotFound();
    }

    public function test_chart_without_games_shows_empty_message(): void
    {
        $u = $this->player();
        P::set($u, 'classic', 3.4, 'test', $u);
        $r = $this->chart($u->fresh())->assertOk();
        $this->assertStringContainsString('График появится после первых игр', $r->json('html'));
        $this->assertStringNotContainsString('pdash-chart-canvas', $r->json('html'));
        $this->assertSame(0, $r->json('chart.games'));
        $this->assertStringNotContainsString('pdash-chart-delta', $r->json('html'));
        $this->assertStringContainsString('btn-outline', $r->json('html'));
        $this->assertStringContainsString('format=tournament', $r->json('html'));
        $this->assertStringContainsString('Тест 3.40', json_encode($r->json('chart.points'), JSON_UNESCAPED_UNICODE));
    }

    public function test_chart_with_history_level_change_and_organizer_adjustment_without_name(): void
    {
        $u = $this->player();
        $admin = $this->makeUser(['first_name' => 'ТайныйАдмин', 'last_name' => 'Секретов', 'role' => 'admin', 'profile_completed_at' => now()]);
        P::set($u, 'classic', 3.0, 'self', $u);
        $occ = $this->classic42();
        $this->game($u, $occ, 3.0, 3.2, 1);
        $this->game($u, $occ, 3.2, 3.6, 2);
        $this->game($u, $occ, 3.6, 3.6, 3);
        P::set($u->fresh(), 'classic', 3.8, 'organizer', $admin);
        DB::table('player_rating_adjustments')->where('user_id', $u->id)->where('source', 'organizer')->update(['created_at' => now()->addMinutes(10)]);

        $r = $this->chart($u->fresh())->assertOk();
        $this->assertSame(3, $r->json('chart.games'));
        $this->assertFalse($r->json('chart.provisional') === false);   // 3 игры < 5 — предварительный
        $this->assertStringContainsString('pdash-chart-canvas', $r->json('html'));
        $this->assertStringContainsString('Предварительный рейтинг — мало игр', $r->json('html'));
        $pts = json_encode($r->json('chart.points'), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Самооценка 3.00', $pts);
        $this->assertStringContainsString('Средний → Средний+', $pts);
        $this->assertStringContainsString('Корректировка организатором: 3.00 → 3.80', $pts);
        $this->assertStringNotContainsString('ТайныйАдмин', $r->getContent());
        $this->assertStringNotContainsString('Секретов', $r->getContent());
        $this->assertEquals(2.75, $r->json('chart.y_min'));   // min точек 3.00 − запас 0.2 → к шагу делений 0.25
        $this->assertEquals(4.0, $r->json('chart.y_max'));   // max точек 3.80 + запас 0.2
        $this->assertEquals(0.25, $r->json('chart.y_step'));
        $this->assertSame('+0.80', $r->json('chart.delta.text'));
        $this->assertStringContainsString('>+0.80<', $r->json('html'));
        $this->assertStringContainsString('Изменение за всё время', $r->json('html'));
        $this->assertStringNotContainsString('+0.80 с ', $r->json('html'));
        $this->assertStringContainsString('≈', $r->json('html'));   // 3 игры — предварительный
        $this->assertStringContainsString('→ Средний+', $pts);
        $this->assertSame('Сильный', $r->json('chart.bands.5.name'));
        $this->assertCount(8, $r->json('chart.bands'));
        $this->assertEquals(1.0, $r->json('chart.bands.0.from'));
        $this->assertEquals(7.0, $r->json('chart.bands.7.to'));
    }

    public function test_chart_five_games_is_not_provisional(): void
    {
        $u = $this->player();
        P::set($u, 'classic', 3.0, 'self', $u);
        $occ = $this->classic42();
        foreach (range(1, 5) as $i) {
            $this->game($u, $occ, 3.0, 3.0 + $i / 20, $i);
        }
        $r = $this->chart($u->fresh())->assertOk();
        $this->assertFalse($r->json('chart.provisional'));
        $this->assertStringNotContainsString('Предварительный рейтинг — мало игр', $r->json('html'));
    }

    private function ratingPage(User $u, string $q = ''): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/profile/rating' . $q);
    }

    public function test_rating_page_guest_redirects_to_login(): void
    {
        $r = $this->get('/profile/rating');
        $r->assertRedirect();
        $this->assertStringContainsString('login', (string) $r->headers->get('Location'));
    }

    public function test_rating_page_without_level_shows_empty_state_and_no_blocks(): void
    {
        $html = $this->ratingPage($this->player())->assertOk()->getContent();
        $this->assertStringContainsString('История рейтинга', $html);
        $this->assertStringContainsString('Уровень не указан', $html);
        $this->assertStringContainsString('Указать уровень', $html);
        $this->assertStringNotContainsString('История изменений', $html);
        $this->assertStringNotContainsString('Как поднять рейтинг', $html);
    }

    public function test_rating_page_timeline_start_adjustment_confirm_and_no_organizer_name(): void
    {
        $u = $this->player();
        $admin = $this->makeUser(['first_name' => 'ТайныйАдмин', 'last_name' => 'Секретов', 'role' => 'admin', 'profile_completed_at' => now()]);
        P::set($u, 'classic', 3.0, 'self', $u);
        $occ = $this->classic42(['title' => 'Кубок ленты']);
        $this->game($u, $occ, 3.0, 3.2, 1);
        $this->game($u, $occ, 3.2, 3.1, 2);
        P::set($u->fresh(), 'classic', 3.8, 'organizer', $admin);
        DB::table('player_rating_adjustments')->where('user_id', $u->id)->where('source', 'organizer')->update(['created_at' => now()->addMinutes(10)]);

        $html = $this->ratingPage($u->fresh())->assertOk()->getContent();
        $this->assertStringContainsString('Старт: самооценка 3.00', $html);
        $this->assertStringContainsString('Корректировка организатором: 3.00 → 3.80', $html);
        $this->assertStringContainsString('Кубок ленты', $html);
        $this->assertStringContainsString('pdash-chart-canvas', $html);
        $this->assertStringContainsString('Как поднять рейтинг', $html);
        $this->assertStringContainsString('+0.', $html);   // рост за матч
        $this->assertStringNotContainsString('ТайныйАдмин', $html);
        $this->assertStringNotContainsString('Секретов', $html);
        // новые записи сверху: корректировка организатором раньше «Старта» в разметке
        $this->assertLessThan(strpos($html, 'Старт: самооценка 3.00'), strpos($html, 'Корректировка организатором'));
        // 4 записи: видны 3, остальное скрыто за кнопкой «Показать всё (4)»
        $this->assertStringContainsString('Показать всё (4)', $html);
        $this->assertSame(1, substr_count($html, 'data-tl-more hidden'));
    }

    public function test_rating_page_timeline_without_toggle_when_three_or_fewer(): void
    {
        $u = $this->player();
        P::set($u, 'classic', 3.0, 'self', $u);
        $this->game($u, $this->classic42(['title' => 'Один матч']), 3.0, 3.2, 1);

        $html = $this->ratingPage($u->fresh())->assertOk()->getContent();
        $this->assertStringContainsString('Один матч', $html);
        $this->assertStringNotContainsString('id="pdash-tl-toggle"', $html);
        $this->assertStringNotContainsString('data-tl-more hidden', $html);
    }

    public function test_rating_page_start_variants_test_and_default(): void
    {
        $u = $this->player();
        P::set($u, 'classic', 3.4, 'test', $u);
        $this->assertStringContainsString('Старт: тест 3.40', $this->ratingPage($u->fresh())->getContent());

        $u2 = $this->player();
        P::set($u2, 'classic', 3.4, 'migration', null);
        $this->assertStringContainsString('Старт: 3.40', $this->ratingPage($u2->fresh())->getContent());
    }

    public function test_rating_page_direction_switch_and_fallback(): void
    {
        $u = $this->player();
        P::set($u, 'classic', 3.0, 'self', $u);
        P::set($u, 'beach', 4.5, 'self', $u);
        $html = $this->ratingPage($u->fresh(), '?dir=beach')->assertOk()->getContent();
        $this->assertStringContainsString('Старт: самооценка 4.50', $html);
        $this->assertStringContainsString('pdash-tab', $html);
        $this->assertStringContainsString('dir=classic', $html);

        // направление без рейтинга → падаем на то, где он есть
        $u2 = $this->player();
        P::set($u2, 'beach', 4.5, 'self', $u2);
        $this->assertStringContainsString('Старт: самооценка 4.50', $this->ratingPage($u2->fresh(), '?dir=classic')->getContent());
    }

    public function test_rating_page_raise_block_lists_nearby_tournament(): void
    {
        $u = $this->player();
        P::set($u, 'classic', 3.0, 'self', $u);
        $t = $this->classic42(['title' => 'Турнир для подъёма', 'format' => 'tournament']);
        DB::table('events')->where('id', $t->event_id)->update(['visibility' => 'public']);
        $html = $this->ratingPage($u->fresh())->assertOk()->getContent();
        $this->assertStringContainsString('Как поднять рейтинг', $html);
        $this->assertStringContainsString('Все турниры', $html);
    }

    public function test_header_shows_person_meta_gender_age_city_without_phone(): void
    {
        $u = $this->player(['gender' => 'm', 'phone' => '89163641814', 'birth_date' => now()->subYears(46)->subDays(3)->toDateString()]);
        $html = $this->page($u);
        $plain = preg_replace('~\s+~u', ' ', preg_replace('~<[^>]+>~', '', $html));
        $this->assertStringContainsString('Мужчина · 46 лет', $plain);
        $this->assertStringContainsString('pset-acc-meta', $html);
        $this->assertStringNotContainsString('+7 916 364-18-14', $html);   // телефон — только в настройках
    }
}
