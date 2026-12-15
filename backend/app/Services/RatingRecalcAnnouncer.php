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
    public const INTRO_KEY = 'rating_auto_level_intro_at';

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

    /**
     * Автоуведомления после пересчёта (за флагом rating.auto_level_notify): игроку, у которого сменился уровень по его шкале,
     * одно уведомление; не чаще раза в N дней на игрока+направление; если за N дней уровень вернулся — не шлём.
     * В player_rating_recalcs пишутся только смены уровня (batch auto_*), в т.ч. подавленные (notified=false) — для памяти окна.
     * @return array{changed:int,notified:int,up:int,down:int,rate_limited:int,flipflop:int}
     */
    public function autoNotify(array $before, ?UserNotificationService $notifications = null, ?Carbon $now = null): array
    {
        $res = ['changed' => 0, 'notified' => 0, 'up' => 0, 'down' => 0, 'rate_limited' => 0, 'flipflop' => 0];
        $now ??= now();
        $since = $now->copy()->subDays(max(1, (int) config('rating.auto_level_notify_days', 7)));
        $batch = 'auto_' . self::newBatch();
        // первый пересчёт после включения: разовый текст ВСЕМ сменившим уровень (без лимита и «туда-обратно»), он же открывает окно
        $intro = !DB::table('app_settings')->where('key', self::INTRO_KEY)->exists();
        $after = self::snapshot();
        $cand = [];
        foreach ($after as $key => $a) {
            $b = $before[$key] ?? null;
            if ($b !== null && abs($a - $b) >= self::MIN_DELTA) {
                [$d, $uid] = explode(':', $key);
                $cand[(int) $uid][$d] = [$b, $a];
            }
        }
        if (!$cand) {
            if ($intro) {
                $this->markIntroDone($now);
            }

            return $res;
        }
        $users = User::query()->with('city')->whereIn('id', array_keys($cand))->get()->keyBy('id');
        $notifications ??= app(UserNotificationService::class);
        foreach ($cand as $uid => $dirs) {
            $u = $users[$uid] ?? null;
            if (!$u) {
                continue;
            }
            foreach ($dirs as $d => [$b, $a]) {
                if (!$this->levelChange($u, $b, $a)) {
                    continue;
                }
                $res['changed']++;
                $hist = DB::table('player_rating_recalcs')->where('user_id', $uid)->where('direction', $d)->where('applied_at', '>=', $since)->orderBy('id')->get();
                $base = $hist->isNotEmpty() ? (float) $hist->first()->rating_before : $b;
                $row = ['user_id' => $uid, 'direction' => $d, 'batch' => $batch, 'rating_before' => $b, 'rating_after' => $a, 'notified' => false,
                    'applied_at' => $now, 'created_at' => $now, 'updated_at' => $now];
                if ($intro) {
                    $level = $this->levelChange($u, $b, $a);
                    try {
                        $this->notifyAuto($notifications, $u, ['direction' => $d, 'before' => $b, 'after' => $a], $level, 'intro');
                        $row['notified'] = true;
                        $res['notified']++;
                        $level['up'] ? $res['up']++ : $res['down']++;
                    } catch (\Throwable $e) {
                        Log::warning('level_changed intro notification failed: ' . $e->getMessage(), ['user_id' => $uid]);
                    }
                    DB::table('player_rating_recalcs')->insert($row);
                    continue;
                }
                if ($hist->contains(fn ($h) => (bool) $h->notified)) {
                    $res['rate_limited']++;
                    $row['deferred'] = true;   // по окончании окна — flushDeferred()
                    DB::table('player_rating_recalcs')->insert($row);
                    continue;
                }
                $level = $this->levelChange($u, $base, $a);
                if (!$level) {
                    $res['flipflop']++;
                    DB::table('player_rating_recalcs')->insert($row);
                    continue;
                }
                try {
                    $this->notifyAuto($notifications, $u, ['direction' => $d, 'before' => $base, 'after' => $a], $level);
                    $row['notified'] = true;
                    $res['notified']++;
                    $level['up'] ? $res['up']++ : $res['down']++;
                } catch (\Throwable $e) {
                    Log::warning('level_changed auto notification failed: ' . $e->getMessage(), ['user_id' => $uid]);
                }
                DB::table('player_rating_recalcs')->insert($row);
            }
        }

        if ($intro) {
            $this->markIntroDone($now);
        }

        return $res;
    }

    /**
     * Подавленные окном смены уровня: когда окно после последнего уведомления прошло, шлём обычное уведомление, если итоговый уровень
     * отличается от того, о котором игрок уже был уведомлён; если вернулся к нему — не шлём. Флаг deferred снимается в любом случае.
     * @return array{checked:int,notified:int,returned:int,waiting:int}
     */
    public function flushDeferred(?UserNotificationService $notifications = null, ?Carbon $now = null): array
    {
        $res = ['checked' => 0, 'notified' => 0, 'returned' => 0, 'waiting' => 0];
        $now ??= now();
        $days = max(1, (int) config('rating.auto_level_notify_days', 7));
        $notifications ??= app(UserNotificationService::class);
        $pairs = DB::table('player_rating_recalcs')->where('deferred', true)->select('user_id', 'direction')->distinct()->get();
        foreach ($pairs as $p) {
            $res['checked']++;
            $last = DB::table('player_rating_recalcs')->where('user_id', $p->user_id)->where('direction', $p->direction)->where('notified', true)->orderByDesc('applied_at')->orderByDesc('id')->first();
            if ($last && Carbon::parse($last->applied_at)->addDays($days)->gt($now)) {
                $res['waiting']++;
                continue;
            }
            $u = User::query()->with('city')->find($p->user_id);
            $cur = $u?->{$p->direction . '_rating'};
            if ($u && $cur !== null && $last) {
                $told = (float) $last->rating_after; $cur = round((float) $cur, 2);
                $level = $this->levelChange($u, $told, $cur);
                if ($level) {
                    try {
                        $this->notifyAuto($notifications, $u, ['direction' => $p->direction, 'before' => $told, 'after' => $cur], $level);
                        DB::table('player_rating_recalcs')->insert(['user_id' => $p->user_id, 'direction' => $p->direction, 'batch' => 'auto_deferred_' . $now->format('Ymd_His'),
                            'rating_before' => $told, 'rating_after' => $cur, 'notified' => true, 'applied_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
                        $res['notified']++;
                    } catch (\Throwable $e) {
                        Log::warning('level_changed deferred notification failed: ' . $e->getMessage(), ['user_id' => $p->user_id]);
                        continue;   // флаг остаётся — повторим при следующем запуске
                    }
                } else {
                    $res['returned']++;
                }
            }
            DB::table('player_rating_recalcs')->where('user_id', $p->user_id)->where('direction', $p->direction)->where('deferred', true)->update(['deferred' => false]);
        }

        return $res;
    }

    private function markIntroDone(Carbon $now): void
    {
        DB::table('app_settings')->updateOrInsert(['key' => self::INTRO_KEY], ['value' => $now->toDateTimeString(), 'created_at' => $now, 'updated_at' => $now]);
    }

    private function notifyAuto(UserNotificationService $svc, User $u, array $c, array $level, ?string $kind = null): void
    {
        $loc = $u->locale === 'en' ? 'en' : 'ru';
        $t = fn (string $key, array $r = []) => __("levelchange.$key", $r, $loc);
        $r = ['dir' => $t('dir_' . $c['direction']), 'din' => $t('in_' . $c['direction']), 'to' => number_format($c['after'], 2, '.', ''), 'level' => $level['name']];
        $k = $kind ?? ($level['up'] ? 'up' : 'down');
        $svc->create(
            userId: (int) $u->id,
            type: 'level_changed',
            title: $t($k . '_title', $r),
            body: $t($k . '_body', $r),
            payload: [
                'direction'   => $c['direction'],
                'button_text' => $t('button'),
                'button_url'  => url('/profile/rating') . '?dir=' . $c['direction'],
                'push_title'  => $t($k . '_title', $r),
                'push_body'   => $t('push_' . $k, $r),
            ],
            channels: ['in_app', 'telegram', 'vk', 'max', 'push'],
        );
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
