<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsGameEvents;
use Tests\Support\PgsqlTestCase;

/** Публичный профиль: блок «Оценка уровня игроками» — 8 уровней шкалы, флажок в пределах полосы, название уровня, без эмодзи. */
class LevelVotesBlockTest extends PgsqlTestCase
{
    use BuildsGameEvents;

    private function vote(User $voter, User $target, string $dir, int $level): void
    {
        DB::table('user_level_votes')->insert(['voter_id' => $voter->id, 'target_id' => $target->id, 'direction' => $dir, 'level' => $level, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function page(User $target, ?User $viewer = null): string
    {
        $req = $viewer ? $this->actingAs($viewer) : $this;

        return $req->withHeader('Accept-Language', 'ru')->get(route('users.show', $target->id))->assertOk()->getContent();
    }

    public function test_top_level_average_shows_level_name_and_marker_stays_inside_bar(): void
    {
        $target = $this->makeUser(['profile_completed_at' => now()]);
        $a = $this->makeUser(['profile_completed_at' => now()]);
        $b = $this->makeUser(['profile_completed_at' => now()]);
        $this->vote($a, $target, 'classic', 8);
        $this->vote($b, $target, 'classic', 8);

        $html = $this->page($target);
        $this->assertStringContainsString('Оценка уровня игроками', $html);
        $this->assertStringContainsString('На рейтинг не влияет', $html);
        $this->assertStringContainsString('Средняя:', $html);
        $this->assertStringContainsString('Профи', $html);               // вместо «Средняя: 8»
        $this->assertStringNotContainsString('Средняя: <span class="b-600 cd">8', $html);
        // 8 сегментов полосы (на каждый уровень шкалы)
        preg_match('~<div class="gradient-bar">(.*?)</div>\s*<div class="gradient-overlay-light"~s', $html, $m);
        $this->assertSame(8, substr_count($m[1] ?? '', 'flex:1'));
        // флажок: позиция ограничена краями полосы
        $this->assertMatchesRegularExpression('~gradient-marker" style="left: clamp\(1\.8rem, ([0-9.]+)%, calc\(100% - \.2rem\)\)~', $html);
        preg_match('~gradient-marker" style="left: clamp\(1\.8rem, ([0-9.]+)%~', $html, $p);
        $this->assertLessThanOrEqual(100.0, (float) $p[1]);
    }

    public function test_voter_gets_eight_colored_buttons_and_no_emoji(): void
    {
        $target = $this->makeUser(['profile_completed_at' => now()]);
        $voter = $this->makeUser(['profile_completed_at' => now()]);
        $html = $this->page($target, $voter);
        for ($l = 1; $l <= 8; $l++) {
            $this->assertStringContainsString('name="level" value="' . $l . '"', $html);
        }
        $this->assertDoesNotMatchRegularExpression('~[\x{26AA}\x{26AB}\x{1F7E0}-\x{1F7EB}]~u', $html);
        $this->assertStringContainsString('Выберите уровень', $html);
    }

    public function test_vote_for_level_eight_is_saved_and_shown_as_my_rating(): void
    {
        $target = $this->makeUser(['profile_completed_at' => now()]);
        $voter = $this->makeUser(['profile_completed_at' => now()]);
        $this->actingAs($voter)->post(route('user.vote', $target->id), ['direction' => 'beach', 'level' => 8])->assertRedirect();
        $this->assertSame(8, (int) DB::table('user_level_votes')->where('voter_id', $voter->id)->where('target_id', $target->id)->value('level'));
        $html = $this->page($target, $voter);
        $this->assertStringContainsString('Ваша оценка', $html);
        $this->assertStringContainsString('lv-vote-btn is-mine', $html);
    }

    public function test_self_state(): void
    {
        $target = $this->makeUser(['profile_completed_at' => now()]);
        $this->assertStringContainsString('Нельзя оценивать себя', $this->page($target, $target));
    }

    public function test_guest_state(): void
    {
        $target = $this->makeUser(['profile_completed_at' => now()]);
        $guest = $this->page($target);
        $this->assertStringContainsString('чтобы оценить', $guest);
        $this->assertStringContainsString('Оценок пока нет', $guest);
        $this->assertStringNotContainsString('name="level" value="1"', $guest);
    }

    public function test_tournament_stats_totals_are_labelled_by_direction(): void
    {
        $src = file_get_contents(base_path('resources/views/user/public.blade.php'));
        $this->assertStringContainsString('Пляжка · Итого', $src);
        $this->assertStringContainsString('Классика · Итого', $src);
    }
}
