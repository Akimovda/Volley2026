<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BroadcastAudienceFilters as F;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsGameEvents;
use Tests\Support\PgsqlTestCase;

/** Рассылки: расширенные фильтры аудитории (город, роль, пол, возраст, уровни, Premium, активность, регистрация, каналы, подростки). */
class BroadcastAudienceFiltersTest extends PgsqlTestCase
{
    use BuildsGameEvents;

    /** @return array<int> id пользователей из $users, попавших под фильтр формы. */
    private function match(array $users, array $form): array
    {
        $ids = collect($users)->map(fn ($u) => $u->id)->all();

        return F::apply(User::query()->whereIn('users.id', $ids), F::normalize($form))->pluck('users.id')->map(fn ($v) => (int) $v)->all();
    }

    private function u(array $a = []): User
    {
        return $this->makeUser(array_merge(['profile_completed_at' => now()], $a));
    }

    public function test_city_filter_uses_city_id_by_name_part(): void
    {
        $spb = DB::table('cities')->insertGetId(['name' => 'Санкт-Петербург', 'created_at' => now(), 'updated_at' => now()]);
        $msk = DB::table('cities')->insertGetId(['name' => 'Москва', 'created_at' => now(), 'updated_at' => now()]);
        $a = $this->u(['city_id' => $spb]); $b = $this->u(['city_id' => $msk]); $c = $this->u(['city_id' => null]);
        $this->assertSame([$a->id], $this->match([$a, $b, $c], ['filter_city' => 'петербург']));
        $this->assertEqualsCanonicalizing([$a->id, $b->id, $c->id], $this->match([$a, $b, $c], ['filter_city' => '']));
    }

    public function test_role_gender_and_trainer_filters(): void
    {
        $player = $this->u(['role' => 'user', 'gender' => 'f']);
        $org = $this->u(['role' => 'organizer', 'gender' => 'm']);
        $staff = $this->u(['role' => 'staff', 'gender' => 'm']);
        $all = [$player, $org, $staff];
        $this->assertSame([$org->id], $this->match($all, ['filter_role' => 'organizer']));
        $this->assertSame([$staff->id], $this->match($all, ['filter_role' => 'staff']));
        $this->assertSame([$player->id], $this->match($all, ['filter_role' => 'player']));
        $this->assertSame([$player->id], $this->match($all, ['filter_gender' => 'f']));
        $this->assertEqualsCanonicalizing([$org->id, $staff->id], $this->match($all, ['filter_gender' => 'm']));
    }

    public function test_age_and_exclude_minors(): void
    {
        $teen = $this->u(['birth_date' => now()->subYears(15)->subDays(10)->toDateString()]);
        $adult = $this->u(['birth_date' => now()->subYears(30)->subDays(10)->toDateString()]);
        $old = $this->u(['birth_date' => now()->subYears(61)->subDays(10)->toDateString()]);
        $none = $this->u(['birth_date' => null]);
        $all = [$teen, $adult, $old, $none];
        $this->assertSame([$adult->id], $this->match($all, ['filter_age_min' => 18, 'filter_age_max' => 40]));
        $this->assertEqualsCanonicalizing([$adult->id, $old->id], $this->match($all, ['filter_age_min' => 18]));
        $this->assertEqualsCanonicalizing([$teen->id], $this->match($all, ['filter_age_max' => 17]));
        // без «не младше 18» подростки в списке; с флагом — только взрослые и без даты рождения
        $this->assertEqualsCanonicalizing([$adult->id, $old->id, $none->id], $this->match($all, ['filter_exclude_minors' => 1]));
    }

    public function test_rating_ranges_by_decimal_rating(): void
    {
        $a = $this->u(['classic_rating' => 3.40, 'beach_rating' => 6.10]);
        $b = $this->u(['classic_rating' => 5.00, 'beach_rating' => null]);
        $c = $this->u(['classic_rating' => null, 'beach_rating' => 2.00]);
        $all = [$a, $b, $c];
        $this->assertSame([$a->id], $this->match($all, ['filter_classic_rating_min' => '2.00', 'filter_classic_rating_max' => '4.50']));
        $this->assertSame([$b->id], $this->match($all, ['filter_classic_rating_min' => '5']));
        $this->assertSame([$a->id], $this->match($all, ['filter_beach_rating_min' => '5,5']));
        $this->assertSame([$c->id], $this->match($all, ['filter_beach_rating_max' => '3.00']));
        // границы включительны; без рейтинга в направлении — не попадает
        $this->assertSame([$a->id], $this->match($all, ['filter_classic_rating_min' => '3.40', 'filter_classic_rating_max' => '3.40']));
        $this->assertSame(['classic_rating_min' => 2.5], F::normalize(['filter_classic_rating_min' => '2,5']));
        $this->assertSame([], F::normalize(['filter_classic_rating_min' => '', 'filter_beach_rating_max' => 'abc']));
    }

