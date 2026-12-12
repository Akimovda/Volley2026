<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\User;
use App\Support\BrandAccess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsGameEvents;
use Tests\Support\PgsqlTestCase;

/** White label: организаторские функции в приложении бренда — только владельцу бренда, помощникам и админу. */
class BrandOrganizerAccessTest extends PgsqlTestCase
{
    use BuildsGameEvents;

    private const UA_BRAND = 'Mozilla/5.0 (iPhone) SVSVolleyApp/1.0';
    private const UA_MAIN = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 Version/17.5 Mobile/15E148 Safari/604.1';

    private Brand $svs;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Brand::query()->where('is_default', true)->exists()) {
            Brand::query()->create(['slug' => 'volleyplay', 'ua_suffix' => 'VolleyPlayApp', 'display_name' => 'VolleyPlay', 'site_title' => 'VolleyPlay', 'is_default' => true]);
        }
        $this->svs = Brand::query()->firstOrCreate(['slug' => 'svsvolley'], ['ua_suffix' => 'SVSVolleyApp', 'display_name' => 'SVS', 'site_title' => 'SVS', 'is_default' => false]);
        Cache::forget('brands.all');
    }

    private function u(array $a = []): User
    {
        return $this->makeUser(array_merge(['profile_completed_at' => now()], $a));
    }

    private function owner(): User
    {
        return $this->u(['role' => 'organizer', 'brand_id' => $this->svs->id]);
    }

    private function helperOf(User $owner, string $role = 'staff'): User
    {
        $h = $this->u(['role' => $role]);
        DB::table('organizer_staff')->insert(['organizer_id' => $owner->id, 'staff_user_id' => $h->id, 'created_at' => now(), 'updated_at' => now()]);

        return $h;
    }

    private function as(User $u, string $ua)
    {
        return $this->actingAs($u)->withHeader('User-Agent', $ua);
    }

    public function test_owner_helper_and_admin_keep_access_in_brand(): void
    {
        $owner = $this->owner();
        $helper = $this->helperOf($owner);
        $helperOrg = $this->helperOf($owner, 'organizer');
        $admin = $this->u(['role' => 'admin']);
        foreach ([$owner, $helper, $helperOrg, $admin] as $u) {
            $this->assertTrue(BrandAccess::actsAsOrganizer($u, $this->svs), 'user ' . $u->id);
            $this->as($u, self::UA_BRAND)->get('/events/create')->assertOk();
            $this->as($u, self::UA_BRAND)->get('/my/events')->assertOk();
        }
        $this->as($owner, self::UA_BRAND)->get('/org/dashboard')->assertOk();
    }

    public function test_foreign_organizer_is_a_regular_player_in_brand(): void
    {
        $foreign = $this->u(['role' => 'organizer']);
        $this->assertFalse(BrandAccess::actsAsOrganizer($foreign, $this->svs));
        foreach (['/events/create', '/events/create/event_management', '/org/dashboard', '/org/minors', '/my/events', '/organizer/become', '/organizer/locations/create'] as $path) {
            $this->as($foreign, self::UA_BRAND)->get($path)->assertRedirect('/events');
        }
        $this->as($foreign, self::UA_BRAND)->getJson('/events/create')->assertForbidden();
        // личные страницы — полные
        $this->as($foreign, self::UA_BRAND)->get('/profile/settings')->assertOk();
        $this->as($foreign, self::UA_BRAND)->get('/profile')->assertOk();
    }

    public function test_helper_of_foreign_brand_owner_and_other_brand_owner_have_no_access(): void
    {
        $other = $this->u(['role' => 'organizer']); // без бренда (основной)
        $helperOfOther = $this->helperOf($other);
        $this->as($helperOfOther, self::UA_BRAND)->get('/events/create')->assertRedirect('/events');
        $this->as($other, self::UA_BRAND)->get('/events/create')->assertRedirect('/events');
    }

    public function test_regular_player_has_no_become_organizer_window_in_brand(): void
    {
        $player = $this->u(['role' => 'user']);
        $this->as($player, self::UA_BRAND)->get('/organizer/become')->assertRedirect('/events');
        $this->as($player, self::UA_BRAND)->get('/events/create')->assertRedirect('/events');
        $html = $this->as($player, self::UA_BRAND)->get('/events')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="organizer-become-modal"', $html);
        $this->assertStringNotContainsString('data-target="organizer-become-modal"', $html);
        // основное приложение: окно и пункт на месте
        $main = $this->as($player, self::UA_MAIN)->get('/events')->assertOk()->getContent();
        $this->assertStringContainsString('id="organizer-become-modal"', $main);
        $this->as($player, self::UA_MAIN)->get('/organizer/become')->assertOk();
    }

    public function test_menu_hides_organizer_column_for_foreign_organizer_in_brand(): void
    {
        $owner = $this->owner();
        $foreign = $this->u(['role' => 'organizer']);
        $title = __('ui.org_menu_title');
        $this->assertStringContainsString($title, $this->as($owner, self::UA_BRAND)->get('/events')->assertOk()->getContent());
        $this->assertStringNotContainsString($title, $this->as($foreign, self::UA_BRAND)->get('/events')->assertOk()->getContent());
        // основное приложение — как раньше
        $this->assertStringContainsString($title, $this->as($foreign, self::UA_MAIN)->get('/events')->assertOk()->getContent());
        $this->assertStringNotContainsString('role-organizer', $this->as($foreign, self::UA_BRAND)->get('/events')->getContent() ?: '') ;
    }

    public function test_main_app_is_unchanged_for_every_organizer(): void
    {
        $foreign = $this->u(['role' => 'organizer']);
        $owner = $this->owner();
        $helper = $this->helperOf($owner);
        foreach ([$foreign, $owner, $helper] as $u) {
            $this->as($u, self::UA_MAIN)->get('/events/create')->assertOk();
            $this->as($u, self::UA_MAIN)->get('/my/events')->assertOk();
        }
    }

    public function test_org_dashboard_closed_for_regular_player(): void
    {
        $player = $this->u(['role' => 'user']);
        $this->as($player, self::UA_MAIN)->get('/org/dashboard')->assertRedirect(route('profile.dashboard'));
        $org = $this->u(['role' => 'organizer']);
        $this->as($org, self::UA_MAIN)->get('/org/dashboard')->assertOk();
    }

    public function test_organizer_path_matcher_ignores_public_organizer_pages(): void
    {
        $this->assertTrue(BrandAccess::isOrganizerPath('events/create'));
        $this->assertTrue(BrandAccess::isOrganizerPath('/events/create/event_management/5/edit'));
        $this->assertTrue(BrandAccess::isOrganizerPath('org/minors'));
        $this->assertTrue(BrandAccess::isOrganizerPath('my/events'));
        $this->assertFalse(BrandAccess::isOrganizerPath('events/create-something-else'));
        $this->assertFalse(BrandAccess::isOrganizerPath('organizer/12/tournaments'));
        $this->assertFalse(BrandAccess::isOrganizerPath('events'));
        $this->assertFalse(BrandAccess::isOrganizerPath('organization'));
    }
}
