<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PlayerRatingService as P;
use App\Services\RatingAdjustAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\Support\PgsqlTestCase;

/**
 * Право «Корректировать рейтинг»: флаг у организатора (выдаёт админ), помощники, связь игрока с мероприятиями
 * организатора за 6 месяцев, запрет на себя, 403 на прямые запросы, подтверждение уровня подростка.
 */
class RatingAdjustAccessTest extends PgsqlTestCase
{
    private function flag(User $u, bool $on = true): User
    {
        DB::table('users')->where('id', $u->id)->update(['can_adjust_rating' => $on]);

        return $u->fresh();
    }

    /** Игрок записан на мероприятие организатора ($org) — за $hours часов от сейчас. */
    private function playerAt(User $org, int $hours = 72, array $attrs = []): User
    {
        $this->organizer = $org;
        $occ = $this->makeGame('classic', ['starts_in_hours' => $hours]);
        $p = $this->makeUser($attrs);
        DB::table('event_registrations')->insert([
            'event_id' => $occ->event_id, 'user_id' => $p->id, 'occurrence_id' => $occ->id,
            'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $p;
    }

    private function org(bool $flag): User
    {
        return $this->flag($this->makeUser(['role' => 'organizer']), $flag);
    }

    public function test_organizer_without_flag_cannot_adjust_or_confirm(): void
    {
        $org = $this->org(false);
        $p = $this->playerAt($org);

        $this->assertFalse(Gate::forUser($org)->allows('edit-player-levels'));
        $this->assertFalse(Gate::forUser($org)->allows('edit-player-levels', $p));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        P::set($p, 'classic', 4.0, 'organizer', $org);
    }

    public function test_confirm_route_is_403_without_flag_and_works_with_flag(): void
    {
        $orgNo = $this->org(false);
        $teen = $this->playerAt($orgNo, 72, ['birth_date' => now()->subYears(15)->toDateString()]);
        P::set($teen, 'classic', 4.0, 'self', $teen);

        $this->actingAs($orgNo)->post(route('users.confirm-level', $teen), ['direction' => 'classic'])->assertForbidden();
        $this->assertNull($teen->fresh()->classic_rating_confirmed_at);

        $orgYes = $this->flag($orgNo);
        $this->actingAs($orgYes)->post(route('users.confirm-level', $teen), ['direction' => 'classic'])->assertRedirect();
        $this->assertNotNull($teen->fresh()->classic_rating_confirmed_at);
    }

    public function test_flagged_organizer_only_own_players_within_six_months(): void
    {
        $org = $this->org(true);
        $own = $this->playerAt($org);
        $stranger = $this->makeUser();
        $old = $this->playerAt($org, -24 * 200);   // последняя игра ~6.5 мес. назад

        $this->assertTrue(Gate::forUser($org)->allows('edit-player-levels'));
        $this->assertTrue(Gate::forUser($org)->allows('edit-player-levels', $own));
        $this->assertFalse(Gate::forUser($org)->allows('edit-player-levels', $stranger));
        $this->assertFalse(Gate::forUser($org)->allows('edit-player-levels', $old));

        P::set($own, 'classic', 4.0, 'organizer', $org);
        $this->assertSame('4.00', number_format((float) $own->fresh()->classic_rating, 2, '.', ''));

        $this->actingAs($org)->post(route('users.confirm-level', $stranger), ['direction' => 'classic'])->assertForbidden();
        $this->actingAs($org)->get(route('users.rating-history', $stranger))->assertForbidden();
    }

    public function test_cancelled_registration_does_not_count(): void
    {
        $org = $this->org(true);
        $p = $this->playerAt($org);
        DB::table('event_registrations')->where('user_id', $p->id)->update(['is_cancelled' => true, 'cancelled_at' => now()]);

        $this->assertFalse(Gate::forUser($org)->allows('edit-player-levels', $p));
    }

    public function test_staff_helper_follows_organizer_flag(): void
    {
        $org = $this->org(false);
        $p = $this->playerAt($org);
        $helper = $this->makeUser(['role' => 'user']);
        DB::table('organizer_staff')->insert(['staff_user_id' => $helper->id, 'organizer_id' => $org->id, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertFalse(Gate::forUser($helper)->allows('edit-player-levels', $p));
        $this->flag($org);
        $this->assertTrue(Gate::forUser($helper->fresh())->allows('edit-player-levels', $p));
        $this->assertSame([(int) $org->id], RatingAdjustAccess::organizerIds($helper));

        $other = $this->makeUser();
        $this->assertFalse(Gate::forUser($helper)->allows('edit-player-levels', $other));
    }

    public function test_nobody_but_admin_adjusts_self(): void
    {
        $org = $this->org(true);
        $this->assertFalse(Gate::forUser($org)->allows('edit-player-levels', $org));

        $admin = $this->makeUser(['role' => 'admin']);
        $this->assertTrue(Gate::forUser($admin)->allows('edit-player-levels', $admin));
        $this->assertTrue(Gate::forUser($admin)->allows('edit-player-levels', $this->makeUser()));
    }

    public function test_admin_has_no_restrictions(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $p = $this->makeUser();
        P::set($p, 'classic', 5.0, 'organizer', $admin);
        $this->assertSame('5.00', number_format((float) $p->fresh()->classic_rating, 2, '.', ''));
        $this->actingAs($admin)->get(route('users.rating-history', $p))->assertOk();
    }

    public function test_admin_grants_and_revokes_flag_with_audit_and_others_cannot(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $org = $this->org(false);

        $this->actingAs($admin)->post(route('admin.users.rating-adjust.update', $org), ['can_adjust_rating' => 1])->assertRedirect();
        $this->assertTrue((bool) $org->fresh()->can_adjust_rating);
        $this->assertSame(1, DB::table('admin_audits')->where('action', 'user.can_adjust_rating.update')->where('target_id', (string) $org->id)->count());

        $this->actingAs($admin)->post(route('admin.users.rating-adjust.update', $org), ['can_adjust_rating' => 0])->assertRedirect();
        $this->assertFalse((bool) $org->fresh()->can_adjust_rating);

        $this->actingAs($org)->post(route('admin.users.rating-adjust.update', $org), ['can_adjust_rating' => 1])->assertStatus(403);
        $this->assertFalse((bool) $org->fresh()->can_adjust_rating);
    }

    public function test_default_is_off_for_everyone(): void
    {
        $this->assertFalse((bool) $this->makeUser(['role' => 'organizer'])->fresh()->can_adjust_rating);
    }

    public function test_own_placeholder_stays_manageable_without_flag(): void
    {
        $org = $this->org(false);
        $ph = $this->makeUser(['is_placeholder' => true, 'created_by_user_id' => $org->id]);

        $this->assertTrue(Gate::forUser($org)->allows('edit-player-levels', $ph));
    }
}
