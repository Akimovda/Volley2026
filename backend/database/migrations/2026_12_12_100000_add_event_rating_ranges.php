<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Этап 3: допуск мероприятий по рейтингу (1.00–7.00) вместо номеров уровней.
 *  - events / event_occurrences: classic_rating_min/max, beach_rating_min/max decimal(3,2) (NULL = без ограничения);
 *    *_level_min/max НЕ удаляются, но больше не читаются; значения переносятся по шкале платформы
 *    (min → «от» уровня, max → «от» следующего − 0.01; 8 → 7.00);
 *  - premium_subscriptions.notify_{classic,beach}_rating_min/max (старый фильтр → классика);
 *  - JSON event_templates / event_drafts: добавляются ключи *_rating_*;
 *  - event_tournament_settings.max_rating_sum: целое → decimal(4,2) (сумма рейтингов), старое значение (сумма НОМЕРОВ уровней пары)
 *    сохраняется в max_rating_sum_levels; перевод: верх(⌈S/2⌉) + верх(⌊S/2⌋);
 *  - events.minors_policy (approval|strict; только для age_policy=adult), всем существующим — 'approval';
 *  - organizer_minor_approvals — одобрение подростка организатором;
 *  - organizer_minor_level_asks — попытки записи подростка с неподтверждённым уровнем (для списка «Подростки»).
 * Обратимая: down возвращает уровни из рейтингов (в т.ч. для событий, созданных после), лимит суммы — из max_rating_sum_levels.
 */
