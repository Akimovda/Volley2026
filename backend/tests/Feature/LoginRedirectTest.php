<?php

namespace Tests\Feature;

use App\Models\BiometricDevice;
use App\Models\MaxLoginAttempt;
use App\Models\User;
use App\Support\LoginRedirect;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Tests\Support\PgsqlTestCase;

/**
 * Единый возврат после входа: пароль, VK, Яндекс, Google, Apple (web и нативный), Telegram, MAX, TMA, биометрия.
 * Для каждого способа: с intended (вернуть туда), без него (по умолчанию /events; с флагом — /profile), новый игрок → /profile/complete.
 */
class LoginRedirectTest extends PgsqlTestCase
{
    private const INTENDED = '/tournaments/123?tab=teams';

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.login_default_profile' => false]);
    }

    private function player(array $attrs = []): User
    {
        return $this->makeUser(array_merge(['profile_completed_at' => now(), 'email_verified_at' => now()], $attrs));
    }

    /** Выход между запросами одного теста (POST /logout для guest-маршрута входа не всегда успевает сбросить состояние). */
    private function logoutNow(): void
    {
        Cache::flush(); // лимит попыток входа (throttle:login) живёт в кэше
        auth()->guard('web')->logout();
        $this->flushSession();
    }

    private function fakeProvider(string $id, ?string $name = 'Игрок', ?string $email = null): object
    {
        $user = new class($id, $name, $email) {
            public function __construct(private string $id, private ?string $name, private ?string $email) {}
            public function getId() { return $this->id; }
            public function getName() { return $this->name; }
            public function getEmail() { return $this->email; }
            public function getAvatar() { return null; }
            public function getNickname() { return null; }
            public array $user = [];
        };

        return new class($user) {
            public function __construct(private object $u) {}
            public function user() { return $this->u; }
            public function redirect() { return redirect('https://provider.example/authorize?state=st123'); }
            public function __call($m, $a) { return $this; }
        };
    }

    // ───────────── LoginRedirect: безопасность адреса ─────────────

    public function test_sanitize_accepts_only_own_non_service_paths(): void
    {
        $ok = [
            '/tournaments/5'            => url('/tournaments/5'),
            '/events/7?date=2026-12-12' => url('/events/7?date=2026-12-12'),
            url('/events/7#x')          => url('/events/7'),
        ];
        foreach ($ok as $in => $out) {
            $this->assertSame($out, LoginRedirect::sanitize($in), $in);
        }

        $bad = [
            '', null, '   ', 'https://evil.example/phish', '//evil.example/x', '/\\evil.example', 'javascript:alert(1)',
            'https://user:pass@' . parse_url(config('app.url'), PHP_URL_HOST) . '/x',
            '/login', '/login?return=/x', '/logout', '/register', '/auth/vk/callback', '/auth/telegram/callback?id=1',
            '/oauth/callback', '/api/user', '/two-factor-challenge', '/forgot-password', '/reset-password/abc', "/events\r\nSet-Cookie: x=1",
            url('/login'), url('/auth/google/callback'),
            // общие страницы — не адрес возврата (вход оттуда ведёт на адрес по умолчанию)
            '/', '/events', '/events/', '/events?date=2026-12-12', url('/events'), url('/'), '/about', '/help', '/rules',
        ];
        foreach ($bad as $in) {
            $this->assertNull(LoginRedirect::sanitize($in), var_export($in, true));
        }
    }

    public function test_default_url_follows_flag(): void
    {
        $this->assertSame(url('/events'), LoginRedirect::defaultUrl());
        config(['auth.login_default_profile' => true]);
        $this->assertSame(url('/profile'), LoginRedirect::defaultUrl());
        $this->assertSame(url('/profile'), LoginRedirect::resolve('https://evil.example/'));
        $this->assertSame(url('/events/9'), LoginRedirect::resolve('/events/9'));
    }

    // ───────────── пароль (Fortify) ─────────────

    public function test_password_login_with_and_without_intended(): void
    {
        $u = $this->player(['password' => Hash::make('secret-pass-1')]);

        $this->withSession(['url.intended' => url(self::INTENDED)])
            ->post('/login', ['email' => $u->email, 'password' => 'secret-pass-1'])
            ->assertRedirect(url(self::INTENDED));
        $this->logoutNow();

        $this->post('/login', ['email' => $u->email, 'password' => 'secret-pass-1'])->assertRedirect(url('/events'));
        $this->logoutNow();

        config(['auth.login_default_profile' => true]);
        $this->post('/login', ['email' => $u->email, 'password' => 'secret-pass-1'])->assertRedirect(url('/profile'));
        $this->logoutNow();

        // intended на чужой домен / служебный адрес игнорируется
        foreach (['https://evil.example/x', '/login', '/auth/vk/callback'] as $bad) {
            $this->withSession(['url.intended' => $bad])
                ->post('/login', ['email' => $u->email, 'password' => 'secret-pass-1'])
                ->assertRedirect(url('/profile'), 'intended=' . $bad);
            $this->logoutNow();
            $this->assertGuest();
        }
    }

    public function test_guest_hitting_protected_page_gets_intended_and_login_page_passes_it_to_oauth_buttons(): void
    {
        $this->get('/events/create')->assertRedirect();
        $this->assertSame(url('/events/create'), session('url.intended'));

        $html = $this->get('/login')->assertOk()->getContent();
        $this->assertStringContainsString(urlencode(url('/events/create')), $html);
    }

    // ───────────── VK / Яндекс / Google / Apple (web) ─────────────

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}> */
    public static function providers(): array
    {
        return [
            'vk'     => ['vkid',   '/auth/vk/callback',     'vk_id',     '/auth/vk/redirect',     'get'],
            'yandex' => ['yandex', '/auth/yandex/callback', 'yandex_id', '/auth/yandex/redirect', 'get'],
            'google' => ['google', '/auth/google/callback', 'google_id', '/auth/google/redirect', 'get'],
            'apple'  => ['apple',  '/auth/apple/callback',  'apple_id',  '/auth/apple/redirect',  'post'],
        ];
    }

    /** @dataProvider providers */
    public function test_oauth_callback_returns_to_intended_or_default(string $driver, string $cb, string $col, string $start, string $method): void
    {
        $u = $this->player([$col => 'ext-' . $driver . '-1']);
        Socialite::shouldReceive('driver')->with($driver)->andReturn($this->fakeProvider('ext-' . $driver . '-1'));
        $q = ['state' => 'st123', 'code' => 'code123'];

        $call = fn (array $session) => $this->withSession($session)->{$method}($cb . ($method === 'get' ? '?' . http_build_query($q) : ''), $method === 'post' ? $q : []);

        $call(['oauth_return_to' => url(self::INTENDED)])->assertRedirect(url(self::INTENDED));
        $this->logoutNow();

        $call([])->assertRedirect(url('/events'));
        $this->logoutNow();

        config(['auth.login_default_profile' => true]);
        $call([])->assertRedirect(url('/profile'));
        $this->logoutNow();

        // подменённый return_to в сессии не пропускает чужой домен и служебный адрес
        foreach (['https://evil.example/x', '/login', '/auth/vk/callback'] as $bad) {
            $call(['oauth_return_to' => $bad])->assertRedirect(url('/profile'));
            $this->logoutNow();
        }
    }

    /** @dataProvider providers */
    public function test_oauth_new_player_goes_to_profile_complete(string $driver, string $cb, string $col, string $start, string $method): void
    {
        Socialite::shouldReceive('driver')->with($driver)->andReturn($this->fakeProvider('brand-new-' . $driver, 'Новичок', 'new-' . $driver . '@example.invalid'));
        $q = ['state' => 'st123', 'code' => 'code123'];

        $r = $this->withSession(['oauth_return_to' => url(self::INTENDED)])
            ->{$method}($cb . ($method === 'get' ? '?' . http_build_query($q) : ''), $method === 'post' ? $q : []);
        $r->assertRedirect(route('profile.complete'));
    }

    /** @dataProvider providers */
    public function test_oauth_start_remembers_explicit_return_then_intended_then_previous(string $driver, string $cb, string $col, string $start, string $method): void
    {
        Socialite::shouldReceive('driver')->with($driver)->andReturn($this->fakeProvider('x'));

        $this->get($start . '?return=' . urlencode(url('/events/55')))->assertRedirect();
        $this->assertSame(url('/events/55'), session('oauth_return_to'));

        $this->flushSession();
        $this->withSession(['url.intended' => url(self::INTENDED)])->get($start)->assertRedirect();
        $this->assertSame(url(self::INTENDED), session('oauth_return_to'));

        $this->flushSession();
        $this->get($start)->assertRedirect();
        $this->assertSame(url('/events'), session('oauth_return_to'));

        $this->flushSession();
        $this->get($start . '?return=' . urlencode('https://evil.example/x'))->assertRedirect();
        $this->assertSame(url('/events'), session('oauth_return_to'));
    }

    /** @dataProvider providers */
    public function test_oauth_start_from_general_pages_goes_to_default_but_event_card_returns_back(string $driver, string $cb, string $col, string $start, string $method): void
    {
        config(['auth.login_default_profile' => true]);
        Socialite::shouldReceive('driver')->with($driver)->andReturn($this->fakeProvider('x'));

        // стартовая /events: и «предыдущая страница», и явный ?return=
        $this->from(url('/events'))->get($start)->assertRedirect();
        $this->assertSame(url('/profile'), session('oauth_return_to'));
        $this->flushSession();
        $this->get($start . '?return=' . urlencode(url('/events?city=1')))->assertRedirect();
        $this->assertSame(url('/profile'), session('oauth_return_to'));
        $this->flushSession();
        $this->from(url('/'))->get($start)->assertRedirect();
        $this->assertSame(url('/profile'), session('oauth_return_to'));

        // карточка мероприятия — возвращаем обратно на неё
        $this->flushSession();
        $this->from(url('/events/55'))->get($start)->assertRedirect();
        $this->assertSame(url('/events/55'), session('oauth_return_to'));
    }

    public function test_password_login_from_general_pages_goes_to_default_and_event_card_returns(): void
    {
        config(['auth.login_default_profile' => true]);
        $u = $this->makeUser(['password' => bcrypt('secret-pass-1'), 'profile_completed_at' => now()]);
        $this->withSession(['url.intended' => url('/events')])->post('/login', ['email' => $u->email, 'password' => 'secret-pass-1'])->assertRedirect(url('/profile'));
        auth()->logout();
        $this->flushSession();
        $this->withSession(['url.intended' => url('/events/77')])->post('/login', ['email' => $u->email, 'password' => 'secret-pass-1'])->assertRedirect(url('/events/77'));
    }

    // ───────────── Apple (нативный вход в приложении) ─────────────

    private function appleJwt(string $sub): string
    {
        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($res, $privPem);
        $d = openssl_pkey_get_details($res);
        $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        Cache::put('apple_public_keys', ['keys' => [['kty' => 'RSA', 'kid' => 'k1', 'use' => 'sig', 'alg' => 'RS256', 'n' => $b64($d['rsa']['n']), 'e' => $b64($d['rsa']['e'])]]], 600);
        config(['services.apple.allowed_audiences' => ['club.test.app']]);

        return JWT::encode(['iss' => 'https://appleid.apple.com', 'aud' => 'club.test.app', 'sub' => $sub, 'iat' => time(), 'exp' => time() + 600], $privPem, 'RS256', 'k1');
    }

    public function test_apple_native_returns_to_intended_default_and_new_player_to_complete(): void
    {
        $u = $this->player(['apple_id' => 'apple-sub-1']);
        $payload = fn (string $sub, array $extra = []) => array_merge(['identity_token' => $this->appleJwt($sub), 'user_identifier' => $sub, 'authorization_code' => 'c'], $extra);

        $this->withSession(['url.intended' => url(self::INTENDED)])->postJson('/auth/apple/native-callback', $payload('apple-sub-1'))
            ->assertOk()->assertJsonPath('redirect', url(self::INTENDED));
        $this->logoutNow();

        $this->postJson('/auth/apple/native-callback', $payload('apple-sub-1'))->assertOk()->assertJsonPath('redirect', url('/events'));
        $this->logoutNow();

        config(['auth.login_default_profile' => true]);
        $this->postJson('/auth/apple/native-callback', $payload('apple-sub-1'))->assertOk()->assertJsonPath('redirect', url('/profile'));
        $this->logoutNow();

        $this->postJson('/auth/apple/native-callback', $payload('apple-sub-new'))->assertOk()->assertJsonPath('redirect', route('profile.complete'));
    }

    // ───────────── Telegram ─────────────

    private function telegramQuery(string $id): array
    {
        config(['services.telegram.bot_token' => '123456:TEST-TOKEN']);
        $data = ['id' => $id, 'first_name' => 'Тест', 'auth_date' => (string) time()];
        ksort($data);
        $check = collect($data)->map(fn ($v, $k) => "$k=$v")->implode("\n");
        $data['hash'] = hash_hmac('sha256', $check, hash('sha256', config('services.telegram.bot_token'), true));

        return $data;
    }

    public function test_telegram_callback_returns_to_intended_default_and_new_player_to_complete(): void
    {
        $u = $this->player(['telegram_id' => '900001']);
        $url = fn (string $id) => '/auth/telegram/callback?' . http_build_query($this->telegramQuery($id));

        $this->withSession(['oauth_return_to' => url(self::INTENDED)])->get($url('900001'))->assertRedirect(url(self::INTENDED));
        $this->logoutNow();

        $this->get($url('900001'))->assertRedirect(url('/events'));
        $this->logoutNow();

        config(['auth.login_default_profile' => true]);
        $this->get($url('900001'))->assertRedirect(url('/profile'));
        $this->logoutNow();

        $this->withSession(['oauth_return_to' => 'https://evil.example/x'])->get($url('900001'))->assertRedirect(url('/profile'));
        $this->logoutNow();

        $this->get($url('900002'))->assertRedirect(route('profile.complete'));
    }

    public function test_telegram_start_remembers_intended(): void
    {
        $this->withSession(['url.intended' => url(self::INTENDED)])->get('/auth/telegram/redirect');
        $this->assertSame(url(self::INTENDED), session('oauth_return_to'));
    }

    // ───────────── MAX ─────────────

    private function maxFinish(?string $returnTo, array $session = [], string $mid = 'max-1', ?bool $profileFlag = null)
    {
        [$a] = MaxLoginAttempt::start('login', null, $returnTo, '127.0.0.1', 'phpunit');
        $a->forceFill(['status' => 'approved', 'max_user_id' => $mid, 'approved_at' => now()])->save();

        return $this->withSession(array_merge(['max_login_attempt' => $a->public_id], $session))->getJson('/auth/max/status/' . $a->public_id);
    }

    public function test_max_returns_to_intended_default_and_new_player_to_complete(): void
    {
        $this->player(['max_user_id' => 'max-1']);

        $this->maxFinish(url(self::INTENDED))->assertJsonPath('redirect', url(self::INTENDED));
        $this->logoutNow();

        $this->maxFinish(null, ['url.intended' => url(self::INTENDED)])->assertJsonPath('redirect', url(self::INTENDED));
        $this->logoutNow();

        $this->maxFinish(null)->assertJsonPath('redirect', url('/events'));
        $this->logoutNow();

        config(['auth.login_default_profile' => true]);
        $this->maxFinish(null)->assertJsonPath('redirect', url('/profile'));
        $this->logoutNow();

        $this->maxFinish('https://evil.example/x')->assertJsonPath('redirect', url('/profile'));
        $this->logoutNow();

        $this->maxFinish(url(self::INTENDED), [], 'max-brand-new')->assertJsonPath('redirect', route('profile.complete'));
    }

    public function test_max_start_stores_intended_as_return_to(): void
    {
        config(['services.max.bot_id' => 'bot123']);
        $this->withSession(['url.intended' => url(self::INTENDED)])->get('/auth/max');
        $this->assertSame(url(self::INTENDED), MaxLoginAttempt::latest('id')->first()->return_to);

        $this->flushSession();
        $this->get('/auth/max?return=' . urlencode('https://evil.example/x'));
        $this->assertNull(MaxLoginAttempt::latest('id')->first()->return_to);
    }

    // ───────────── TMA (Telegram Mini App: обмен одноразового токена) ─────────────

    public function test_tma_exchange_returns_to_intended_default_and_complete(): void
    {
        $u = $this->player();
        $exchange = function (array $data, array $session = []) use ($u) {
            Cache::put('tma_auth_token_tok1', array_merge(['user_id' => $u->id], $data), 300);

            return $this->withSession($session)->postJson('/auth/tma-exchange', ['token' => 'tok1']);
        };

        $exchange(['redirect' => url(self::INTENDED)])->assertJsonPath('redirect', url(self::INTENDED));
        $this->logoutNow();

        $exchange([])->assertJsonPath('redirect', url('/events'));
        $this->logoutNow();

        $exchange([], ['url.intended' => url(self::INTENDED)])->assertJsonPath('redirect', url(self::INTENDED));
        $this->logoutNow();

        config(['auth.login_default_profile' => true]);
        $exchange([])->assertJsonPath('redirect', url('/profile'));
        $this->logoutNow();

        $exchange(['redirect' => 'https://evil.example/x'])->assertJsonPath('redirect', url('/profile'));
        $this->logoutNow();

        $exchange(['redirect' => route('profile.complete')])->assertJsonPath('redirect', route('profile.complete'));
    }

    // ───────────── биометрия / быстрый вход в приложении ─────────────

    public function test_biometric_login_returns_to_intended_default_and_explicit(): void
    {
        $u = $this->player();
        $token = str_repeat('b', 40);
        BiometricDevice::create(['user_id' => $u->id, 'token_hash' => BiometricDevice::hashToken($token), 'label' => 'iPhone']);

        $this->withSession(['url.intended' => url(self::INTENDED)])->postJson('/auth/biometric-login', ['biometric_token' => $token])
            ->assertOk()->assertJsonPath('redirect', url(self::INTENDED));
        $this->logoutNow();

        $this->postJson('/auth/biometric-login', ['biometric_token' => $token])->assertJsonPath('redirect', url('/events'));
        $this->logoutNow();

        config(['auth.login_default_profile' => true]);
        $this->postJson('/auth/biometric-login', ['biometric_token' => $token])->assertJsonPath('redirect', url('/profile'));
        $this->logoutNow();

        $this->withSession(['url.intended' => 'https://evil.example/x'])->postJson('/auth/biometric-login', ['biometric_token' => $token])
            ->assertJsonPath('redirect', url('/profile'));
    }

    // ───────────── незаполненная анкета: поведение не меняется ─────────────

    public function test_password_login_of_player_with_incomplete_profile_still_ends_on_profile_complete(): void
    {
        $u = $this->makeUser(['password' => Hash::make('secret-pass-1'), 'is_test' => false, 'profile_completed_at' => null, 'first_name' => null, 'last_name' => null, 'birth_date' => null]);

        $this->post('/login', ['email' => $u->email, 'password' => 'secret-pass-1'])->assertRedirect(url('/events'));
        // любая страница под входом отправляет на заполнение анкеты (EnsureProfileCompleted) — и с флагом, и без
        $this->get('/profile/settings')->assertRedirect(route('profile.complete'));
        config(['auth.login_default_profile' => true]);
        $this->get('/profile/settings')->assertRedirect(route('profile.complete'));
    }

    // ───────────── окончание заполнения анкеты ─────────────

    public function test_profile_completion_return_to_is_sanitized(): void
    {
        $this->assertSame('', (string) LoginRedirect::sanitize('https://evil.example/x'));
    }
}
