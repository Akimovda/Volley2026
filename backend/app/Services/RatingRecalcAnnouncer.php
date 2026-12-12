<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Итоги пересчёта рейтингов: запись «Пересчёт рейтинга · A → B» для ленты и графика (у всех, у кого рейтинг изменился)
 * и уведомления тем, у кого сменился УРОВЕНЬ по шкале самого игрока (бренд → регион → платформа).
 * Без смены уровня по его шкале уведомления нет. Тексты — lang/{ru,en}/ratingrecalc.php, каналы — как у обычных уведомлений.
 */
class RatingRecalcAnnouncer
{
    public const DIRS = ['classic', 'beach'];
    private const MIN_DELTA = 0.01;

    /** Поля пользователя по каждому направлению, которые пересчёт может менять (для снимка и отката). */
    private const COLS = ['level', 'rating', 'rating_updated_at', 'rating_provisional', 'rating_games', 'rating_source',
        'rating_confirmed_at', 'rating_confirmed_by', 'rating_confirmed_value'];

    /** Таблицы, которые пересчёт истории стирает и пересобирает (снимок целиком — откат точный, байт в байт). */
    public const STATS_TABLES = ['player_rating_history', 'player_pair_stats', 'player_opponent_stats', 'player_career_stats', 'tournament_season_stats', 'player_rating_recalc'];

    public static function newBatch(): string
    {
        return now()->utc()->format('Ymd_His');
    }

    /** Рейтинги до пересчёта: ['classic:12' => 3.43, ...] (только заданные). */
    public static function snapshot(): array
    {
        $out = [];
        foreach (self::DIRS as $d) {
            foreach (DB::table('users')->whereNotNull("{$d}_rating")->get(['id', "{$d}_rating as r"]) as $u) {
                $out["$d:{$u->id}"] = round((float) $u->r, 2);
            }
        }

        return $out;
    }

    /** Сохраняет снимок рейтинговых полей всех игроков с рейтингом (для отката) и возвращает карту рейтингов до пересчёта. */
    public static function begin(string $batch): array
    {
        $select = ['id'];
        foreach (self::DIRS as $d) {
            foreach (self::COLS as $c) {
                $select[] = "{$d}_{$c}";
            }
        }
        $q = DB::table('users')->where(fn ($w) => $w->whereNotNull('classic_rating')->orWhereNotNull('beach_rating'));
        $now = now();
        foreach ($q->orderBy('id')->get($select)->chunk(500) as $chunk) {
            DB::table('player_rating_snapshots')->insert($chunk->map(function ($row) use ($batch, $now) {
                $data = (array) $row;
                $uid = $data['id'];
                unset($data['id']);

                return ['batch' => $batch, 'user_id' => $uid, 'data' => json_encode($data), 'created_at' => $now];
            })->all());
        }

        foreach (self::STATS_TABLES as $table) {
            DB::statement('INSERT INTO player_rating_table_snapshots (batch, table_name, rows, created_at) SELECT ?, ?, COALESCE(jsonb_agg(to_jsonb(t)), \'[]\'::jsonb), now() FROM ' . $table . ' t', [$batch, $table]);
        }

        return self::snapshot();
    }

    /**
     * Записывает «Пересчёт рейтинга» в ленту (у всех, у кого рейтинг изменился) без уведомлений.
     * @return array<int,array{user_id:int,direction:string,before:float,after:float}>
     */
    public function record(array $before, string $batch, ?Carbon $at = null): array
    {
        $at ??= now();
        $changes = [];
        foreach (self::DIRS as $d) {
            foreach (DB::table('users')->whereNotNull("{$d}_rating")->get(['id', "{$d}_rating as r"]) as $u) {
                $b = $before["$d:{$u->id}"] ?? null;
                $a = round((float) $u->r, 2);
                if ($b === null || abs($a - $b) < self::MIN_DELTA) {
                    continue;
                }
                $changes[] = ['user_id' => (int) $u->id, 'direction' => $d, 'before' => $b, 'after' => $a];
            }
        }
        foreach (array_chunk($changes, 500) as $chunk) {
            DB::table('player_rating_recalcs')->insert(array_map(fn ($c) => [
                'user_id' => $c['user_id'], 'direction' => $c['direction'], 'batch' => $batch, 'rating_before' => $c['before'], 'rating_after' => $c['after'],
                'notified' => false, 'applied_at' => $at, 'created_at' => $at, 'updated_at' => $at,
            ], $chunk));
        }

        return $changes;
    }

