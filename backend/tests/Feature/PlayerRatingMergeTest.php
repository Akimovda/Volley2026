<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PlaceholderUserService;
use App\Services\PlayerRatingService as P;
use App\Services\UserMergeService;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** Объединение учёток и пустышек: рейтинг (источник надёжнее), журнал, голоса, история. */
class PlayerRatingMergeTest extends PgsqlTestCase
{
    private function merge(User $primary, User $secondary, ?User $actor = null): array
    {
        $actor ??= $this->ratingActor();
        $this->actingAs($actor); // AdminAuditLogger пишет автора из текущей сессии

        return app(UserMergeService::class)->merge($primary->fresh(), $secondary->fresh(), $actor);
    }

    private function ph(array $extra = []): User
    {
        return $this->makeUser(array_merge(['is_placeholder' => true], $extra));
    }

    private function r(User $u, string $d = 'classic'): string
    {
        return number_format((float) $u->fresh()->{$d . '_rating'}, 2, '.', '');
    }

    public function test_placeholder_with_organizer_rating_beats_player_self_rating(): void
    {
        $org = $this->ratingActor();
        $ph = $this->ph();
        P::set($ph, 'classic', 4.80, 'organizer', $org);
        $real = $this->makeUser();
        P::set($real, 'classic', 3.00, 'self', $real);

        $this->merge($real, $ph, $org);
        $real = $real->fresh();
        $this->assertSame('4.80', $this->r($real));
        $this->assertSame('organizer', $real->classic_rating_source);
        $this->assertSame(6, (int) $real->classic_level);
        $row = DB::table('player_rating_adjustments')->where('user_id', $real->id)->orderByDesc('id')->first();
        $this->assertSame('set', $row->action);
        $this->assertSame('organizer', $row->source);
        $this->assertSame($org->id, (int) $row->set_by);
        $this->assertTrue((bool) (json_decode($row->meta, true)['merge'] ?? false), 'в журнале пометка merge');
        $this->assertSame('3.00', number_format((float) $row->rating_before, 2, '.', ''));
    }

    public function test_equal_sources_keep_primary_and_weaker_secondary_does_not_override(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        P::set($a, 'classic', 3.00, 'self', $a);
        P::set($b, 'classic', 5.00, 'self', $b);
        $this->merge($a, $b);
        $this->assertSame('3.00', $this->r($a), 'оба self — остаётся primary');

        $c = $this->makeUser();
        $d = $this->makeUser();
        P::set($c, 'beach', 5.00, 'organizer', $this->ratingActor());
        P::set($d, 'beach', 2.00, 'self', $d);
        $this->merge($c, $d);
        $this->assertSame('5.00', $this->r($c, 'beach'), 'secondary слабее — primary не меняется');
        $this->assertSame('organizer', $c->fresh()->beach_rating_source);
    }

    public function test_source_ranking_games_organizer_test_self_migration(): void
    {
        $this->assertTrue(P::sourceRank('games') > P::sourceRank('organizer'));
        $this->assertTrue(P::sourceRank('organizer') > P::sourceRank('test'));
        $this->assertTrue(P::sourceRank('test') > P::sourceRank('self'));
        $this->assertTrue(P::sourceRank('self') > P::sourceRank('migration'));
    }

    public function test_secondary_without_rating_changes_nothing_and_missing_primary_takes_secondary(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        P::set($b, 'classic', 2.25, 'test', $b);
        $this->merge($a, $b);
        $this->assertSame('2.25', $this->r($a));
        $this->assertSame('test', $a->fresh()->classic_rating_source);
        $this->assertNull($a->fresh()->beach_rating);
    }

    public function test_journal_and_authorship_move_to_primary(): void
    {
        $admin = $this->makeUser();
        $admin->forceFill(['role' => 'admin'])->save();
        $sec = $this->makeUser();
        $pri = $this->makeUser();
        $target = $this->makeUser();
        $id1 = (int) P::set($target, 'classic', 4.0, 'organizer', $sec->forceFill(['role' => 'admin']));
        // откат записью админа-secondary
        DB::table('player_rating_adjustments')->where('id', $id1)->update(['reverted_by' => $sec->id, 'reverted_at' => now()]);
        $own = (int) P::set($sec, 'beach', 3.0, 'self', $sec);

        $this->merge($pri, $sec, $admin);

        $this->assertSame($pri->id, (int) DB::table('player_rating_adjustments')->find($own)->user_id);
        $r = DB::table('player_rating_adjustments')->find($id1);
        $this->assertSame($pri->id, (int) $r->set_by);
        $this->assertSame($pri->id, (int) $r->reverted_by);
        $this->assertSame(0, DB::table('player_rating_adjustments')->where('user_id', $sec->id)->orWhere('set_by', $sec->id)->count());
    }