    public function test_premium_yes_no(): void
    {
        $p = $this->u(); $this->makePremium($p);
        $n = $this->u();
        $this->assertSame([$p->id], $this->match([$p, $n], ['filter_premium' => 'yes']));
        $this->assertSame([$n->id], $this->match([$p, $n], ['filter_premium' => 'no']));
    }

    public function test_activity_by_registrations_and_no_registrations(): void
    {
        $occ = $this->classic42();
        $recent = $this->u(); $old = $this->u(); $never = $this->u();
        $r1 = $this->seatDirect($occ, null, $recent);
        $r2 = $this->seatDirect($occ, null, $old);
        DB::table('event_registrations')->where('id', $r1->id)->update(['created_at' => now()->subDays(5)]);
        DB::table('event_registrations')->where('id', $r2->id)->update(['created_at' => now()->subDays(100)]);
        $all = [$recent, $old, $never];
        $this->assertSame([$recent->id], $this->match($all, ['filter_reg_within' => 30]));
        $this->assertEqualsCanonicalizing([$old->id, $never->id], $this->match($all, ['filter_no_reg_days' => 30]));
        $this->assertSame([$never->id], $this->match($all, ['filter_no_reg_days' => 365]));
    }

    public function test_joined_range_push_and_channels(): void
    {
        $a = $this->u(['telegram_id' => '111']); $b = $this->u(['vk_id' => '222']); $c = $this->u();
        DB::table('users')->where('id', $a->id)->update(['created_at' => '2026-01-10 10:00:00']);
        DB::table('users')->where('id', $b->id)->update(['created_at' => '2026-06-10 10:00:00']);
        DB::table('users')->where('id', $c->id)->update(['created_at' => '2026-11-10 10:00:00']);
        $all = [$a, $b, $c];
        $this->assertSame([$b->id], $this->match($all, ['filter_joined_from' => '2026-05-01', 'filter_joined_to' => '2026-07-01']));
        $this->assertSame([$a->id], $this->match($all, ['filter_has_telegram' => 1]));
        $this->assertSame([$b->id], $this->match($all, ['filter_has_vk' => 1]));
        DB::table('device_tokens')->insert(['user_id' => $c->id, 'platform' => 'ios', 'token' => 'tok-' . $c->id, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame([$c->id], $this->match($all, ['filter_has_push' => 1]));
    }

    public function test_filters_combine_with_and_and_normalize_drops_empty(): void
    {
        $this->assertSame([], F::normalize(['filter_city' => '  ', 'filter_has_vk' => 0, 'filter_role' => '', 'filter_age_min' => '']));
        $f = F::normalize(['filter_gender' => 'f', 'filter_age_min' => '18', 'filter_has_push' => '1']);
        $this->assertSame(['has_push' => true, 'gender' => 'f', 'age_min' => 18], $f);
        $a = $this->u(['gender' => 'f', 'birth_date' => now()->subYears(25)->toDateString()]);
        $b = $this->u(['gender' => 'm', 'birth_date' => now()->subYears(25)->toDateString()]);
        $this->assertSame([$a->id], $this->match([$a, $b], ['filter_gender' => 'f', 'filter_age_min' => 18]));
    }

    public function test_form_shows_all_filter_fields_and_action_buttons_are_spaced(): void
    {
        $admin = $this->makeUser(['role' => 'admin', 'profile_completed_at' => now()]);
        $html = $this->actingAs($admin)->withHeader('Accept-Language', 'ru')->get(route('admin.broadcasts.create'))->assertOk()->getContent();
        foreach (['filter_city', 'filter_role', 'filter_gender', 'filter_age_min', 'filter_classic_rating_min', 'filter_beach_rating_max', 'filter_premium', 'filter_reg_within', 'filter_no_reg_days', 'filter_joined_from', 'filter_has_push', 'filter_exclude_minors'] as $name) {
            $this->assertStringContainsString('name="' . $name . '"', $html);
        }
        $this->assertStringContainsString('class="ramka bc-actions"', $html);
        $this->assertStringNotContainsString('btn mr-1', $html);
    }

    public function test_preview_audience_endpoint_counts_with_new_filters(): void
    {
        $admin = $this->makeUser(['role' => 'admin', 'profile_completed_at' => now()]);
        $this->u(['gender' => 'f', 'classic_rating' => 4.00]);
        $r = $this->actingAs($admin)->postJson(route('admin.broadcasts.preview_audience'), ['filter_gender' => 'f', 'filter_classic_rating_min' => '3.50', 'filter_classic_rating_max' => '4.50'])->assertOk();
        $this->assertGreaterThanOrEqual(1, $r->json('count'));
        $this->actingAs($admin)->postJson(route('admin.broadcasts.preview_audience'), ['filter_role' => 'hacker'])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('admin.broadcasts.preview_audience'), ['filter_classic_rating_min' => '9'])->assertStatus(422);
    }
}
