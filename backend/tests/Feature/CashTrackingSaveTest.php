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
}