    /**
     * Уведомления по партии: только тем, у кого сменился уровень по их шкале и кому ещё не отправляли. dry=true — только подсчёт.
     * @return array{candidates:int,notified:int,up:int,down:int,skipped:int}
     */
    public function notifyBatch(string $batch, bool $dry = false, ?UserNotificationService $notifications = null): array
    {
        $res = ['candidates' => 0, 'notified' => 0, 'up' => 0, 'down' => 0, 'skipped' => 0];
        $rows = DB::table('player_rating_recalcs')->where('batch', $batch)->where('notified', false)->orderBy('id')->get();
        $users = User::query()->with('city')->whereIn('id', $rows->pluck('user_id')->unique())->get()->keyBy('id');
        $notifications ??= app(UserNotificationService::class);
        foreach ($rows as $row) {
            $u = $users[$row->user_id] ?? null;
            $c = ['user_id' => (int) $row->user_id, 'direction' => $row->direction, 'before' => (float) $row->rating_before, 'after' => (float) $row->rating_after];
            $level = $u ? $this->levelChange($u, $c['before'], $c['after']) : null;
            if (!$level) {
                $res['skipped']++;
                continue;
            }
            $res['candidates']++;
            if ($dry) {
                $level['up'] ? $res['up']++ : $res['down']++;
                continue;
            }
            try {
                $this->notify($notifications, $u, $c, $level);
                DB::table('player_rating_recalcs')->where('id', $row->id)->update(['notified' => true]);
                $res['notified']++;
                $level['up'] ? $res['up']++ : $res['down']++;
            } catch (\Throwable $e) {
                Log::warning('rating_recalculated notification failed: ' . $e->getMessage(), ['user_id' => $u->id]);
            }
        }

        return $res;
    }

    /** Совместимый короткий путь: запись в ленту и (по флагу) уведомления одной партией. */
    public function announce(array $before, bool $notify = true, ?Carbon $at = null, ?UserNotificationService $notifications = null, ?string $batch = null): array
    {
        $batch ??= self::newBatch();
        $changes = $this->record($before, $batch, $at);
        $res = ['changed' => count($changes), 'notified' => 0, 'up' => 0, 'down' => 0, 'batch' => $batch];
        if ($notify) {
            $n = $this->notifyBatch($batch, false, $notifications);
            $res['notified'] = $n['notified'];
            $res['up'] = $n['up'];
            $res['down'] = $n['down'];
        }

        return $res;
    }

    /**
     * Откат партии: рейтинговые поля игроков и таблицы статистики (история, карьера, пары, соперники, сезоны) из снимка «до»,
     * удаление записей ленты этой партии.
     * @return array{restored:int,recalcs_deleted:int,tables:int}
     */
    public function restore(string $batch): array
    {
        $restored = 0;
        $tables = 0;
        $deleted = 0;
        DB::transaction(function () use ($batch, &$restored, &$tables, &$deleted) {
            foreach (DB::table('player_rating_snapshots')->where('batch', $batch)->orderBy('id')->get() as $s) {
                $data = json_decode($s->data, true) ?: [];
                if ($data && DB::table('users')->where('id', $s->user_id)->update($data)) {
                    $restored++;
                }
            }
            foreach (DB::table('player_rating_table_snapshots')->where('batch', $batch)->get() as $snap) {
                if (!in_array($snap->table_name, self::STATS_TABLES, true)) {
                    continue;
                }
                $t = $snap->table_name;
                // генерируемые колонки (mu_delta и т.п.) вставить нельзя — только обычные
                $cols = array_column(DB::select("SELECT column_name FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND is_generated = 'NEVER' ORDER BY ordinal_position", [$t]), 'column_name');
                $list = implode(', ', array_map(fn ($c) => '"' . $c . '"', $cols));
                DB::statement("DELETE FROM $t");
                DB::statement("INSERT INTO $t ($list) SELECT $list FROM jsonb_populate_recordset(NULL::$t, ?::jsonb)", [$snap->rows]);
                $tables++;
            }
            $deleted = DB::table('player_rating_recalcs')->where('batch', $batch)->delete();
        });

        return ['restored' => $restored, 'recalcs_deleted' => $deleted, 'tables' => $tables];
    }

    /** Смена уровня по шкале игрока; null — уровень по его шкале не сменился. */
    public function levelChange(User $u, float $before, float $after): ?array
    {
        $scale = LevelScaleService::resolve(['scope' => level_terminology_scope_for_user($u), 'brand_id' => $u->brand_id]);
        $from = LevelScaleService::itemForRating($scale, $before);
        $to = LevelScaleService::itemForRating($scale, $after);
        if ($from['position'] === $to['position']) {
            return null;
        }
        $en = $u->locale === 'en';

        return ['up' => $to['position'] > $from['position'], 'name' => (string) (($en ? ($to['name_en'] ?? null) : null) ?: $to['name_ru'])];
    }

    private function notify(UserNotificationService $svc, User $u, array $c, array $level): void
    {
        $loc = $u->locale === 'en' ? 'en' : 'ru';
        $t = fn (string $key, array $r = []) => __("ratingrecalc.$key", $r, $loc);
        $r = [
            'dir'   => $t('dir_' . $c['direction']),
            'from'  => number_format($c['before'], 2, '.', ''),
            'to'    => number_format($c['after'], 2, '.', ''),
            'level' => $level['name'],
        ];
        $k = $level['up'] ? 'up' : 'down';
        $svc->create(
            userId: (int) $u->id,
            type: 'rating_recalculated',
            title: $t($k . '_title'),
            body: $t($k . '_body', $r),
            payload: [
                'direction'    => $c['direction'],
                'button_text'  => $t('button'),
                'button_url'   => url('/profile/rating') . '?dir=' . $c['direction'],
                'push_title'   => $t($k . '_title'),
                'push_body'    => $t('push_' . $k, $r),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push'],
        );
    }
}
