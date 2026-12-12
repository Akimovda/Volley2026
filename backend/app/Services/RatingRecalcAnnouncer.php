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

    /**
     * @param array<string,float> $before снимок до пересчёта
     * @return array{changed:int,notified:int,up:int,down:int}
     */
    public function announce(array $before, bool $notify = true, ?Carbon $at = null, ?UserNotificationService $notifications = null): array
    {
        $at ??= now();
        $res = ['changed' => 0, 'notified' => 0, 'up' => 0, 'down' => 0];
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
                'user_id' => $c['user_id'], 'direction' => $c['direction'], 'rating_before' => $c['before'], 'rating_after' => $c['after'],
                'notified' => false, 'applied_at' => $at, 'created_at' => $at, 'updated_at' => $at,
            ], $chunk));
        }
        $res['changed'] = count($changes);
        if (!$notify) {
            return $res;
        }

        $notifications ??= app(UserNotificationService::class);
        $users = User::query()->with('city')->whereIn('id', array_unique(array_column($changes, 'user_id')))->get()->keyBy('id');
        foreach ($changes as $c) {
            $u = $users[$c['user_id']] ?? null;
            if (!$u) {
                continue;
            }
            $level = $this->levelChange($u, $c['before'], $c['after']);
            if (!$level) {
                continue;
            }
            try {
                $this->notify($notifications, $u, $c, $level);
                DB::table('player_rating_recalcs')->where('user_id', $u->id)->where('direction', $c['direction'])->where('applied_at', $at)->update(['notified' => true]);
                $res['notified']++;
                $level['up'] ? $res['up']++ : $res['down']++;
            } catch (\Throwable $e) {
                Log::warning('rating_recalculated notification failed: ' . $e->getMessage(), ['user_id' => $u->id]);
            }
        }

        return $res;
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
