<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** Глобальный view-composer: уведомления шапки считаются один раз на запрос, а не на каждый шаблон/компонент. */
class HeaderNotificationsQueriesTest extends PgsqlTestCase
{
    public function test_header_notifications_loaded_once_per_request(): void
    {
        $u = $this->makeUser(['profile_completed_at' => now()]);
        $n = 0;
        DB::listen(function ($q) use (&$n) { if (str_contains($q->sql, 'user_notifications')) $n++; });
        $this->actingAs($u)->get('/players/teams')->assertOk();
        $this->assertLessThanOrEqual(2, $n, 'счётчик + 5 последних: не больше двух запросов на страницу');
        $this->assertGreaterThanOrEqual(1, $n);
    }
}
