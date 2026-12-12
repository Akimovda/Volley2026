<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LevelScaleService as S;
use App\Services\PlayerRatingService as P;
use Tests\Support\PgsqlTestCase;

/**
 * Рейтинг игрока (этап 2): set() и кэш уровня, подростки (вариант Б), журнал, откат, права.
 * Запуск: tools/test-pgsql.sh --filter PlayerRatingTest
 */
class PlayerRatingTest extends PgsqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        S::forget();
    }

    private function teen(array $extra = []): User
    {
        return $this->makeUser(array_merge(['birth_date' => now()->subYears(15)->toDateString()], $extra));
    }

    private function adult(array $extra = []): User
    {
        return $this->makeUser(array_merge(['birth_date' => now()->subYears(30)->toDateString()], $extra));
    }

    private function admin(): User
    {
        $a = $this->makeUser();
        $a->forceFill(['role' => 'admin'])->save();

        return $a->fresh();
    }

    public function test_set_updates_level_cache_on_boundaries(): void
    {
        $u = $this->adult();
        foreach ([['1.00', 1], ['1.49', 1], ['1.50', 2], ['2.49', 3], ['2.50', 4], ['3.49', 4], ['3.50', 5], ['3.99', 5], ['4.00', 6], ['5.00', 7], ['6.00', 8], ['7.00', 8]] as [$r, $lvl]) {
            P::set($u, 'classic', (float) $r, 'self', $u);
            $this->assertSame($lvl, (int) $u->fresh()->classic_level, "рейтинг $r");
            $this->assertSame($r, number_format((float) $u->fresh()->classic_rating, 2, '.', ''));
        }
        $this->expectException(\InvalidArgumentException::class);
        P::set($u, 'classic', 7.01, 'self', $u);
    }

    public function test_set_rejects_bad_values_and_clears(): void
    {
        $u = $this->adult();
        foreach ([0.99, 7.5, 3.333] as $bad) {
            try {
                P::set($u, 'beach', $bad, 'self', $u);
                $this->fail("принят $bad");
            } catch (\InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
        P::set($u, 'beach', 3.0, 'self', $u);
        P::set($u, 'beach', null, 'organizer', $this->ratingActor());
        $this->assertNull($u->fresh()->beach_level);
        $this->assertNull($u->fresh()->beach_rating);
    }

    public function test_self_pick_writes_middle_of_range_and_does_not_overwrite_exact_rating(): void
    {
        $u = $this->adult();
        P::applyInput($u, ['classic_level' => 5], $u, false);
        $this->assertSame('3.75', number_format((float) $u->fresh()->classic_rating, 2, '.', ''));
        $this->assertSame('self', $u->fresh()->classic_rating_source);

        $org = $this->ratingActor();
        P::set($u->fresh(), 'classic', 3.62, 'organizer', $org);
        // повторное сохранение формы с тем же уровнем (5) не затирает точный рейтинг
        P::applyInput($u->fresh(), ['classic_level' => 5], $u->fresh(), false);
        $this->assertSame('3.62', number_format((float) $u->fresh()->classic_rating, 2, '.', ''));
    }

    public function test_test_recommendation_sets_source_test_only_when_same_level(): void
    {
        $u = $this->adult();
        P::applyInput($u, ['classic_level' => 3], $u, false, false, ['classic' => 3]);
        $this->assertSame('test', $u->fresh()->classic_rating_source);

        $v = $this->adult();
        P::applyInput($v, ['classic_level' => 4], $v, false, false, ['classic' => 3]);
        $this->assertSame('self', $v->fresh()->classic_rating_source);
    }

    public function test_teen_strong_shows_real_rating_but_counts_as_349_until_confirmed(): void
    {
        $t = $this->teen();
        P::setFromLevel($t, 'classic', 6, 'self', $t);
        $t->forceFill(['classic_rating_games' => 5])->save(); // 5+ матчей: сжатие по надёжной силе не действует
        $t = $t->fresh();
        $this->assertSame(4.5, P::rating($t, 'classic'));
        $this->assertTrue(P::needsConfirmation($t, 'classic'));
        $this->assertSame(3.49, P::effectiveRating($t, 'classic'));
        $this->assertSame(4, S::effectiveLevel($t, 'classic'));
        $this->assertSame('4.50', level_rating_text($t, 'classic'));

        P::confirm($t, 'classic', $this->ratingActor());
        $t = $t->fresh();
        $this->assertFalse(P::needsConfirmation($t, 'classic'));
        $this->assertSame(4.5, P::effectiveRating($t, 'classic'));
    }

    public function test_teen_below_cap_and_adult_and_turned_18_need_no_confirmation(): void
    {
        $t = $this->teen();
        P::setFromLevel($t, 'classic', 4, 'self', $t);
        $this->assertFalse(P::needsConfirmation($t->fresh(), 'classic'));

        $a = $this->adult();
        P::setFromLevel($a, 'classic', 6, 'self', $a);
        $a->forceFill(['classic_rating_games' => 5])->save();
        $this->assertFalse(P::needsConfirmation($a->fresh(), 'classic'));
        $this->assertSame(4.5, P::effectiveRating($a->fresh(), 'classic'));
        // новый взрослый без матчей: самооценка не подтверждена — для допуска 3.00 (см. ReliableAdmissionTest)
        $fresh = $this->adult();
        P::setFromLevel($fresh, 'classic', 6, 'self', $fresh);
        $this->assertSame(3.0, P::effectiveRating($fresh->fresh(), 'classic'));

        $u = $this->teen();
        P::setFromLevel($u, 'classic', 6, 'self', $u);
        $this->assertTrue(P::needsConfirmation($u->fresh(), 'classic'));
        $u->forceFill(['birth_date' => now()->subYears(18)->toDateString()])->save();
        $this->assertFalse(P::needsConfirmation($u->fresh(), 'classic'));
    }

    public function test_organizer_edit_confirms_and_logs(): void
    {
        $org = $this->ratingActor();
        $t = $this->teen();
        P::setFromLevel($t, 'beach', 7, 'self', $t);
        $id = P::set($t->fresh(), 'beach', 5.75, 'organizer', $org);
        $this->assertNotNull($id);
        $t = $t->fresh();
        $this->assertNotNull($t->beach_rating_confirmed_at);
        $last = P::lastAdjustment($t, 'beach');
        $this->assertSame('set', $last->action);
        $this->assertSame($org->id, (int) $last->set_by);
        $this->assertNull(P::set($t->fresh(), 'beach', 5.75, 'organizer', $org), 'без изменений журнал не пишется');
    }

    public function test_revert_is_admin_only_last_only_and_restores_rating_and_confirmation(): void
    {
        $org = $this->ratingActor();
        $admin = $this->admin();
        $t = $this->teen();
        P::setFromLevel($t, 'classic', 6, 'self', $t);       // 4.50, не подтверждён
        $first = (int) \DB::table('player_rating_adjustments')->where('user_id', $t->id)->value('id');
        $second = P::set($t->fresh(), 'classic', 5.00, 'organizer', $org); // 5.00, подтверждён

        // организатор откатывать не может, старую запись откатить нельзя
        try {
            P::revert($second, $this->organizer());
            $this->fail('организатор откатил');
        } catch (\InvalidArgumentException) {
            $this->assertTrue(true);
        }
        try {
            P::revert($first, $admin);
            $this->fail('откатили не последнюю');
        } catch (\InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $rev = P::revert($second, $admin);
        $t = $t->fresh();
        $this->assertSame(4.5, P::rating($t, 'classic'));
        $this->assertNull($t->classic_rating_confirmed_at, 'подтверждение вернулось к состоянию до правки');
        $this->assertTrue(P::needsConfirmation($t, 'classic'));
        $row = \DB::table('player_rating_adjustments')->find($rev);
        $this->assertSame('revert', $row->action);
        $this->assertSame($second, (int) $row->revert_of_id);
        $this->assertNotNull(\DB::table('player_rating_adjustments')->find($second)->reverted_at);
        $this->assertFalse(P::canRevert(\DB::table('player_rating_adjustments')->find($second)));
    }

    public function test_revert_of_confirm_removes_confirmation(): void
    {
        $t = $this->teen();
        P::setFromLevel($t, 'classic', 6, 'self', $t);
        $cid = P::confirm($t->fresh(), 'classic', $this->ratingActor());
        $this->assertFalse(P::needsConfirmation($t->fresh(), 'classic'));
        P::revert($cid, $this->admin());
        $this->assertTrue(P::needsConfirmation($t->fresh(), 'classic'));
    }

    public function test_journal_visible_only_to_organizer_and_admin(): void
    {
        $t = $this->teen();
        P::setFromLevel($t, 'classic', 6, 'self', $t);
        $p = $this->makeUser();

        $this->actingAs($p)->get(route('users.rating-history', $t))->assertForbidden();
        $this->actingAs($t)->get(route('users.rating-history', $t))->assertForbidden();
        $this->actingAs($this->ratingActor())->get(route('users.rating-history', $t))->assertOk();

        $html = $this->actingAs($p)->get(route('users.show', $t))->getContent();
        $this->assertStringNotContainsString(__('levelscheme.rating_journal_title'), $html);
        $htmlOrg = $this->actingAs($this->flaggedOrganizerFor($t))->get(route('users.show', $t))->getContent();
        $this->assertStringContainsString(__('levelscheme.rating_journal_title'), $htmlOrg);
        $this->assertStringContainsString('4.50', $html, 'число рейтинга видят все');
    }

    public function test_revert_endpoint_admin_only(): void
    {
        $t = $this->teen();
        $id = (int) P::set($t, 'classic', 4.0, 'organizer', $this->ratingActor());
        $this->actingAs($this->organizer())->post(route('rating-adjustments.revert', $id))->assertForbidden();
        $this->actingAs($this->admin())->post(route('rating-adjustments.revert', $id))->assertRedirect();
        $this->assertNotNull(\DB::table('player_rating_adjustments')->find($id)->reverted_at);
    }

    public function test_confirm_endpoint_goes_through_service_and_logs(): void
    {
        $t = $this->teen();
        P::setFromLevel($t, 'classic', 6, 'self', $t);
        $this->actingAs($this->makeUser())->post(route('users.confirm-level', $t), ['direction' => 'classic'])->assertForbidden();
        $this->actingAs($this->ratingActor())->post(route('users.confirm-level', $t), ['direction' => 'classic'])->assertRedirect();
        $this->assertSame('confirm', P::lastAdjustment($t, 'classic')->action);
    }

    public function test_legacy_row_with_level_but_no_rating_falls_back_to_middle(): void
    {
        $u = $this->adult(['classic_level' => 5]);
        $this->assertNull($u->classic_rating);
        $this->assertSame(3.75, P::rating($u, 'classic'));
    }

    public function test_organizer_form_has_rating_field_and_saves_it(): void
    {
        $t = $this->teen(['profile_completed_at' => now()]);
        $org = $this->flaggedOrganizerFor($t);
        P::setFromLevel($t, 'classic', 6, 'self', $t);

        $html = $this->actingAs($org)->get('/profile/complete?user_id=' . $t->id)->assertOk()->getContent();
        $this->assertStringContainsString('name="classic_rating"', $html);
        $this->assertStringContainsString('value="4.50"', $html);

        $own = $this->actingAs($t)->get('/profile/complete')->getContent();
        $this->assertStringNotContainsString('name="classic_rating"', $own, 'игрок не правит рейтинг сам');

        $this->actingAs($org)->post(route('profile.extra.update'), ['user_id' => $t->id, 'classic_rating' => '5.25'])->assertSessionHasNoErrors();
        $t = $t->fresh();
        $this->assertSame('5.25', number_format((float) $t->classic_rating, 2, '.', ''));
        $this->assertSame('organizer', $t->classic_rating_source);
        $this->assertNotNull($t->classic_rating_confirmed_at);
    }
}
