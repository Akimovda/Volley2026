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
}
