<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PlayerRatingService as P;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsGameEvents;
use Tests\Support\PgsqlTestCase;

/** Бейдж «подтверждён организатором» и ссылка «Как подтвердить?». */
class RatingVerifiedBadgeTest extends PgsqlTestCase
{
    use BuildsGameEvents;

    private function adult(array $a = []): User
    {
        return $this->makeUser(array_merge(['profile_completed_at' => now(), 'birth_date' => now()->subYears(30)->toDateString()], $a));
    }

    /** Единое определение: организатор/админ и 5+ матчей — подтверждён; отметка запуска (confirmed_by пуст) — НЕ подтверждение; самоподтверждение, самооценка выше подтверждённого, самооценка без игр — нет */
    public function test_confirmed_is_one_definition_for_all_sources(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $byOrg = $this->adult(['classic_rating' => 4.00, 'classic_rating_games' => 0, 'classic_rating_source' => 'organizer']);
        P::confirm($byOrg, 'classic', $admin);
        $byOrg->refresh();
        $this->assertTrue(P::isConfirmed($byOrg, 'classic'));
        $this->assertNotNull(P::confirmedAt($byOrg, 'classic'));

        // отметка запуска (confirmed_by пуст, игр нет) — не подтверждение; по направлению независимо (пляж 5+ игр — только пляж)
        $mass = $this->adult(['classic_rating' => 4.00, 'classic_rating_games' => 0, 'classic_rating_confirmed_value' => 4.00, 'classic_rating_confirmed_at' => now(),
            'beach_rating' => 3.50, 'beach_rating_games' => 6]);
        $this->assertFalse(P::isConfirmed($mass, 'classic'));
        $this->assertNull(P::confirmedAt($mass, 'classic'));
        $this->assertTrue(P::isConfirmed($mass, 'beach'));
        // 5+ матчей — подтверждён играми (даты подтверждения нет)
        $games = $this->adult(['classic_rating' => 4.00, 'classic_rating_games' => 9]);
        $this->assertTrue(P::isConfirmed($games, 'classic'));
        $this->assertNull(P::confirmedAt($games, 'classic'));
        // самооценку подняли после подтверждения — не подтверждён
        $byOrg->classic_rating = 5.00;
        $byOrg->classic_rating_source = 'self';
        $this->assertFalse(P::isConfirmed($byOrg, 'classic'));
        // самоподтверждение — не подтверждение
        $self = $this->adult(['classic_rating' => 4.00, 'classic_rating_games' => 0]);
        $self->classic_rating_confirmed_by = $self->id;
        $self->classic_rating_confirmed_at = now();
        $this->assertFalse(P::isConfirmed($self, 'classic'));
        // самооценка до 3.00 без подтверждения и игр: для допуска учитывается как есть, но подтверждённой не считается
        $newbie = $this->adult(['classic_rating' => 2.50, 'classic_rating_games' => 0]);
        $this->assertFalse(P::isLimited($newbie, 'classic'));
        $this->assertFalse(P::isConfirmed($newbie, 'classic'));
        // нет рейтинга — не подтверждён
        $this->assertFalse(P::isConfirmed($this->adult(), 'classic'));
    }

    public function test_badge_is_shown_on_dashboard_rating_page_chart_and_public_profile_with_date_only(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $u = $this->adult(['classic_rating' => 4.00, 'classic_rating_games' => 0, 'classic_rating_source' => 'organizer']);
        P::confirm($u, 'classic', $admin);
        $date = now()->format('d.m.Y');

        $dash = $this->actingAs($u)->get('/profile')->assertOk()->getContent();
        $this->assertStringContainsString('class="rbadge"', $dash);
        $this->assertStringContainsString('Рейтинг подтверждён · ' . $date, $dash);
        $this->assertStringNotContainsString(trim($admin->last_name . ' ' . $admin->first_name), explode('Рейтинг подтверждён', $dash)[1] ?? ''); // имени подтвердившего нет рядом
        $this->assertStringNotContainsString('Как подтвердить?', $dash); // подтверждён → ссылки нет

        $this->actingAs($u)->get('/profile/rating')->assertOk()->assertSee('class="rbadge"', false);
        $chart = $this->actingAs($u)->getJson('/profile/rating/chart?dir=classic')->assertOk()->json('html');
        $this->assertStringContainsString('class="rbadge"', $chart);
        $pubHtml = $this->actingAs($this->adult())->get(route('users.show', $u->id))->assertOk()->getContent();
        $this->assertStringContainsString('class="rbadge"', $pubHtml);
        $this->assertStringContainsString('Рейтинг подтверждён · ' . $date, $pubHtml);
    }

    public function test_how_to_confirm_link_for_unconfirmed_only_and_no_badge_for_minor_clock(): void
    {
        $new = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 0]);
        $html = $this->actingAs($new)->get('/profile')->assertOk()->getContent();
        $this->assertStringContainsString('Как подтвердить?', $html);
        $this->assertStringContainsString('Сыграйте 5 матчей', $html);
        $this->assertStringNotContainsString('class="rbadge"', $html);

        $teen = $this->makeUser(['birth_date' => now()->subYears(15)->toDateString(), 'profile_completed_at' => now(), 'classic_rating' => 4.40, 'classic_level' => 5, 'classic_rating_games' => 0]);
        $th = $this->actingAs($teen)->get('/profile')->assertOk()->getContent();
        $this->assertStringContainsString('lvlpill-pend', $th);        // часики подростка
        $this->assertStringNotContainsString('class="rbadge"', $th);   // и бейджа нет

        // публичный профиль неподтверждённого: низ карточки — «Как подтвердить?», розетки нет; направление без рейтинга — серая «Нет рейтинга»
        $pub = $this->actingAs($this->adult())->get(route('users.show', $new->id))->assertOk()->getContent();
        $this->assertStringContainsString('Как подтвердить?', $pub);
        $this->assertStringNotContainsString('class="rbadge"', $pub);
        $this->assertStringContainsString('Нет рейтинга', $pub);
    }
}