    public function test_level_votes_move_with_conflicts_and_cross_votes_removed(): void
    {
        $pri = $this->makeUser();
        $sec = $this->makeUser();
        [$x, $y, $z] = [$this->makeUser(), $this->makeUser(), $this->makeUser()];
        $v = fn ($voter, $target, $dir, $lvl) => DB::table('user_level_votes')->insert(['voter_id' => $voter->id, 'target_id' => $target->id, 'direction' => $dir, 'level' => $lvl, 'created_at' => now(), 'updated_at' => now()]);
        // secondary голосовал за X (конфликт с голосом primary), за Y (нет конфликта)
        $v($pri, $x, 'classic', 3); $v($sec, $x, 'classic', 6); $v($sec, $y, 'classic', 5);
        // за secondary голосовали: Z (нет конфликта), X (конфликт с голосом X за primary)
        $v($z, $sec, 'classic', 4); $v($x, $sec, 'classic', 7); $v($x, $pri, 'classic', 2);
        // друг за друга
        $v($pri, $sec, 'beach', 4); $v($sec, $pri, 'beach', 4);

        $this->merge($pri, $sec);

        $votes = DB::table('user_level_votes')->get();
        $this->assertSame(0, $votes->whereIn('voter_id', [$sec->id])->count() + $votes->whereIn('target_id', [$sec->id])->count());
        $this->assertSame(3, (int) $votes->where('voter_id', $pri->id)->where('target_id', $x->id)->first()->level, 'при конфликте остаётся голос primary');
        $this->assertNotNull($votes->where('voter_id', $pri->id)->where('target_id', $y->id)->first(), 'голос secondary перенесён');
        $this->assertNotNull($votes->where('voter_id', $z->id)->where('target_id', $pri->id)->first(), 'голос за secondary стал голосом за primary');
        $this->assertSame(2, (int) $votes->where('voter_id', $x->id)->where('target_id', $pri->id)->first()->level, 'конфликт — остаётся прежний голос за primary');
        $this->assertSame(0, $votes->where('voter_id', $pri->id)->where('target_id', $pri->id)->count(), 'сам за себя нет');
        $this->assertSame(0, $votes->where('direction', 'beach')->count(), 'голоса друг за друга удалены');
    }

    public function test_rating_history_moves_to_primary(): void
    {
        $pri = $this->makeUser();
        $sec = $this->makeUser();
        DB::table('player_rating_history')->insert(['user_id' => $sec->id, 'mu_before' => 25, 'mu_after' => 26, 'sigma_before' => 8, 'sigma_after' => 7.5, 'created_at' => now()]);
        $this->merge($pri, $sec);
        $this->assertSame(1, DB::table('player_rating_history')->where('user_id', $pri->id)->count());
        $this->assertSame(0, DB::table('player_rating_history')->where('user_id', $sec->id)->count());
    }

    public function test_unconfirmed_teen_inherits_confirmation_of_same_rating_and_organizer_source_is_confirmed(): void
    {
        $org = $this->ratingActor();
        $teen = $this->makeUser(['birth_date' => now()->subYears(15)->toDateString()]);
        P::setFromLevel($teen, 'classic', 6, 'self', $teen);                 // 4.50 self, ждёт подтверждения
        $this->assertTrue(P::needsConfirmation($teen->fresh(), 'classic'));
        $twin = $this->makeUser(['birth_date' => now()->subYears(15)->toDateString()]);
        P::setFromLevel($twin, 'classic', 6, 'self', $twin);
        P::confirm($twin->fresh(), 'classic', $org);                          // тот же 4.50, подтверждён

        $this->merge($teen, $twin);
        $this->assertFalse(P::needsConfirmation($teen->fresh(), 'classic'), 'подтверждение не потеряно');

        // secondary с источником organizer (подтверждён правкой) выигрывает у self и приносит подтверждение
        $teen2 = $this->makeUser(['birth_date' => now()->subYears(15)->toDateString()]);
        P::setFromLevel($teen2, 'beach', 7, 'self', $teen2);
        $placeholder = $this->ph();
        P::set($placeholder, 'beach', 5.80, 'organizer', $org);
        $this->merge($teen2, $placeholder, $org);
        $t = $teen2->fresh();
        $this->assertSame('5.80', $this->r($t, 'beach'));
        $this->assertFalse(P::needsConfirmation($t, 'beach'));

        // обратное: у primary-подростка рейтинг self выше без подтверждения остаётся «ждёт подтверждения»
        $teen3 = $this->makeUser(['birth_date' => now()->subYears(15)->toDateString()]);
        P::setFromLevel($teen3, 'classic', 6, 'self', $teen3);
        $adult = $this->makeUser();
        P::setFromLevel($adult, 'classic', 2, 'self', $adult);
        $this->merge($teen3, $adult);
        $this->assertTrue(P::needsConfirmation($teen3->fresh(), 'classic'));
    }

