<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Payment;
use App\Models\UserRestriction;
use App\Services\CashPaymentTrackingService;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** Учёт наличных: сохранение формы не должно сбрасывать бан у неотмеченных неоплативших. */
class CashTrackingSaveTest extends PgsqlTestCase
{
    public function test_saving_form_keeps_other_banned_unpaid(): void
    {
        $occ = $this->classic42(['starts_in_hours' => -2, 'paid' => true, 'payment_method' => 'cash', 'price_minor' => 50000]);
        $event = Event::find($occ->event_id);
        DB::table('events')->where('id', $event->id)->update(['cash_payment_tracking_enabled' => true]);
        $event = $event->fresh();
        $org = $event->organizer_id;

        $users = [];
        foreach (range(1, 3) as $i) {
            $u = $this->makeUser();
            $users[] = $u;
            $reg = $this->seatDirect($occ, null, $u);
            $p = Payment::create(['user_id' => $u->id, 'organizer_id' => $org, 'event_id' => $event->id, 'occurrence_id' => $occ->id,
                'registration_id' => $reg->id, 'method' => 'cash', 'status' => 'pending', 'amount_minor' => 50000, 'currency' => 'RUB',
                'cash_ban_deadline_at' => now()->subHour(), 'cash_banned_at' => now()->subMinutes(30)]);
            UserRestriction::create(['user_id' => $u->id, 'scope' => 'organizer', 'organizer_id' => $org, 'ends_at' => null, 'reason' => 't']);
        }
        $deadlines = Payment::whereIn('user_id', collect($users)->pluck('id'))->pluck('cash_ban_deadline_at', 'user_id')->map->toDateTimeString();

        app(CashPaymentTrackingService::class)->save($event, $occ->fresh(), [$users[0]->id], $event->organizer);

        $active = fn ($u) => UserRestriction::where('user_id', $u->id)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->exists();
        $this->assertFalse($active($users[0]));
        foreach ([1, 2] as $i) {
            $this->assertTrue($active($users[$i]));
            $p = Payment::where('user_id', $users[$i]->id)->first();
            $this->assertNotNull($p->cash_banned_at, 'бан сброшен');
            $this->assertSame($deadlines[$users[$i]->id], $p->cash_ban_deadline_at->toDateTimeString(), 'дедлайн перезапущен');
        }
    }

    public function test_ban_lifted_only_when_no_other_unpaid_cash_debt(): void
    {
        $occ1 = $this->classic42(['starts_in_hours' => -48, 'paid' => true, 'payment_method' => 'cash', 'price_minor' => 50000]);
        $event1 = Event::find($occ1->event_id);
        $org = $event1->organizer_id;
        // второе «событие» того же организатора — отдельное мероприятие
        $occ2 = $this->classic42(['starts_in_hours' => -24, 'paid' => true, 'payment_method' => 'cash', 'price_minor' => 50000]);
        $event2 = Event::find($occ2->event_id);
        DB::table('events')->whereIn('id', [$event1->id, $event2->id])->update(['organizer_id' => $org, 'cash_payment_tracking_enabled' => true]);
        $event1 = $event1->fresh();
        $event2 = $event2->fresh();

        $u = $this->makeUser();
        $pays = [];
        foreach ([[$occ1, $event1], [$occ2, $event2]] as [$o, $e]) {
            $reg = $this->seatDirect($o, null, $u);
            $pays[] = Payment::create(['user_id' => $u->id, 'organizer_id' => $org, 'event_id' => $e->id, 'occurrence_id' => $o->id,
                'registration_id' => $reg->id, 'method' => 'cash', 'status' => 'pending', 'amount_minor' => 50000, 'currency' => 'RUB',
                'cash_ban_deadline_at' => now()->subHour(), 'cash_banned_at' => now()->subMinutes(30)]);
        }
        UserRestriction::create(['user_id' => $u->id, 'scope' => 'organizer', 'organizer_id' => $org, 'ends_at' => null, 'reason' => 't']);
        $active = fn () => UserRestriction::where('user_id', $u->id)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->exists();
        $svc = app(CashPaymentTrackingService::class);

        $svc->save($event1, $occ1->fresh(), [$u->id], $event1->organizer);   // оплатил первое
        $this->assertTrue($active(), 'второе событие не оплачено — бан должен остаться');

        $svc->save($event2, $occ2->fresh(), [$u->id], $event2->organizer);   // оплатил второе
        $this->assertFalse($active(), 'долгов нет — бан снят');
    }

