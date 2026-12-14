<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** «Игры рядом со мной» (POST /events/nearby): сортировка по расстоянию, радиус, округление, подпись «~N км», без хранения. */
class EventsNearbyTest extends PgsqlTestCase
{
    private function gameAt(?float $lat, ?float $lng, string $title, int $hours = 30)
    {
        $occ = $this->classic42(['title' => $title, 'starts_in_hours' => $hours]);
        $loc = (int) DB::table('locations')->insertGetId(['name' => 'Зал ' . $title, 'address' => 'ул. ' . $title, 'lat' => $lat, 'lng' => $lng,
            'organizer_id' => $this->organizer()->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('events')->where('id', $occ->event_id)->update(['location_id' => $loc]);

        return $occ;
    }

    public function test_sorted_by_distance_radius_and_rounded_km_label(): void
    {
        $this->gameAt(55.80, 37.62, 'ДалекоЧутьЧуть', 10);   // ~5.6 км → «~10», раньше по времени
        $this->gameAt(55.76, 37.62, 'БлизкоВсего', 50);      // ~1.1 км
        $this->gameAt(56.20, 37.62, 'Средне', 20);           // ~50 км (на границе или чуть дальше)
        $this->gameAt(57.50, 37.62, 'ОченьДалеко', 20);      // ~195 км — вне радиуса
        $this->gameAt(null, null, 'БезКоординат', 20);

        $viewer = $this->makeUser();
        $res = $this->actingAs($viewer)->postJson(route('events.nearby'), ['lat' => 55.7512, 'lng' => 37.6184]);

        $res->assertOk()->assertJson(['ok' => true]);
        $html = str_replace("\u{a0}", ' ', $res->json('html'));
        $this->assertStringContainsString('БлизкоВсего', $html);
        $this->assertStringContainsString('ДалекоЧутьЧуть', $html);
        $this->assertStringNotContainsString('ОченьДалеко', $html);
        $this->assertStringNotContainsString('БезКоординат', $html);
        // ближе — выше, несмотря на более позднее время
        $this->assertLessThan(strpos($html, 'ДалекоЧутьЧуть'), strpos($html, 'БлизкоВсего'));
        // подписи «~N км» (округление: до 2 → «~2», до 5 шаг 1 …)
        $this->assertStringContainsString('~2 км', $html);
        $this->assertStringContainsString('~10 км', $html);
        $this->assertSame('no-store, private', $res->headers->get('Cache-Control'));
    }

    public function test_date_pill_filters_to_that_day_keeping_distance_order(): void
    {
        $near = $this->gameAt(55.76, 37.62, 'ДеньБлиз', 30);
        $far  = $this->gameAt(55.80, 37.62, 'ДеньДалеко', 30);
        $this->gameAt(55.76, 37.62, 'ДругойДень', 100);

        $viewer = $this->makeUser();
        $tz  = \App\Support\DateTime::effectiveUserTz($viewer);
        $day = \Illuminate\Support\Carbon::parse($near->fresh()->starts_at, 'UTC')->setTimezone($tz)->format('Y-m-d');

        $res = $this->actingAs($viewer)->postJson(route('events.nearby'), ['lat' => 55.7512, 'lng' => 37.6184, 'date' => $day])->assertOk();
        $html = $res->json('html');
        $this->assertStringContainsString('ДеньБлиз', $html);
        $this->assertStringContainsString('ДеньДалеко', $html);
        $this->assertStringNotContainsString('ДругойДень', $html);
        $this->assertLessThan(strpos($html, 'ДеньДалеко'), strpos($html, 'ДеньБлиз'));

        $this->actingAs($viewer)->postJson(route('events.nearby'), ['lat' => 55.7512, 'lng' => 37.6184, 'date' => 'вчера'])->assertStatus(422);
    }

    public function test_coordinates_are_rounded_not_stored_and_required(): void
    {
        $this->gameAt(55.76, 37.62, 'Рядом');
        $viewer = $this->makeUser();
        DB::table('users')->where('id', $viewer->id)->update(['geo_sharing' => false]);

        $this->actingAs($viewer)->postJson(route('events.nearby'), ['lat' => 55.7599, 'lng' => 37.6199])->assertOk();
        $this->assertSame(0, DB::table('user_geo')->where('user_id', $viewer->id)->count());

        $this->actingAs($viewer)->postJson(route('events.nearby'), ['lng' => 37.6])->assertStatus(422);
        // GET по этому адресу не существует — координаты не могут оказаться в URL
        $this->actingAs($viewer)->get('/events/nearby?lat=55.7&lng=37.6')->assertStatus(404);
    }

    public function test_guest_can_use_nearby(): void
    {
        $this->gameAt(55.76, 37.62, 'ГостюВидно');
        $this->postJson(route('events.nearby'), ['lat' => 55.75, 'lng' => 37.62])->assertOk()
            ->assertJsonPath('count', 1);
    }

    public function test_empty_state_text(): void
    {
        $res = $this->postJson(route('events.nearby'), ['lat' => -33.0, 'lng' => 151.0])->assertOk();
        $this->assertSame(0, $res->json('count'));
        $this->assertStringContainsString(__('events.nearby_empty'), $res->json('html'));
    }
}
