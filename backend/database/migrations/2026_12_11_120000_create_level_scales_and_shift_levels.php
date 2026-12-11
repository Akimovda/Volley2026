<?php

use App\Services\LevelScaleService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Шкалы уровней с границами рейтинга; 7 уровней → 8 (новый 6 «Сильный», старые 6 и 7 → 7 и 8).
 * Обратимая: down сдвигает уровни назад (новый 6 → 5) и удаляет новые таблицы; level_schemes не трогается.
 */
return new class extends Migration
{
    /** Границы НОВОЙ шкалы для старых уровней схем (старый N → rating_from). */
    private const OLD_TO_FROM = [1 => '1.00', 2 => '1.50', 3 => '2.00', 4 => '2.50', 5 => '3.50', 6 => '5.00', 7 => '6.00'];

    /** Региональные шкалы из прежних наборов lang (events.spb_level_* / intl_level_*), значения зафиксированы здесь. */
    private const REGIONS = [
        'spb' => [
            ['Начальный', 'Beginner', 'Нач (общий)', 'Beg (general)'],
            ['Lite', 'Lite', 'Lite', 'Lite'],
            ['Lite+', 'Lite+', 'Lite+', 'Lite+'],
            ['Medium', 'Medium', 'Med', 'Med'],
            ['Medium+', 'Medium+', 'Med+', 'Med+'],
            ['Hard', 'Hard', 'Hard', 'Hard'],
            ['Профи', 'Pro', 'Проф (общий)', 'Pro (general)'],
        ],
        'intl' => [
            ['Начальный', 'Beginner', 'Нач', 'Beg'],
            ['Начальный +', 'Beginner+', 'Нач+', 'Beg+'],
            ['Средний −', 'Intermediate−', 'Ср-', 'Int-'],
            ['Средний', 'Intermediate', 'Ср', 'Int'],
            ['Средний +', 'Intermediate+', 'Ср+', 'Int+'],
            ['Продвинутый', 'Advanced', 'Прод', 'Adv'],
            ['Профи', 'Pro', 'Проф', 'Pro'],
        ],
    ];

    /** Целочисленные колонки с номером уровня: [таблица, колонка]. */
    private const LEVEL_COLUMNS = [
        ['users', 'classic_level'], ['users', 'beach_level'],
        ['events', 'classic_level_min'], ['events', 'classic_level_max'],
        ['events', 'beach_level_min'], ['events', 'beach_level_max'],
        ['event_occurrences', 'classic_level_min'], ['event_occurrences', 'classic_level_max'],
        ['event_occurrences', 'beach_level_min'], ['event_occurrences', 'beach_level_max'],
        ['user_level_votes', 'level'],
        ['premium_subscriptions', 'notify_level_min'], ['premium_subscriptions', 'notify_level_max'],
    ];

    /** JSON-поля форм (текст), где лежат границы уровней мероприятия. */
    private const JSON_TABLES = ['event_templates', 'event_drafts'];
    private const JSON_KEYS = ['classic_level_min', 'classic_level_max', 'beach_level_min', 'beach_level_max'];

    public function up(): void
    {
        Schema::create('level_scales', function (Blueprint $t) {
            $t->id();
            $t->string('owner_type', 16); // platform|brand|region|organizer|location|event
            $t->unsignedBigInteger('owner_id')->nullable(); // NULL для platform и region
            $t->string('owner_key', 32)->default(''); // ключ региона: spb|intl
            $t->string('name', 120);
            $t->timestamps();
        });
        DB::statement("CREATE UNIQUE INDEX level_scales_owner_unique ON level_scales (owner_type, COALESCE(owner_id, 0), owner_key)");

        Schema::create('level_scale_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('scale_id');
            $t->unsignedSmallInteger('position');
            $t->decimal('rating_from', 3, 2);
            $t->string('name_ru', 60);
            $t->string('name_en', 60)->nullable();
            $t->string('short_ru', 20)->nullable();
            $t->string('short_en', 20)->nullable();
            $t->string('color', 7)->nullable();
            $t->string('text_color', 7)->nullable();
            $t->timestamps();
            $t->unique(['scale_id', 'rating_from']);
            $t->index('scale_id');
        });

        Schema::create('level_scale_changes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('scale_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->jsonb('before')->nullable();
            $t->jsonb('after')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index('scale_id');
        });

        // 1. шкала платформы
        $this->insertScale('platform', null, '', 'Платформа', LevelScaleService::DEFAULT_PLATFORM);
        echo "  level_scales: платформа — 8 уровней\n";

        // 2. сдвиг номеров: сначала 7→8, затем 6→7
        $total = 0;
        foreach (self::LEVEL_COLUMNS as [$table, $col]) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $col)) {
                continue;
            }
            $a = DB::table($table)->where($col, 7)->update([$col => 8]);
            $b = DB::table($table)->where($col, 6)->update([$col => 7]);
            $total += $a + $b;
            echo sprintf("  %s.%s: 7→8 %d, 6→7 %d\n", $table, $col, $a, $b);
        }
        echo "  всего строк со сдвигом уровней: $total\n";

        // 3. JSON шаблонов и черновиков мероприятий
        foreach (self::JSON_TABLES as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            [$rows, $changed] = $this->shiftJson($table, +1);
            echo "  $table.payload: просмотрено $rows, изменено $changed\n";
        }

        // 4. схемы организаторов и брендов (level_schemes остаются как есть)
        $made = ['organizer' => 0, 'brand' => 0];
        $owners = DB::table('level_schemes')->select('owner_type', 'owner_id')->groupBy('owner_type', 'owner_id')->get();
        foreach ($owners as $o) {
            $rows = DB::table('level_schemes')->where('owner_type', $o->owner_type)->where('owner_id', $o->owner_id)->orderBy('level')->get();
            if ($rows->count() !== 7 || !in_array($o->owner_type, ['organizer', 'brand'], true)) {
                continue; // неполные схемы старый сервис и так не применял
            }
            $items = [];
            foreach ($rows as $r) {
                $items[] = [
                    'rating_from' => self::OLD_TO_FROM[(int) $r->level], 'name_ru' => $r->name_ru, 'name_en' => $r->name_en,
                    'short_ru' => $r->short_ru, 'short_en' => $r->short_en, 'color' => $r->color, 'text_color' => $r->text_color,
                ];
            }
            $this->insertScale($o->owner_type, (int) $o->owner_id, '', $o->owner_type . ' #' . $o->owner_id, $items);
            $made[$o->owner_type]++;
        }
        echo "  схемы → шкалы: организаторов {$made['organizer']}, брендов {$made['brand']}\n";

        // 5. региональные шкалы spb и intl
        $from = array_values(self::OLD_TO_FROM);
        foreach (self::REGIONS as $key => $names) {
            $items = [];
            foreach ($names as $i => [$ru, $en, $sru, $sen]) {
                $items[] = ['rating_from' => $from[$i], 'name_ru' => $ru, 'name_en' => $en, 'short_ru' => $sru, 'short_en' => $sen, 'color' => null, 'text_color' => null];
            }
            $this->insertScale('region', null, $key, 'Регион: ' . $key, $items);
        }
        echo "  региональные шкалы: spb, intl\n";

        LevelScaleService::forget();
    }

    public function down(): void
    {
        $total = 0;
        foreach (array_reverse(self::LEVEL_COLUMNS) as [$table, $col]) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $col)) {
                continue;
            }
            // новый 6 «Сильный» в старой шкале отсутствовал → сливаем с 5; затем 7→6, 8→7
            $c = DB::table($table)->where($col, 6)->update([$col => 5]);
            $a = DB::table($table)->where($col, 7)->update([$col => 6]);
            $b = DB::table($table)->where($col, 8)->update([$col => 7]);
            $total += $a + $b + $c;
            echo sprintf("  %s.%s: 6→5 %d, 7→6 %d, 8→7 %d\n", $table, $col, $c, $a, $b);
        }
        echo "  всего строк с обратным сдвигом: $total\n";

        foreach (self::JSON_TABLES as $table) {
            if (Schema::hasTable($table)) {
                [$rows, $changed] = $this->shiftJson($table, -1);
                echo "  $table.payload: просмотрено $rows, изменено $changed\n";
            }
        }

        Schema::dropIfExists('level_scale_changes');
        Schema::dropIfExists('level_scale_items');
        Schema::dropIfExists('level_scales');
        LevelScaleService::forget();
    }

    private function insertScale(string $type, ?int $ownerId, string $key, string $name, array $items): void
    {
        $id = DB::table('level_scales')->insertGetId([
            'owner_type' => $type, 'owner_id' => $ownerId, 'owner_key' => $key, 'name' => $name,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (array_values($items) as $i => $it) {
            DB::table('level_scale_items')->insert([
                'scale_id' => $id, 'position' => $i + 1, 'rating_from' => $it['rating_from'],
                'name_ru' => $it['name_ru'], 'name_en' => $it['name_en'] ?? null,
                'short_ru' => $it['short_ru'] ?? null, 'short_en' => $it['short_en'] ?? null,
                'color' => $it['color'] ?? null, 'text_color' => $it['text_color'] ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** @return array{0:int,1:int} [просмотрено, изменено] */
    private function shiftJson(string $table, int $dir): array
    {
        $seen = 0;
        $changed = 0;
        DB::table($table)->select('id', 'payload')->orderBy('id')->chunkById(200, function ($rows) use ($table, $dir, &$seen, &$changed) {
            foreach ($rows as $row) {
                $seen++;
                $data = json_decode((string) $row->payload, true);
                if (!is_array($data)) {
                    continue;
                }
                $dirty = false;
                foreach (self::JSON_KEYS as $k) {
                    if (!isset($data[$k]) || !is_numeric($data[$k])) {
                        continue;
                    }
                    $v = (int) $data[$k];
                    $n = $dir > 0
                        ? ($v === 7 ? 8 : ($v === 6 ? 7 : $v))
                        : ($v === 6 ? 5 : ($v === 7 ? 6 : ($v === 8 ? 7 : $v)));
                    if ($n !== $v) {
                        $data[$k] = is_string($data[$k]) ? (string) $n : $n;
                        $dirty = true;
                    }
                }
                if ($dirty) {
                    DB::table($table)->where('id', $row->id)->update(['payload' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                    $changed++;
                }
            }
        });

        return [$seen, $changed];
    }
};
