<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Brand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Шкалы уровней: уровень — подпись к диапазону рейтинга игрока (1.00–7.00).
 * Шкала = набор уровней с границей «от» (включительно); верх уровня = «от» следующего, последний — до 7.00 включительно.
 * Шкалы бывают платформы (одна, по умолчанию), бренда, региона (ключи spb|intl), организатора, локации, мероприятия.
 * Номер уровня в БД (users.classic_level и т.д.) = номер уровня шкалы ПЛАТФОРМЫ (1..PLATFORM_LEVELS);
 * название для показа — уровень шкалы контекста, в который попадает граница этого платформенного уровня.
 *
 * Приоритет шкал: мероприятие → локация → организатор → бренд → регион → платформа.
 */
class LevelScaleService
{
    /** Число уровней шкалы платформы (номера уровней в БД: 1..8). */
    public const PLATFORM_LEVELS = 8;

    public const RATING_MIN = 1.00;
    public const RATING_MAX = 7.00;

    /** Максимум уровней в шкале (редактор шкал). */
    public const MAX_LEVELS = 12;

    private const CACHE_KEY = 'level_scales.v1';
    private const REGIONS_CACHE_KEY = 'level_scale_regions.v1';

    /** Шкала платформы по умолчанию (используется, пока в БД её нет, и при создании в миграции). */
    public const DEFAULT_PLATFORM = [
        ['rating_from' => '1.00', 'name_ru' => 'Начальный',  'name_en' => 'Beginner',  'short_ru' => 'Нач',      'short_en' => 'Beg',  'color' => '#9E9E9E'],
        ['rating_from' => '1.50', 'name_ru' => 'Начальный+', 'name_en' => 'Beginner+', 'short_ru' => 'Нач+',     'short_en' => 'Beg+', 'color' => '#F5C842'],
        ['rating_from' => '2.00', 'name_ru' => 'Средний−',   'name_en' => 'Middle−',   'short_ru' => 'Ср-',      'short_en' => 'Int-', 'color' => '#FF9800'],
        ['rating_from' => '2.50', 'name_ru' => 'Средний',    'name_en' => 'Middle',    'short_ru' => 'Ср',       'short_en' => 'Int',  'color' => '#2196F3'],
        ['rating_from' => '3.50', 'name_ru' => 'Средний+',   'name_en' => 'Middle+',   'short_ru' => 'Ср+',      'short_en' => 'Int+', 'color' => '#9C27B0'],
        ['rating_from' => '4.00', 'name_ru' => 'Сильный',    'name_en' => 'Strong',    'short_ru' => 'Сил',      'short_en' => 'Str',  'color' => '#795548'],
        ['rating_from' => '5.00', 'name_ru' => 'Полупрофи',  'name_en' => 'Semi-pro',  'short_ru' => 'Полупроф', 'short_en' => 'Semi', 'color' => '#F44336'],
        ['rating_from' => '6.00', 'name_ru' => 'Профи',      'name_en' => 'Pro',       'short_ru' => 'Проф',     'short_en' => 'Pro',  'color' => '#212121'],
    ];

    private static ?array $memo = null;
    private static ?array $regionsMemo = null;

    // ───────────────────────── номера уровней ─────────────────────────

    /** @return int[] 1..PLATFORM_LEVELS */
    public static function levelNumbers(): array
    {
        return range(1, self::PLATFORM_LEVELS);
    }

    // ───────────────────────── подтверждение уровня подростка (вариант Б) ─────────────────────────

    private static function dir(string $direction): string
    {
        return $direction === 'beach' ? 'beach' : 'classic';
    }

    /** Младше 18 (возраст считается на лету; без даты рождения — не подросток). */
    public static function isMinor(object $user): bool
    {
        $b = $user->birth_date ?? null;

        return $b ? \Carbon\Carbon::parse($b)->age < 18 : false;
    }

    /** «Ждёт подтверждения»: возраст < 18 И рейтинг > 3.49 И нет confirmed_at (см. PlayerRatingService). */
    public static function needsConfirmation(object $user, string $direction): bool
    {
        return PlayerRatingService::needsConfirmation($user, $direction);
    }

    /** Уровень для ДОПУСКА и РАССЫЛОК (кэш уровня от effectiveRating). Показ — всегда настоящий уровень. */
    public static function effectiveLevel(object $user, string $direction): ?int
    {
        $r = PlayerRatingService::effectiveRating($user, $direction);

        return $r === null ? null : self::platformLevelForRating($r);
    }