return new class extends Migration
{
    /** Платформенная шкала: уровень → «от». */
    private const FROM = [1 => '1.00', 2 => '1.50', 3 => '2.00', 4 => '2.50', 5 => '3.50', 6 => '4.00', 7 => '5.00', 8 => '6.00'];

    private const JSON_TABLES = ['event_templates', 'event_drafts'];

    private const PAIRS = [
        ['classic_level_min', 'classic_rating_min', 'from'], ['classic_level_max', 'classic_rating_max', 'to'],
        ['beach_level_min', 'beach_rating_min', 'from'], ['beach_level_max', 'beach_rating_max', 'to'],
    ];

    private function from(int $level): string
    {
        return self::FROM[max(1, min(8, $level))];
    }

    private function to(int $level): string
    {
        $level = max(1, min(8, $level));

        return $level >= 8 ? '7.00' : number_format(((int) round(((float) self::FROM[$level + 1]) * 100) - 1) / 100, 2, '.', '');
    }

    private function levelOfRating(float $r): int
    {
        $found = 1;
        foreach (self::FROM as $lv => $f) {
            if ((int) round($r * 100) >= (int) round(((float) $f) * 100)) {
                $found = $lv;
            }
        }

        return $found;
    }

    public function up(): void
    {
        foreach (['events', 'event_occurrences'] as $t) {
            Schema::table($t, function (Blueprint $b) {
                $b->decimal('classic_rating_min', 3, 2)->nullable();
                $b->decimal('classic_rating_max', 3, 2)->nullable();
                $b->decimal('beach_rating_min', 3, 2)->nullable();
                $b->decimal('beach_rating_max', 3, 2)->nullable();
            });
        }
        Schema::table('premium_subscriptions', function (Blueprint $b) {
            foreach (['classic', 'beach'] as $d) {
                $b->decimal("notify_{$d}_rating_min", 3, 2)->nullable();
                $b->decimal("notify_{$d}_rating_max", 3, 2)->nullable();
            }
        });
        Schema::table('events', function (Blueprint $b) {
            $b->string('minors_policy', 16)->default('approval');
        });
        Schema::table('event_tournament_settings', function (Blueprint $b) {
            $b->unsignedInteger('max_rating_sum_levels')->nullable();
        });

        Schema::create('organizer_minor_approvals', function (Blueprint $b) {
            $b->id();
            $b->unsignedBigInteger('organizer_id');
            $b->unsignedBigInteger('user_id');
            $b->string('status', 16)->default('pending'); // pending|approved|rejected|revoked
            $b->unsignedBigInteger('requested_event_id')->nullable();
            $b->string('requested_direction', 8)->nullable();
            $b->unsignedBigInteger('decided_by')->nullable();
            $b->timestamp('decided_at')->nullable();
            $b->timestamp('last_notified_at')->nullable();
            $b->timestamps();
            $b->unique(['organizer_id', 'user_id']);
            $b->index(['organizer_id', 'status']);
            $b->index('user_id');
        });

        // попытки записи подростка с неподтверждённым уровнем (отказ «ждёт подтверждения») — чтобы он попал в список организатора
        Schema::create('organizer_minor_level_asks', function (Blueprint $b) {
            $b->id();
            $b->unsignedBigInteger('organizer_id');
            $b->unsignedBigInteger('user_id');
            $b->string('direction', 8);
            $b->unsignedBigInteger('event_id')->nullable();
            $b->timestamp('last_asked_at')->nullable();
            $b->timestamps();
            $b->unique(['organizer_id', 'user_id', 'direction']);
            $b->index('user_id');
        });

        echo "  events: "; $this->convertTable('events');
        echo "  event_occurrences: "; $this->convertTable('event_occurrences');

        // подписки премиум
        $n = 0;
        foreach (DB::table('premium_subscriptions')->where(fn ($q) => $q->whereNotNull('notify_level_min')->orWhereNotNull('notify_level_max'))->get(['id', 'notify_level_min', 'notify_level_max']) as $s) {
            DB::table('premium_subscriptions')->where('id', $s->id)->update([
                // старый фильтр действовал только на классику (дайджест был по классике) → классика; пляж без ограничения
                'notify_classic_rating_min' => $s->notify_level_min !== null ? $this->from((int) $s->notify_level_min) : null,
                'notify_classic_rating_max' => $s->notify_level_max !== null ? $this->to((int) $s->notify_level_max) : null,
            ]);
            $n++;
        }
        echo "  premium_subscriptions: переведено $n\n";

        // JSON шаблонов и черновиков
        foreach (self::JSON_TABLES as $t) {
            if (!Schema::hasTable($t)) {
                continue;
            }
            [$seen, $changed] = $this->convertJson($t);
            echo "  $t.payload: просмотрено $seen, изменено $changed\n";
        }

        // лимит суммы: целое (сумма номеров уровней пары) → decimal(4,2) (сумма рейтингов)
        $limits = DB::table('event_tournament_settings')->whereNotNull('max_rating_sum')->get(['id', 'max_rating_sum']);
        DB::table('event_tournament_settings')->whereNotNull('max_rating_sum')->update(['max_rating_sum_levels' => DB::raw('max_rating_sum')]);
        DB::statement('ALTER TABLE event_tournament_settings ALTER COLUMN max_rating_sum TYPE numeric(4,2) USING max_rating_sum::numeric(4,2)');
        foreach ($limits as $r) {
            $s = (int) $r->max_rating_sum;
            $new = (float) $this->to((int) ceil($s / 2)) + (float) $this->to((int) floor($s / 2));
            DB::table('event_tournament_settings')->where('id', $r->id)->update(['max_rating_sum' => number_format(min($new, 99.99), 2, '.', '')]);
        }
        echo '  event_tournament_settings.max_rating_sum: переведено ' . $limits->count() . "\n";

        echo '  events.minors_policy=approval: ' . DB::table('events')->where('minors_policy', 'approval')->count() . " строк\n";
    }

    private function convertTable(string $table): void
    {
        $out = [];
        foreach (self::PAIRS as [$lvl, $rat, $edge]) {
            $n = 0;
            for ($l = 1; $l <= 8; $l++) {
                $n += DB::table($table)->where($lvl, $l)->update([$rat => $edge === 'from' ? $this->from($l) : $this->to($l)]);
            }
            $out[] = "{$lvl}→{$rat} {$n}";
        }
        echo implode(', ', $out) . "\n";
    }

    private function convertJson(string $table): array
    {
        $seen = 0;
        $changed = 0;
        DB::table($table)->select('id', 'payload')->orderBy('id')->chunkById(200, function ($rows) use ($table, &$seen, &$changed) {
            foreach ($rows as $row) {
                $seen++;
                $data = json_decode((string) $row->payload, true);
                if (!is_array($data)) {
                    continue;
                }
                $dirty = false;
                foreach (self::PAIRS as [$lvl, $rat, $edge]) {
                    if (isset($data[$lvl]) && is_numeric($data[$lvl]) && (int) $data[$lvl] >= 1) {
                        $data[$rat] = $edge === 'from' ? $this->from((int) $data[$lvl]) : $this->to((int) $data[$lvl]);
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

    public function down(): void
    {
        // уровни обратно из рейтингов (в том числе у событий, созданных после миграции)
        foreach (['events', 'event_occurrences'] as $t) {
            $n = 0;
            foreach (DB::table($t)->where(fn ($q) => $q->whereNotNull('classic_rating_min')->orWhereNotNull('classic_rating_max')->orWhereNotNull('beach_rating_min')->orWhereNotNull('beach_rating_max'))->get(['id', 'classic_rating_min', 'classic_rating_max', 'beach_rating_min', 'beach_rating_max']) as $r) {
                DB::table($t)->where('id', $r->id)->update([
                    'classic_level_min' => $r->classic_rating_min !== null ? $this->levelOfRating((float) $r->classic_rating_min) : null,
                    'classic_level_max' => $r->classic_rating_max !== null ? $this->levelOfRating((float) $r->classic_rating_max) : null,
                    'beach_level_min' => $r->beach_rating_min !== null ? $this->levelOfRating((float) $r->beach_rating_min) : null,
                    'beach_level_max' => $r->beach_rating_max !== null ? $this->levelOfRating((float) $r->beach_rating_max) : null,
                ]);
                $n++;
            }
            echo "  $t: уровни восстановлены из рейтингов у $n строк\n";
        }
        DB::table('premium_subscriptions')->whereNotNull('notify_classic_rating_min')->orWhereNotNull('notify_classic_rating_max')->get(['id', 'notify_classic_rating_min', 'notify_classic_rating_max'])
            ->each(fn ($s) => DB::table('premium_subscriptions')->where('id', $s->id)->update([
                'notify_level_min' => $s->notify_classic_rating_min !== null ? $this->levelOfRating((float) $s->notify_classic_rating_min) : null,
                'notify_level_max' => $s->notify_classic_rating_max !== null ? $this->levelOfRating((float) $s->notify_classic_rating_max) : null,
            ]));

        foreach (self::JSON_TABLES as $t) {
            if (!Schema::hasTable($t)) {
                continue;
            }
            $changed = 0;
            DB::table($t)->select('id', 'payload')->orderBy('id')->chunkById(200, function ($rows) use ($t, &$changed) {
                foreach ($rows as $row) {
                    $data = json_decode((string) $row->payload, true);
                    if (!is_array($data)) {
                        continue;
                    }
                    $dirty = false;
                    foreach (self::PAIRS as [$lvl, $rat]) {
                        if (array_key_exists($rat, $data)) {
                            if (is_numeric($data[$rat])) {
                                $data[$lvl] = $this->levelOfRating((float) $data[$rat]);
                            }
                            unset($data[$rat]);
                            $dirty = true;
                        }
                    }
                    if ($dirty) {
                        DB::table($t)->where('id', $row->id)->update(['payload' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                        $changed++;
                    }
                }
            });
            echo "  $t.payload: изменено $changed\n";
        }

        DB::statement('ALTER TABLE event_tournament_settings ALTER COLUMN max_rating_sum TYPE integer USING round(max_rating_sum)::integer');
        DB::table('event_tournament_settings')->whereNotNull('max_rating_sum_levels')->update(['max_rating_sum' => DB::raw('max_rating_sum_levels')]);
        Schema::table('event_tournament_settings', fn (Blueprint $b) => $b->dropColumn('max_rating_sum_levels'));

        Schema::dropIfExists('organizer_minor_level_asks');
        Schema::dropIfExists('organizer_minor_approvals');
        Schema::table('events', fn (Blueprint $b) => $b->dropColumn('minors_policy'));
        Schema::table('premium_subscriptions', fn (Blueprint $b) => $b->dropColumn(['notify_classic_rating_min', 'notify_classic_rating_max', 'notify_beach_rating_min', 'notify_beach_rating_max']));
        foreach (['events', 'event_occurrences'] as $t) {
            Schema::table($t, fn (Blueprint $b) => $b->dropColumn(['classic_rating_min', 'classic_rating_max', 'beach_rating_min', 'beach_rating_max']));
        }
    }
};
