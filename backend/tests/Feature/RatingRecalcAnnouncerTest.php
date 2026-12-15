<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LevelScaleService;
use App\Services\PlayerRatingService as P;
use App\Services\RatingRecalcAnnouncer;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** Итоги пересчёта рейтингов: запись в ленту/график и уведомления о смене уровня. */
class RatingRecalcAnnouncerTest extends PgsqlTestCase
{
    private function player(array $attrs = []): User
    {
        return $this->makeUser(array_merge(['profile_completed_at' => now(), 'birth_date' => now()->subYears(30)->toDateString(), 'classic_level' => null, 'beach_level' => null, 'city_id' => null], $attrs));
    }

    private function recalc(User $u, string $dir, float $before, float $after, bool $notify = true): array
    {
        DB::table('users')->where('id', $u->id)->update(["{$dir}_rating" => $before]);
        $snap = RatingRecalcAnnouncer::snapshot();
        DB::table('users')->where('id', $u->id)->update(["{$dir}_rating" => $after]);

        return app(RatingRecalcAnnouncer::class)->announce($snap, $notify);
    }

    private function notes(User $u)
    {
        return DB::table('user_notifications')->where('user_id', $u->id)->where('type', 'rating_recalculated')->get();
    }

    public function test_level_up_is_recorded_and_notified_with_congratulation(): void
    {
        $u = $this->player();
        $to = (float) LevelScaleService::platformRatingFrom(4);
        $res = $this->recalc($u, 'classic', $to - 0.10, $to + 0.05);
        $this->assertSame(1, $res['changed']);
        $this->assertSame(1, $res['up']);
        $this->assertDatabaseHas('player_rating_recalcs', ['user_id' => $u->id, 'direction' => 'classic', 'notified' => true]);
        $n = $this->notes($u)->first();
        $this->assertNotNull($n);
        $this->assertStringContainsString('поздравляем', $n->title);
        $this->assertStringContainsString(number_format($to - 0.10, 2, '.', '') . ' → ' . number_format($to + 0.05, 2, '.', ''), $n->body);
        $this->assertStringContainsString('Классика', $n->body);
        $p = json_decode($n->payload, true);
        $this->assertStringContainsString('/profile/rating', $p['button_url']);
        $this->assertSame('Мой рейтинг', $p['button_text']);
        $this->assertStringNotContainsString('Классика: ', $p['push_title']);
        $this->assertStringContainsString('→', $p['push_body']);
    }

    public function test_level_down_text_is_gentle(): void
    {
        $u = $this->player();
        $from = (float) LevelScaleService::platformRatingFrom(4);
        $this->recalc($u, 'classic', $from + 0.05, $from - 0.10);
        $n = $this->notes($u)->first();
        $this->assertNotNull($n);
        $txt = mb_strtolower($n->title . ' ' . $n->body);
        foreach (['понижен', 'снижен', 'потерял', 'штраф:'] as $bad) {
            $this->assertStringNotContainsString($bad, $txt);
        }
        $this->assertStringContainsString('это не штраф', $txt);
        $this->assertStringContainsString('будет расти', $txt);
        $this->assertStringNotContainsString('Мой рейтинг»', $n->body);
    }

    public function test_no_notification_without_level_change_but_feed_record_exists(): void
    {
        $u = $this->player();
        $f = (float) LevelScaleService::platformRatingFrom(3);
        $res = $this->recalc($u, 'classic', $f + 0.10, $f + 0.16);
        $this->assertSame(1, $res['changed']);
        $this->assertSame(0, $res['notified']);
        $this->assertCount(0, $this->notes($u));
        $this->assertDatabaseHas('player_rating_recalcs', ['user_id' => $u->id, 'notified' => false]);
    }

    public function test_tiny_change_is_ignored_and_no_notify_flag_only_records(): void
    {
        $a = $this->player();
        $this->assertSame(0, $this->recalc($a, 'classic', 3.00, 3.004)['changed']);
        $b = $this->player();
        $f = (float) LevelScaleService::platformRatingFrom(5);
        $res = $this->recalc($b, 'beach', $f - 0.05, $f + 0.05, false);
        $this->assertSame(1, $res['changed']);
        $this->assertCount(0, $this->notes($b));
    }

