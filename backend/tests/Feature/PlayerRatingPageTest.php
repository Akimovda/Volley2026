<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PlayerRatingListService as S;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** Страница «Рейтинг игроков»: фильтры (город, школа, рейтинг, пол, подтверждённый), место внутри выборки, рост за 30 дней, строка «Вы», счётчик. */
class PlayerRatingPageTest extends PgsqlTestCase
{
    private function city(string $n): int
    {
        return DB::table('cities')->insertGetId(['name' => $n, 'region' => $n, 'country_code' => 'RU', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Игрок с рейтингом классики (игр >= 5 — в основном списке). */
    private function rated(float $rating, array $attrs = [], int $games = 8, bool $prov = false): User
    {
        $u = $this->makeUser(array_merge(['profile_completed_at' => now()], $attrs));
        DB::table('users')->where('id', $u->id)->update(['classic_rating' => $rating, 'classic_level' => $rating >= 3.5 ? 5 : 4, 'classic_rating_games' => $games, 'classic_rating_provisional' => $prov, 'classic_rating_source' => 'games']);
        DB::table('player_career_stats')->insert(['user_id' => $u->id, 'direction' => 'classic', 'total_matches' => $games, 'total_wins' => 3, 'unique_opponents' => 5, 'mu' => ($rating + 2) / 0.2, 'sigma' => 4, 'updated_at' => now()]);

        return $u->fresh();
    }

    private function hist(User $u, int $eventId, string $ago, float $muBefore, float $muAfter): void
    {
        DB::table('player_rating_history')->insert(['user_id' => $u->id, 'event_id' => $eventId, 'mu_before' => $muBefore, 'mu_after' => $muAfter, 'sigma_before' => 4, 'sigma_after' => 4, 'recorded_at' => now()->sub($ago), 'created_at' => now()]);
    }

    private function filters(array $q, ?User $viewer = null): array
    {
        return S::filters(\Illuminate\Http\Request::create('/players/rating', 'GET', $q), $viewer);
    }

    private function ids(array $f, string $mode = 'main'): array
    {
        return app(S::class)->base($f, $mode)->orderByRaw('u.classic_rating DESC, u.id')->pluck('user_id')->map(fn ($v) => (int) $v)->all();
    }

    public function test_city_default_from_viewer_and_explicit_all(): void
    {
        $msk = $this->city('Москва'); $spb = $this->city('СПб');
        $a = $this->rated(4.0, ['city_id' => $msk]); $b = $this->rated(3.0, ['city_id' => $spb]); $v = $this->rated(2.0, ['city_id' => $msk]);

        $f = $this->filters(['direction' => 'classic'], $v);
        $this->assertSame($msk, $f['city']);
        $this->assertTrue($f['city_default']);
        $this->assertSame([$a->id, $v->id], $this->ids($f));

        $all = $this->filters(['direction' => 'classic', 'city' => 0], $v);
        $this->assertNull($all['city']);
        $this->assertSame([$a->id, $b->id, $v->id], $this->ids($all));

        $guest = $this->filters(['direction' => 'classic']);
        $this->assertNull($guest['city'], 'гостю город не подставляется');
    }

    public function test_place_is_computed_inside_filtered_sample(): void
    {
        $msk = $this->city('Москва'); $spb = $this->city('СПб');
        $this->rated(5.0, ['city_id' => $spb]); $this->rated(4.5, ['city_id' => $spb]);
        $v = $this->rated(3.0, ['city_id' => $msk]);

        $row = app(S::class)->viewerRow($this->filters(['direction' => 'classic', 'city' => $msk], $v), $v);
        $this->assertTrue($row['in_list']);
        $this->assertSame(1, $row['place'], 'в Москве — первое место');
        $row = app(S::class)->viewerRow($this->filters(['direction' => 'classic', 'city' => 0], $v), $v);
        $this->assertSame(3, $row['place'], 'без фильтра — третье');
        $row = app(S::class)->viewerRow($this->filters(['direction' => 'classic', 'city' => $spb], $v), $v);
        $this->assertFalse($row['in_list']);
        $this->assertEqualsWithDelta(3.0, $row['rating'], 0.001, 'вне выборки — его рейтинг показываем');
        $this->assertNull(app(S::class)->viewerRow($this->filters(['direction' => 'classic']), null), 'гостю строки «Вы» нет');
    }

    public function test_school_filter_by_recent_rated_games_at_school_organizer_events(): void
    {
        $org = $this->organizer();
        $occ = $this->makeGame('classic');
        $eid = (int) $occ->event_id;
        $school = DB::table('volleyball_schools')->insertGetId(['organizer_id' => $org->id, 'slug' => 'sch-t', 'name' => 'Школа Т', 'is_published' => true, 'city' => '', 'created_at' => now(), 'updated_at' => now()]);
        $in = $this->rated(3.0); $old = $this->rated(3.1); $none = $this->rated(3.2); $twice = $this->rated(3.3);
        $this->hist($in, $eid, '10 days', 25, 25.2);
        $this->hist($old, $eid, '7 months', 25, 25.2);                 // давно: не входит
        $this->hist($twice, $eid, '1 month', 25, 25.1); $this->hist($twice, $eid, '2 months', 25, 25.1);   // игрок один раз в списке

        $f = $this->filters(['direction' => 'classic', 'school' => $school, 'city' => 0]);
        $this->assertSame([$twice->id, $in->id], $this->ids($f));

        // список школ: только опубликованные и с игроком; неопубликованная и пустая — нет
        DB::table('volleyball_schools')->insert(['organizer_id' => $this->makeUser()->id, 'slug' => 'sch-empty', 'name' => 'Пустая', 'is_published' => true, 'city' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('volleyball_schools')->insert(['organizer_id' => $org->id, 'slug' => 'sch-draft', 'name' => 'Черновик', 'is_published' => false, 'city' => '', 'created_at' => now(), 'updated_at' => now()]);
        $opts = array_column(app(S::class)->schoolOptions('classic', null), 'name');
        $this->assertSame(['Школа Т'], $opts);
        $this->assertSame([], app(S::class)->schoolOptions('beach', null), 'в другом направлении игроков нет');
        config(['rating.school_activity_months' => 12]);
        $this->assertContains($old->id, $this->ids($this->filters(['direction' => 'classic', 'school' => $school, 'city' => 0])), 'срок — из конфига');
    }

    public function test_growth_30_days_sort_and_zero_last(): void
    {
        $occ = $this->makeGame('classic'); $eid = (int) $occ->event_id;
        $up = $this->rated(3.0); $down = $this->rated(3.5); $flat = $this->rated(4.0);
        $this->hist($up, $eid, '5 days', 24.5, 25.0);        // 3.00 − (−2+0.2·24.5=2.90) = +0.10
        $this->hist($down, $eid, '6 days', 26.0, 25.7);      // 3.50 − 3.20 = +0.30?  (рейтинг 3.5 при mu_before 26 → 3.2)
        DB::table('users')->where('id', $down->id)->update(['classic_rating' => 3.10]);   // упал: 3.10 − 3.20 = −0.10
        $this->hist($flat, $eid, '90 days', 25, 25);          // давняя запись: роста нет
        $f = $this->filters(['direction' => 'classic', 'sort' => 'growth', 'city' => 0]);
        $rows = DB::query()->fromSub(app(S::class)->base($f), 't')->get()->keyBy('user_id');
        $this->assertEqualsWithDelta(0.10, (float) $rows[$up->id]->growth, 0.005);
        $this->assertEqualsWithDelta(-0.10, (float) $rows[$down->id]->growth, 0.005);
        $this->assertNull($rows[$flat->id]->growth);
        $page = app(S::class)->page($f, 'main', 50, 1);
        $this->assertSame([$up->id, $down->id, $flat->id], $page->getCollection()->pluck('user_id')->map(fn ($v) => (int) $v)->all(), 'без изменений — в конце');
    }

    public function test_rating_range_gender_confirmed_and_prelim_block(): void
    {
        $m = $this->rated(2.0, ['gender' => 'm']); $f1 = $this->rated(3.0, ['gender' => 'f']); $prov = $this->rated(4.0, ['gender' => 'f'], 8, true);
        $prelim = $this->rated(3.3, ['gender' => 'm'], 2);
        $this->assertSame([$f1->id, $m->id], $this->ids($this->filters(['direction' => 'classic', 'city' => 0, 'rmin' => '1.5', 'rmax' => '3.5'])));
        $this->assertSame([$prov->id, $f1->id], $this->ids($this->filters(['direction' => 'classic', 'city' => 0, 'gender' => 'f'])));
        $this->assertSame([$f1->id, $m->id], $this->ids($this->filters(['direction' => 'classic', 'city' => 0, 'confirmed' => 1])));
        $this->assertSame([$prelim->id], $this->ids($this->filters(['direction' => 'classic', 'city' => 0]), 'prelim'), 'меньше 5 игр — отдельный блок');
        $this->assertSame(3 + 1, app(S::class)->count($this->filters(['direction' => 'classic', 'city' => 0]))['total']);
        $this->assertSame(['a' => 2], ['a' => S::activeCount($this->filters(['direction' => 'classic', 'city' => 5, 'gender' => 'f']))]);
    }

    public function test_partners_filter_and_scheme_only_for_classic(): void
    {
        $v = $this->rated(3.0); $p = $this->rated(3.5); $x = $this->rated(4.0);
        $occ = $this->makeGame('classic'); $eid = (int) $occ->event_id;
        $team = DB::table('event_teams')->insertGetId(['event_id' => $eid, 'name' => 'T', 'team_kind' => 'tournament', 'invite_code' => 'PRT' . $v->id, 'captain_user_id' => $v->id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$v, $p] as $u) DB::table('event_team_members')->insert(['event_team_id' => $team, 'user_id' => $u->id, 'role_code' => 'player', 'confirmation_status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame([$p->id], $this->ids($this->filters(['direction' => 'classic', 'city' => 0, 'partners' => 1], $v)));
        $this->assertSame([], $this->ids($this->filters(['direction' => 'classic', 'city' => 0, 'partners' => 1], $x)), 'у игрока нет партнёров');
        $this->assertFalse($this->filters(['direction' => 'classic', 'partners' => 1])['partners'], 'гостю фильтр партнёров недоступен');
        $this->assertNull($this->filters(['direction' => 'beach', 'scheme' => '5x1'])['scheme'], 'схема — только для классики');
        $this->assertSame('5x1', $this->filters(['direction' => 'classic', 'scheme' => '5x1'])['scheme']);
    }

    public function test_page_and_count_endpoint_render(): void
    {
        $msk = $this->city('Москва');
        $v = $this->rated(3.0, ['city_id' => $msk, 'last_name' => 'Зрителев']);
        for ($i = 0; $i < 3; $i++) $this->rated(3.5 + $i / 10, ['city_id' => $msk]);

        $res = $this->get('/players/rating?direction=classic');
        $res->assertOk()->assertSee('id="prf"', false)->assertDontSee('OpenSkill — честный рейтинг')->assertDontSee('class="pr-me"', false);
        $this->actingAs($v)->get('/players/rating?direction=classic')->assertOk()->assertSee('class="pr-me"', false)->assertSee(' 4</span>', false);
        $this->actingAs($v)->get('/players/rating?direction=classic&city=0&sort=growth&gender=m&rmin=2&rmax=4')->assertOk();
        $this->getJson('/players/rating/count?direction=classic&city=' . $msk)->assertOk()->assertJson(['n' => 4]);
        $this->get('/players/rating?direction=beach')->assertOk()->assertSee('id="prf"', false);
    }

    public function test_table_columns_wins_losses_percent_and_header_sort_links(): void
    {
        $msk = $this->city('Москва');
        $this->rated(3.4, ['city_id' => $msk], 8); // 3 победы из 8 → 3–5 · 38%
        $html = $this->withHeader('Accept-Language', 'ru')->get('/players/rating?direction=classic&city=0&sort=wins')->assertOk()->getContent();
        $this->assertStringContainsString('3–5 · 38%', $html);
        $this->assertStringContainsString('class="pr-w-bar"', $html);
        $this->assertStringContainsString('pr-c-meet', $html);
        // активная колонка: стрелка и ссылка на обратное направление; прочие колонки — desc
        $this->assertMatchesRegularExpression('/pr-hcell is-sorted" href="[^"]*sort=wins[^"]*dir=asc[^"]*">Победы <i[^>]*>▼<\/i>/u', $html);
        $this->assertMatchesRegularExpression('/pr-hcell" href="[^"]*sort=games[^"]*dir=desc/u', $html);
        $this->assertStringContainsString('name="dir" value="desc"', $html);
    }
}
