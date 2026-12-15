<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PlayerTeamListService as S;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** «Связки и команды»: пары (пляжка), фильтры город/схема/«с моим участием», сортировка, рендер, счётчик. */
class PlayerTeamsPageTest extends PgsqlTestCase
{
    private function city(string $n): int
    {
        return DB::table('cities')->insertGetId(['name' => $n, 'region' => $n, 'country_code' => 'RU', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function pair(User $a, User $b, int $m, int $w, ?string $scheme = '2x2'): void
    {
        [$x, $y] = $a->id < $b->id ? [$a->id, $b->id] : [$b->id, $a->id];
        DB::table('player_pair_stats')->insert(['player1_id' => $x, 'player2_id' => $y, 'direction' => 'beach', 'game_scheme' => $scheme, 'matches_together' => $m, 'wins_together' => $w, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Пара реально сыграла $n мероприятий: пляжная пара-команда + завершённый матч против соперника. */
    private function events(User $a, User $b, int $n): void
    {
        $o1 = $this->makeUser(); $o2 = $this->makeUser();
        for ($i = 0; $i < $n; $i++) {
            $eid = DB::table('events')->insertGetId(['title' => 'Пляжка ' . $i . '-' . $a->id, 'direction' => 'beach', 'format' => 'tournament', 'organizer_id' => $o1->id,
                'starts_at' => now()->subDays(3 + $i), 'duration_sec' => 7200, 'created_at' => now(), 'updated_at' => now()]);
            $sid = DB::table('tournament_stages')->insertGetId(['event_id' => $eid, 'type' => 'round_robin', 'name' => 'S', 'created_at' => now(), 'updated_at' => now()]);
            $mk = function (array $users, string $kind = 'beach_pair') use ($eid) {
                $tid = DB::table('event_teams')->insertGetId(['event_id' => $eid, 'captain_user_id' => $users[0]->id, 'name' => 'T' . $users[0]->id, 'team_kind' => $kind,
                    'invite_code' => bin2hex(random_bytes(6)), 'created_at' => now(), 'updated_at' => now()]);
                foreach ($users as $u) DB::table('event_team_members')->insert(['event_team_id' => $tid, 'user_id' => $u->id, 'confirmation_status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
                return $tid;
            };
            $ta = $mk([$a, $b]); $tb = $mk([$o1, $o2]);
            DB::table('tournament_matches')->insert(['stage_id' => $sid, 'team_home_id' => $ta, 'team_away_id' => $tb, 'winner_team_id' => $ta, 'status' => 'completed',
                'scored_at' => now()->subDays(3), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_few_events_block_has_no_places_and_viewer_best_only_from_table(): void
    {
        $msk = $this->city('Москва');
        $a = $this->makeUser(['city_id' => $msk, 'last_name' => 'Аа', 'first_name' => 'Иван']); $b = $this->makeUser(['city_id' => $msk, 'last_name' => 'Бб', 'first_name' => 'Пётр']);
        $c = $this->makeUser(['city_id' => $msk, 'last_name' => 'Вв', 'first_name' => 'Олег']); $d = $this->makeUser(['city_id' => $msk, 'last_name' => 'Гг', 'first_name' => 'Лев']);
        $this->pair($a, $b, 10, 5); $this->events($a, $b, 2);   // 2 мероприятия — в таблице
        $this->pair($c, $d, 3, 3); $this->events($c, $d, 1);    // 1 мероприятие — «мало»
        $svc = new S(); $f = $this->f(['direction' => 'beach', 'city' => 0], $c);

        $this->assertSame(1, $svc->page($f, 30, 1)->total());
        $this->assertSame([2], $svc->page($f, 30, 1)->getCollection()->pluck('events_together')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(1, $svc->few($f)->count());
        $this->assertSame(2, $svc->count($f), 'Показать N — и таблица, и блок «мало»');
        $this->assertNull($svc->viewerBest($f, $c), 'зритель только в блоке «мало совместных игр» — «лучшей связки» нет');
        $this->assertSame(1, $svc->viewerBest($this->f(['direction' => 'beach', 'city' => 0], $a), $a)['place']);

        $html = $this->withHeader('Accept-Language', 'ru')->get('/players/teams?direction=beach&city=0')->assertOk()->getContent();
        $this->assertStringContainsString('Мало совместных игр', $html);
        $this->assertSame(1, preg_match_all('/pr-medal pr-medal--1/', $html), 'медаль только у связки из таблицы');
        $this->assertTrue(strpos($html, 'Аа И. + Бб П.') < strpos($html, 'Мало совместных игр') && strpos($html, 'Мало совместных игр') < strpos($html, 'Вв О. + Гг Л.'));
        $this->actingAs($c)->get('/players/teams?direction=beach&city=0')->assertOk()->assertDontSee('Ваша лучшая связка', false);
    }

    private function f(array $q, ?User $v = null): array
    {
        return S::filters(\Illuminate\Http\Request::create('/players/teams', 'GET', $q), $v);
    }

    public function test_filters_city_scheme_mine_and_sort(): void
    {
        config(['rating.teams_min_events' => 0]);
        $msk = $this->city('Москва'); $spb = $this->city('Санкт-Петербург');
        $a = $this->makeUser(['city_id' => $msk, 'last_name' => 'Аа']); $b = $this->makeUser(['city_id' => $msk, 'last_name' => 'Бб']);
        $c = $this->makeUser(['city_id' => $spb, 'last_name' => 'Вв']); $d = $this->makeUser(['city_id' => $spb, 'last_name' => 'Гг']);
        $this->pair($a, $b, 10, 8, '2x2'); $this->pair($c, $d, 4, 4, '3x3'); $this->pair($a, $c, 6, 2, '2x2');
        $svc = new S();

        $this->assertSame(3, $svc->count($this->f(['direction' => 'beach', 'city' => 0])));
        $this->assertSame(2, $svc->count($this->f(['direction' => 'beach', 'city' => $msk])), 'город — хотя бы у одного из пары');
        $this->assertSame(1, $svc->count($this->f(['direction' => 'beach', 'city' => 0, 'scheme' => '3x3'])));
        $this->assertSame(3, $svc->count($this->f(['direction' => 'beach', 'city' => 0, 'scheme' => '5x1'])), 'схема чужого направления (классики) для пляжки игнорируется');
        $this->assertSame(2, $svc->count($this->f(['direction' => 'beach', 'city' => 0, 'mine' => 1], $a)));
        $this->assertSame(3, $svc->count($this->f(['direction' => 'beach', 'city' => 0, 'mine' => 1])), 'гость: «с моим участием» не действует');

        $page = $svc->page($this->f(['direction' => 'beach', 'city' => 0]), 30, 1);
        $this->assertEquals([100.0, 80.0, 33.3], $page->getCollection()->pluck('winrate')->map(fn ($v) => (float) $v)->all(), 'по % побед убывание');
        $asc = $svc->page($this->f(['direction' => 'beach', 'city' => 0, 'sort' => 'matches', 'dir' => 'asc']), 30, 1);
        $this->assertSame([4, 6, 10], $asc->getCollection()->pluck('matches_together')->map(fn ($v) => (int) $v)->all());
        $best = $svc->viewerBest($this->f(['direction' => 'beach', 'city' => 0], $a), $a);
        $this->assertSame(2, $best['place'], 'лучшая связка зрителя: пара 80% на 2-м месте');
    }

    public function test_page_renders_tabs_columns_and_empty_states(): void
    {
        config(['rating.teams_min_events' => 0]);
        $msk = $this->city('Москва');
        $a = $this->makeUser(['city_id' => $msk, 'last_name' => 'Аа', 'first_name' => 'Иван', 'profile_completed_at' => now()]);
        $b = $this->makeUser(['city_id' => $msk, 'last_name' => 'Бб', 'first_name' => 'Пётр']);
        $this->pair($a, $b, 12, 8);
        $html = $this->withHeader('Accept-Language', 'ru')->get('/players/teams?direction=beach&city=0&sort=wins')->assertOk()->getContent();
        $this->assertStringContainsString('Аа И. + Бб П.', $html);
        $this->assertStringContainsString('8–4 · 67%', $html);
        $this->assertStringContainsString('id="ptData"', $html);
        $this->assertMatchesRegularExpression('/pr-hcell is-sorted" href="[^"]*sort=wins[^"]*dir=asc/u', $html);
        $this->assertStringNotContainsString('попробуй ввести', $html);
        // пусто с фильтрами — кнопка сброса; пусто без фильтров — честное «нет данных»
        $this->withHeader('Accept-Language', 'ru')->get('/players/teams?direction=beach&city=0&scheme=3x3')->assertOk()->assertSee('Сбросить фильтры');
        $this->withHeader('Accept-Language', 'ru')->get('/players/teams?direction=classic&city=0')->assertOk()->assertSee('Пока нет команд с результатами турниров');
        $this->getJson('/players/teams/count?direction=beach&city=0')->assertOk()->assertJson(['n' => 1]);
        $this->actingAs($a)->get('/players/teams?direction=beach')->assertOk()->assertSee('Ваша лучшая связка', false);
    }
}
