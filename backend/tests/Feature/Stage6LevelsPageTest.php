<?php

namespace Tests\Feature;

use App\Services\LevelScaleService;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** Этап 6: страница «Об уровнях и рейтинге игроков», окно «Как считается рейтинг», новые описания уровней. */
class Stage6LevelsPageTest extends PgsqlTestCase
{
    private function player(array $set, array $attrs = []): \App\Models\User
    {
        $u = $this->makeUser(array_merge(['profile_completed_at' => now()], $attrs));
        DB::table('users')->where('id', $u->id)->update($set);

        return $u->fresh();
    }

    /** Региональная шкала spb создаётся самим тестом (не зависит от данных тестовой базы): 7 уровней, 5-й охватывает платформенные 5 и 6. */
    private function seedSpbScale(): void
    {
        DB::table('level_scale_items')->whereIn('scale_id', DB::table('level_scales')->where('owner_type', 'region')->where('owner_key', 'spb')->select('id'))->delete();
        DB::table('level_scales')->where('owner_type', 'region')->where('owner_key', 'spb')->delete();
        $id = DB::table('level_scales')->insertGetId([
            'owner_type' => 'region', 'owner_id' => null, 'owner_key' => 'spb', 'name' => 'СПб (тест)',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([['1.00', 'Начальный'], ['1.50', 'Lite'], ['2.00', 'Lite+'], ['2.50', 'Medium'], ['3.50', 'Medium+'], ['5.00', 'Hard'], ['6.00', 'Профи']] as $i => [$from, $name]) {
            DB::table('level_scale_items')->insert([
                'scale_id' => $id, 'position' => $i + 1, 'rating_from' => $from, 'name_ru' => $name,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        LevelScaleService::forget();
    }

    protected function tearDown(): void
    {
        LevelScaleService::forget();
        parent::tearDown();
    }

    public function test_guest_sees_scale_and_all_levels_without_marker(): void
    {
        $html = $this->withHeader('Accept-Language', 'ru')->get('/level_players')->assertOk()->getContent();
        $this->assertStringContainsString('lvlp-bar', $html);
        $this->assertStringNotContainsString('lvlp-marker', $html);
        $this->assertSame(8 * 2, substr_count($html, 'class="lvlp-level"'));
        $this->assertStringContainsString('Об уровнях и рейтинге игроков', $html);
        $this->assertStringContainsString('2.50–3.49', $html);
        $this->assertStringNotContainsString('БОГ', $html);
        $this->assertStringNotContainsString('lp_adult', $html);
    }

    public function test_player_with_provisional_rating_sees_marker_with_tilde(): void
    {
        $u = $this->player(['classic_rating' => 3.12, 'classic_level' => 4, 'classic_rating_provisional' => true, 'classic_rating_games' => 2]);
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/level_players')->assertOk()->getContent();
        $this->assertStringContainsString('lvlp-marker', $html);
        $this->assertStringContainsString('Вы здесь', $html);
        $this->assertStringContainsString('≈3.12', $html);
        $this->assertStringContainsString('Предварительный рейтинг — мало игр', $html);
        // пляжа у игрока нет — на пляжной вкладке отметки нет (одна отметка на страницу)
        $this->assertSame(1, substr_count($html, 'class="lvlp-marker"'));
    }

    public function test_player_without_games_sees_declared_hint(): void
    {
        $u = $this->player(['classic_rating' => 3.00, 'classic_level' => 4, 'classic_rating_provisional' => false, 'classic_rating_games' => 0]);
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/level_players')->assertOk()->getContent();
        $this->assertStringContainsString('Вы здесь', $html);
        $this->assertStringContainsString('3.00', $html);
        $this->assertStringContainsString('Заявленный уровень — игр в рейтинге пока нет', $html);
        $this->assertStringNotContainsString('≈3.00', $html);
    }

    public function test_minor_sees_no_pending_mark(): void
    {
        $u = $this->player(['classic_rating' => 4.20, 'classic_level' => 6, 'classic_rating_games' => 0], ['birth_date' => now()->subYears(15)->toDateString()]);
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/level_players')->assertOk()->getContent();
        $this->assertStringNotContainsString('lvlpill-pend', $html);
        $this->assertStringNotContainsString('ждёт подтверждения организатором', $html);
    }

    public function test_regional_scale_wider_level_lists_all_platform_descriptions(): void
    {
        $this->seedSpbScale();
        $items = LevelScaleService::pageItems(['scope' => 'spb']);
        $wide = collect($items)->first(fn ($i) => count($i['levels']) > 1);
        $this->assertNotNull($wide, 'в шкале spb есть уровень шире платформенного');
        $this->assertSame([5, 6], array_values(array_intersect([5, 6], $wide['levels'])));
        $html = $this->withHeader('Accept-Language', 'ru')->get('/level_players?scope=spb')->assertOk()->getContent();
        $this->assertStringContainsString('lvlp-sub', $html);
        // каждое платформенное описание показано
        foreach ([5, 6] as $l) {
            $this->assertStringContainsString(e(level_tooltip_description($l, 'classic')), $html);
        }
    }

    public function test_scale_covers_1_to_7_without_gaps(): void
    {
        $this->seedSpbScale();
        foreach (['standard', 'spb', 'intl'] as $scope) {
            $items = LevelScaleService::pageItems(['scope' => $scope]);
            $this->assertSame('1.00', $items[0]['from']);
            $this->assertSame('7.00', end($items)['to']);
            for ($i = 1; $i < count($items); $i++) {
                $this->assertSame($items[$i - 1]['to_c'] + 1, $items[$i]['from_c'], $scope);
            }
            $this->assertEqualsWithDelta(100.0, array_sum(array_column($items, 'width')), 0.01);
        }
    }

    public function test_rules_page_replaced_and_has_no_internal_numbers(): void
    {
        $html = $this->withHeader('Accept-Language', 'ru')->get('/pages/rating-info')->assertOk()->getContent();
        $this->assertStringContainsString('Как считается рейтинг', $html);
        $this->assertStringContainsString('не больше чем на 0.20', $html);
        $this->assertStringContainsString('меньше 5 матчей', $html);
        $this->assertStringNotContainsString('Sigma', $html);
        $this->assertStringNotContainsString('μ', $html);
    }

    public function test_rules_modal_button_on_players_rating_and_profile(): void
    {
        $html = $this->withHeader('Accept-Language', 'ru')->get('/players/rating')->assertOk()->getContent();
        $this->assertStringContainsString('data-target="rating-rules-modal"', $html);
        $this->assertSame(1, substr_count($html, 'id="rating-rules-modal"'));
        $u = $this->player(['classic_rating' => 3.0, 'classic_level' => 4]);
        $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/user/' . $u->id)->assertOk()->assertSee('data-target="rating-rules-modal"', false);
    }

    public function test_descriptions_are_the_same_for_all_scales_and_have_no_ranks(): void
    {
        foreach (['classic', 'beach'] as $d) {
            for ($l = 1; $l <= 8; $l++) {
                $t = level_tooltip_description($l, $d, 'spb');
                $this->assertNotEmpty($t);
                $this->assertSame($t, level_tooltip_description($l, $d, 'standard'));
                $this->assertSame($t, level_tooltip_description($l, $d, 'intl'));
                $this->assertDoesNotMatchRegularExpression('/ЛВЛ|КМС|разряд/u', $t);
            }
        }
    }

    public function test_en_locale_has_all_keys(): void
    {
        $ru = require base_path('lang/ru/levelinfo.php');
        $en = require base_path('lang/en/levelinfo.php');
        $this->assertSame(array_keys($ru), array_keys($en));
        $this->assertCount(count($ru['rules']), $en['rules']);
        foreach (['desc_classic', 'desc_beach'] as $k) {
            $this->assertSame(array_keys($ru[$k]), array_keys($en[$k]));
        }
    }

    public function test_old_level_keys_removed_and_quality_tip_exists(): void
    {
        foreach (['pages.lp_title', 'pages.lp_adult_classic_4', 'pages.lp_lvl_god', 'events.spb_level_desc_3', 'players.rating_info_mu_title'] as $k) {
            $this->assertSame($k, __($k), "ключ $k должен быть удалён");
        }
        $this->assertStringContainsString('женщин не больше, чем мужчин', __('events.player_quality_tip'));
        app()->setLocale('en');
        $this->assertNotSame('events.player_quality_tip', __('events.player_quality_tip'));
        app()->setLocale('ru');
    }

    /** /players/rating: места — только у игроков с 5+ учтёнными матчами; 1–4 матча — отдельный блок без мест; 0 — не показываем. */
    public function test_rating_table_splits_ranked_and_preliminary(): void
    {
        $mk = function (string $name, int $games, float $rating) {
            $u = $this->makeUser(['first_name' => $name, 'last_name' => 'Тестов', 'profile_completed_at' => now()]);
            DB::table('users')->where('id', $u->id)->update(['classic_rating' => $rating, 'classic_rating_games' => $games, 'classic_rating_provisional' => $games > 0 && $games < 5]);
            DB::table('player_career_stats')->insert(['user_id' => $u->id, 'direction' => 'classic', 'total_matches' => max($games, 1), 'total_wins' => 0, 'mu' => 25, 'sigma' => 8]);
            return $u;
        };
        $mk('Основной', 7, 4.50);
        $mk('Пятый', 5, 4.00);
        $mk('Новичокчетыре', 4, 5.10);
        $mk('Новичокодин', 1, 3.30);
        $mk('Безматчей', 0, 3.00);
        $html = $this->withHeader('Accept-Language', 'ru')->get('/players/rating?direction=classic')->assertOk()->getContent();
        [$main, $prelim] = explode('pr-subtitle', $html, 2);
        $this->assertStringContainsString('Основной', $main);
        $this->assertStringContainsString('Пятый', $main);
        $this->assertStringNotContainsString('Новичокчетыре', $main);
        $this->assertStringNotContainsString('Безматчей', $html);
        $this->assertStringContainsString('Предварительный рейтинг — меньше 5 матчей', $html);
        // в блоке предварительных: по рейтингу (5.10 выше 3.30), без колонки мест и медалей
        $this->assertLessThan(strpos($prelim, 'Новичокодин'), strpos($prelim, 'Новичокчетыре'));
        $this->assertStringNotContainsString('pr-medal', $prelim, 'в предварительном блоке нет медалей');
        $this->assertStringNotContainsString('<span class="pr-c-place"><span class="pr-medal', $prelim, 'и нет мест');
    }

    public function test_empty_direction_shows_empty_state_with_cta(): void
    {
        $html = $this->withHeader('Accept-Language', 'ru')->get('/players/rating?direction=beach')->assertOk()->getContent();
        $this->assertStringContainsString('Рейтинг по пляжному волейболу появится после первых турниров с результатами', $html);
        $this->assertStringContainsString('Ближайшие пляжные турниры', $html);
        $this->assertStringContainsString('direction=beach&amp;format=tournament', $html);
        $this->assertStringContainsString('data-target="rating-rules-modal"', $html);
        $this->assertStringNotContainsString('pr-row', explode('rating-empty', $html, 2)[1] ?? '');
        // у классики тот же шаблон с текстом «по классике» (на тестовой БД классика может быть непустой — проверяем ключи)
        $this->assertStringContainsString('Рейтинг по классике появится', __('players.rating_empty_classic'));
        $this->assertStringContainsString('Ближайшие турниры по классике', __('players.rating_empty_cta_classic'));
    }
}