    /** То же для SQL: «уровень для допуска» по колонкам таблицы пользователей (3.49 ⇒ уровень шкалы платформы). */
    public static function effectiveLevelSql(string $direction, string $table = 'users'): string
    {
        $d = self::dir($direction);
        $c = "{$table}.{$d}_level";
        $cap = self::platformLevelForRating(PlayerRatingService::UNCONFIRMED_CAP);

        return "(CASE WHEN {$c} > {$cap} AND {$table}.birth_date IS NOT NULL AND {$table}.birth_date > (CURRENT_DATE - INTERVAL '18 years') "
            . "AND {$table}.{$d}_rating_confirmed_at IS NULL THEN {$cap} ELSE {$c} END)";
    }

    // ───────────────────────── загрузка и кэш ─────────────────────────

    /** @return array<string,array> все шкалы, ключ «тип:id:ключ» */
    private static function all(): array
    {
        if (self::$memo === null) {
            self::$memo = Cache::rememberForever(self::CACHE_KEY, function () {
                $scales = DB::table('level_scales')->get();
                $items = DB::table('level_scale_items')->orderBy('scale_id')->orderBy('position')->get()->groupBy('scale_id');
                $out = [];
                foreach ($scales as $s) {
                    $rows = [];
                    foreach ($items->get($s->id, collect()) as $i) {
                        $rows[] = [
                            'position' => (int) $i->position,
                            'rating_from' => number_format((float) $i->rating_from, 2, '.', ''),
                            'name_ru' => $i->name_ru, 'name_en' => $i->name_en,
                            'short_ru' => $i->short_ru, 'short_en' => $i->short_en,
                            'color' => $i->color, 'text_color' => $i->text_color,
                        ];
                    }
                    if (count($rows) >= 2) {
                        $out[self::key($s->owner_type, $s->owner_id, (string) $s->owner_key)] = [
                            'id' => (int) $s->id, 'owner_type' => $s->owner_type,
                            'owner_id' => $s->owner_id !== null ? (int) $s->owner_id : null,
                            'owner_key' => (string) $s->owner_key, 'items' => $rows,
                        ];
                    }
                }

                return $out;
            });
        }

        return self::$memo;
    }

