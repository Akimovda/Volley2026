<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Services\LevelScaleService as S;
use App\Support\AdminAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Админка «Шкалы уровней»: платформа (только просмотр), регионы (страна + регион cities.region), бренды white label.
 * Редактировать шкалы может только админ (маршруты в группе can:is-admin). Допуск мероприятий и рейтинги игроков
 * не зависят от шкалы (считаются по числу), меняются только подписи и цвета.
 */
class AdminLevelScalesController extends Controller
{
    private const DEFAULT_TITLES = ['spb' => 'Санкт-Петербург и область', 'intl' => 'Зарубежье'];

    public function index()
    {
        $regions = [];
        foreach (S::regionKeys() as $key) {
            $scale = S::scaleOf('region', null, $key);
            $regions[] = ['key' => $key, 'title' => $this->regionTitle($key), 'scale' => $scale, 'bindings' => $this->bindingsOf($key)];
        }
        $brands = Brand::query()->where('is_default', false)->orderBy('id')->get()
            ->map(fn ($b) => ['brand' => $b, 'scale' => S::scaleOf('brand', (int) $b->id)]);

        return view('admin.level_scales.index', ['platform' => S::platform(), 'regions' => $regions, 'brands' => $brands]);
    }

    public function newRegion()
    {
        return view('admin.level_scales.new_region');
    }

    public function createRegion(Request $request)
    {
        $data = $request->validate([
            'key' => ['required', 'regex:/^[a-z][a-z0-9_]{1,30}$/'],
            'title' => ['required', 'string', 'max:80'],
        ], ['key.regex' => __('levelscales.err_key')]);
        if (in_array($data['key'], ['standard', 'platform'], true) || S::scaleOf('region', null, $data['key'])) {
            return back()->withInput()->withErrors(['key' => __('levelscales.err_key_taken')]);
        }
        $items = array_map(fn ($i) => $i, S::platform()['items']);
        S::save('region', null, $data['key'], $items, $request->user()?->id);
        DB::table('level_scales')->where('owner_type', 'region')->where('owner_key', $data['key'])->update(['name' => $data['title']]);
        AdminAuditLogger::log('level_scale.region.create', 'level_scale', S::scaleOf('region', null, $data['key'])['id'] ?? null, ['key' => $data['key'], 'title' => $data['title']]);

        return redirect()->route('admin.level_scales.edit', ['type' => 'region', 'ref' => $data['key']]);
    }

    public function edit(string $type, string $ref)
    {
        [$scale, $title, $readonly] = $this->target($type, $ref);
        $changes = $scale && $scale['id'] ? DB::table('level_scale_changes as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.scale_id', $scale['id'])->orderByDesc('c.id')->limit(20)
            ->get(['c.id', 'c.created_at', 'c.before', 'c.after', 'u.first_name', 'u.last_name']) : collect();

        return view('admin.level_scales.edit', [
            'type' => $type, 'ref' => $ref, 'title' => $title, 'readonly' => $readonly,
            'items' => $this->withPlatformColors(($scale ?? S::platform())['items']), 'custom' => $scale !== null,
            'bindings' => $type === 'region' ? $this->bindingsOf($ref) : [],
            'changes' => $changes,
        ]);
    }

    public function update(Request $request, string $type, string $ref)
    {
        [$scale, $title, $readonly] = $this->target($type, $ref);
        abort_if($readonly, 403);
        $hex = ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        $data = $request->validate([
            'items' => ['required', 'array', 'min:2', 'max:' . S::MAX_LEVELS],
            'items.*.rating_from' => ['required', 'numeric'],
            'items.*.name_ru' => ['required', 'string', 'max:60'],
            'items.*.name_en' => ['nullable', 'string', 'max:60'],
            'items.*.short_ru' => ['nullable', 'string', 'max:20'],
            'items.*.short_en' => ['nullable', 'string', 'max:20'],
            'items.*.color' => $hex,
            'items.*.text_color' => $hex,
            'title' => ['nullable', 'string', 'max:80'],
            'bindings' => ['nullable', 'string', 'max:4000'],
        ], ['regex' => __('admin.app_err_hex')]);
        $items = array_values($data['items']);
        foreach ($items as &$it) {
            foreach (['color', 'text_color'] as $c) {
                $it[$c] = !empty($it[$c]) ? strtoupper($it[$c]) : null;
            }
        }
        unset($it);
        try {
            S::save($type, $this->ownerId($type, $ref), $this->ownerKey($type, $ref), $items, $request->user()?->id);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['items' => $e->getMessage()]);
        }
        if ($type === 'region') {
            if (!empty($data['title'])) {
                DB::table('level_scales')->where('owner_type', 'region')->where('owner_key', $ref)->update(['name' => $data['title']]);
            }
            $this->saveBindings($ref, (string) ($data['bindings'] ?? ''));
        }
        AdminAuditLogger::log('level_scale.update', 'level_scale', S::scaleOf($type, $this->ownerId($type, $ref), $this->ownerKey($type, $ref))['id'] ?? null, ['scale' => $type . ':' . $ref, 'levels' => count($items)]);