    /** Снятие галочки «оплатил» возвращает pending и сбрасывает org_confirmed. */
    public function test_uncheck_paid_clears_org_confirmed(): void
    {
        $occ = $this->classic42(['starts_in_hours' => -2, 'paid' => true, 'payment_method' => 'cash', 'price_minor' => 50000]);
        $event = Event::find($occ->event_id);
        DB::table('events')->where('id', $event->id)->update(['cash_payment_tracking_enabled' => true]);
        $event = $event->fresh();
        $u = $this->makeUser();
        $reg = $this->seatDirect($occ, null, $u);
        Payment::create([
            'user_id' => $u->id, 'organizer_id' => $event->organizer_id, 'event_id' => $event->id, 'occurrence_id' => $occ->id,
            'registration_id' => $reg->id, 'method' => 'cash', 'status' => 'paid', 'amount_minor' => 50000, 'currency' => 'RUB',
            'org_confirmed' => true, 'org_confirmed_at' => now()->subHour(),
        ]);

        app(CashPaymentTrackingService::class)->save($event, $occ->fresh(), [], $event->organizer);

        $p = Payment::where('user_id', $u->id)->first();
        $this->assertSame('pending', $p->status);
        $this->assertFalse((bool) $p->org_confirmed);
        $this->assertNull($p->org_confirmed_at);
    }

    /** Долг по отменённой после старта записи виден и отметка снимает бан. */
    public function test_cancelled_after_start_debt_can_be_marked_paid(): void
    {
        $occ = $this->classic42(['starts_in_hours' => -5, 'paid' => true, 'payment_method' => 'cash', 'price_minor' => 50000]);
        $event = Event::find($occ->event_id);
        DB::table('events')->where('id', $event->id)->update(['cash_payment_tracking_enabled' => true]);
        $event = $event->fresh();
        $u = $this->makeUser();
        $reg = $this->seatDirect($occ, null, $u);
        $startsAt = \Illuminate\Support\Carbon::parse($occ->getRawOriginal('starts_at'), 'UTC');
        DB::table('event_registrations')->where('id', $reg->id)->update([
            'is_cancelled' => true, 'status' => 'cancelled', 'cancelled_at' => $startsAt->copy()->addHour(),
        ]);
        Payment::create([
            'user_id' => $u->id, 'organizer_id' => $event->organizer_id, 'event_id' => $event->id, 'occurrence_id' => $occ->id,
            'registration_id' => $reg->id, 'method' => 'cash', 'status' => 'pending', 'amount_minor' => 50000, 'currency' => 'RUB',
            'cash_ban_deadline_at' => now()->subHour(), 'cash_banned_at' => now()->subMinutes(30),
        ]);
        UserRestriction::create(['user_id' => $u->id, 'scope' => 'organizer', 'organizer_id' => $event->organizer_id, 'ends_at' => null, 'reason' => 't']);
        $svc = app(CashPaymentTrackingService::class);

        $this->assertCount(1, $svc->cancelledDebtRows($event, $occ->fresh()));

        $svc->save($event, $occ->fresh(), [$u->id], $event->organizer);

        $p = Payment::where('user_id', $u->id)->first();
        $this->assertSame('paid', $p->status);
        $active = UserRestriction::where('user_id', $u->id)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->exists();
        $this->assertFalse($active);
    }

