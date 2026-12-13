<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OrgRatingsService;
use App\Services\PlayerRatingService as P;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** /org/ratings: «Игроки без подтверждения» — список, права, подтверждение по одному, in-app уведомление, отмена. */
class OrgRatingsTest extends PgsqlTestCase
{
    private function adult(array $a = []): User
    {
        return $this->makeUser(array_merge(['profile_completed_at' => now(), 'birth_date' => now()->subYears(30)->toDateString(),
            'classic_rating' => 4.50, 'classic_rating_games' => 0], $a));
    }

    /** Игрок был (прошедшая игра, статус confirmed) на мероприятии организатора $org. */
    private function attended(User $player, User $org, string $direction = 'classic', int $daysAgo = 5): void
    {
        $prev = $this->organizer;
        $this->organizer = $org;
        $this->locationId = null;
        $occ = $direction === 'beach' ? $this->beach2x2(['starts_in_hours' => -24 * $daysAgo]) : $this->classic42(['starts_in_hours' => -24 * $daysAgo]);
        $this->organizer = $prev;
        $this->locationId = null;
        DB::table('event_registrations')->insert(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'user_id' => $player->id,
            'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function flaggedOrg(): User
    {
        $org = $this->makeUser(['role' => 'organizer']);
        DB::table('users')->where('id', $org->id)->update(['can_adjust_rating' => true]);

        return $org->fresh();
    }

    public function test_list_scope_filters_and_access(): void
    {
        $org = $this->flaggedOrg();
        $other = $this->flaggedOrg();
        $mine = $this->adult(['last_name' => 'Мойигрок']);
        $this->attended($mine, $org);
        $old = $this->adult(['last_name' => 'Давний']);
        $this->attended($old, $org, 'classic', 400);                 // старше 12 месяцев
        $theirs = $this->adult(['last_name' => 'Чужой']);
        $this->attended($theirs, $other);                            // не на моих мероприятиях
        $confirmed = $this->adult(['last_name' => 'Подтверждённый', 'classic_rating_games' => 9]);
        $this->attended($confirmed, $org);                           // 5+ игр — подтверждён
        $launch = $this->adult(['last_name' => 'Запуск', 'classic_rating_confirmed_at' => now(), 'classic_rating_confirmed_value' => 4.50]);
        $this->attended($launch, $org);                              // отметка запуска — не подтверждение
        $teen = $this->makeUser(['last_name' => 'Подросток', 'birth_date' => now()->subYears(15)->toDateString(), 'classic_rating' => 3.0, 'classic_rating_games' => 0]);
        $this->attended($teen, $org);                                // подростки — не здесь
        $beach = $this->adult(['last_name' => 'Пляжник', 'classic_rating' => null, 'beach_rating' => 3.5, 'beach_rating_games' => 0]);
        $this->attended($beach, $org, 'beach');

        $rows = OrgRatingsService::rows($org);
        $names = $rows->map(fn ($r) => $r->user->last_name . ':' . $r->direction)->all();
        $this->assertContains('Мойигрок:classic', $names);
        $this->assertContains('Запуск:classic', $names);
        $this->assertContains('Пляжник:beach', $names);
        foreach (['Давний', 'Чужой', 'Подтверждённый', 'Подросток'] as $n) {
            $this->assertNotContains($n . ':classic', $names);
        }
        $this->assertCount(1, OrgRatingsService::rows($org, 'beach'));
        $this->assertCount(1, OrgRatingsService::rows($org, 'classic', 'мойиг'));

        $html = $this->actingAs($org)->get('/org/ratings')->assertOk()->getContent();
        $this->assertStringContainsString('Игроки без подтверждения', $html);
        $this->assertStringContainsString('Мойигрок', $html);
        $this->assertStringNotContainsString('Чужой', $html);

        // права: организатор без флага, обычный игрок — 403; помощник организатора с флагом — видит
        $noFlag = $this->makeUser(['role' => 'organizer']);
        $this->actingAs($noFlag)->get('/org/ratings')->assertForbidden();
        $this->actingAs($mine)->get('/org/ratings')->assertForbidden();
        $staff = $this->makeUser();
        DB::table('organizer_staff')->insert(['organizer_id' => $org->id, 'staff_user_id' => $staff->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($staff)->get('/org/ratings')->assertOk()->assertSee('Мойигрок');
    }

    public function test_confirm_one_by_one_notifies_in_app_only_and_can_be_undone(): void
    {
        $org = $this->flaggedOrg();
        $p = $this->adult(['first_name' => 'Иван', 'last_name' => 'Игроков']);
        $this->attended($p, $org);

        $res = $this->actingAs($org)->postJson('/org/ratings/confirm', ['user_id' => $p->id, 'direction' => 'classic'])->assertOk()->assertJson(['ok' => true]);
        $p->refresh();
        $this->assertTrue(P::isConfirmed($p, 'classic'));
        $this->assertSame($org->id, (int) $p->classic_rating_confirmed_by);
        $this->assertSame(0, OrgRatingsService::rows($org)->count());

        // уведомление игроку: только in-app, текст по плану
        $n = DB::table('user_notifications')->where('user_id', $p->id)->where('type', 'rating_confirmed')->first();
        $this->assertNotNull($n);
        $this->assertStringContainsString('Ваш рейтинг по классическому волейболу подтверждён организатором', $n->body);
        $this->assertStringContainsString('4.50', $n->body);
        $this->assertStringContainsString($org->first_name, $n->body);

        // отмена своего свежего подтверждения
        $this->actingAs($org)->postJson('/org/ratings/undo', ['adjustment_id' => $res->json('adjustment_id')])->assertOk()->assertJson(['ok' => true]);
        $this->assertFalse(P::isConfirmed($p->fresh(), 'classic'));
        $this->assertSame(1, OrgRatingsService::rows($org)->count());

        // чужое подтверждение отменить нельзя
        $other = $this->flaggedOrg();
        $id = P::confirm($p->fresh(), 'classic', $other);
        $this->actingAs($org)->postJson('/org/ratings/undo', ['adjustment_id' => $id])->assertStatus(422);
        // подтверждать без права нельзя
        $noFlag = $this->makeUser(['role' => 'organizer']);
        $this->actingAs($noFlag)->postJson('/org/ratings/confirm', ['user_id' => $p->id, 'direction' => 'classic'])->assertForbidden();
    }

    public function test_minors_page_links_to_new_page_and_has_no_adults_block(): void
    {
        $org = $this->flaggedOrg();
        $p = $this->adult();
        $this->attended($p, $org);
        $html = $this->actingAs($org)->get('/org/minors')->assertOk()->getContent();
        $this->assertStringNotContainsString('Пока не подтверждено', $html);
        $this->assertStringContainsString(route('org.ratings'), $html);
    }
}
