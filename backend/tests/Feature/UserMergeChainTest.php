<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UserMergeService;
use Tests\Support\PgsqlTestCase;

/** Цепочки слияний: A→B, затем B→C ⇒ A→C; слияние в слитый/удалённый аккаунт запрещено. */
class UserMergeChainTest extends PgsqlTestCase
{
    private function merge(User $p, User $s): void
    {
        $actor = $this->makeUser();
        $this->actingAs($actor); // AdminAuditLogger пишет автора из текущей сессии
        app(UserMergeService::class)->merge($p->fresh(), $s->fresh(), $actor);
    }

    public function test_chain_is_repointed_to_final_account(): void
    {
        [$a, $b, $c] = [$this->makeUser(), $this->makeUser(), $this->makeUser()];
        $this->merge($b, $a);
        $this->assertSame($b->id, (int) User::withTrashed()->find($a->id)->merged_into_user_id);
        $this->merge($c, $b);
        $this->assertSame($c->id, (int) User::withTrashed()->find($a->id)->merged_into_user_id);
        $this->assertSame($c->id, (int) User::withTrashed()->find($b->id)->merged_into_user_id);
    }

    public function test_merge_into_merged_or_deleted_account_is_refused(): void
    {
        [$a, $b, $c, $d] = [$this->makeUser(), $this->makeUser(), $this->makeUser(), $this->makeUser()];
        $this->merge($b, $a);
        try {
            $this->merge($a, $c); // a уже слит в b
            $this->fail('merge into merged account must throw');
        } catch (\InvalidArgumentException $e) {
            $this->assertNotNull($e->getMessage());
        }
        $d->delete(); // мягкое удаление
        $this->expectException(\InvalidArgumentException::class);
        $this->merge($d, $c);
    }
}