    public function test_english_user_gets_english_text(): void
    {
        $u = $this->player(['locale' => 'en']);
        $f = (float) LevelScaleService::platformRatingFrom(4);
        $this->recalc($u, 'beach', $f - 0.1, $f + 0.1);
        $n = $this->notes($u)->first();
        $this->assertStringContainsString('congratulations', $n->title);
        $this->assertStringContainsString('Beach', $n->body);
    }

    public function test_feed_and_chart_show_recalc_for_player_without_notification(): void
    {
        $u = $this->player();
        P::set($u, 'classic', 3.66, 'self', $u);
        DB::table('player_rating_recalcs')->insert(['user_id' => $u->id, 'direction' => 'classic', 'rating_before' => 3.60, 'rating_after' => 3.66,
            'notified' => false, 'applied_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $page = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/profile/rating?dir=classic')->assertOk()->getContent();
        $this->assertStringContainsString('Пересчёт рейтинга · 3.60 → 3.66', $page);
        $this->assertStringContainsString('+0.06', $page);
        $json = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/profile/rating/chart?dir=classic')->assertOk()->json();
        $ms = collect($json['chart']['points'])->pluck('ms')->filter()->implode(' | ');
        $this->assertStringContainsString('Пересчёт рейтинга · 3.60 → 3.66', $ms);
        $this->assertContains('recalc', collect($json['chart']['points'])->pluck('k')->all());
    }

    public function test_separate_notify_by_batch_and_rollback_from_snapshot(): void
    {
        $u = $this->player();
        $f = (float) LevelScaleService::platformRatingFrom(4);
        DB::table('users')->where('id', $u->id)->update(['classic_rating' => $f - 0.10, 'classic_level' => 3, 'classic_rating_games' => 2]);
        $batch = 'T' . uniqid();
        $before = RatingRecalcAnnouncer::begin($batch);
        DB::table('users')->where('id', $u->id)->update(['classic_rating' => $f + 0.10, 'classic_level' => 4, 'classic_rating_games' => 5]);

        $ann = app(RatingRecalcAnnouncer::class);
        $res = $ann->announce($before, false, null, null, $batch);
        $this->assertSame(1, $res['changed']);
        $this->assertCount(0, $this->notes($u));

        $dry = $ann->notifyBatch($batch, true);
        $this->assertSame(1, $dry['candidates']);
        $this->assertCount(0, $this->notes($u));
        $sent = $ann->notifyBatch($batch);
        $this->assertSame(1, $sent['notified']);
        $this->assertCount(1, $this->notes($u));
        $this->assertSame(0, $ann->notifyBatch($batch)['notified'], 'повторно не отправляем');
        $this->assertCount(1, $this->notes($u));

        $r = $ann->restore($batch);
        $this->assertGreaterThanOrEqual(1, $r['restored']);
        $this->assertSame(1, $r['recalcs_deleted']);
        $row = DB::table('users')->where('id', $u->id)->first();
        $this->assertEquals(round($f - 0.10, 2), round((float) $row->classic_rating, 2));
        $this->assertSame(3, (int) $row->classic_level);
        $this->assertSame(2, (int) $row->classic_rating_games);
        $this->assertDatabaseMissing('player_rating_recalcs', ['user_id' => $u->id, 'batch' => $batch]);
    }

    // ───────── автоуведомление после пересчёта (флаг rating.auto_level_notify) ─────────

    private function auto(User $u, string $dir, float $before, float $after, ?\Illuminate\Support\Carbon $now = null, bool $introDone = true): array
    {
        if ($introDone) {
            DB::table('app_settings')->updateOrInsert(['key' => RatingRecalcAnnouncer::INTRO_KEY], ['value' => '2026-01-01 00:00:00']);
        }
        DB::table('users')->where('id', $u->id)->update(["{$dir}_rating" => $before]);
        $snap = RatingRecalcAnnouncer::snapshot();
        DB::table('users')->where('id', $u->id)->update(["{$dir}_rating" => $after]);

        return app(RatingRecalcAnnouncer::class)->autoNotify($snap, null, $now);
    }

    private function autoNotes(User $u)
    {
        return DB::table('user_notifications')->where('user_id', $u->id)->where('type', 'level_changed')->get();
    }

    public function test_auto_level_up_sends_one_notification(): void
    {
        $u = $this->player();
        $to = (float) LevelScaleService::platformRatingFrom(4);
        $r = $this->auto($u, 'classic', $to - 0.10, $to + 0.05);
        $this->assertSame(1, $r['notified']);
        $this->assertSame(1, $this->autoNotes($u)->count());
        $this->assertStringContainsString('вырос', $this->autoNotes($u)->first()->title);
    }

    public function test_auto_no_level_change_no_notification_and_no_row(): void
    {
        $u = $this->player();
        $from = (float) LevelScaleService::platformRatingFrom(4);
        $r = $this->auto($u, 'classic', $from + 0.20, $from + 0.30);
        $this->assertSame(0, $r['notified']);
        $this->assertSame(0, $this->autoNotes($u)->count());
        $this->assertSame(0, DB::table('player_rating_recalcs')->where('user_id', $u->id)->count());
    }

    public function test_auto_rate_limited_once_per_week_then_allowed_after(): void
    {
        $u = $this->player();
        $l4 = (float) LevelScaleService::platformRatingFrom(4);
        $l5 = (float) LevelScaleService::platformRatingFrom(5);
        $t0 = now()->startOfSecond();
        $this->assertSame(1, $this->auto($u, 'classic', $l4 + 0.05, $l5 + 0.05, $t0)['notified']);
        // через 2 дня ещё один рост уровня — слишком рано
        $r = $this->auto($u, 'classic', $l5 + 0.05, (float) LevelScaleService::platformRatingFrom(6) + 0.05, $t0->copy()->addDays(2));
        $this->assertSame(1, $r['rate_limited']);
        $this->assertSame(0, $r['notified']);
        $this->assertSame(1, $this->autoNotes($u)->count());
        // через 8 дней — можно
        $r = $this->auto($u, 'classic', (float) LevelScaleService::platformRatingFrom(6) + 0.05, (float) LevelScaleService::platformRatingFrom(7) + 0.05, $t0->copy()->addDays(8));
        $this->assertSame(1, $r['notified']);
        $this->assertSame(2, $this->autoNotes($u)->count());
    }

    public function test_auto_flip_flop_within_week_is_not_sent(): void
    {
        $u = $this->player();
        $l4 = (float) LevelScaleService::platformRatingFrom(4);
        $l5 = (float) LevelScaleService::platformRatingFrom(5);
        $t0 = now()->startOfSecond();
        // первая смена в окне подавлена лимитом (уже было уведомление 3 дня назад по другому событию)
        DB::table('player_rating_recalcs')->insert(['user_id' => $u->id, 'direction' => 'classic', 'batch' => 'auto_x', 'rating_before' => $l5 + 0.05, 'rating_after' => $l4 + 0.05,
            'notified' => false, 'applied_at' => $t0->copy()->subDays(1), 'created_at' => $t0, 'updated_at' => $t0]);
        // 4-й уровень → 5-й: за неделю уровень вернулся (5 → 4 → 5) — не слать
        $r = $this->auto($u, 'classic', $l4 + 0.05, $l5 + 0.05, $t0);
        $this->assertSame(1, $r['flipflop']);
        $this->assertSame(0, $r['notified']);
        $this->assertSame(0, $this->autoNotes($u)->count());
    }

    public function test_job_does_not_snapshot_or_notify_when_flag_off(): void
    {
        config(['rating.auto_level_notify' => false]);
        $u = $this->player();
        DB::table('users')->where('id', $u->id)->update(['classic_rating' => 3.40]);
        app()->call([new \App\Jobs\RecalculateTournamentRatingsJob(), 'handle']);
        $this->assertSame(0, $this->autoNotes($u)->count());
        $this->assertSame(0, DB::table('player_rating_recalcs')->where('batch', 'like', 'auto_%')->count());
    }

    public function test_auto_texts_use_direction_forms_and_no_penalty_phrase(): void
    {
        $u = $this->player();
        $l4 = (float) LevelScaleService::platformRatingFrom(4);
        $this->auto($u, 'beach', $l4 + 0.05, (float) LevelScaleService::platformRatingFrom(5) + 0.05);
        $n = $this->autoNotes($u)->first();
        $this->assertSame('Ваш уровень в пляжном волейболе вырос!', $n->title);
        $this->assertStringContainsString('перешли на уровень', $n->body);
        $p = json_decode($n->payload, true);
        $this->assertStringStartsWith('Пляж: новый уровень', $p['push_body']);
        $this->assertStringNotContainsString('Пляжка', $n->title . $n->body . $p['push_body']);
    }

    public function test_auto_down_text_has_no_penalty_phrase(): void
    {
        $u = $this->player();
        $l4 = (float) LevelScaleService::platformRatingFrom(4);
        $this->auto($u, 'classic', $l4 + 0.05, $l4 - 0.10);
        $n = $this->autoNotes($u)->first();
        $this->assertSame('Мы уточнили ваш уровень в классике', $n->title);
        $this->assertStringNotContainsString('штраф', mb_strtolower($n->body));
    }

    public function test_first_auto_run_sends_one_time_intro_to_everyone_and_opens_window(): void
    {
        $a = $this->player(); $b = $this->player();
        $l4 = (float) LevelScaleService::platformRatingFrom(4);
        $l5 = (float) LevelScaleService::platformRatingFrom(5);
        // a: уже получал уведомление 12.12 (исключений нет), b: вверх
        DB::table('player_rating_recalcs')->insert(['user_id' => $a->id, 'direction' => 'classic', 'batch' => '20261212_181346', 'rating_before' => 3.0, 'rating_after' => 3.2,
            'notified' => true, 'applied_at' => now()->subDays(1), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->whereIn('id', [$a->id, $b->id])->update(['classic_rating' => $l4 + 0.05]);
        $snap = RatingRecalcAnnouncer::snapshot();
        DB::table('users')->whereIn('id', [$a->id, $b->id])->update(['classic_rating' => $l5 + 0.05]);
        $r = app(RatingRecalcAnnouncer::class)->autoNotify($snap);
        $this->assertSame(2, $r['notified']);
        foreach ([$a, $b] as $u) {
            $n = $this->autoNotes($u)->first();
            $this->assertSame('Мы обновили расчёт рейтинга', $n->title);
            $this->assertStringContainsString('счёт каждой партии', $n->body);
            $this->assertStringNotContainsString('вырос', $n->title . $n->body);
        }
        $this->assertDatabaseHas('app_settings', ['key' => RatingRecalcAnnouncer::INTRO_KEY]);
        // следующий пересчёт — обычные тексты, а окно 7 дней уже открыто (повторная смена не шлётся)
        $r2 = $this->auto($b, 'classic', $l5 + 0.05, (float) LevelScaleService::platformRatingFrom(6) + 0.05, null, false);
        $this->assertSame(1, $r2['rate_limited']);
        $this->assertSame(0, $r2['notified']);
    }

    public function test_deferred_level_change_sent_after_window_if_final_level_differs_from_last_told(): void
    {
        $u = $this->player();
        $f = fn (int $l) => (float) LevelScaleService::platformRatingFrom($l);
        $t0 = now()->startOfSecond();
        $this->auto($u, 'classic', $f(4) + 0.05, $f(5) + 0.05, $t0);                                  // уведомили: 4 → 5
        $r = $this->auto($u, 'classic', $f(5) + 0.05, $f(6) + 0.05, $t0->copy()->addDays(2));         // подавлено окном
        $this->assertSame(1, $r['rate_limited']);
        $this->assertSame(1, $this->autoNotes($u)->count());
        $a = app(RatingRecalcAnnouncer::class);
        $this->assertSame(1, $a->flushDeferred(null, $t0->copy()->addDays(5))['waiting'], 'окно ещё не прошло');
        $this->assertSame(1, $this->autoNotes($u)->count());
        $this->assertSame(1, $a->flushDeferred(null, $t0->copy()->addDays(8))['notified'], 'окно прошло, уровень 6 ≠ последнему сообщённому 5');
        $this->assertSame(2, $this->autoNotes($u)->count());
        $this->assertSame(0, $a->flushDeferred(null, $t0->copy()->addDays(9))['checked'], 'повторно не шлём');
    }

    public function test_deferred_not_sent_if_level_returned_to_last_told(): void
    {
        $u = $this->player();
        $f = fn (int $l) => (float) LevelScaleService::platformRatingFrom($l);
        $t0 = now()->startOfSecond();
        $this->auto($u, 'classic', $f(4) + 0.05, $f(5) + 0.05, $t0);                                  // уведомили: 4 → 5
        $this->auto($u, 'classic', $f(5) + 0.05, $f(6) + 0.05, $t0->copy()->addDays(2));              // подавлено (6)
        DB::table('users')->where('id', $u->id)->update(['classic_rating' => $f(5) + 0.10]);          // потом вернулся на 5
        $r = app(RatingRecalcAnnouncer::class)->flushDeferred(null, $t0->copy()->addDays(8));
        $this->assertSame(0, $r['notified']);
        $this->assertSame(1, $r['returned']);
        $this->assertSame(1, $this->autoNotes($u)->count(), 'вернулся к уровню, о котором уже знает — не шлём');
    }

    public function test_launch_snapshot_and_rollback_restores_without_notifying_and_refuses_with_flags_on(): void
    {
        $u = $this->player(['classic_rating' => 3.40, 'classic_level' => 4]);
        \Illuminate\Support\Facades\Artisan::call('ratings:snapshot', ['--batch' => 'pre_v2_launch']);
        $this->assertFileExists(storage_path('app/rating-snapshots/pre_v2_launch.json.gz'));
        $this->assertSame(1, DB::table('player_rating_snapshots')->where('batch', 'pre_v2_launch')->where('user_id', $u->id)->count());
        @unlink(storage_path('app/rating-snapshots/pre_v2_launch.json.gz'));

        DB::table('users')->where('id', $u->id)->update(['classic_rating' => 5.10, 'classic_level' => 6]);   // «запуск» поменял
        $notes = DB::table('user_notifications')->count();
        config(['rating.model_v2' => true]);
        $this->assertSame(1, \Illuminate\Support\Facades\Artisan::call('ratings:launch-rollback'), 'при включённом v2 откат отказывается');
        config(['rating.model_v2' => false, 'rating.auto_level_notify' => true]);
        $this->assertSame(1, \Illuminate\Support\Facades\Artisan::call('ratings:launch-rollback'), 'и при включённом auto_level_notify');
        $this->assertEquals(5.10, (float) DB::table('users')->where('id', $u->id)->value('classic_rating'));

        config(['rating.auto_level_notify' => false]);
        // следы запуска: запись ленты и отметка «вводное отправлено» должны исчезнуть
        DB::table('player_rating_recalcs')->insert(['batch' => 'auto_x', 'user_id' => $u->id, 'direction' => 'classic', 'rating_before' => 3.40, 'rating_after' => 5.10, 'notified' => false, 'applied_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('app_settings')->insert(['key' => \App\Services\RatingRecalcAnnouncer::INTRO_KEY, 'value' => now()->toDateTimeString(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('ratings:launch-rollback'));
        $this->assertSame(0, DB::table('player_rating_recalcs')->where('batch', 'auto_x')->count(), 'запись ленты запуска удалена');
        $this->assertFalse(DB::table('app_settings')->where('key', \App\Services\RatingRecalcAnnouncer::INTRO_KEY)->exists(), 'вводное сообщение можно отправить при повторном запуске');
        $this->assertEquals(3.40, (float) DB::table('users')->where('id', $u->id)->value('classic_rating'), 'рейтинг восстановлен из снимка');
        $this->assertSame(4, (int) DB::table('users')->where('id', $u->id)->value('classic_level'));
        $this->assertSame($notes, DB::table('user_notifications')->count(), 'откат не уведомляет игроков');
    }
}
