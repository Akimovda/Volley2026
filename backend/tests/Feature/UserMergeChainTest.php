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

    /** Слияние переносит наличный долг и бан организатора на основной аккаунт, дубль на общей дате не плодит. */
    public function test_merge_moves_cash_debt_and_organizer_ban(): void
    {
        $occ = $this->classic42(['starts_in_hours' => -5, 'paid' => true, 'payment_method' => 'cash', 'price_minor' => 50000]);
        $occ2 = $this->classic42(['starts_in_hours' => -3, 'paid' => true, 'payment_method' => 'cash', 'price_minor' => 50000]);
        [$primary, $secondary] = [$this->makeUser(), $this->makeUser()];
        $org = (int) \App\Models\Event::find($occ->event_id)->organizer_id;

        // долг secondary на occ (primary там не записан — запись переезжает) и на occ2 (записаны оба — конфликт)
        $regS1 = $this->seatDirect($occ, null, $secondary);
        $regS2 = $this->seatDirect($occ2, null, $secondary);
        $regP2 = $this->seatDirect($occ2, null, $primary);
        $mk = fn ($reg, $o, $u) => \App\Models\Payment::create(['user_id' => $u->id, 'organizer_id' => $org, 'event_id' => $o->event_id,
            'occurrence_id' => $o->id, 'registration_id' => $reg->id, 'method' => 'cash', 'status' => 'pending', 'amount_minor' => 50000,
            'currency' => 'RUB', 'cash_ban_deadline_at' => now()->subHour(), 'cash_banned_at' => now()->subMinutes(30)]);
        $pS1 = $mk($regS1, $occ, $secondary);
        $pS2 = $mk($regS2, $occ2, $secondary);
        $pP2 = $mk($regP2, $occ2, $primary);
        \App\Models\UserRestriction::create(['user_id' => $secondary->id, 'scope' => 'organizer', 'organizer_id' => $org, 'ends_at' => null, 'reason' => 't']);

        $this->assertCount(1, app(UserMergeService::class)->statsFor($secondary->id)['bans'], 'бан виден на странице слияния');

        $this->merge($primary, $secondary);

        $this->assertSame($primary->id, (int) $pS1->fresh()->user_id);
        $this->assertSame('pending', $pS1->fresh()->status);
        $this->assertSame('cancelled', $pS2->fresh()->status, 'дубль на общей дате гасится');
        $this->assertSame('pending', $pP2->fresh()->status);
        $this->assertTrue(\App\Models\UserRestriction::where('user_id', $primary->id)->where('scope', 'organizer')->whereNull('ends_at')->exists(), 'бан переехал');
        // долг primary по occ после слияния «живой»
        $this->assertTrue(\App\Models\Payment::withLiveCashDebt()->where('id', $pS1->id)->exists());
    }
}