        $dups = [];
        foreach ($items as $i => $it) {
            if ($i > 0 && mb_strtolower(trim($it['name_ru'])) === mb_strtolower(trim($items[$i - 1]['name_ru']))) {
                $dups[] = $it['name_ru'];
            }
        }
        $r = redirect()->route('admin.level_scales.edit', compact('type', 'ref'))->with('status', __('levelscales.saved'));

        return $dups ? $r->with('warning', __('levelscales.warn_dups', ['names' => implode(', ', array_unique($dups))])) : $r;
    }

    public function reset(Request $request, string $type, string $ref)
    {
        [, , $readonly] = $this->target($type, $ref);
        abort_if($readonly, 403);
        $scaleId = S::scaleOf($type, $this->ownerId($type, $ref), $this->ownerKey($type, $ref))['id'] ?? null;
        S::delete($type, $this->ownerId($type, $ref), $this->ownerKey($type, $ref), $request->user()?->id);
        if ($type === 'region') {
            DB::table('level_scale_regions')->where('scale_key', $ref)->delete();
            S::forget();
        }
        AdminAuditLogger::log('level_scale.reset', 'level_scale', $scaleId, ['scale' => $type . ':' . $ref]);

        return redirect()->route('admin.level_scales.index')->with('status', __('levelscales.reset_done'));
    }

    public function restore(Request $request, string $type, string $ref, int $change)
    {
        [$scale, , $readonly] = $this->target($type, $ref);
        abort_if($readonly || !$scale, 403);
        $row = DB::table('level_scale_changes')->where('id', $change)->where('scale_id', $scale['id'])->first();
        $before = $row && $row->before ? json_decode($row->before, true) : null;
        if (!$before) {
            return back()->withErrors(['items' => __('levelscales.err_restore')]);
        }
        S::save($type, $this->ownerId($type, $ref), $this->ownerKey($type, $ref), $before, $request->user()?->id);
        AdminAuditLogger::log('level_scale.restore', 'level_scale', $scale['id'], ['scale' => $type . ':' . $ref, 'change' => $change]);

        return redirect()->route('admin.level_scales.edit', compact('type', 'ref'))->with('status', __('levelscales.restored'));
    }

    // ───────────────────────── helpers ─────────────────────────

    /** @return array{0:?array,1:string,2:bool} [шкала владельца|null, заголовок, только просмотр] */
    private function target(string $type, string $ref): array
    {
        if ($type === 'platform') {
            return [S::scaleOf('platform', null) , __('levelscales.platform'), true];
        }
        if ($type === 'region') {
            $scale = S::scaleOf('region', null, $ref);
            abort_unless($scale, 404);

            return [$scale, $this->regionTitle($ref), false];
        }
        abort_unless($type === 'brand', 404);
        $brand = Brand::query()->where('is_default', false)->findOrFail((int) $ref);

        return [S::scaleOf('brand', (int) $brand->id), $brand->display_name, false];
    }

    /** Уровни без своего цвета (работают CSS-классы платформы) показываем цветом платформенного уровня той же границы. */
    private function withPlatformColors(array $items): array
    {
        $platform = S::platform();
        foreach ($items as &$it) {
            if (empty($it['color'])) {
                $it['color'] = S::itemForRating($platform, $it['rating_from'])['color'] ?? '#9E9E9E';
            }
        }
        unset($it);

        return $items;
    }

    private function ownerId(string $type, string $ref): ?int
    {
        return $type === 'brand' ? (int) $ref : null;
    }

    private function ownerKey(string $type, string $ref): string
    {
        return $type === 'region' ? $ref : '';
    }

    private function regionTitle(string $key): string
    {
        $name = (string) DB::table('level_scales')->where('owner_type', 'region')->where('owner_key', $key)->value('name');

        return ($name !== '' && !preg_match('/^(region|Регион):/iu', $name)) ? $name : (self::DEFAULT_TITLES[$key] ?? $key);
    }

    /** @return array<int,array{country_code:?string,region_name:?string}> */
    private function bindingsOf(string $key): array
    {
        return array_values(array_filter(S::regionBindings(), fn ($b) => $b['scale_key'] === $key));
    }

    /** Привязки одним текстом: по строке «RU | Санкт-Петербург» или «KZ» (страна без региона). */
    private function saveBindings(string $key, string $text): void
    {
        $rows = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            [$c, $r] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            $c = strtoupper($c);
            if ($c !== '' && !preg_match('/^[A-Z]{2}$/', $c)) {
                continue;
            }
            $rows[] = ['scale_key' => $key, 'country_code' => $c ?: null, 'region_name' => $r ?: null, 'created_at' => now(), 'updated_at' => now()];
        }
        DB::transaction(function () use ($key, $rows) {
            DB::table('level_scale_regions')->where('scale_key', $key)->delete();
            if ($rows) {
                DB::table('level_scale_regions')->insert($rows);
            }
        });
        S::forget();
    }
}
