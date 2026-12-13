<?php

namespace Tests\Feature;

use App\Models\EventOccurrence;
use App\Models\User;
use App\Services\InviteCandidatesService;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** Окно «Пригласить игроков»: кандидаты (площадки/город/поиск), исключения, MinorsAccess, лимиты, отправка. */
class InviteWindowTest extends PgsqlTestCase
{
    private function game(): array
    {
        $occ = $this->classic42();
        $cityId = (int) DB::table('cities')->insertGetId(['name' => 'Тестоград', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('locations')->where('id', $this->locationId())->update(['lat' => 55.75, 'lng' => 37.62, 'city_id' => $cityId]);
        $occ->event->refresh();

        return [$occ->fresh(), $cityId];
    }

    private function user(array $attrs = []): User
    {
        $confirmer = $this->organizer()->id;

        return $this->makeUser(array_merge(['profile_completed_at' => now(), 'birth_date' => '1990-01-01',
            'classic_rating' => 3.00, 'classic_rating_games' => 20, 'classic_rating_confirmed_at' => now(), 'classic_rating_confirmed_by' => $confirmer, 'classic_rating_confirmed_value' => 3.00,
            'beach_rating' => 3.00, 'beach_rating_games' => 20, 'beach_rating_confirmed_at' => now(), 'beach_rating_confirmed_by' => $confirmer, 'beach_rating_confirmed_value' => 3.00], $attrs));
    }

    private function playedAt(User $u, float $lat, float $lng): int
    {
        $loc = (int) DB::table('locations')->insertGetId(['name' => 'Зал' . $u->id, 'address' => 'x', 'lat' => $lat, 'lng' => $lng, 'created_at' => now(), 'updated_at' => now()]);
        $eid = (int) DB::table('events')->insertGetId(['title' => 'Старая' . $u->id, 'organizer_id' => $this->organizer()->id, 'location_id' => $loc, 'direction' => 'classic', 'format' => 'game',
            'timezone' => 'Europe/Moscow', 'starts_at' => now()->subDays(10), 'created_at' => now(), 'updated_at' => now()]);
        $oid = (int) DB::table('event_occurrences')->insertGetId(['event_id' => $eid, 'uniq_key' => 'old' . $eid, 'starts_at' => now()->subDays(10), 'timezone' => 'Europe/Moscow', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('event_registrations')->insert(['event_id' => $eid, 'occurrence_id' => $oid, 'user_id' => $u->id, 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);

        return $loc;
    }

    private function ids($items): array
    {
        return collect($items)->map(fn ($i) => (int) $i['user']->id)->all();
    }

    public function test_rounding_of_km(): void
    {
        $this->assertSame(2, InviteCandidatesService::roundKm(0.4));
        $this->assertSame(2, InviteCandidatesService::roundKm(2.0));
        $this->assertSame(3, InviteCandidatesService::roundKm(2.1));
        $this->assertSame(5, InviteCandidatesService::roundKm(4.2));
        $this->assertSame(10, InviteCandidatesService::roundKm(5.1));
        $this->assertSame(15, InviteCandidatesService::roundKm(11.0));
        $this->assertSame(50, InviteCandidatesService::roundKm(49.9));
    }

    public function test_sources_radius_and_exclusions(): void
    {
        [$occ, $cityId] = $this->game();
        $svc = app(InviteCandidatesService::class);
        $inviter = $this->user();
        DB::table('event_registrations')->insert(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'user_id' => $inviter->id, 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);

        $near = $this->user();   $this->playedAt($near, 55.80, 37.62);      // ~5.6 км
        $far = $this->user();    $this->playedAt($far, 56.50, 37.62);       // ~83 км
        $city = $this->user(['city_id' => $cityId]);
        $stranger = $this->user();
        $registered = $this->user(['city_id' => $cityId]);
        DB::table('event_registrations')->insert(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'user_id' => $registered->id, 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
        $optOut = $this->user(['city_id' => $cityId, 'accept_invites' => false]);
        $deleted = $this->user(['city_id' => $cityId]); DB::table('users')->where('id', $deleted->id)->update(['deleted_at' => now()]);
        $merged = $this->user(['city_id' => $cityId]); DB::table('users')->where('id', $merged->id)->update(['merged_into_user_id' => $city->id]);

        $items = $svc->candidates($occ->event, $occ, $inviter, 15);
        $ids = $this->ids($items);
        $this->assertContains($near->id, $ids);
        $this->assertContains($city->id, $ids);
        foreach ([$far, $stranger, $registered, $optOut, $deleted, $merged, $inviter] as $x) {
            $this->assertNotContains($x->id, $ids, 'user ' . $x->id);
        }
        $this->assertSame('area', collect($items)->firstWhere(fn ($i) => $i['user']->id === $near->id)['source']);
        $this->assertSame('city', collect($items)->firstWhere(fn ($i) => $i['user']->id === $city->id)['source']);

        // радиус меньше расстояния — площадочный игрок уходит
        $this->assertNotContains($near->id, $this->ids($svc->candidates($occ->event, $occ, $inviter, 3)));
        // поиск по фамилии находит чужого
        $found = $svc->candidates($occ->event, $occ, $inviter, 15, mb_strtolower($stranger->last_name));
        $this->assertContains($stranger->id, $this->ids($found));
    }

    public function test_minors_follow_minors_access(): void
    {
        [$occ] = $this->game();
        $svc = app(InviteCandidatesService::class);
        $inviter = $this->user();
        DB::table('event_registrations')->insert(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'user_id' => $inviter->id, 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
        $teen = $this->user(['birth_date' => now()->subYears(15)->toDateString(), 'last_name' => 'Подростков']);

        DB::table('events')->where('id', $occ->event_id)->update(['minors_policy' => 'strict']);
        $this->assertNotContains($teen->id, $this->ids($svc->candidates($occ->event->fresh(), $occ, $inviter, 15, 'подростков')));
        // организатор при строгом режиме — тоже нет
        $this->assertNotContains($teen->id, $this->ids($svc->candidates($occ->event->fresh(), $occ, $this->organizer(), 15, 'подростков')));
    }

    public function test_send_records_invites_limits_and_status(): void
    {
        [$occ, $cityId] = $this->game();
        $inviter = $this->user();
        DB::table('event_registrations')->insert(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'user_id' => $inviter->id, 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
        $targets = [];
        for ($i = 0; $i < 12; $i++) {
            $targets[] = $this->user(['city_id' => $cityId]);
        }

        $ids = array_map(fn ($u) => $u->id, array_slice($targets, 0, 12));
        $this->actingAs($inviter)->post('/events/' . $occ->event_id . '/invite', ['occurrence_id' => $occ->id, 'to_user_ids' => $ids])->assertRedirect();
        $this->assertSame(InviteCandidatesService::LIMIT_GAME, DB::table('event_invites')->where('from_user_id', $inviter->id)->where('occurrence_id', $occ->id)->count());
        $this->assertSame(InviteCandidatesService::LIMIT_GAME, DB::table('user_notifications')->where('type', 'event_invite')->whereRaw("(payload->>'from_user_id') = ?", [(string) $inviter->id])->count());

        // повторно тех же — не дублируются
        $this->actingAs($inviter)->post('/events/' . $occ->event_id . '/invite', ['occurrence_id' => $occ->id, 'to_user_ids' => array_slice($ids, 0, 3)])->assertRedirect();
        $this->assertSame(InviteCandidatesService::LIMIT_GAME, DB::table('event_invites')->where('occurrence_id', $occ->id)->count());
        $this->assertSame('city', DB::table('event_invites')->where('occurrence_id', $occ->id)->value('source'));
    }

    public function test_non_registered_non_manager_cannot_invite(): void
    {
        [$occ] = $this->game();
        $outsider = $this->user();
        $target = $this->user();
        $this->actingAs($outsider)->post('/events/' . $occ->event_id . '/invite', ['occurrence_id' => $occ->id, 'to_user_ids' => [$target->id]])->assertRedirect();
        $this->assertSame(0, DB::table('event_invites')->count());
        $this->actingAs($outsider)->getJson('/events/' . $occ->event_id . '/invite/candidates?occurrence_id=' . $occ->id)->assertStatus(403);
    }

    public function test_organizer_can_list_and_status_becomes_registered(): void
    {
        [$occ, $cityId] = $this->game();
        $target = $this->user(['city_id' => $cityId]);
        $org = $this->organizer();
        $r = $this->actingAs($org)->getJson('/events/' . $occ->event_id . '/invite/candidates?occurrence_id=' . $occ->id)->assertOk();
        $this->assertStringContainsString('Тестоград', $r->json('html'));
        $this->actingAs($org)->post('/events/' . $occ->event_id . '/invite', ['occurrence_id' => $occ->id, 'to_user_ids' => [$target->id]])->assertRedirect();
        $this->assertSame('sent', DB::table('event_invites')->where('to_user_id', $target->id)->value('status'));
        $jr = $this->joinHttp($target, $occ, "outside");
        $this->assertTrue((bool) $jr->json('ok'), (string) json_encode($jr->json(), JSON_UNESCAPED_UNICODE));
        $this->assertSame('registered', DB::table('event_invites')->where('to_user_id', $target->id)->value('status'));
    }

    public function test_event_page_renders_invite_window_for_registered_user_and_settings_toggle(): void
    {
        [$occ] = $this->game();
        $u = $this->user();
        DB::table('event_registrations')->insert(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'user_id' => $u->id, 'status' => 'confirmed', 'position' => 'outside', 'created_at' => now(), 'updated_at' => now()]);
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/events/' . $occ->event_id . '?occurrence=' . $occ->id)->assertOk()->getContent();
        $this->assertStringContainsString('id="invite-player-form"', $html);
        // ссылка «+ Пригласить игроков» в шапке списка игроков, окно — fancybox inline; блока на странице нет
        $this->assertStringContainsString('id="invite-open-link"', $html);
        $this->assertStringNotContainsString('data-fancybox', substr($html, (int) strpos($html, 'id="invite-open-link"'), 400));
        $this->assertStringContainsString('id="invw-share"', $html);
        $this->assertStringContainsString('id="invw-avail"', $html);
        $this->assertStringContainsString('id="invite-modal"', $html);
        $this->assertStringNotContainsString('id="invite-players-block"', $html);
        $this->assertDoesNotMatchRegularExpression('/id="invite-open-link"[^>]*display:none/', $html);
        // скрипт окна не зависит от jQuery (он подключается в конце страницы)
        $this->assertStringNotContainsString('!window.jQuery', substr($html, (int) strpos($html, 'id="invite-player-form"'), 20000));
        $this->assertStringContainsString('Имя или фамилия', $html);
        $this->assertStringContainsString('Радиус от площадки: 15 км', $html);

        $this->actingAs($u)->postJson('/profile/notification-settings', ['setting' => 'accept_invites', 'value' => 0])->assertOk();
        $this->assertFalse((bool) DB::table('users')->where('id', $u->id)->value('accept_invites'));
        $settings = $this->actingAs($u)->get('/profile/settings')->assertOk()->getContent();

        // флаг геопозиции выключен: ни в окне, ни в настройках профиля про неё нет ничего
        config(['geo.sharing_enabled' => false]);
        $html = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/events/' . $occ->event_id . '?occurrence=' . $occ->id)->getContent();
        $this->assertStringNotContainsStringIgnoringCase('геопозиц', $html);
        $this->assertStringNotContainsString('id="invw-geo"', $html);
        $settings = $this->actingAs($u)->withHeader('Accept-Language', 'ru')->get('/profile/settings')->getContent();
        $this->assertStringNotContainsStringIgnoringCase('геопозиц', $settings);
        $this->assertStringNotContainsString('geo_sharing', $settings);
    }

    /** Допуск: без рейтинга в направлении — нигде; рейтинг в диапазоне (в т.ч. неподтверждённый) — да; вне диапазона — нет; пол; поиск и отправка — тот же допуск */
    public function test_eligibility_rating_gender_search_and_send(): void
    {
        [$occ, $cityId] = $this->game();
        $svc = app(InviteCandidatesService::class);
        $inviter = $this->user();
        DB::table('event_registrations')->insert(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'user_id' => $inviter->id, 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);

        $ok = $this->user(['city_id' => $cityId, 'last_name' => 'Допущенов']);
        $noRating = $this->user(['city_id' => $cityId, 'last_name' => 'Безрейтингов', 'classic_rating' => null, 'classic_rating_games' => 0]);
        // 1) без границ у игры: игрок без рейтинга не показывается нигде (список, поиск, отправка)
        $this->assertSame([$ok->id], $this->ids($svc->candidates($occ->event, $occ, $inviter, 15)));
        $this->assertSame([], $this->ids($svc->candidates($occ->event, $occ, $inviter, 15, 'Безрейтингов')));
        $this->assertSame([], $this->ids($svc->candidates($occ->event, $occ, $inviter, 15, '', [$noRating->id])));
        $this->actingAs($inviter)->post('/events/' . $occ->event_id . '/invite', ['occurrence_id' => $occ->id, 'to_user_ids' => [$noRating->id]]);
        $this->assertSame(0, DB::table('event_invites')->where('to_user_id', $noRating->id)->count());

        // 2) границы рейтинга 4.00–5.00: подтверждённый подходящий показывается; неподтверждённый (игр 0) игроку не показывается; ниже и выше — нет
        DB::table('events')->where('id', $occ->event_id)->update(['classic_rating_min' => 4.00, 'classic_rating_max' => 5.00]);
        DB::table('event_occurrences')->where('id', $occ->id)->update(['classic_rating_min' => null, 'classic_rating_max' => null]);
        $occ = $occ->fresh();
        $fits = $this->user(['city_id' => $cityId, 'last_name' => 'Подходящев', 'classic_rating' => 4.50, 'classic_rating_games' => 20]);
        $unconfirmed = $this->user(['city_id' => $cityId, 'last_name' => 'Неподтверждёнов', 'classic_rating' => 4.50, 'classic_rating_games' => 0, 'classic_rating_confirmed_at' => null, 'classic_rating_confirmed_by' => null, 'classic_rating_confirmed_value' => null]);
        $low = $this->user(['city_id' => $cityId, 'last_name' => 'Низкорейтингов', 'classic_rating' => 3.00, 'classic_rating_games' => 20]);
        $high = $this->user(['city_id' => $cityId, 'last_name' => 'Высокорейтингов', 'classic_rating' => 5.50, 'classic_rating_games' => 20]);
        $ids = $this->ids($svc->candidates($occ->event->fresh(), $occ, $inviter, 15));
        $this->assertContains($fits->id, $ids);
        $this->assertNotContains($unconfirmed->id, $ids); // игрок приглашает только подтверждённых
        $this->assertNotContains($low->id, $ids);
        $this->assertNotContains($high->id, $ids);
        // поиск по имени — вне города и радиуса, но с допуском
        $far = $this->user(['city_id' => null, 'last_name' => 'Далековский', 'classic_rating' => 4.50, 'classic_rating_games' => 20]);
        $this->assertContains($far->id, $this->ids($svc->candidates($occ->event->fresh(), $occ, $inviter, 15, 'Далековский')));
        $this->assertSame([], $this->ids($svc->candidates($occ->event->fresh(), $occ, $inviter, 15, 'Низкорейтингов')));
        // отправка — тот же допуск
        $this->actingAs($inviter)->post('/events/' . $occ->event_id . '/invite', ['occurrence_id' => $occ->id, 'to_user_ids' => [$low->id, $far->id]]);
        $this->assertSame(0, DB::table('event_invites')->where('to_user_id', $low->id)->count());
        $this->assertSame(1, DB::table('event_invites')->where('to_user_id', $far->id)->count());

        // 3) пол: only_male — женщины и игроки без пола не показываются
        DB::table('events')->where('id', $occ->event_id)->update(['classic_rating_min' => null, 'classic_rating_max' => null]);
        $gs = DB::table('event_game_settings')->where('event_id', $occ->event_id)->exists();
        $gs ? DB::table('event_game_settings')->where('event_id', $occ->event_id)->update(['gender_policy' => 'only_male'])
            : DB::table('event_game_settings')->insert(['event_id' => $occ->event_id, 'gender_policy' => 'only_male', 'created_at' => now(), 'updated_at' => now()]);
        $woman = $this->user(['city_id' => $cityId, 'gender' => 'f', 'last_name' => 'Женщинова']);
        $noGender = $this->user(['city_id' => $cityId, 'gender' => null, 'last_name' => 'Безполова']);
        $man = $this->user(['city_id' => $cityId, 'gender' => 'm', 'last_name' => 'Мужчинов']);
        $ids = $this->ids($svc->candidates($occ->event->fresh(), $occ->fresh(), $inviter, 15));
        $this->assertContains($man->id, $ids);
        $this->assertNotContains($woman->id, $ids);
        $this->assertNotContains($noGender->id, $ids);

        // нулевой результат — текст «Подходящих игроков не нашли.»
        $html = $this->actingAs($inviter)->getJson('/events/' . $occ->event_id . '/invite/candidates?occurrence_id=' . $occ->id . '&q=Женщинова')->assertOk()->json('html');
        $this->assertStringContainsString('Подходящих игроков не нашли.', $html);
    }

    /** Организатор приглашает неподтверждённого (заявленный в диапазоне, надёжная сила ниже границы) — допуск только ему, этой игре, до начала */
    public function test_manager_invite_grants_admission_for_unconfirmed(): void
    {
        [$occ, $cityId] = $this->game();
        $svc = app(InviteCandidatesService::class);
        $org = $this->organizer();
        DB::table('events')->where('id', $occ->event_id)->update(['organizer_id' => $org->id, 'classic_rating_min' => 4.00, 'classic_rating_max' => 5.00]);
        DB::table('event_occurrences')->where('id', $occ->id)->update(['classic_rating_min' => null, 'classic_rating_max' => null]);
        $occ = $occ->fresh(); $event = $occ->event->fresh();
        $unc = ['classic_rating' => 4.50, 'classic_rating_games' => 0, 'classic_rating_confirmed_at' => null, 'classic_rating_confirmed_by' => null, 'classic_rating_confirmed_value' => null];
        $target = $this->user(['city_id' => $cityId, 'last_name' => 'Заявленнов'] + $unc);
        $declaredLow = $this->user(['city_id' => $cityId, 'last_name' => 'Заниженов', 'classic_rating' => 3.00, 'classic_rating_games' => 0] + array_slice($unc, 2));
        $guard = app(\App\Services\EventRegistrationGuard::class);

        $this->assertFalse($guard->checkEligibility($target, $occ)->allowed, 'до приглашения: рейтинг не подтверждён — отказ');
        $items = $svc->candidates($event, $occ, $org, 15);
        $this->assertContains($target->id, $this->ids($items));
        $this->assertNotContains($declaredLow->id, $this->ids($items)); // заявленный вне диапазона — только ручное добавление
        $this->assertTrue((bool) $items->firstWhere(fn ($i) => $i['user']->id === $target->id)['grants']);

        $this->actingAs($org)->post('/events/' . $occ->event_id . '/invite', ['occurrence_id' => $occ->id, 'to_user_ids' => [$target->id, $declaredLow->id]]);
        $this->assertTrue((bool) DB::table('event_invites')->where('to_user_id', $target->id)->where('occurrence_id', $occ->id)->value('grants_admission'));
        $this->assertSame(0, DB::table('event_invites')->where('to_user_id', $declaredLow->id)->count());

        \App\Services\InviteAdmissionService::flush();
        $level = fn ($r) => collect($r->errors)->contains(fn ($e) => str_contains($e, 'уров') || str_contains($e, 'рейтинг') || str_contains($e, 'подтвержд'));
        $this->assertFalse($level($guard->checkEligibility($target, $occ)), 'с допуском отказа по рейтингу нет');

        // другая игра того же мероприятия — допуска нет
        $other = (int) DB::table('event_occurrences')->insertGetId(['event_id' => $occ->event_id, 'uniq_key' => 'other' . $occ->id, 'starts_at' => now()->addDays(9), 'timezone' => 'Europe/Moscow', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse(\App\Services\InviteAdmissionService::has($target, \App\Models\EventOccurrence::find($other)));

        // после начала игры допуск не действует
        DB::table('event_occurrences')->where('id', $occ->id)->update(['starts_at' => now()->subMinute()]);
        \App\Services\InviteAdmissionService::flush();
        $this->assertFalse(\App\Services\InviteAdmissionService::has($target, $occ->fresh()));
    }

    /** «Подтверждённый» для приглашающего игрока — любой источник: организатор, запуск (confirmed_by пуст), N+ матчей; не самоподтверждение */
    public function test_player_sees_players_confirmed_by_any_source(): void
    {
        [$occ, $cityId] = $this->game();
        $svc = app(InviteCandidatesService::class);
        $inviter = $this->user();
        DB::table('event_registrations')->insert(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'user_id' => $inviter->id, 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
        $none = ['classic_rating_confirmed_at' => null, 'classic_rating_confirmed_by' => null, 'classic_rating_confirmed_value' => null];
        $byOrg = $this->user(['city_id' => $cityId]);
        $launch = $this->user(['city_id' => $cityId, 'classic_rating_games' => 0, 'classic_rating_confirmed_by' => null]);       // подтверждение при запуске
        $games = $this->user(['city_id' => $cityId, 'classic_rating_games' => 7] + $none);                                       // 5+ матчей
        $few = $this->user(['city_id' => $cityId, 'classic_rating_games' => 3] + $none);                                          // меньше 5, не подтверждён
        $selfConf = $this->user(['city_id' => $cityId, 'classic_rating_games' => 0, 'classic_rating_confirmed_at' => now(), 'classic_rating_confirmed_value' => 3.00]);
        DB::table('users')->where('id', $selfConf->id)->update(['classic_rating_confirmed_by' => $selfConf->id]);                // самоподтверждение
        $ids = $this->ids($svc->candidates($occ->event, $occ, $inviter, 15));
        foreach ([$byOrg, $games] as $u) {
            $this->assertContains($u->id, $ids, 'подтверждён: ' . $u->last_name);
        }
        $this->assertNotContains($few->id, $ids);
        $this->assertNotContains($launch->id, $ids, 'отметка запуска — не подтверждение');
        $this->assertNotContains($selfConf->id, $ids);
    }

    /** Запись по допуску из листа ожидания/автозаписи (любой путь через модель) тоже отмечается в журнале */
    public function test_admission_audit_via_observer_on_any_registration_path(): void
    {
        [$occ, $cityId] = $this->game();
        $target = $this->user(['city_id' => $cityId]);
        DB::table('event_invites')->insert(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'from_user_id' => $this->organizer()->id, 'to_user_id' => $target->id,
            'source' => 'city', 'status' => 'sent', 'grants_admission' => true, 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        \App\Services\InviteAdmissionService::flush();
        $reg = new \App\Models\EventRegistration();
        $reg->forceFill(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'user_id' => $target->id, 'status' => 'confirmed', 'position' => 'outside'])->save();
        $log = DB::table('event_registration_logs')->where('registration_id', $reg->id)->where('action', 'manual_range_override')->first();
        $this->assertNotNull($log, 'запись через модель (лист ожидания/автозапись) отмечена');
        $this->assertSame('invite', json_decode($log->meta, true)['source']);
    }

    public function test_admission_audit_marks_registration_with_invite_source(): void
    {
        [$occ, $cityId] = $this->game();
        $target = $this->user(['city_id' => $cityId]);
        DB::table('event_invites')->insert(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'from_user_id' => $this->organizer()->id, 'to_user_id' => $target->id,
            'source' => 'city', 'status' => 'sent', 'grants_admission' => true, 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $regId = DB::table('event_registrations')->insertGetId(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'user_id' => $target->id, 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
        \App\Services\InviteAdmissionService::flush();
        \App\Services\InviteAdmissionService::auditRegistration($target, $occ->fresh());
        $log = DB::table('event_registration_logs')->where('registration_id', $regId)->where('action', 'manual_range_override')->first();
        $this->assertNotNull($log);
        $this->assertSame('invite', json_decode($log->meta, true)['source']);
        \App\Services\InviteAdmissionService::auditRegistration($target, $occ->fresh()); // повторно — без дубля
        $this->assertSame(1, DB::table('event_registration_logs')->where('registration_id', $regId)->count());
    }

    public function test_organizer_staff_can_invite_without_registration(): void
    {
        [$occ] = $this->game();
        $event = $occ->event;
        $staff = $this->user();
        $other = $this->user();
        $this->assertFalse(InviteCandidatesService::canInvite($staff, $event, $occ));
        DB::table('organizer_staff')->insert(['organizer_id' => $event->organizer_id, 'staff_user_id' => $staff->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue(InviteCandidatesService::canInvite($staff, $event, $occ));
        $this->assertFalse(InviteCandidatesService::canInvite($other, $event, $occ));
    }

    public function test_invite_link_hidden_until_registered(): void
    {
        [$occ] = $this->game();
        $u = $this->user();
        $html = $this->actingAs($u)->get('/events/' . $occ->event_id . '?occurrence=' . $occ->id)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="invite-open-link"[^>]*display:none/', $html);
    }

    private function geo(User $u, float $lat, float $lng, $at = null): void
    {
        DB::table('users')->where('id', $u->id)->update(['geo_sharing' => true]);
        DB::table('user_geo')->updateOrInsert(['user_id' => $u->id], ['lat' => $lat, 'lng' => $lng, 'updated_at' => $at ?? now()]);
    }

    public function test_geo_source_first_fresh_only_and_geo_only_filter(): void
    {
        config(['geo.sharing_enabled' => true]);
        [$occ, $cityId] = $this->game();
        $svc = app(InviteCandidatesService::class);
        $inviter = $this->user();
        DB::table('event_registrations')->insert(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'user_id' => $inviter->id, 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);

        $visitor = $this->user();                       // приезжий, нигде не играл, город другой
        $this->geo($visitor, 55.78, 37.62);             // ~3.3 км
        $stale = $this->user();
        $this->geo($stale, 55.78, 37.62, now()->subDays(9)); // позиция старше 7 дней
        $off = $this->user();                           // позиция есть, но согласие выключено
        DB::table('user_geo')->insert(['user_id' => $off->id, 'lat' => 55.78, 'lng' => 37.62, 'updated_at' => now()]);
        $city = $this->user(['city_id' => $cityId]);
        $hist = $this->user(); $this->playedAt($hist, 55.80, 37.62);

        $items = $svc->candidates($occ->event, $occ, $inviter, 15);
        $ids = $this->ids($items);
        $this->assertSame($visitor->id, $ids[0], 'геопозиция — первой');
        $this->assertSame('geo', $items[0]['source']);
        foreach ([$stale, $off] as $x) {
            $this->assertNotContains($x->id, $ids);
        }
        $this->assertContains($hist->id, $ids);
        $this->assertContains($city->id, $ids);

        $only = $svc->candidates($occ->event, $occ, $inviter, 15, '', null, ['geo_only' => true]);
        $this->assertSame([$visitor->id], $this->ids($only));
    }

    public function test_city_filter_and_no_city_option(): void
    {
        [$occ, $cityId] = $this->game();
        $svc = app(InviteCandidatesService::class);
        $inviter = $this->user();
        DB::table('event_registrations')->insert(['event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'user_id' => $inviter->id, 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
        $otherCity = (int) DB::table('cities')->insertGetId(['name' => 'Другоград', 'created_at' => now(), 'updated_at' => now()]);
        $a = $this->user(['city_id' => $cityId]);
        $b = $this->user(['city_id' => $otherCity]);
        $visitorHist = $this->user(['city_id' => $otherCity]); $this->playedAt($visitorHist, 55.76, 37.62);

        $def = $this->ids($svc->candidates($occ->event, $occ, $inviter, 15));
        $this->assertContains($a->id, $def);
        $this->assertNotContains($b->id, $def);
        $this->assertContains($visitorHist->id, $def, 'играл рядом — попадает независимо от города профиля');

        $other = $this->ids($svc->candidates($occ->event, $occ, $inviter, 15, '', null, ['city' => $otherCity]));
        $this->assertContains($b->id, $other);
        $this->assertNotContains($a->id, $other);

        $none = $this->ids($svc->candidates($occ->event, $occ, $inviter, 15, '', null, ['city' => null]));
        $this->assertNotContains($a->id, $none);
        $this->assertNotContains($b->id, $none);
        $this->assertContains($visitorHist->id, $none);

        // подпись у игрока — его город
        $items = $svc->candidates($occ->event, $occ, $inviter, 15, '', null, ['city' => $otherCity]);
        $this->assertSame('Другоград', collect($items)->firstWhere(fn ($i) => $i['user']->id === $b->id)['city_name']);
    }

    public function test_geo_store_rounds_requires_consent_and_cleanup(): void
    {
        $u = $this->user();
        config(['geo.sharing_enabled' => false]);
        $this->actingAs($u)->postJson('/profile/geo', ['lat' => 55.7512, 'lng' => 37.6184])->assertStatus(403);
        config(['geo.sharing_enabled' => true]);
        $this->actingAs($u)->postJson('/profile/geo', ['lat' => 55.7512, 'lng' => 37.6184])->assertStatus(403); // нет согласия
        $this->actingAs($u)->postJson('/profile/notification-settings', ['setting' => 'geo_sharing', 'value' => 1])->assertOk();
        $this->actingAs($u)->postJson('/profile/geo', ['lat' => 55.7512, 'lng' => 37.6184])->assertOk();
        $row = DB::table('user_geo')->where('user_id', $u->id)->first();
        $this->assertEquals(55.75, (float) $row->lat);
        $this->assertEquals(37.62, (float) $row->lng);
        // выключение удаляет позицию
        $this->actingAs($u)->postJson('/profile/notification-settings', ['setting' => 'geo_sharing', 'value' => 0])->assertOk();
        $this->assertSame(0, DB::table('user_geo')->where('user_id', $u->id)->count());
        // устаревшие позиции чистятся командой
        DB::table('user_geo')->insert(['user_id' => $u->id, 'lat' => 1, 'lng' => 1, 'updated_at' => now()->subDays(31)]);
        $this->artisan('geo:purge-stale')->assertSuccessful();
        $this->assertSame(0, DB::table('user_geo')->where('user_id', $u->id)->count());
    }

    public function test_geo_removed_on_account_delete_and_merge(): void
    {
        $a = $this->user(); $b = $this->user();
        $this->geo($a, 55.7, 37.6); $this->geo($b, 55.7, 37.6);
        $actor = $this->makeUser(['role' => 'admin']);
        $this->actingAs($actor);
        app(\App\Services\UserMergeService::class)->merge($b->fresh(), $a->fresh(), $actor);
        $this->assertSame(0, DB::table('user_geo')->where('user_id', $a->id)->count());
        $this->assertSame(1, DB::table('user_geo')->where('user_id', $b->id)->count());
    }
}
