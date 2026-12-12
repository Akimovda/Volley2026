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

    public function test_badge_only_for_organizer_confirmation(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $byOrg = $this->adult(['classic_rating' => 4.00, 'classic_rating_games' => 0, 'classic_rating_source' => 'organizer']);
        P::confirm($byOrg, 'classic', $admin);
        $byOrg->refresh();
        $this->assertNotNull(P::organizerVerifiedAt($byOrg, 'classic'));

        // массовое подтверждение при запуске (confirmed_by пуст) — бейджа нет
        $mass = $this->adult(['classic_rating' => 4.00, 'classic_rating_games' => 0, 'classic_rating_confirmed_value' => 4.00, 'classic_rating_confirmed_at' => now()]);
        $this->assertNull(P::organizerVerifiedAt($mass, 'classic'));
        // 5+ матчей без подтверждения организатора — бейджа нет
        $games = $this->adult(['classic_rating' => 4.00, 'classic_rating_games' => 9]);
        $this->assertNull(P::organizerVerifiedAt($games, 'classic'));
        // самооценку подняли после подтверждения организатором — бейджа нет
        $byOrg->classic_rating = 5.00;
        $byOrg->classic_rating_source = 'self';
        $this->assertNull(P::organizerVerifiedAt($byOrg, 'classic'));
        // самоподтверждение — не «организатором»
        $self = $this->adult(['classic_rating' => 4.00, 'classic_rating_games' => 0]);
        $self->classic_rating_confirmed_by = $self->id;
        $self->classic_rating_confirmed_at = now();
        $this->assertNull(P::organizerVerifiedAt($self, 'classic'));
    }

    public function test_badge_is_shown_on_dashboard_rating_page_chart_and_public_profile_with_date_only(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $u = $this->adult(['classic_rating' => 4.00, 'classic_rating_games' => 0, 'classic_rating_source' => 'organizer']);
        P::confirm($u, 'classic', $admin);
        $date = now()->format('d.m.Y');

        $dash = $this->actingAs($u)->get('/profile')->assertOk()->getContent();
        $this->assertStringContainsString('class="rbadge"', $dash);
        $this->assertStringContainsString('Подтверждён организатором · ' . $date, $dash);
        $this->assertStringNotContainsString(trim($admin->last_name . ' ' . $admin->first_name), explode('Подтверждён организатором', $dash)[1] ?? ''); // имени подтвердившего нет рядом
        $this->assertStringNotContainsString('Как подтвердить?', $dash); // подтверждён → ссылки нет

        $this->actingAs($u)->get('/profile/rating')->assertOk()->assertSee('class="rbadge"', false);
        $chart = $this->actingAs($u)->getJson('/profile/rating/chart?dir=classic')->assertOk()->json('html');
        $this->assertStringContainsString('class="rbadge"', $chart);
        $pubHtml = $this->actingAs($this->adult())->get(route('users.show', $u->id))->assertOk()->getContent();
        $this->assertStringContainsString('class="rbadge"', $pubHtml);
        $this->assertStringContainsString('Подтверждён организатором · ' . $date, $pubHtml);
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

        // чужой публичный профиль неподтверждённого — без ссылки «Как подтвердить?»
        $pub = $this->actingAs($this->adult())->get(route('users.show', $new->id))->assertOk()->getContent();
        $this->assertStringNotContainsString('Как подтвердить?', $pub);
    }
}