    /** Долг переехал на новый аккаунт: отметка снимает бан у текущего, не у старого. */
    public function test_moved_debt_mark_lifts_ban_on_current_account(): void
    {
        $occ = $this->classic42(['starts_in_hours' => -5, 'paid' => true, 'payment_method' => 'cash', 'price_minor' => 50000]);
        $event = Event::find($occ->event_id);
        DB::table('events')->where('id', $event->id)->update(['cash_payment_tracking_enabled' => true]);
        $event = $event->fresh();
        $old = $this->makeUser();
        $current = $this->makeUser();
        $reg = $this->seatDirect($occ, null, $old);
        $startsAt = \Illuminate\Support\Carbon::parse($occ->getRawOriginal('starts_at'), 'UTC');
        DB::table('event_registrations')->where('id', $reg->id)->update([
            'is_cancelled' => true, 'status' => 'cancelled', 'cancelled_at' => $startsAt->copy()->addHour(),
        ]);
        Payment::create([
            'user_id' => $current->id, 'organizer_id' => $event->organizer_id, 'event_id' => $event->id, 'occurrence_id' => $occ->id,
            'registration_id' => $reg->id, 'method' => 'cash', 'status' => 'pending', 'amount_minor' => 50000, 'currency' => 'RUB',
            'cash_banned_at' => now()->subHour(), 'cash_ban_deadline_at' => now()->subHours(2),
        ]);
        UserRestriction::create(['user_id' => $current->id, 'scope' => 'organizer', 'organizer_id' => $event->organizer_id, 'ends_at' => null, 'reason' => 't']);
        $svc = app(CashPaymentTrackingService::class);
        $rows = $svc->cancelledDebtRows($event, $occ->fresh());

        $this->assertSame($current->id, $rows->first()['payer_id']);

        $svc->save($event, $occ->fresh(), [$current->id], $event->organizer);

        $this->assertSame('paid', Payment::where('user_id', $current->id)->value('status'));
        $active = UserRestriction::where('user_id', $current->id)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->exists();
        $this->assertFalse($active);
    }

    /** Отмена записи ПОСЛЕ старта долг не гасит (бан ставится), ДО старта — гасит. */
    public function test_ban_command_cancellation_after_start_keeps_debt(): void
    {
        $occ = $this->classic42(['starts_in_hours' => -5, 'paid' => true, 'payment_method' => 'cash', 'price_minor' => 50000]);
        $event = Event::find($occ->event_id);
        $org = $event->organizer_id;
        $startsAt = \Illuminate\Support\Carbon::parse($occ->getRawOriginal('starts_at'), 'UTC');

        $mk = function (\Illuminate\Support\Carbon $cancelledAt) use ($occ, $event, $org) {
            $u = $this->makeUser();
            $reg = $this->seatDirect($occ, null, $u);
            DB::table('event_registrations')->where('id', $reg->id)->update(['is_cancelled' => true, 'status' => 'cancelled', 'cancelled_at' => $cancelledAt]);
            Payment::create(['user_id' => $u->id, 'organizer_id' => $org, 'event_id' => $event->id, 'occurrence_id' => $occ->id,
                'registration_id' => $reg->id, 'method' => 'cash', 'status' => 'pending', 'amount_minor' => 50000, 'currency' => 'RUB',
                'cash_ban_deadline_at' => now()->subHour()]);

            return $u;
        };
        $after = $mk($startsAt->copy()->addHour());
        $before = $mk($startsAt->copy()->subHour());
        $deleted = $mk($startsAt->copy()->addHour());
        $deleted->delete();   // soft delete — удалённых не баним

        $this->artisan('payments:ban-unpaid-cash')->assertSuccessful();

        $banned = fn ($u) => UserRestriction::where('user_id', $u->id)->where('scope', 'organizer')->exists();
        $this->assertTrue($banned($after), 'отмена после старта долг не гасит');
        $this->assertFalse($banned($before), 'отмена до старта долг гасит');
        $this->assertFalse($banned($deleted), 'удалённый аккаунт не баним');
    }
}
