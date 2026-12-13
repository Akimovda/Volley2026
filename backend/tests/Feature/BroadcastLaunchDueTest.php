<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** broadcasts:launch-due: запускает только scheduled с наступившим (не старше суток) временем; адресная аудитория (meta.audience_user_ids). */
class BroadcastLaunchDueTest extends PgsqlTestCase
{
    private function bc(string $status, $scheduledAt, ?array $ids): int
    {
        return (int) DB::table('broadcasts')->insertGetId([
            'created_by' => $this->organizer()->id, 'name' => 'T', 'title' => 'T', 'body' => 'B',
            'filters_json' => '[]', 'channels_json' => json_encode(['in_app']),
            'status' => $status, 'scheduled_at' => $scheduledAt,
            'meta' => $ids === null ? null : json_encode(['audience_user_ids' => $ids]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_launches_only_due_recent_scheduled_and_only_for_listed_users(): void
    {
        $a = $this->makeUser(); $b = $this->makeUser(); $c = $this->makeUser();
        $due = $this->bc('scheduled', now()->subMinutes(2), [$a->id]);
        $old = $this->bc('scheduled', now()->subDays(2), [$b->id]);        // «забытая» — не запускаем
        $future = $this->bc('scheduled', now()->addHour(), [$b->id]);
        $draft = $this->bc('draft', now()->subMinute(), [$b->id]);
        $empty = $this->bc('scheduled', now()->subMinute(), []);           // пустой список — никому

        $this->artisan('broadcasts:launch-due')->assertSuccessful();

        $this->assertSame('sent', DB::table('broadcasts')->where('id', $due)->value('status'));
        $this->assertSame([$a->id], DB::table('broadcast_recipients')->where('broadcast_id', $due)->pluck('user_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $a->id)->where('type', 'admin_broadcast')->count());
        $this->assertSame(0, DB::table('user_notifications')->where('user_id', $b->id)->where('type', 'admin_broadcast')->count());
        foreach ([$old => 'scheduled', $future => 'scheduled', $draft => 'draft'] as $id => $st) {
            $this->assertSame($st, DB::table('broadcasts')->where('id', $id)->value('status'));
        }
        $this->assertSame(0, DB::table('broadcast_recipients')->where('broadcast_id', $empty)->count());
        $this->assertSame(0, DB::table('user_notifications')->where('user_id', $c->id)->where('type', 'admin_broadcast')->count());

        // повторный запуск ничего не делает (уже sent)
        $this->artisan('broadcasts:launch-due')->assertSuccessful();
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $a->id)->where('type', 'admin_broadcast')->count());
    }
}
