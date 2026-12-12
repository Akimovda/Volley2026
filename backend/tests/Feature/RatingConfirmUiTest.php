<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PlayerRatingService as P;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsGameEvents;
use Tests\Support\PgsqlTestCase;

/** Подтверждение рейтинга для имеющих право: кнопка на публичном профиле и галочка в редактировании профиля игрока. */
class RatingConfirmUiTest extends PgsqlTestCase
{
    use BuildsGameEvents;

    private function adult(array $a = []): User
    {
        return $this->makeUser(array_merge(['profile_completed_at' => now(), 'birth_date' => now()->subYears(30)->toDateString()], $a));
    }

    private function player(): User
    {
        return $this->adult(['classic_rating' => 4.50, 'classic_level' => 6, 'classic_rating_games' => 0, 'classic_rating_source' => 'self']);
    }

    public function test_public_profile_button_for_right_holders_only(): void
    {
        $p = $this->player();
        $admin = $this->makeUser(['role' => 'admin']);
        $flagged = $this->flaggedOrganizerFor($p);
        $plainOrg = $this->organizer();
        $plain = $this->adult();

        foreach ([$admin, $flagged] as $who) {
            $html = $this->actingAs($who)->get(route('users.show', $p))->assertOk()->getContent();
            // кнопки «Подтвердить» на публичном профиле больше нет; у имеющих право — карандаш → блок рейтинга в редактировании
            $this->assertStringNotContainsString('Подтвердить 4.50', $html);
            $this->assertStringContainsString('vp-rating-pencil', $html);
            $this->assertStringContainsString('/profile/complete?user_id=' . $p->id . '#rating-classic', $html);
        }
        foreach ([$plainOrg, $plain] as $who) {
            $html = $this->actingAs($who)->get(route('users.show', $p))->assertOk()->getContent();
            $this->assertStringNotContainsString('vp-rating-pencil', $html);
        }
        $this->actingAs($plainOrg)->post(route('users.confirm-level', $p), ['direction' => 'classic'])->assertForbidden();
        $this->actingAs($plain)->post(route('users.confirm-level', $p), ['direction' => 'classic'])->assertForbidden();
    }

    public function test_confirm_from_public_profile_logs_and_switches_button_to_verified_row(): void
    {
        $p = $this->player();
        $admin = $this->makeUser(['role' => 'admin']);
        $this->actingAs($admin)->post(route('users.confirm-level', $p), ['direction' => 'classic'])->assertRedirect();
        $this->assertSame('confirm', P::lastAdjustment($p->fresh(), 'classic')->action);

        $date = now()->format('d.m.Y');
        $html = $this->actingAs($admin)->get(route('users.show', $p))->assertOk()->getContent();
        $this->assertStringContainsString('Подтверждён · ' . $date, $html);
        $this->assertStringNotContainsString('Подтвердить 4.50', $html);
        // бейдж и строка «Подтверждён · дата» видят все
        $other = $this->actingAs($this->adult())->get(route('users.show', $p))->getContent();
        $this->assertStringContainsString('class="rbadge"', $other);
        $this->assertStringContainsString('Подтверждён · ' . $date, $other);
        $this->assertStringNotContainsString('vp-rating-pencil', $other);
    }

    public function test_edit_form_checkbox_visible_and_works_only_with_right(): void
    {
        $p = $this->player();
        $admin = $this->makeUser(['role' => 'admin']);
        $flagged = $this->flaggedOrganizerFor($p);

        $form = $this->actingAs($admin)->get('/profile/complete?user_id=' . $p->id)->assertOk()->getContent();
        $this->assertStringContainsString('js-rating-confirm-switch', $form);            // переключатель, не галочка
        $this->assertStringContainsString('name="classic_rating_confirmed" value="0"', $form); // ещё не подтверждён
        $this->assertStringContainsString('Включайте, если видели игру игрока', $form);
        $this->assertStringContainsString('id="rating-classic"', $form);                  // якорь для карандаша

        // сохранение с галочкой — подтверждение (журнал), без изменения рейтинга
        $this->actingAs($flagged)->post(route('profile.extra.update'), ['user_id' => $p->id, 'classic_rating_confirmed' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $p->refresh();
        $this->assertNotNull(P::organizerVerifiedAt($p, 'classic'));
        $this->assertSame($flagged->id, (int) $p->classic_rating_confirmed_by);
        $this->assertSame('confirm', P::lastAdjustment($p, 'classic')->action);

        $form2 = $this->actingAs($admin)->get('/profile/complete?user_id=' . $p->id)->getContent();
        $this->assertStringContainsString('name="classic_rating_confirmed" value="1"', $form2); // состояние отражено
    }

    public function test_switch_on_with_edited_number_confirms_the_new_value_and_off_does_not_confirm(): void
    {
        $p = $this->player();
        $flagged = $this->flaggedOrganizerFor($p);
        // переключатель выключен (0), число не менялось — подтверждения нет
        $this->actingAs($flagged)->post(route('profile.extra.update'), ['user_id' => $p->id, 'classic_rating_confirmed' => 0])->assertSessionHasNoErrors();
        $this->assertNull(P::organizerVerifiedAt($p->fresh(), 'classic'));
        // число поправили и переключатель включён — подтверждается НОВОЕ значение
        $this->actingAs($flagged)->post(route('profile.extra.update'), ['user_id' => $p->id, 'classic_rating' => '5.25', 'classic_rating_confirmed' => 1])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame(5.25, P::rating($p, 'classic'));
        $this->assertSame(5.25, (float) $p->classic_rating_confirmed_value);
        $this->assertNotNull(P::organizerVerifiedAt($p, 'classic'));
    }

    public function test_edit_form_checkbox_hidden_and_ignored_for_own_placeholder_without_right(): void
    {
        $org = $this->organizer(); // без флага
        $ph = $this->adult(['classic_rating' => 4.50, 'classic_level' => 6, 'classic_rating_games' => 0, 'classic_rating_source' => 'self', 'is_placeholder' => true, 'created_by_user_id' => $org->id]);
        $this->assertTrue($ph->isPlaceholderManagedBy($org));
        $form = $this->actingAs($org)->get('/profile/complete?user_id=' . $ph->id)->assertOk()->getContent();
        $this->assertStringNotContainsString('classic_rating_confirmed', $form);
        $this->actingAs($org)->post(route('profile.extra.update'), ['user_id' => $ph->id, 'classic_rating_confirmed' => 1]);
        $this->assertNull(P::organizerVerifiedAt($ph->fresh(), 'classic'));
    }
}