    private static function key(string $type, ?int $id, string $key = ''): string
    {
        return $type . ':' . ($id ?? 0) . ':' . $key;
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::REGIONS_CACHE_KEY);
        self::$memo = null;
        self::$regionsMemo = null;
    }

    // ───────────────────────── регионы: привязка стран/регионов к шкалам ─────────────────────────

    /** @return array<int,array{scale_key:string,country_code:?string,region_name:?string}> */
    public static function regionBindings(): array
    {
        if (self::$regionsMemo === null) {
            self::$regionsMemo = Cache::rememberForever(self::REGIONS_CACHE_KEY, function () {
                if (!\Illuminate\Support\Facades\Schema::hasTable('level_scale_regions')) {
                    return [];
                }

                return DB::table('level_scale_regions')->orderBy('id')->get()
                    ->map(fn ($r) => ['scale_key' => (string) $r->scale_key, 'country_code' => $r->country_code, 'region_name' => $r->region_name])
                    ->all();
            });
        }

        return self::$regionsMemo;
    }

    /**
     * Ключ шкалы региона по стране и региону города или null (тогда работает прежнее правило:
     * страны вне RU/KZ/UZ → intl, иначе standard). Приоритет: страна+регион, затем только страна.
     */
    public static function regionKeyFor(?string $region, ?string $country): ?string
    {
        $country = strtoupper(trim((string) $country));
        $region = trim((string) $region);
        $byCountry = null;
        foreach (self::regionBindings() as $b) {
            $bc = strtoupper((string) $b['country_code']);
            if ($bc !== '' && $country !== '' && $bc !== $country) {
                continue;
            }
            $br = trim((string) $b['region_name']);
            if ($br === '') {
                $byCountry ??= $b['scale_key'];
            } elseif ($region !== '' && mb_strtolower($br) === mb_strtolower($region)) {
                return $b['scale_key'];
            }
        }

        return $byCountry;
    }

    /** Ключи всех шкал регионов (spb, intl, свои) — для карт названий на фронте. */
    public static function regionKeys(): array
    {
        $keys = [];
        foreach (self::all() as $s) {
            if ($s['owner_type'] === 'region') {
                $keys[] = $s['owner_key'];
            }
        }

        return $keys;
    }

    // ───────────────────────── шкалы ─────────────────────────

    /** Шкала платформы (из БД; если её там нет — встроенная по умолчанию). */
    public static function platform(): array
    {
        $s = self::all()[self::key('platform', null)] ?? null;
        if ($s) {
            return $s;
        }
        $items = [];
        foreach (self::DEFAULT_PLATFORM as $i => $r) {
            $items[] = ['position' => $i + 1, 'text_color' => null] + $r;
        }

        return ['id' => 0, 'owner_type' => 'platform', 'owner_id' => null, 'owner_key' => '', 'items' => $items];
    }

    /** Шкала владельца или null. $type: brand|region|organizer|location|event; для региона $key = spb|intl. */
    public static function scaleOf(string $type, ?int $ownerId, string $key = ''): ?array
    {
        return self::all()[self::key($type, $ownerId, $key)] ?? null;
    }

    /**
     * Эффективная шкала по приоритету. Контекст: event_id, location_id, organizer_id, scope (standard|spb|intl),
     * brand_id (по умолчанию — текущий бренд приложения).
     */
    public static function resolve(array $ctx = []): array
    {
        if (!empty($ctx['event_id']) && ($s = self::scaleOf('event', (int) $ctx['event_id']))) {
            return $s;
        }
        if (!empty($ctx['location_id']) && ($s = self::scaleOf('location', (int) $ctx['location_id']))) {
            return $s;
        }
        if (!empty($ctx['organizer_id']) && ($s = self::scaleOf('organizer', (int) $ctx['organizer_id']))) {
            return $s;
        }
        // бренд выше региона: в приложении бренда всегда его шкала
        $brandId = $ctx['brand_id'] ?? (app()->bound(Brand::class) ? app(Brand::class)?->id : null);
        if ($brandId && ($s = self::scaleOf('brand', (int) $brandId))) {
            return $s;
        }
        $scope = (string) ($ctx['scope'] ?? 'standard');
        if ($scope !== '' && $scope !== 'standard' && ($s = self::scaleOf('region', null, $scope))) {
            return $s;
        }

        return self::platform();
    }

    // ───────────────────────── рейтинг ↔ уровень ─────────────────────────

    private static function cents($v): int
    {
        return (int) round(((float) $v) * 100);
    }

    /** Уровень шкалы, в который попадает рейтинг (меньше 1.00 → первый, больше 7.00 → последний). */
    public static function itemForRating(array $scale, float|string $rating): array
    {
        $r = self::cents($rating);
        $found = $scale['items'][0];
        foreach ($scale['items'] as $item) {
            if (self::cents($item['rating_from']) <= $r) {
                $found = $item;
            } else {
                break;
            }
        }

        return $found;
    }

    /** Номер уровня платформы (1..8) для рейтинга. */
    public static function platformLevelForRating(float|string $rating): int
    {
        return self::itemForRating(self::platform(), $rating)['position'];
    }

    /** Нижняя граница рейтинга платформенного уровня. */
    public static function platformRatingFrom(int $level): string
    {
        $items = self::platform()['items'];
        $level = max(1, min(count($items), $level));

        return $items[$level - 1]['rating_from'];
    }

    /** Диапазон рейтинга платформенного уровня: ['from' => '2.50', 'to' => '3.49'] (у последнего to = 7.00). */
    public static function platformRange(int $level): array
    {
        $items = self::platform()['items'];
        $level = max(1, min(count($items), $level));
        $from = $items[$level - 1]['rating_from'];
        $to = isset($items[$level]) ? number_format((self::cents($items[$level]['rating_from']) - 1) / 100, 2, '.', '') : '7.00';

        return ['from' => number_format((float) $from, 2, '.', ''), 'to' => $to];
    }

    /**
     * «Минус один уровень» по шкале платформы: тот же ОТНОСИТЕЛЬНЫЙ рейтинг внутри соседнего нижнего уровня
     * (4.50 → 3.75, 3.00 → 2.25, 2.25 → 1.75). Для «Начальный» — 1.00. Используется в коэффициенте состава
     * (PlayerQualityService) и (этап 5) при расчёте ожидаемой силы команды в смешанных играх.
     */
    public static function shiftDownOneLevel($rating): float
    {
        $r = round((float) $rating, 2);
        $level = self::platformLevelForRating(number_format($r, 2, '.', ''));
        if ($level <= 1) {
            return 1.00;
        }
        $items = self::platform()['items'];
        $from = fn (int $l) => (float) $items[$l - 1]['rating_from'];
        $to = fn (int $l) => isset($items[$l]) ? (float) $items[$l]['rating_from'] : 7.00;

        $rel = ($r - $from($level)) / max(0.01, $to($level) - $from($level));
        $shifted = $from($level - 1) + $rel * ($to($level - 1) - $from($level - 1));

        return round(max(1.00, $shifted), 2);
    }

    /** Платформенный уровень → уровень шкалы контекста (по границе рейтинга). */
    public static function itemForLevel(int $level, array $ctx = []): array
    {
        return self::itemForRating(self::resolve($ctx), self::platformRatingFrom($level));
    }

    /**
     * Уровни шкалы контекста для страницы «Об уровнях и рейтинге»: диапазон, цвет и номера уровней ПЛАТФОРМЫ,
     * которые в него входят (описания привязаны к платформенным уровням; в региональной шкале уровень может быть шире).
     *
     * @return array<int,array{position:int,name:string,from:string,to:string,from_c:int,to_c:int,pct:float,pill:string,levels:int[],ranges:array}>
     */
    public static function pageItems(array $ctx = []): array
    {
        $items = self::resolve($ctx)['items'];
        $en = app()->getLocale() === 'en';
        $out = [];
        foreach ($items as $i => $it) {
            $fromC = self::cents($it['rating_from']);
            $toC = isset($items[$i + 1]) ? self::cents($items[$i + 1]['rating_from']) - 1 : 700;
            $levels = [];
            $ranges = [];
            foreach (self::levelNumbers() as $l) {
                $pr = self::platformRange($l);
                if (self::cents($pr['from']) <= $toC && self::cents($pr['to']) >= $fromC) {
                    $levels[] = $l;
                    $ranges[$l] = $pr;
                }
            }
            $anchor = self::platformLevelForRating($it['rating_from']);
            $out[] = [
                'position' => (int) $it['position'],
                'name' => (string) (($en ? $it['name_en'] : null) ?: $it['name_ru']),
                'from' => number_format($fromC / 100, 2, '.', ''),
                'to' => number_format($toC / 100, 2, '.', ''),
                'from_c' => $fromC,
                'to_c' => $toC,
                'pct' => max(0.0, min(100.0, ($fromC - 100) / 6)),
                'width' => max(0.0, (min($toC + 1, 700) - $fromC) / 6),
                'pill' => self::pillStyle($anchor, $ctx),
                'levels' => $levels,
                'ranges' => $ranges,
            ];
        }

        return $out;
    }

    // ───────────────────────── показ ─────────────────────────

    public static function name(int $level, array $ctx = [], bool $short = false): string
    {
        $item = self::itemForLevel($level, $ctx);
        $en = app()->getLocale() === 'en';
        $full = ($en ? $item['name_en'] : null) ?: $item['name_ru'];
        if (!$short) {
            return (string) $full;
        }

        return (string) (($en ? $item['short_en'] : null) ?: $item['short_ru'] ?: $full);
    }

    /** Цвет пилюли: цвет уровня шкалы контекста, иначе цвет того же уровня платформы. */
    public static function color(int $level, array $ctx = []): string
    {
        $item = self::itemForLevel($level, $ctx);
        if (!empty($item['color'])) {
            return $item['color'];
        }
        $p = self::platform()['items'][max(1, min(self::PLATFORM_LEVELS, $level)) - 1] ?? null;

        return $p['color'] ?? '#888888';
    }

    /** Inline-style пилюли ('' — если шкала контекста не задаёт свой цвет: работают CSS-классы .level-N). */
    public static function pillStyle(int $level, array $ctx = []): string
    {
        $item = self::itemForLevel($level, $ctx);
        if (empty($item['color'])) {
            return '';
        }

        return 'background:' . $item['color'] . ';color:' . ($item['text_color'] ?: '#fff') . ';text-shadow:none;border-color:' . $item['color'];
    }

    // ───────────────────────── сохранение ─────────────────────────

    /**
     * Единая проверка шкалы: первая граница 1.00, строго по возрастанию, шаг 0.01, все < 7.00,
     * минимум 2 уровня, у каждого непустое name_ru. Бросает InvalidArgumentException с текстом причины.
     */
    public static function validateItems(array $items): void
    {
        $items = array_values($items);
        if (count($items) < 2) {
            throw new InvalidArgumentException('В шкале должно быть минимум 2 уровня.');
        }
        if (count($items) > self::MAX_LEVELS) {
            throw new InvalidArgumentException('В шкале не может быть больше ' . self::MAX_LEVELS . ' уровней.');
        }
        $prev = null;
        foreach ($items as $i => $it) {
            $n = $i + 1;
            if (trim((string) ($it['name_ru'] ?? '')) === '') {
                throw new InvalidArgumentException("Уровень $n: не заполнено название.");
            }
            $raw = $it['rating_from'] ?? null;
            if (!is_numeric($raw) || abs(((float) $raw) * 100 - round(((float) $raw) * 100)) > 1e-6) {
                throw new InvalidArgumentException("Уровень $n: граница рейтинга должна быть числом с шагом 0.01.");
            }
            $c = self::cents($raw);
            if ($i === 0 && $c !== 100) {
                throw new InvalidArgumentException('Первый уровень начинается с рейтинга 1.00.');
            }
            if ($c >= 700) {
                throw new InvalidArgumentException("Уровень $n: граница должна быть меньше 7.00.");
            }
            if ($prev !== null && $c <= $prev) {
                throw new InvalidArgumentException("Уровень $n: граница должна быть больше предыдущей.");
            }
            $prev = $c;
        }
    }

    /**
     * Создать/заменить шкалу владельца (с проверкой и записью в журнал правок).
     * $items: [['rating_from','name_ru','name_en','short_ru','short_en','color','text_color'], ...] по возрастанию.
     */
    public static function save(string $type, ?int $ownerId, string $key, array $items, ?int $userId = null): void
    {
        $items = array_values($items);
        self::validateItems($items);

        DB::transaction(function () use ($type, $ownerId, $key, $items, $userId) {
            $before = self::scaleOf($type, $ownerId, $key);
            $q = DB::table('level_scales')->where('owner_type', $type)->where('owner_key', $key);
            $ownerId === null ? $q->whereNull('owner_id') : $q->where('owner_id', $ownerId);
            $scaleId = $q->value('id');
            if (!$scaleId) {
                $scaleId = DB::table('level_scales')->insertGetId([
                    'owner_type' => $type, 'owner_id' => $ownerId, 'owner_key' => $key, 'name' => $type . ($key !== '' ? ':' . $key : ''),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('level_scale_items')->where('scale_id', $scaleId)->delete();
            $rows = [];
            foreach ($items as $i => $it) {
                $rows[] = [
                    'scale_id' => $scaleId, 'position' => $i + 1,
                    'rating_from' => number_format(((float) $it['rating_from']), 2, '.', ''),
                    'name_ru' => trim((string) $it['name_ru']), 'name_en' => ($it['name_en'] ?? null) ?: null,
                    'short_ru' => ($it['short_ru'] ?? null) ?: null, 'short_en' => ($it['short_en'] ?? null) ?: null,
                    'color' => ($it['color'] ?? null) ?: null, 'text_color' => ($it['text_color'] ?? null) ?: null,
                    'created_at' => now(), 'updated_at' => now(),
                ];
            }
            DB::table('level_scale_items')->insert($rows);
            DB::table('level_scale_changes')->insert([
                'scale_id' => $scaleId, 'user_id' => $userId,
                'before' => json_encode($before['items'] ?? null, JSON_UNESCAPED_UNICODE),
                'after' => json_encode($items, JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
            ]);
        });
        self::forget();
    }

    /** Удалить шкалу владельца (вернуться к шкале по умолчанию). */
    public static function delete(string $type, ?int $ownerId, string $key = '', ?int $userId = null): void
    {
        DB::transaction(function () use ($type, $ownerId, $key, $userId) {
            $q = DB::table('level_scales')->where('owner_type', $type)->where('owner_key', $key);
            $ownerId === null ? $q->whereNull('owner_id') : $q->where('owner_id', $ownerId);
            $scale = self::scaleOf($type, $ownerId, $key);
            if ($scale) {
                DB::table('level_scale_changes')->insert([
                    'scale_id' => $scale['id'], 'user_id' => $userId,
                    'before' => json_encode($scale['items'], JSON_UNESCAPED_UNICODE), 'after' => null, 'created_at' => now(),
                ]);
                // журнал сохраняем: ссылка на удалённую шкалу не нужна — внешних ключей нет
                DB::table('level_scale_items')->where('scale_id', $scale['id'])->delete();
                $q->delete();
            }
        });
        self::forget();
    }
}
