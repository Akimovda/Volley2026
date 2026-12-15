<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Payment;
use App\Models\UserRestriction;
use App\Services\DebtorIdentityGuard;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** Бан/долг удалённого аккаунта переезжает на новый аккаунт с тем же идентификатором входа (хранятся только хеши). */
class DebtorIdentityGuardTest extends PgsqlTestCase
{
    private function debtor(string $tg, string $email): array
    {
        $occ = $this->classic42(['starts_in_hours' => -5, 'paid' => true, 'payment_method' => 'cash', 'price_minor' => 50000]);
        $event = Event::find($occ->event_id);
        $u = $this->makeUser(['telegram_id' => $tg, 'email' => $email]);
        $reg = $this->seatDirect($occ, null, $u);
        $pay = Payment::create(['user_id' => $u->id, 'organizer_id' => $event->organizer_id, 'event_id' => $event->id, 'occurrence_id' => $occ->id,
            'registration_id' => $reg->id, 'method' => 'cash', 'status' => 'pending', 'amount_minor' => 50000, 'currency' => 'RUB',
            'cash_ban_deadline_at' => now()->subHour(), 'cash_banned_at' => now()->subMinutes(30)]);
        $ban = UserRestriction::create(['user_id' => $u->id, 'scope' => 'organizer', 'organizer_id' => $event->organizer_id, 'ends_at' => null, 'reason' => 't']);

        return [$u, $pay, $ban, $event];
    }

    private function anonymizeAndDelete($u): void
    {
        $u->forceFill(['telegram_id' => null, 'email' => 'deleted_' . $u->id . '@deleted.volleyplay.club', 'last_name' => null, 'first_name' => null])->save();
        $u->delete();
    }

    public function test_capture_stores_only_hashes_and_moves_ban_and_debt_to_new_account(): void
    {
        [$u, $pay, $ban] = $this->debtor('777001', 'dolg@example.com');
        $this->assertGreaterThan(0, DebtorIdentityGuard::captureOnDelete($u));
        $this->anonymizeAndDelete($u);

        $dump = json_encode(DB::table('debtor_identity_hashes')->get());
        $this->assertStringNotContainsString('777001', $dump);
        $this->assertStringNotContainsString('dolg@example.com', $dump);
        $this->assertStringNotContainsString((string) $u->id . '"', str_replace('"id":' . $ban->id, '', $dump), 'id аккаунта не хранится');

        $new = $this->makeUser(['telegram_id' => '777001']);

        $this->assertSame($new->id, (int) $pay->fresh()->user_id);
        $this->assertSame($new->id, (int) $ban->fresh()->user_id);
        $this->assertSame(0, DB::table('debtor_identity_hashes')->count(), 'после переноса хеши удалены');
        $this->assertTrue(DB::table('user_notifications')->where('user_id', $new->id)->where('type', 'cash_payment_banned')->exists());
    }

    public function test_new_account_with_other_identifiers_is_untouched_and_anonymization_does_not_self_transfer(): void
    {
        [$u, $pay, $ban] = $this->debtor('777002', 'dolg2@example.com');
        DebtorIdentityGuard::captureOnDelete($u);
        $this->anonymizeAndDelete($u);
        $this->assertGreaterThan(0, DB::table('debtor_identity_hashes')->count(), 'анонимизация не «возвращает» сама себя');

        $this->makeUser(['telegram_id' => '999999']);
        $this->assertSame($u->id, (int) $pay->fresh()->user_id);
        $this->assertGreaterThan(0, DB::table('debtor_identity_hashes')->count());
    }