    public function test_chain_merge_keeps_everything_on_last_primary(): void
    {
        $org = $this->ratingActor();
        $a = $this->makeUser(); $b = $this->makeUser(); $c = $this->makeUser();
        P::set($a, 'classic', 4.10, 'organizer', $org);
        P::set($b, 'classic', 3.00, 'self', $b);
        DB::table('user_level_votes')->insert(['voter_id' => $a->id, 'target_id' => $c->id, 'direction' => 'classic', 'level' => 5, 'created_at' => now(), 'updated_at' => now()]);

        $this->merge($b, $a, $org);   // a → b
        $this->assertSame('4.10', $this->r($b));
        $this->merge($c, $b->fresh(), $org);   // b → c
        $this->assertSame('4.10', $this->r($c));
        $this->assertSame('organizer', $c->fresh()->classic_rating_source);
        $this->assertSame(0, DB::table('player_rating_adjustments')->whereIn('user_id', [$a->id, $b->id])->count(), 'весь журнал на последнем primary');
        $this->assertSame(0, DB::table('user_level_votes')->whereIn('voter_id', [$a->id, $b->id])->orWhereIn('target_id', [$a->id, $b->id])->count());
    }

    public function test_organizer_rating_edit_of_placeholder_goes_through_service_and_journal(): void
    {
        $org = $this->ratingActor();
        $ph = $this->ph();
        P::applyInput($ph, ['classic_rating' => '4.80'], $org, true);
        $ph = $ph->fresh();
        $this->assertSame('4.80', $this->r($ph));
        $this->assertSame('organizer', $ph->classic_rating_source);
        $this->assertSame('set', P::lastAdjustment($ph, 'classic')->action);
    }

    public function test_placeholder_service_merge_into_passes_actor_and_rating_plan_shows_result(): void
    {
        $org = $this->ratingActor();
        $ph = $this->ph(['created_by_user_id' => $org->id]);
        P::set($ph, 'classic', 4.80, 'organizer', $org);
        $real = $this->makeUser();
        P::set($real, 'classic', 3.00, 'self', $real);

        $svc = app(PlaceholderUserService::class);
        $plan = $svc->ratingPlan($ph->fresh(), $real->fresh());
        $this->assertSame(4.8, $plan['classic']['ph']);
        $this->assertSame('organizer', $plan['classic']['ph_source']);
        $this->assertSame(3.0, $plan['classic']['real']);
        $this->assertSame(4.8, $plan['classic']['result']);
        $this->assertSame('secondary', $plan['classic']['from']);
        $this->assertNull($plan['beach']['ph']);

        $this->actingAs($org);
        $svc->mergeInto($org, $ph->fresh(), $real->fresh());
        $this->assertSame('4.80', $this->r($real));
        $this->assertSame($org->id, (int) P::lastAdjustment($real->fresh(), 'classic')->set_by);
    }

    public function test_placeholders_are_hidden_from_public_rating_tables(): void
    {
        $real = $this->makeUser(['first_name' => 'Настоящий']);
        $ph = $this->ph(['first_name' => 'Пустышкин']);
        foreach ([$real, $ph] as $u) {
            DB::table('player_career_stats')->insert([
                'user_id' => $u->id, 'direction' => 'beach', 'total_matches' => 3, 'total_wins' => 2,
                'mu' => 25.0, 'sigma' => 8.0,
            ]);
            // в таблицу попадают игроки с 5+ учтёнными матчами (этап 5 доработка: остальные — отдельный блок «предварительный»)
            DB::table('users')->where('id', $u->id)->update(['beach_rating_games' => 6]);
        }
        $html = $this->get('/players/rating?direction=beach')->assertOk()->getContent();
        $this->assertStringContainsString('Настоящий', $html);
        $this->assertStringNotContainsString('Пустышкин', $html);
    }
}
