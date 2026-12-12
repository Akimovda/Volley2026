<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PlayerRatingService as P;
use App\Services\RatingRangeService as R;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsGameEvents;
use Tests\Support\PgsqlTestCase;

/** Допуск по «надёжной силе»: effective = min(рейтинг, max(подтверждённое, 3.00 + (рейтинг − 3.00)·n/5)) при n < 5. */
class ReliableAdmissionTest extends PgsqlTestCase
{
    use BuildsGameEvents;

    private function adult(array $a = []): User
    {
        return $this->makeUser(array_merge(['profile_completed_at' => now(), 'birth_date' => now()->subYears(30)->toDateString()], $a));
    }

    public function test_new_player_declared_high_rating_is_shrunk_downwards_only(): void
    {
        $u = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 0]);
        $this->assertSame(3.00, P::effectiveRating($u, 'classic'));
        $this->assertSame(4.50, P::rating($u, 'classic'));
        foreach ([1 => 3.30, 2 => 3.60, 3 => 3.90, 4 => 4.20, 5 => 4.50, 9 => 4.50] as $n => $exp) {
            $u->classic_rating_games = $n;
            $this->assertSame($exp, P::effectiveRating($u, 'classic'), "n=$n");
        }
        // заявившие ниже 3.00 — как есть
        $low = $this->adult(['classic_rating' => 2.40, 'classic_rating_games' => 0]);
        $this->assertSame(2.40, P::effectiveRating($low, 'classic'));
        $this->assertFalse(P::isLimited($low, 'classic'));
        $this->assertSame(3.00, P::effectiveRating($this->adult(['classic_rating' => 3.00, 'classic_rating_games' => 0]), 'classic'));
    }

    public function test_confirmed_value_is_kept_and_only_the_increment_is_unconfirmed(): void
    {
        $u = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 0, 'classic_rating_confirmed_value' => 4.00]);
        $this->assertSame(4.00, P::effectiveRating($u, 'classic'));
        $u->classic_rating_games = 4;
        $this->assertSame(4.20, P::effectiveRating($u, 'classic'));
        $u->classic_rating_games = 5;
        $this->assertSame(4.50, P::effectiveRating($u, 'classic'));
        // подтверждено полностью
        $full = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 0, 'classic_rating_confirmed_value' => 4.50]);
        $this->assertSame(4.50, P::effectiveRating($full, 'classic'));
        $this->assertFalse(P::isLimited($full, 'classic'));
    }

    public function test_self_set_raise_keeps_old_confirmation_and_lowering_lowers_it(): void
    {
        $u = $this->adult(['classic_rating' => 4.00, 'classic_rating_confirmed_value' => 4.00, 'classic_rating_confirmed_at' => now(), 'classic_rating_games' => 0]);
        P::set($u, 'classic', 4.50, 'self', $u);
        $u->refresh();
        $this->assertSame(4.50, (float) $u->classic_rating);
        $this->assertSame(4.00, (float) $u->classic_rating_confirmed_value);
        $this->assertSame(4.00, P::effectiveRating($u, 'classic'));
        // понижение самооценки подтверждение не снимает: подтверждённое = новое
        P::set($u, 'classic', 3.50, 'self', $u);
        $u->refresh();
        $this->assertSame(3.50, (float) $u->classic_rating_confirmed_value);
        $this->assertSame(3.50, P::effectiveRating($u, 'classic'));
        // новый игрок без подтверждения
        $n = $this->adult(['classic_rating' => null, 'classic_rating_games' => 0]);
        P::set($n, 'classic', 5.00, 'self', $n);
        $n->refresh();
        $this->assertNull($n->classic_rating_confirmed_value);
        $this->assertSame(3.00, P::effectiveRating($n, 'classic'));
    }

    public function test_confirmation_by_organizer_with_right_or_admin_gives_full_rating(): void
    {
        $p = $this->adult(['classic_rating' => 5.00, 'classic_rating_games' => 0]);
        $this->assertSame(3.00, P::effectiveRating($p, 'classic'));
        $org = $this->flaggedOrganizerFor($p);
        P::confirm($p, 'classic', $org);
        $p->refresh();
        $this->assertSame(5.00, (float) $p->classic_rating_confirmed_value);
        $this->assertSame(5.00, P::effectiveRating($p, 'classic'));

        $q = $this->adult(['classic_rating' => 5.00, 'classic_rating_games' => 0]);
        $admin = $this->makeUser(['role' => 'admin', 'profile_completed_at' => now()]);
        P::set($q, 'classic', 5.50, 'organizer', $admin);
        $q->refresh();
        $this->assertSame(5.50, P::effectiveRating($q, 'classic'));
    }

    public function test_minor_gets_the_lower_of_reliable_and_3_49(): void
    {
        $teen = $this->makeUser(['birth_date' => now()->subYears(15)->toDateString(), 'classic_rating' => 5.00, 'classic_rating_games' => 4, 'classic_rating_confirmed_value' => 5.00]);
        $this->assertSame(3.49, P::effectiveRating($teen, 'classic'));
        $teen2 = $this->makeUser(['birth_date' => now()->subYears(15)->toDateString(), 'classic_rating' => 4.00, 'classic_rating_games' => 0, 'classic_rating_confirmed_at' => now()]);
        $this->assertSame(3.00, P::effectiveRating($teen2, 'classic')); // подтверждён, но без значения → сжатие от 3.00
    }

    public function test_range_check_returns_pending_with_message_and_does_not_reject_confirmed(): void
    {
        $new = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 0]);
        $this->assertSame(R::PENDING, R::check($new, 'classic', 4.00, 5.00));
        $this->assertSame(R::TOO_HIGH, R::check($new, 'classic', 2.00, 3.50)); // верхняя граница — по заявленному 4.50
        $this->assertSame(R::TOO_LOW, R::check($new, 'classic', 5.00, 6.00)); // и настоящий рейтинг не проходит
        $msg = R::pendingMessage($new, 'classic', 4.00, 5.00);
        $this->assertStringContainsString('нужен рейтинг 4.00–5.00', $msg);
        $this->assertStringContainsString('сейчас учитывается 3.00', $msg);
        $this->assertStringContainsString('не подтверждён играми', $msg);
        $old = $this->adult(['classic_rating' => 4.50, 'classic_rating_games' => 0, 'classic_rating_confirmed_value' => 4.50, 'classic_rating_confirmed_at' => now()]);
        $this->assertSame(R::OK, R::check($old, 'classic', 4.00, 5.00));
        $teen = $this->makeUser(['birth_date' => now()->subYears(15)->toDateString(), 'classic_rating' => 4.50, 'classic_rating_games' => 6]);
        $this->assertSame(R::PENDING, R::check($teen, 'classic', 4.00, 5.00));
        $this->assertSame(__('levelscheme.err_level_pending'), R::pendingMessage($teen, 'classic'));
    }

    public function test_upper_bound_uses_declared_rating_not_the_shrunk_one(): void
    {
        $new = $this->adult(['classic_rating' => 5.00, 'classic_rating_games' => 0]); // заявил 5.00, надёжная сила 3.00
        $this->assertSame(3.00, P::effectiveRating($new, 'classic'));
        $this->assertSame(R::TOO_HIGH, R::check($new, 'classic', null, 3.50), 'в игры «до 3.50» заявивший 5.00 не попадает');
        $this->assertSame(R::TOO_HIGH, R::check($new, 'classic', 2.00, 4.00));
        $this->assertSame(R::OK, R::check($new, 'classic', null, 5.50));
        $this->assertSame(R::PENDING, R::check($new, 'classic', 4.50, 5.50));
        // подросток: потолок 3.49 для верхней границы сохранён (как раньше)
        $teen = $this->makeUser(['birth_date' => now()->subYears(15)->toDateString(), 'classic_rating' => 5.00, 'classic_rating_games' => 6]);
        $this->assertSame(R::OK, R::check($teen, 'classic', null, 3.50));
        // SQL: рассылка/списки по «до 3.50» не включает заявившего 5.00
        $q = User::query()->whereIn('id', [$new->id, $teen->id]);
        \App\Jobs\NotifyCityAboutNewEventJob::applyLevelRange($q, 'classic', null, '3.50', false);
        $this->assertSame([$teen->id], $q->pluck('id')->all());
        [$sql, $bind] = R::sqlCondition('classic', null, 3.50);
        $this->assertSame([$teen->id], DB::table('users')->whereIn('id', [$new->id, $teen->id])->whereRaw($sql, $bind)->pluck('id')->all());
    }

    public function test_sql_expression_matches_php_for_all_cases(): void
    {
        $cases = [
            ['classic_rating' => 4.50, 'classic_rating_games' => 0],
            ['classic_rating' => 4.50, 'classic_rating_games' => 3],
            ['classic_rating' => 4.50, 'classic_rating_games' => 5],
            ['classic_rating' => 4.50, 'classic_rating_games' => 0, 'classic_rating_confirmed_value' => 4.00],
            ['classic_rating' => 4.50, 'classic_rating_games' => 4, 'classic_rating_confirmed_value' => 4.00],
            ['classic_rating' => 2.20, 'classic_rating_games' => 0],
            ['classic_rating' => 3.00, 'classic_rating_games' => 1],
            ['classic_rating' => 6.00, 'classic_rating_games' => 2, 'classic_rating_confirmed_value' => 6.00],
        ];
        $ids = [];
        foreach ($cases as $c) {
            $ids[] = $this->adult($c)->id;
        }
        $teen = $this->makeUser(['birth_date' => now()->subYears(15)->toDateString(), 'classic_rating' => 5.00, 'classic_rating_games' => 6]);
        $teenOk = $this->makeUser(['birth_date' => now()->subYears(15)->toDateString(), 'classic_rating' => 5.00, 'classic_rating_games' => 6, 'classic_rating_confirmed_at' => now()]);
        $ids[] = $teen->id; $ids[] = $teenOk->id;
        $sql = R::effectiveRatingSql('classic', 'u');
        $rows = DB::table('users as u')->whereIn('u.id', $ids)->selectRaw("u.id, ($sql)::numeric(5,2) as e")->get()->keyBy('id');
        foreach (User::query()->whereIn('id', $ids)->get() as $u) {
            $this->assertEqualsWithDelta(P::effectiveRating($u, 'classic'), (float) $rows[$u->id]->e, 0.011, 'user ' . $u->id . ' ' . $u->classic_rating . '/' . $u->classic_rating_games);
        }
    }

    public function test_org_list_shows_unconfirmed_adults_and_confirm_clears_it(): void
    {
        $player = $this->adult(['classic_rating' => 5.00, 'classic_rating_games' => 0]);
        $org = $this->flaggedOrganizerFor($player, ['event' => ['stats_rated' => true]]); // с правом; игрок записан на его рейтинговую игру
        $html = $this->actingAs($org)->get('/org/minors')->assertOk()->getContent();
        $this->assertStringContainsString('Пока не подтверждено', $html);
        $this->assertStringContainsString('заявлено 5.00', $html);
        $this->assertStringContainsString('Подтвердить 5.00', $html);
        $this->assertStringContainsString('profile/complete?user_id=' . $player->id, $html);
        $this->assertStringContainsString('3.00', $html);
        $this->actingAs($org)->post('/org/minors/confirm-level', ['user_id' => $player->id, 'direction' => 'classic'])->assertRedirect();
        $player->refresh();
        $this->assertSame(5.00, (float) $player->classic_rating_confirmed_value);
        $this->assertSame(5.00, P::effectiveRating($player, 'classic'));
        $this->assertStringNotContainsString('Пока не подтверждено', $this->actingAs($org)->get('/org/minors')->getContent());
    }

    public function test_waiting_list_only_for_rated_events(): void
    {
        // обычная игра (не турнир, stats_rated выключен) — запроса организатору нет
        $p1 = $this->adult(['classic_rating' => 5.00, 'classic_rating_games' => 0]);
        $org1 = $this->flaggedOrganizerFor($p1);
        $this->assertSame(0, \App\Services\MinorsAccessService::unconfirmedAdultLevels([$org1->id])->count());
        $html = $this->actingAs($org1)->get('/org/minors')->assertOk()->getContent();
        $this->assertStringNotContainsString('Пока не подтверждено', $html);
        $this->assertSame(0, \App\Services\MinorsAccessService::pendingCount($org1));

        // рейтинговая игра (stats_rated) — запрос есть
        $p2 = $this->adult(['classic_rating' => 5.00, 'classic_rating_games' => 0]);
        $org2 = $this->flaggedOrganizerFor($p2, ['event' => ['stats_rated' => true, 'collect_stats' => true]]);
        $this->assertSame(1, \App\Services\MinorsAccessService::unconfirmedAdultLevels([$org2->id])->count());
        $this->assertStringContainsString('Пока не подтверждено', $this->actingAs($org2)->get('/org/minors')->getContent());

        // турнир — запрос есть
        $p3 = $this->adult(['classic_rating' => 5.00, 'classic_rating_games' => 0]);
        $org3 = $this->flaggedOrganizerFor($p3, ['event' => ['format' => 'tournament']]);
        $this->assertSame(1, \App\Services\MinorsAccessService::unconfirmedAdultLevels([$org3->id])->count());
        $this->assertSame(1, \App\Services\MinorsAccessService::pendingCount($org3));
    }

    public function test_organizer_without_right_cannot_confirm(): void
    {
        $player = $this->adult(['classic_rating' => 5.00, 'classic_rating_games' => 0]);
        $org = $this->organizer(); // без права can_adjust_rating
        $occ = $this->makeGame('classic');
        \Illuminate\Support\Facades\DB::table('events')->where('id', $occ->event_id)->update(['stats_rated' => true]);
        $this->seatDirect($occ, null, $player);
        $this->actingAs($org)->post('/org/minors/confirm-level', ['user_id' => $player->id, 'direction' => 'classic'])->assertForbidden();
    }
}