    public function test_identifier_linked_later_also_matches_and_no_capture_without_debt(): void
    {
        [$u, $pay] = $this->debtor('777003', 'dolg3@example.com');
        DebtorIdentityGuard::captureOnDelete($u);
        $clean = $this->makeUser(['telegram_id' => '555555']);
        $this->assertSame(0, DebtorIdentityGuard::captureOnDelete($clean), 'без бана и долга хеши не сохраняем');

        $this->anonymizeAndDelete($u);
        $other = $this->makeUser();
        $other->forceFill(['telegram_id' => '777003'])->save();   // привязка провайдера позже
        $this->assertSame(0, DB::table('debtor_identity_hashes')->count());
        $this->assertSame($other->id, (int) $pay->fresh()->user_id);
    }

    public function test_email_only_match_does_not_transfer_but_asks_admin_once_and_admin_can_transfer(): void
    {
        if (!\App\Models\User::find(1)) {
            $this->makeUser()->forceFill(['id' => 1])->saveQuietly();   // владелец (id=1) получает уведомление
        }
        [$u, $pay, $ban] = $this->debtor('777007', 'dolg7@example.com');
        DebtorIdentityGuard::captureOnDelete($u);
        $this->anonymizeAndDelete($u);

        $other = $this->makeUser(['telegram_id' => '888001']);
        $other->update(['email' => 'DOLG7@example.com']);   // регистр не важен, но это только email
        $other->update(['first_name' => 'Х']);

        $this->assertSame($u->id, (int) $pay->fresh()->user_id, 'долг не перенесён');
        $this->assertSame($u->id, (int) $ban->fresh()->user_id, 'бан не перенесён');
        $this->assertGreaterThan(0, DB::table('debtor_identity_hashes')->count(), 'группа остаётся для ручного решения');
        $n = DB::table('user_notifications')->where('user_id', 1)->where('type', 'banned_user_returned')->get();
        $this->assertCount(1, $n, 'админу — одно уведомление, без повторов');
        $this->assertStringContainsString('Перенести', json_encode($n->first(), JSON_UNESCAPED_UNICODE));
        $this->assertFalse(DB::table('user_notifications')->where('user_id', $other->id)->where('type', 'cash_payment_banned')->exists());

        $key = DB::table('debtor_identity_hashes')->value('capture_key');
        $this->assertTrue(DebtorIdentityGuard::transferManually($other, $key));
        $this->assertSame($other->id, (int) $pay->fresh()->user_id);
        $this->assertSame($other->id, (int) $ban->fresh()->user_id);
        $this->assertSame(0, DB::table('debtor_identity_hashes')->count());
    }

    public function test_phone_only_match_does_not_transfer(): void
    {
        [$u, $pay] = $this->debtor('777008', 'dolg8@example.com');
        $u->forceFill(['phone' => '+79001112233'])->save();
        DebtorIdentityGuard::captureOnDelete($u);
        $this->anonymizeAndDelete($u);
        $other = $this->makeUser(['telegram_id' => '888002']);
        $other->update(['phone' => '89001112233']);
        $this->assertSame($u->id, (int) $pay->fresh()->user_id);
    }

    public function test_prune_removes_expired_or_settled_keeps_active(): void
    {
        [$a, $payA, $banA] = $this->debtor('777004', 'a@example.com');
        [$b, $payB, $banB] = $this->debtor('777005', 'b@example.com');
        [$c, $payC, $banC] = $this->debtor('777006', 'c@example.com');
        foreach ([$a, $b, $c] as $x) {
            DebtorIdentityGuard::captureOnDelete($x);
        }
        // a — срок вышел; b — долг оплачен и бан снят; c — активен
        DB::table('debtor_identity_hashes')->where('capture_key', DB::table('debtor_identity_hashes')->orderBy('id')->value('capture_key'))->update(['expires_at' => now()->subDay()]);
        $payB->update(['status' => 'paid']);
        $banB->update(['ends_at' => now()]);

        DebtorIdentityGuard::prune();

        $this->assertSame(1, DB::table('debtor_identity_hashes')->distinct()->count('capture_key'));
        $this->assertSame(DebtorIdentityGuard::hash('tg', '777006'), DB::table('debtor_identity_hashes')->where('id_type', 'tg')->value('id_hash'));
    }
}
