<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\User;
use App\Services\LevelScaleService as S;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsGameEvents;
use Tests\Support\PgsqlTestCase;

/** Админка «Шкалы уровней»: редактор, привязка регионов, бренд выше региона, журнал, API. */
class AdminLevelScalesTest extends PgsqlTestCase
{
    use BuildsGameEvents;

    private Brand $svs;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Brand::query()->where('is_default', true)->exists()) {
            Brand::query()->create(['slug' => 'volleyplay', 'ua_suffix' => 'VolleyPlayApp', 'display_name' => 'VolleyPlay', 'site_title' => 'VolleyPlay', 'is_default' => true]);
        }
        $this->svs = Brand::query()->firstOrCreate(['slug' => 'svsvolley'], ['ua_suffix' => 'SVSVolleyApp', 'display_name' => 'SVS', 'site_title' => 'SVS', 'is_default' => false]);
        Cache::forget('brands.all');
        DB::table('level_scale_regions')->where('scale_key', 'spb')->doesntExist() && DB::table('level_scale_regions')->insert([
            ['scale_key' => 'spb', 'country_code' => 'RU', 'region_name' => 'Санкт-Петербург', 'created_at' => now(), 'updated_at' => now()],
            ['scale_key' => 'spb', 'country_code' => 'RU', 'region_name' => 'Ленинградская область', 'created_at' => now(), 'updated_at' => now()],
        ]);
        S::forget();
    }

    protected function tearDown(): void
    {
        S::forget();
        parent::tearDown();
    }

    private function admin(): User
    {
        return $this->makeUser(['role' => 'admin']);
    }

    private function payload(int $n = 9, array $over = []): array
    {
        $items = [];
        for ($i = 0; $i < $n; $i++) {
            $items[] = ['rating_from' => number_format(1 + $i * 0.5, 2, '.', ''), 'name_ru' => 'Ур' . ($i + 1), 'name_en' => 'Lv' . ($i + 1),
                'short_ru' => 'У' . ($i + 1), 'short_en' => '', 'color' => '#' . str_pad(dechex(0x112233 + $i * 0x101010), 6, '0', STR_PAD_LEFT), 'text_color' => ''];
        }

        return array_merge(['items' => $items], $over);
    }

    public function test_only_admin_sees_and_edits(): void
    {
        $org = $this->organizer();
        $this->actingAs($org)->get(route('admin.level_scales.index'))->assertForbidden();
        $this->actingAs($org)->post(route('admin.level_scales.update', ['type' => 'brand', 'ref' => $this->svs->id]), $this->payload())->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.level_scales.index'))->assertOk()->assertSee('Шкалы уровней');
    }

    public function test_platform_is_view_only(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->get(route('admin.level_scales.edit', ['type' => 'platform', 'ref' => 'platform']))->assertOk()->assertSee('только для просмотра');
        $this->actingAs($a)->post(route('admin.level_scales.update', ['type' => 'platform', 'ref' => 'platform']), $this->payload())->assertForbidden();
        $this->assertCount(8, S::platform()['items']);
    }

    public function test_brand_scale_with_nine_levels_saved_journaled_and_audited(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->post(route('admin.level_scales.update', ['type' => 'brand', 'ref' => $this->svs->id]), $this->payload(9))->assertRedirect();
        $s = S::scaleOf('brand', (int) $this->svs->id);
        $this->assertCount(9, $s['items']);
        $this->assertSame('Ур9', $s['items'][8]['name_ru']);
        $this->assertSame(1, DB::table('level_scale_changes')->where('scale_id', $s['id'])->count());
        $this->assertTrue(DB::table('admin_audits')->where('action', 'level_scale.update')->exists());
        // рейтинги игроков и платформенные номера уровней не затронуты
        $this->assertSame(5, S::platformLevelForRating('3.60'));
    }

    public function test_more_than_twelve_levels_and_bad_boundaries_rejected(): void
    {
        $a = $this->admin();
        $url = route('admin.level_scales.update', ['type' => 'brand', 'ref' => $this->svs->id]);
        $this->actingAs($a)->post($url, $this->payload(13, []))->assertSessionHasErrors();
        $bad = $this->payload(3);
        $bad['items'][1]['rating_from'] = '0.50';
        $this->actingAs($a)->post($url, $bad)->assertSessionHasErrors('items');
        $this->assertNull(S::scaleOf('brand', (int) $this->svs->id));
        $ok = $this->payload(12);
        $ok['items'] = array_map(fn ($i) => $i, $ok['items']);
        $ok['items'][11]['rating_from'] = '6.50';
        $this->actingAs($a)->post($url, $ok)->assertSessionHasNoErrors();
        $this->assertCount(12, S::scaleOf('brand', (int) $this->svs->id)['items']);
    }

    public function test_duplicate_neighbor_names_warn_but_save(): void
    {
        $p = $this->payload(3);
        $p['items'][1]['name_ru'] = $p['items'][0]['name_ru'];
        $r = $this->actingAs($this->admin())->post(route('admin.level_scales.update', ['type' => 'brand', 'ref' => $this->svs->id]), $p);
        $r->assertSessionHas('warning');
        $this->assertCount(3, S::scaleOf('brand', (int) $this->svs->id)['items']);
    }

    public function test_restore_and_reset(): void
    {
        $a = $this->admin();
        $ref = ['type' => 'brand', 'ref' => $this->svs->id];
        $this->actingAs($a)->post(route('admin.level_scales.update', $ref), $this->payload(4));
        $this->actingAs($a)->post(route('admin.level_scales.update', $ref), $this->payload(6));
        $this->assertCount(6, S::scaleOf('brand', (int) $this->svs->id)['items']);
        $last = DB::table('level_scale_changes')->orderByDesc('id')->first();
        $this->actingAs($a)->post(route('admin.level_scales.restore', $ref + ['change' => $last->id]))->assertRedirect();
        $this->assertCount(4, S::scaleOf('brand', (int) $this->svs->id)['items']);
        $this->actingAs($a)->post(route('admin.level_scales.reset', $ref))->assertRedirect();
        $this->assertNull(S::scaleOf('brand', (int) $this->svs->id));
    }

    public function test_region_binding_by_country_and_region_drives_terminology(): void
    {
        $a = $this->admin();
        // spb перенесён как есть
        $this->assertSame('spb', level_terminology_scope_for_region('Санкт-Петербург', 'RU'));
        $this->assertSame('spb', level_terminology_scope_for_region('Ленинградская область', null));
        $this->assertSame('standard', level_terminology_scope_for_region('Москва', 'RU'));
        $this->assertSame('intl', level_terminology_scope_for_region(null, 'DE'));
        // новый регион: Татарстан (RU) и вся Грузия
        $this->actingAs($a)->post(route('admin.level_scales.create_region'), ['key' => 'tat', 'title' => 'Татарстан'])->assertRedirect();
        $this->actingAs($a)->post(route('admin.level_scales.update', ['type' => 'region', 'ref' => 'tat']), $this->payload(5, ['title' => 'Татарстан', 'bindings' => "RU | Республика Татарстан\nGE"]));
        $this->assertSame('tat', level_terminology_scope_for_region('Республика Татарстан', 'RU'));
        $this->assertSame('tat', level_terminology_scope_for_region(null, 'GE'));
        $this->assertSame('standard', level_terminology_scope_for_region('Москва', 'RU'));
        $this->assertSame('Ур1', level_name(1, 'tat'));
        $this->assertArrayHasKey('tat', level_scope_names());
        // повторный ключ — отказ
        $this->actingAs($a)->post(route('admin.level_scales.create_region'), ['key' => 'tat', 'title' => 'X'])->assertSessionHasErrors('key');
    }

    public function test_brand_scale_wins_over_region_scale(): void
    {
        S::save('brand', (int) $this->svs->id, '', $this->payload(3)['items']);
        $this->assertSame('Ур1', S::resolve(['scope' => 'spb', 'brand_id' => $this->svs->id])['items'][0]['name_ru']);
        $this->assertNotSame('Ур1', S::resolve(['scope' => 'spb'])['items'][0]['name_ru']);
    }

    public function test_api_keeps_eight_rows_and_adds_scale(): void
    {
        S::save('organizer', 77, '', $this->payload(10)['items']);
        $j = $this->getJson('/api/app/level-scheme?organizer_id=77')->assertOk()->json();
        $this->assertCount(8, $j['levels']);
        $this->assertCount(10, $j['scale']);
        $this->assertEquals(1.0, $j["scale"][0]["rating_from"]);
    }

    public function test_brand_block_links_to_shared_editor(): void
    {
        $this->actingAs($this->admin())->get(route('admin.apps.edit', $this->svs))->assertOk()
            ->assertSee(route('admin.level_scales.edit', ['type' => 'brand', 'ref' => $this->svs->id]), false);
    }

    public function test_editor_has_background_and_text_switch_and_saves_text_color(): void
    {
        $a = $this->admin();
        $p = $this->payload(3);
        $p['items'][0]['text_color'] = '#1f2937';
        $p['items'][1]['text_color'] = '#ffffff';
        $this->actingAs($a)->post(route('admin.level_scales.update', ['type' => 'brand', 'ref' => $this->svs->id]), $p)->assertSessionHasNoErrors();
        $items = S::scaleOf('brand', (int) $this->svs->id)['items'];
        $this->assertSame('#1F2937', $items[0]['text_color']);
        $this->assertSame('#FFFFFF', $items[1]['text_color']);
        $html = $this->actingAs($a)->get(route('admin.level_scales.edit', ['type' => 'brand', 'ref' => $this->svs->id]))->assertOk()->getContent();
        $this->assertStringContainsString('Фон', $html);
        $this->assertStringContainsString('ls-seg2', $html);        // переключатель «Белый / Тёмный» вместо выбора цвета текста
        $this->assertStringContainsString('id="ls-contrast"', $html); // предупреждение о контрасте < 3:1
    }
}
