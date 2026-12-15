<?php
	//web.php
	declare(strict_types=1);
	
	use Illuminate\Support\Facades\Route;
	use App\Http\Controllers\Auth\TelegramAuthController;
	use App\Http\Controllers\Auth\TmaAuthController;
	use App\Http\Controllers\Auth\VkAuthController;
	use App\Http\Controllers\Auth\YandexAuthController;
	use App\Http\Controllers\MaxBindingController;
	use App\Http\Controllers\NotificationController;
	use App\Http\Controllers\EventsController;
	use App\Http\Controllers\EventLikeController;
use App\Http\Controllers\YookassaWebhookController;
	use App\Http\Controllers\EventCreateController;
	use App\Http\Controllers\EventDraftController;
	use App\Http\Controllers\EventRegistrationController;
    use App\Http\Controllers\EventRegistrationInviteController;
	use App\Http\Controllers\EventManagementController;
	use App\Http\Controllers\EventRegistrationsManagementController;
	use App\Http\Controllers\EventWaitlistManagementController;
	use App\Http\Controllers\EventRegistrationGroupController;
	use App\Http\Controllers\UserDirectoryController;
	use App\Http\Controllers\UserPublicController;
	use App\Http\Controllers\UserPhotoController;
	use App\Http\Controllers\UserSearchController;
	use App\Http\Controllers\CitySearchController;
	use App\Http\Controllers\AccountUnlinkController;
	use App\Http\Controllers\AccountDeleteRequestController;
	use App\Http\Controllers\ProfileContactPrivacyController;
	use App\Http\Controllers\LocationController;
	use App\Http\Controllers\PublicLocationController;
	use App\Http\Controllers\TournamentTeamController;
	use App\Http\Controllers\TournamentTeamInviteController;
use App\Http\Controllers\TournamentController;
use App\Http\Controllers\TournamentKingOfCourtController;
use App\Http\Controllers\TournamentPublicController;
use App\Http\Controllers\TournamentTvController;
use App\Http\Controllers\TournamentSeasonController;
use App\Http\Controllers\LeagueController;
use App\Http\Controllers\PlayerRatingController;
use App\Http\Controllers\TeamStatsController;
	use App\Http\Controllers\ProfileNotificationChannelController;
	use App\Http\Controllers\TelegramNotifyBindingController;
	use App\Http\Controllers\VkNotifyBindingController;
use App\Http\Controllers\Integrations\VkCommunityBindController;
	use App\Http\Controllers\OccurrenceWaitlistController;
	
	// ADMIN
	use App\Http\Controllers\Admin\AdminDashboardController;
	use App\Http\Controllers\Admin\AdminUserController;
	use App\Http\Controllers\Admin\AdminRoleController;
	use App\Http\Controllers\Admin\AdminAuditController;
	use App\Http\Controllers\Admin\OrganizerRequestAdminController;
	use App\Http\Controllers\Admin\AdminUserRestrictionController;
	use App\Http\Controllers\Admin\AdminLocationController;
	use App\Http\Controllers\Admin\AdminLocationPhotoController;
	use App\Http\Controllers\Admin\AdminNotificationTemplateController;
	use App\Http\Controllers\Admin\AdminBroadcastController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\AdminAppController;

	// AJAX (city-first)
	use App\Http\Controllers\Ajax\CityMetaController;
	use App\Http\Controllers\Ajax\LocationsByCityController;
	use App\Http\Controllers\PremiumController;
	
	/*
		|--------------------------------------------------------------------------
		| Route patterns
		|--------------------------------------------------------------------------
	*/
	
	Route::pattern('event', '[0-9]+');
	Route::pattern('occurrence', '[0-9]+');
	Route::pattern('user', '[0-9]+');
	Route::pattern('location', '[0-9]+');
	Route::pattern('invite', '[0-9]+');
	Route::pattern('notification', '[0-9]+');
	// Без этого — implicit route model binding на PostgreSQL кидает 500
	// (SQLSTATE 22P02, bigint не приводится из нечисловой строки), а не 404,
	// если в URL на месте id окажется произвольный текст (см. GlitchTip
	// VOLLEYPLAY-BACKEND-G: /subscriptions/subscriptions/usages).
	Route::pattern('subscription', '[0-9]+');
	Route::pattern('subscriptionTemplate', '[0-9]+');
	Route::pattern('coupon', '[0-9]+');
	Route::pattern('couponTemplate', '[0-9]+');
	
	/*
		|--------------------------------------------------------------------------
		| robots.txt — динамический, т.к. dev/prod общий код но разные домены:
		| dev (volley-bot.store) закрыт от индексации полностью, prod (volleyplay.club) открыт.
		| Статический public/robots.txt удалён — иначе он отдавался бы напрямую веб-сервером
		| в обход роутинга, и при следующем merge dev->prod затирал бы прод-версию.
		|--------------------------------------------------------------------------
	*/

	Route::get('/robots.txt', function () {
		$isProd = str_contains((string) config('app.url'), 'volleyplay.club');

		if (!$isProd) {
			$body = "User-agent: *\nDisallow: /\n";
		} else {
			$base = rtrim((string) config('app.url'), '/');
			$disallow = [
				'/admin', '/api', '/ajax', '/auth', '/login', '/logout', '/my',
				'/account', '/activity', '/premium', '/payments', '/platform-payment',
				'/dashboard', '/org', '/club', '/staff', '/audits', '/impersonate',
				'/debug', '/notifications', '/notification-templates', '/settings',
				'/profile', '/friends', '/promotions', '/substitutions', '/team-invites',
				'/court-bookings', '/coupon', '/coupons', '/registrations', '/occurrences',
				'/division-teams', '/tournament-tiebreakers', '/tournament-tiebreaker-sets',
				'/tournament-stages', '/tournament-matches', '/integrations',
				'/organizer-requests', '/broadcasts', '/embed', '/e', '/lang', '/cities', '/s/', '/o/',
			];
			$body = "User-agent: *\n";
			foreach ($disallow as $path) {
				$body .= "Disallow: {$path}\n";
			}
			$body .= "\nSitemap: {$base}/sitemap.xml\n";
		}

		return response($body, 200)->header('Content-Type', 'text/plain; charset=UTF-8');
	});

	/*
		|--------------------------------------------------------------------------
		| Home
		|--------------------------------------------------------------------------
	*/

	Route::get('/', function () {
		$ua = request()->header('User-Agent', '');
		if (preg_match('/VolleyPlayApp|SVSVolleyApp/', $ua)) {
			return redirect('/events');
		}
		return view('welcome');
	})->name('home');

// Редирект если кто-то зашёл на /logout напрямую через GET
Route::get('/logout', fn () => redirect('/'));
	Route::get('/premium', [PremiumController::class, 'index'])->name('premium.index');
	
	/*
		|--------------------------------------------------------------------------
		| Events (PUBLIC)
		|--------------------------------------------------------------------------
	*/
	
	Route::get('/events', [EventsController::class, 'index'])->name('events.index');
	Route::post('/events/nearby', [\App\Http\Controllers\EventsNearbyController::class, 'list'])->middleware('throttle:30,1')->name('events.nearby');

	// Текущее состояние входа для страниц, отрисованных гостем (после VK ID / «назад» страница могла остаться «гостевой»)
	Route::get('/auth/state', fn () => response()->json(['auth' => auth()->check()])->header('Cache-Control', 'no-store'))->name('auth.state');

	// Блок «Скоро»: скрытие и счётчики
	Route::post('/events/upcoming/track', [\App\Http\Controllers\UpcomingBlockController::class, 'track'])->middleware('throttle:60,1')->name('upcoming.track');
	Route::middleware(['auth'])->group(function () {
		Route::post('/events/upcoming/dismiss', [\App\Http\Controllers\UpcomingBlockController::class, 'dismiss'])->middleware('throttle:60,1')->name('upcoming.dismiss');
		Route::delete('/events/upcoming/dismiss/{event}', [\App\Http\Controllers\UpcomingBlockController::class, 'undo'])->whereNumber('event')->name('upcoming.undo');
		Route::post('/events/upcoming/hide-block', [\App\Http\Controllers\UpcomingBlockController::class, 'hideBlock'])->name('upcoming.hide');
		Route::post('/events/upcoming/visible', [\App\Http\Controllers\UpcomingBlockController::class, 'setVisible'])->name('upcoming.visible');
		Route::post('/events/upcoming/reset', [\App\Http\Controllers\UpcomingBlockController::class, 'reset'])->name('upcoming.reset');
	});
	
	Route::get('/events/{event}', [EventsController::class, 'show'])
    ->middleware('track.view:event,event')
    ->name('events.show');
	
	/*
		|--------------------------------------------------------------------------
		| Private public-token event page
		|--------------------------------------------------------------------------
	*/
	
	Route::get('/e/{token}', [\App\Http\Controllers\PublicEventController::class, 'show'])
    ->name('events.public');
	
	/*
		|--------------------------------------------------------------------------
		| Public availability endpoints
		|--------------------------------------------------------------------------
	*/
	
	Route::get('/occurrences/{occurrence}/availability', [EventsController::class, 'availabilityOccurrence'])
    ->name('occurrences.availability');
	
	/*
		|--------------------------------------------------------------------------
		| Public Locations (Variant B: /locations/{id}-{slug})
		|--------------------------------------------------------------------------
	*/
	
	Route::get('/locations', [PublicLocationController::class, 'index'])->name('locations.index');
	
	Route::get('/locations/{location}-{slug}', [PublicLocationController::class, 'show'])
    ->whereNumber('location')
    ->middleware('track.view:location,location')
    ->name('locations.show');

	Route::middleware(['auth'])->group(function () {
		Route::get('/locations/{location}/timeline', [\App\Http\Controllers\ClubTimelineController::class, 'show'])
			->name('locations.timeline');
		Route::get('/locations/{location}/booking-windows', \App\Http\Controllers\Ajax\CourtBookingWindowsController::class)
			->name('locations.booking_windows');

		Route::get('/club/bookings', [\App\Http\Controllers\ClubBookingController::class, 'index'])
			->name('club.bookings.index');
		Route::post('/club/bookings/manual', [\App\Http\Controllers\ClubBookingController::class, 'storeManual'])
			->name('club.bookings.storeManual');
		Route::post('/club/bookings/{booking}/confirm', [\App\Http\Controllers\ClubBookingController::class, 'confirm'])
			->name('club.bookings.confirm');
		Route::post('/club/bookings/{booking}/reject', [\App\Http\Controllers\ClubBookingController::class, 'reject'])
			->name('club.bookings.reject');
		Route::put('/club/bookings/{booking}', [\App\Http\Controllers\ClubBookingController::class, 'update'])
			->name('club.bookings.update');
		Route::post('/club/bookings/{booking}/cancel', [\App\Http\Controllers\ClubBookingController::class, 'cancel'])
			->name('club.bookings.cancel');

		Route::get('/club/clients', [\App\Http\Controllers\ClubClientsController::class, 'index'])->name('club.clients.index');
		Route::put('/club/clients/{client}', [\App\Http\Controllers\ClubClientsController::class, 'update'])->name('club.clients.update');
		Route::delete('/club/clients/{client}', [\App\Http\Controllers\ClubClientsController::class, 'destroy'])->name('club.clients.destroy');

		Route::get('/club/analytics', [\App\Http\Controllers\ClubAnalyticsController::class, 'index'])
			->name('club.analytics.index');
		Route::post('/club/analytics/report-toggle', [\App\Http\Controllers\ClubAnalyticsController::class, 'toggleReport'])
			->middleware('organizer.pro')->name('club.analytics.report_toggle');
		// Выгрузка аналитики — только Организатор Pro (админ — всегда)
		Route::get('/club/analytics/export/pdf', [\App\Http\Controllers\ClubAnalyticsController::class, 'exportPdf'])
			->middleware('organizer.pro')->name('club.analytics.export_pdf');
		Route::get('/club/analytics/export/xlsx', [\App\Http\Controllers\ClubAnalyticsController::class, 'exportXlsx'])
			->middleware('organizer.pro')->name('club.analytics.export_xlsx');

		// Фаза 5 — прямая бронь корта игроком
		// URL /my/bookings отдан под личные записи на мероприятия (см. задачу 1 обмена /my/events <-> /my/bookings),
		// брони кортов переехали на /my/court-bookings.
		Route::post('/court-bookings', [\App\Http\Controllers\PlayerCourtBookingController::class, 'store'])
			->name('court_bookings.store');
		Route::get('/my/court-bookings', [\App\Http\Controllers\PlayerCourtBookingController::class, 'myBookings'])
			->name('player.my-court-bookings');
		Route::post('/my/court-bookings/{booking}/cancel', [\App\Http\Controllers\PlayerCourtBookingController::class, 'cancel'])
			->name('player.bookings.cancel');
		Route::post('/my/court-bookings/{booking}/pay', [\App\Http\Controllers\PlayerCourtBookingController::class, 'pay'])
			->name('player.bookings.pay');
	});

	/*
		|--------------------------------------------------------------------------
		| Channel Notification
		|--------------------------------------------------------------------------
	*/
	Route::middleware(['auth'])->group(function () {
		Route::get('/user/profile/notification-channels', [ProfileNotificationChannelController::class, 'index'])
        ->name('profile.notification_channels');
		
		Route::post('/user/profile/notification-channels/bind', [ProfileNotificationChannelController::class, 'createBind'])
        ->name('profile.notification_channels.bind');
		
		// «Что изменилось» для автообновления страницы после привязки в мессенджере (опрос с открытой страницы)
		Route::get('/user/profile/notification-channels/state', [ProfileNotificationChannelController::class, 'state'])
        ->middleware('throttle:60,1')
        ->name('profile.notification_channels.state');

		Route::delete('/user/profile/notification-channels/{channel}', [ProfileNotificationChannelController::class, 'destroy'])
        ->name('profile.notification_channels.destroy');

		Route::post('/user/profile/notification-channels/settings', [ProfileNotificationChannelController::class, 'updateSettings'])
        ->name('profile.notification_channels.settings');

		Route::post('/user/profile/notification-channels/{channel}/check', [ProfileNotificationChannelController::class, 'check'])
        ->whereNumber('channel')
        ->middleware('throttle:20,1')
        ->name('profile.notification_channels.check');
	});

	Route::middleware(['auth'])->group(function () {
		Route::post('/integrations/vk-community/bind', [VkCommunityBindController::class, 'bind'])
			->name('integrations.vk_community.bind');
	});

	/*
		|--------------------------------------------------------------------------
		| Notify Bindings (Telegram / VK / MAX) — auth only, no verified
		|--------------------------------------------------------------------------
	*/
	Route::middleware(['auth'])->group(function () {
		Route::post('/profile/telegram/generate-link', [TelegramNotifyBindingController::class, 'generate'])
			->name('profile.telegram.generate_link');
		Route::post('/profile/telegram/disconnect', [TelegramNotifyBindingController::class, 'disconnect'])
			->name('profile.telegram.disconnect');
		Route::post('/profile/vk/generate-link', [VkNotifyBindingController::class, 'generate'])
			->name('profile.vk.generate_link');
		Route::post('/profile/vk/disconnect', [VkNotifyBindingController::class, 'disconnect'])
			->name('profile.vk.disconnect');
		Route::post('/profile/max/generate-link', [\App\Http\Controllers\MaxBindingController::class, 'generate'])
			->name('profile.max.generate_link');
		Route::post('/profile/max/disconnect', [\App\Http\Controllers\MaxBindingController::class, 'disconnect'])
			->name('profile.max.disconnect');
		Route::post('/profile/notify-prompt/dismiss', [\App\Http\Controllers\NotifyPromptController::class, 'dismiss'])
			->name('profile.notify_prompt.dismiss');
	});

	/*
		|--------------------------------------------------------------------------
		| Notification
		|--------------------------------------------------------------------------
	*/
	
	Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
	])->group(function () {
		Route::get('/notifications', [NotificationController::class, 'index'])
        ->name('notifications.index');
		
		Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])
        ->name('notifications.read');
		
		Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])
        ->name('notifications.read_all');
		
		Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');		
		
		
		
		
	});
	
	/*
		|--------------------------------------------------------------------------
		| City search (used by create wizard autocomplete)
		|--------------------------------------------------------------------------
	*/
	
	Route::get('/cities/search', [CitySearchController::class, 'search'])
    ->name('cities.search');

	// «+ Добавить город» (Админ/Организатор/Staff): поиск в GeoNames и создание города
	Route::middleware(['auth'])->group(function () {
		Route::get('/cities/suggest', [\App\Http\Controllers\CityAddController::class, 'suggest'])
			->middleware('throttle:30,1')->name('cities.suggest');
		Route::post('/cities', [\App\Http\Controllers\CityAddController::class, 'store'])
			->middleware('throttle:10,1')->name('cities.store');
	});
    
    Route::get('/ajax/locations/with-events', LocationsByCityController::class)
    ->name('ajax.locations.withEvents');
	
	/*
		|--------------------------------------------------------------------------
		| Dashboard (user)
		|--------------------------------------------------------------------------
	*/
	/*
	Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
	])->group(function () {
		Route::get('/dashboard', fn () => view('dashboard'))->name('dashboard');
	});
	
	Route::get('/Dashboard', fn () => redirect()->to('/dashboard'))->name('Dashboard');
*/
// Настройки профиля. Бывший /user/profile (profile.show) — теперь 301 сюда (бессрочно, с query; #hash браузер сохраняет сам).
// Имя profile.show оставлено за редиректом: его ждёт Jetstream и старые ссылки в уведомлениях (7 тыс. записей истории).
Route::get('/profile/settings', [\App\Http\Controllers\UserProfileController::class, 'show'])
    ->middleware(['auth', config('jetstream.auth_session'), 'verified'])
    ->name('profile.settings');
Route::get('/user/profile', function (\Illuminate\Http\Request $request) {
    $qs = $request->getQueryString();
    return redirect()->to('/profile/settings' . ($qs ? '?' . $qs : ''), 301);
})->name('profile.show');

// Настройки пульса / атлетический профиль
Route::get('/activity/record', [\App\Http\Controllers\ActivityRecordController::class, 'show'])
    ->middleware(['auth', config('jetstream.auth_session'), 'verified'])
    ->name('activity.record');

// Дашборд активности (история тренировок)
Route::get('/activity', [\App\Http\Controllers\ActivityDashboardController::class, 'index'])
    ->middleware(['auth', config('jetstream.auth_session'), 'verified'])
    ->name('activity.index');
Route::get('/activity/{session}', [\App\Http\Controllers\ActivityDashboardController::class, 'show'])
    ->middleware(['auth', config('jetstream.auth_session'), 'verified'])
    ->name('activity.show')
    ->whereNumber('session');
Route::delete('/activity/{session}', [\App\Http\Controllers\ActivityDashboardController::class, 'destroy'])
    ->middleware(['auth', config('jetstream.auth_session'), 'verified'])
    ->name('activity.destroy')
    ->whereNumber('session');

Route::get('/profile/athlete', [\App\Http\Controllers\AthleteProfileController::class, 'show'])
    ->middleware(['auth', config('jetstream.auth_session'), 'verified'])
    ->name('profile.athlete');
Route::post('/profile/athlete', [\App\Http\Controllers\AthleteProfileController::class, 'update'])
    ->middleware(['auth', config('jetstream.auth_session'), 'verified'])
    ->name('profile.athlete.update');
Route::post('/profile/athlete/preferred-device', [\App\Http\Controllers\AthleteProfileController::class, 'setPreferredDevice'])
    ->middleware(['auth', config('jetstream.auth_session'), 'verified'])
    ->name('profile.athlete.preferred-device');

Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {
    Route::get('/user/teams', [\App\Http\Controllers\UserTeamController::class, 'index'])
        ->name('user.teams.index');
    Route::get('/user/teams/create', [\App\Http\Controllers\UserTeamController::class, 'create'])
        ->name('user.teams.create');
    Route::post('/user/teams', [\App\Http\Controllers\UserTeamController::class, 'store'])
        ->name('user.teams.store');
    Route::get('/user/teams/{team}/edit', [\App\Http\Controllers\UserTeamController::class, 'edit'])
        ->name('user.teams.edit');
    Route::put('/user/teams/{team}', [\App\Http\Controllers\UserTeamController::class, 'update'])
        ->name('user.teams.update');
    Route::delete('/user/teams/{team}', [\App\Http\Controllers\UserTeamController::class, 'destroy'])
        ->name('user.teams.destroy');
});
	
	/*
		|--------------------------------------------------------------------------
		| AUTH: Telegram / VK / Yandex
		|--------------------------------------------------------------------------
	*/
	
	Route::get('/league/reserve/confirm/{token}', [\App\Http\Controllers\LeagueReserveController::class, 'confirm'])
    ->middleware(['auth'])
    ->name('league.reserve.confirm');

Route::get('/auth/telegram/redirect', [TelegramAuthController::class, 'redirect'])->name('auth.telegram.redirect');
Route::get('/auth/telegram/callback', [TelegramAuthController::class, 'callback'])->middleware('no-store-html')->block(10, 10)->name('auth.telegram.callback');
Route::post('/auth/telegram/webapp', [TelegramAuthController::class, 'webapp'])->middleware('no-store-html')->name('auth.telegram.webapp');
Route::post('/auth/telegram/miniapp', [TelegramAuthController::class, 'miniapp'])->name('auth.telegram.miniapp');
Route::get('/auth/tma-status', [TmaAuthController::class, 'status'])->name('auth.tma.status');
Route::post('/auth/tma-exchange', [TmaAuthController::class, 'exchange'])->name('auth.tma.exchange');
	Route::get('/auth/vk/redirect', [VkAuthController::class, 'redirect'])->middleware('no-store-html')->name('auth.vk.redirect');
	// block(): параллельные callback одной сессии (пачка нажатий «Разрешить») выполняются по очереди — второй увидит уже созданный вход
	Route::get('/auth/vk/callback', [VkAuthController::class, 'callback'])->middleware('no-store-html')->block(10, 10)->name('auth.vk.callback');
	Route::get('/auth/yandex/redirect', [YandexAuthController::class, 'redirect'])->middleware('no-store-html')->name('auth.yandex.redirect');
	Route::get('/auth/yandex/callback', [YandexAuthController::class, 'callback'])->middleware('no-store-html')->block(10, 10)->name('auth.yandex.callback');
	Route::get('/auth/max', [\App\Http\Controllers\Auth\MaxAuthController::class, 'page'])->middleware('no-store-html')->name('auth.max.page');
	Route::get('/auth/max/status/{id}', [\App\Http\Controllers\Auth\MaxAuthController::class, 'status'])->where('id', '[A-Za-z0-9]{40}')->middleware(['no-store-html', 'throttle:150,10'])->name('auth.max.status');
	Route::get('/auth/apple/redirect', [\App\Http\Controllers\Auth\AppleAuthController::class, 'redirect'])->name('auth.apple.redirect');
	Route::post('/auth/apple/callback', [\App\Http\Controllers\Auth\AppleAuthController::class, 'callback'])->block(10, 10)->name('auth.apple.callback');
	Route::post('/auth/apple/native-callback', [\App\Http\Controllers\Auth\AppleAuthController::class, 'nativeCallback'])->name('auth.apple.native_callback');
	Route::get('/auth/google/redirect', [\App\Http\Controllers\Auth\GoogleAuthController::class, 'redirect'])->middleware('no-store-html')->name('auth.google.redirect');
	Route::get('/auth/google/callback', [\App\Http\Controllers\Auth\GoogleAuthController::class, 'callback'])->middleware('no-store-html')->block(10, 10)->name('auth.google.callback');
	Route::post('/auth/biometric-login', [\App\Http\Controllers\Api\BiometricController::class, 'webLogin'])->middleware('throttle:20,1')->name('auth.biometric.login');
	Route::get('/auth/review-login', [\App\Http\Controllers\Auth\ReviewLoginController::class, 'show'])->name('auth.review.show');
	Route::post('/auth/review-login', [\App\Http\Controllers\Auth\ReviewLoginController::class, 'login'])->middleware('throttle:5,1')->name('auth.review.login');

	Route::middleware(['auth:sanctum', config('jetstream.auth_session')])->group(function () {
		Route::post('/auth/biometric-register', [\App\Http\Controllers\Api\BiometricController::class, 'register'])
            ->name('auth.biometric.register')
            ->middleware('block.impersonation');
	});

	/*
		|--------------------------------------------------------------------------
		| AUTH: Турниры (команды, заявки, приглашения)
		|--------------------------------------------------------------------------
	*/
	Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
    'user.restricted',
	])->group(function () {
		// Просмотр команды
		Route::get('/events/{event}/teams/{team}', [TournamentTeamController::class, 'show'])
        ->name('tournamentTeams.show');

		Route::post('/events/{event}/teams/{team}/played', [TournamentTeamController::class, 'savePlayed'])->whereNumber(['event', 'team'])
        ->name('tournamentTeams.played');

		Route::patch('/events/{event}/teams/{team}', [TournamentTeamController::class, 'update'])
        ->name('tournamentTeams.update');
		
		// Создание команды
		Route::post('/events/{event}/teams', [TournamentTeamController::class, 'store'])
        ->name('tournamentTeams.store');

		// Создание команды из сохранённого шаблона (должно быть ДО {team} роутов)
		Route::post('/events/{event}/teams/from-saved', [TournamentTeamController::class, 'fromSaved'])
        ->name('tournamentTeams.fromSaved');

		// Сохранение команды в профиль
		Route::post('/events/{event}/teams/{team}/save-to-profile', [TournamentTeamController::class, 'saveToProfile'])
        ->name('tournamentTeams.saveToProfile');
		// Создание ссылки-приглашения в команду
		Route::post('/events/{event}/teams/{team}/invites', [TournamentTeamInviteController::class, 'store'])
        ->name('tournamentTeamInvites.store');

		// Отзыв приглашения капитаном
		Route::delete('/events/{event}/teams/{team}/invites/{invite}', [TournamentTeamInviteController::class, 'revoke'])
        ->name('tournamentTeamInvites.revoke');
		
		Route::get('/team-invites/{token}', [TournamentTeamInviteController::class, 'show'])
        ->name('tournamentTeamInvites.show');
		
		Route::post('/team-invites/{token}/accept', [TournamentTeamInviteController::class, 'accept'])
        ->name('tournamentTeamInvites.accept');
		
		Route::post('/team-invites/{token}/decline', [TournamentTeamInviteController::class, 'decline'])
        ->name('tournamentTeamInvites.decline');
		
		// Подтверждение участника капитаном
		Route::post('/events/{event}/teams/{team}/members/{member}/confirm', [TournamentTeamController::class, 'confirmMember'])
        ->name('tournamentTeams.members.confirm');
		
		// Отклонение участника капитаном
		Route::post('/events/{event}/teams/{team}/members/{member}/decline', [TournamentTeamController::class, 'declineMember'])
        ->name('tournamentTeams.members.decline');
		
		// Удаление участника из команды
		Route::delete('/events/{event}/teams/{team}/members/{member}', [TournamentTeamController::class, 'removeMember'])
        ->name('tournamentTeams.members.destroy');

		// Смена позиции (амплуа) подтверждённого участника капитаном/организатором
		Route::patch('/events/{event}/teams/{team}/members/{member}/position', [TournamentTeamController::class, 'updateMemberPosition'])
        ->name('tournamentTeams.members.updatePosition');

		// Перевод игрока между основным составом и запасными в рамках команды
		Route::patch('/events/{event}/teams/{team}/members/{member}/team-role', [TournamentTeamController::class, 'updateMemberTeamRole'])
        ->name('tournamentTeams.members.updateTeamRole');

		// Замена: запасной выходит в основу вместо выбранного игрока основного состава
		Route::patch('/events/{event}/teams/{team}/members/{member}/swap', [TournamentTeamController::class, 'swapMembers'])
        ->name('tournamentTeams.members.swap');

		// Ракировка: игрок меняется амплуа с другим игроком своей команды
		Route::patch('/events/{event}/teams/{team}/members/{member}/swap-position', [TournamentTeamController::class, 'swapMemberPositions'])
        ->name('tournamentTeams.members.swapPosition');
		
		Route::get('/events/{event}/occurrences/manage', [EventManagementController::class, 'occurrences'])
        ->name('events.event_management.occurrences');

    Route::get("/events/{event}/occurrences/{occurrence}/edit", [EventManagementController::class, "editOccurrence"])
        ->name("events.occurrences.edit");
    Route::put("/events/{event}/occurrences/{occurrence}", [EventManagementController::class, "updateOccurrence"])
        ->name("events.occurrences.update");
    Route::post("/events/{event}/occurrences/{occurrence}/toggle-bot", [EventManagementController::class, "toggleBotOccurrence"])
        ->name("events.occurrences.toggle-bot");
		// Прямое добавление игрока организатором (без invite)
		Route::post('/events/{event}/teams/{team}/members/add-by-organizer', [TournamentTeamController::class, 'addMemberByOrganizer'])
        ->name('tournamentTeams.addMemberByOrganizer');

		// Подача заявки команды на турнир (поддерживает allow_incomplete=1 для early-submit)
		Route::post('/events/{event}/teams/{team}/pay', [TournamentTeamController::class, 'pay'])
        ->name('tournamentTeams.pay');
		Route::post('/events/{event}/teams/{team}/submit', [TournamentTeamController::class, 'submitApplication'])
        ->name('tournamentTeams.submit');

		// Отзыв заявки капитаном (статусы: incomplete, pending)
		Route::delete('/events/{event}/teams/{team}/application', [TournamentTeamController::class, 'revokeApplication'])
        ->name('tournamentTeams.revokeApplication');

    Route::delete('/events/{event}/teams/{team}', [TournamentTeamController::class, 'destroy'])
        ->name('tournamentTeams.destroy');

    Route::post('/events/{event}/teams/{team}/transfer-captain', [TournamentTeamController::class, 'transferCaptain'])
        ->name('tournamentTeams.transferCaptain');

    Route::post('/events/{event}/teams/{team}/leave', [TournamentTeamController::class, 'leaveTeam'])
        ->name('tournamentTeams.leave');

    Route::post('/events/{event}/teams/{team}/disband', [TournamentTeamController::class, 'disbandTeam'])
        ->name('tournamentTeams.disband');

    Route::post('/events/{event}/teams/{team}/send-to-waitlist', [TournamentTeamController::class, 'sendTeamToWaitlist'])
        ->name('tournamentTeams.sendToWaitlist');
    Route::post('/events/{event}/teams/{team}/offer-reserve', [TournamentTeamController::class, 'offerReserveSpot'])
        ->name('tournamentTeams.offerReserveSpot');

    Route::post('/events/{event}/teams/{team}/withdraw', [TournamentTeamController::class, 'withdrawTeam'])
        ->name('tournamentTeams.withdraw');

    Route::get('/events/{event}/teams/{team}/confirm-reserve/{token}', [TournamentTeamController::class, 'reserveConfirmShow'])
        ->name('tournamentTeams.reserveConfirmShow')->withoutMiddleware(['auth']);
    // Совместимость: уведомления, разосланные до 2026-10-26, ведут на этот URL по GET (раньше — 405)
    Route::get('/events/{event}/teams/{team}/confirm-reserve', [TournamentTeamController::class, 'reserveConfirmLegacy'])
        ->name('tournamentTeams.reserveConfirmLegacy');
    Route::post('/events/{event}/teams/{team}/confirm-reserve', [TournamentTeamController::class, 'reserveConfirm'])
        ->name('tournamentTeams.reserveConfirm');
    Route::post('/events/{event}/teams/{team}/decline-reserve', [TournamentTeamController::class, 'reserveDecline'])
        ->name('tournamentTeams.reserveDecline');

    Route::post('/events/{event}/teams/{team}/join-request', [TournamentTeamController::class, 'joinRequest'])
        ->name('tournamentTeams.joinRequest');

    Route::post('/events/{event}/distribute-individual', [TournamentTeamController::class, 'distributeIndividual'])
        ->name('tournamentTeams.distributeIndividual');
    // Ракировка амплуа двух записавшихся (ещё не распределённых) игроков — страница setup
    Route::post('/events/{event}/registrations/swap-position', [TournamentTeamController::class, 'swapRegistrationPositions'])
        ->name('tournamentTeams.swapRegistrationPositions');
    Route::post('/events/{event}/disband-all-teams', [TournamentTeamController::class, 'disbandAllTeams'])
        ->name('tournamentTeams.disbandAllTeams');
	});
	
	/*
		|--------------------------------------------------------------------------
		| Event join / leave (AUTH + VERIFIED + RESTRICTED)
		|--------------------------------------------------------------------------
	*/
	
	Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
    'user.restricted',
	])->group(function () {
	    
	    Route::post('/events/{event}/like', [EventLikeController::class, 'toggle'])
         ->name('events.like.toggle');

	    Route::post('/occurrences/{occurrence}/waitlist', [OccurrenceWaitlistController::class, 'store'])
         ->name('occurrences.waitlist.join');

        Route::delete('/occurrences/{occurrence}/waitlist', [OccurrenceWaitlistController::class, 'destroy'])
          ->name('occurrences.waitlist.leave');
		// legacy join/leave by Event (пишет в первый occurrence)
		Route::post('/events/{event}/join', [EventRegistrationController::class, 'store'])
        ->name('events.join');
		
		Route::delete('/events/{event}/leave', [EventRegistrationController::class, 'destroy'])
        ->name('events.leave');

    Route::post('/events/{event}/ad-paid', [\App\Http\Controllers\AdEventPaymentController::class, 'notify'])->name('events.ad.paid');
		
		// NEW join/leave by Occurrence
		Route::post('/occurrences/{occurrence}/join', [EventRegistrationController::class, 'storeOccurrence'])
        ->name('occurrences.join');
		
		Route::delete('/occurrences/{occurrence}/leave', [EventRegistrationController::class, 'destroyOccurrence'])
        ->name('occurrences.leave');

    Route::post('/events/{event}/invite', [EventRegistrationInviteController::class, 'store'])
        ->name('events.invite');
    Route::get('/events/{event}/invite/candidates', [\App\Http\Controllers\EventInviteWindowController::class, 'list'])
        ->name('events.invite.candidates');

Route::post('/events/{event}/invite', [EventRegistrationInviteController::class, 'store'])
    ->name('events.invite');
		
		
	});
	
	/*
		|--------------------------------------------------------------------------
		| Event group registrations (AUTH + VERIFIED + RESTRICTED)
		|--------------------------------------------------------------------------
	*/
	
	Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
    'user.restricted',
	])->group(function () {
		Route::post('/events/{event}/group/create', [EventRegistrationGroupController::class, 'create'])
        ->name('events.group.create');
		
		Route::post('/events/{event}/group/invite', [EventRegistrationGroupController::class, 'invite'])
        ->name('events.group.invite');
		
		Route::post('/events/{event}/group/invites/{invite}/accept', [EventRegistrationGroupController::class, 'accept'])
        ->name('events.group.accept');
		
		Route::post('/events/{event}/group/invites/{invite}/decline', [EventRegistrationGroupController::class, 'decline'])
        ->name('events.group.decline');
		
		Route::post('/events/{event}/group/leave', [EventRegistrationGroupController::class, 'leave'])
        ->name('events.group.leave');
		
		Route::post('/events/{event}/group/management/invite', [EventRegistrationGroupController::class, 'managementInvite'])
        ->name('events.group.management.invite');
	});
	
	/*
		|--------------------------------------------------------------------------
		| Profile / Photos / Unlink / Delete-request / Privacy (auth + verified)
		|--------------------------------------------------------------------------
	*/
	
	Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
	])->group(function () {
Route::get('/user/photos', [UserPhotoController::class, 'index'])->name('user.photos');
Route::get('/user/event-photos', [UserPhotoController::class, 'eventList'])->name('user.photos.eventList');
Route::post('/user/photos', [UserPhotoController::class, 'store'])->name('user.photos.store');
Route::post('/user/photos/{media}/set-avatar', [UserPhotoController::class, 'setAvatar'])->name('user.photos.setAvatar');
    Route::post('/user/photos/{media}/set-main-cover', [UserPhotoController::class, 'setMainCover'])->name('user.photos.setMainCover');
    Route::post('/user/photos/{media}/set-main-logo', [UserPhotoController::class, 'setMainLogo'])->name('user.photos.setMainLogo');
Route::delete('/user/photos/event/{media}', [UserPhotoController::class, 'destroyEventPhoto'])->name('user.photos.destroyEventPhoto');
Route::delete('/user/photos/tournament/{media}', [UserPhotoController::class, 'destroyTournamentPhoto'])->name('user.photos.destroyTournamentPhoto');
Route::delete('/user/photos/{media}', [UserPhotoController::class, 'destroy'])->name('user.photos.destroy');
		
		Route::post('/account/unlink/telegram', [AccountUnlinkController::class, 'telegram'])->name('account.unlink.telegram')->middleware('block.impersonation');
		Route::post('/account/unlink/vk', [AccountUnlinkController::class, 'vk'])->name('account.unlink.vk')->middleware('block.impersonation');
		Route::post('/account/unlink/yandex', [AccountUnlinkController::class, 'yandex'])->name('account.unlink.yandex')->middleware('block.impersonation');
		Route::post('/account/unlink/apple', [AccountUnlinkController::class, 'apple'])->name('account.unlink.apple')->middleware('block.impersonation');
		Route::post('/account/unlink/google', [AccountUnlinkController::class, 'google'])->name('account.unlink.google')->middleware('block.impersonation');
		Route::post('/account/unlink/max', [AccountUnlinkController::class, 'max'])->name('account.unlink.max')->middleware('block.impersonation');

		Route::post('/account/delete-request', [AccountDeleteRequestController::class, 'store'])->name('account.delete.request')->middleware('block.impersonation');
		
		Route::post('/profile/contact-privacy', [ProfileContactPrivacyController::class, 'update'])
        ->name('profile.contact_privacy.update');
	});
	
	/*
		|--------------------------------------------------------------------------
		| Event create + management (AUTH + VERIFIED + RESTRICTED)
		|--------------------------------------------------------------------------
	*/
	
	Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
    'user.restricted',
	])->group(function () {
		/*
			| AJAX endpoints for create wizard (city-first)
		*/
		Route::get('/ajax/locations/by-city', LocationsByCityController::class)
        ->name('ajax.locations.byCity');
		
		Route::get('/ajax/cities/meta', CityMetaController::class)
        ->name('ajax.cities.meta');
		
		// самоназначение организатором (окно с согласием с правилами)
		Route::get('/organizer/become', [\App\Http\Controllers\OrganizerBecomeController::class, 'show'])
        ->middleware('no-store-html')
        ->name('organizer.become');
		Route::post('/organizer/become', [\App\Http\Controllers\OrganizerBecomeController::class, 'store'])
        ->name('organizer.become.store');

		// create wizard
		Route::get('/events/create', [EventCreateController::class, 'choose'])
        ->middleware('no-store-html')
        ->name('events.create');

		// охват рассылки о новом мероприятии (счётчик в форме создания)
		Route::get('/events/create/notify-reach', [EventCreateController::class, 'notifyReach'])
        ->name('events.create.notify_reach');
		
		// черновики мастера создания (несколько на пользователя)
		Route::post('/events/create/draft', [EventDraftController::class, 'save'])
        ->middleware('throttle:60,1')
        ->name('events.draft.save');
		Route::get('/events/create/draft/restore/{draft?}', [EventDraftController::class, 'restore'])
        ->whereNumber('draft')
        ->name('events.draft.restore');
		Route::delete('/events/create/draft/{draft?}', [EventDraftController::class, 'destroy'])
        ->whereNumber('draft')
        ->name('events.draft.destroy');

		// store event
		Route::post('/events', [EventCreateController::class, 'store'])
        ->name('events.store');
		
		// event management
		Route::get('/events/create/event_management', [EventManagementController::class, 'index'])
        ->middleware('no-store-html')
        ->name('events.create.event_management');
		
		// GET без /edit — редирект на edit-форму (чтобы не ловить 405 на PUT-роуте)
		Route::get('/events/create/event_management/{event}', function ($event) {
			return redirect()->route('events.event_management.edit', $event);
		})->whereNumber('event');

		Route::get('/events/create/event_management/{event}/edit', [EventManagementController::class, 'edit'])
        ->middleware('no-store-html')
        ->name('events.event_management.edit');
		
		Route::put('/events/create/event_management/{event}', [EventManagementController::class, 'update'])
        ->name('events.event_management.update');

        Route::post('/events/create/event_management/{event}/update-season', [EventManagementController::class, 'updateSeason'])
        ->name('events.event_management.update-season');

        Route::post('/events/create/event_management/{event}/toggle-bot', [EventManagementController::class, 'toggleBotEvent'])
        ->name('events.event_management.toggle-bot');
		
		Route::delete('/events/event_management/{event}', [EventManagementController::class, 'destroy'])
        ->name('events.event_management.destroy');
		
		Route::post('/events/create/event_management/bulk', [EventManagementController::class, 'bulk'])
        ->name('events.create.event_management.bulk');
		
		Route::post('/events/create/event_management/bulk-delete', [EventManagementController::class, 'bulkDelete'])
        ->name('events.create.event_management.bulk_delete');
        
        Route::delete('/occurrences/{occurrence}', [EventManagementController::class, 'destroyOccurrence'])
        ->name('occurrences.destroy');

        Route::post('/events/{event}/occurrences/{occurrence}/reset', [EventManagementController::class, 'resetOccurrence'])
        ->name('events.occurrences.reset');
		
		// optional legacy copy
		Route::post('/events/{event}/copy', [EventCreateController::class, 'fromEvent'])
        ->name('events.copy');
		
		// Быстрое создание локации организатором (из мастера создания мероприятия, модалка ?embed=1)
		Route::get('/organizer/locations/create', [\App\Http\Controllers\OrganizerLocationController::class, 'create'])
        ->name('organizer.locations.create');
		Route::post('/organizer/locations', [\App\Http\Controllers\OrganizerLocationController::class, 'store'])
        ->middleware('throttle:15,60')
        ->name('organizer.locations.store');

		Route::post('/locations/quick', [LocationController::class, 'quickStore'])
        ->name('locations.quick_store')
        ->middleware(['can:is-admin']);
	});
	
	/*
		|--------------------------------------------------------------------------
		| Event Registrations management (auth + verified + restricted)
		|--------------------------------------------------------------------------
	*/

	Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
    'user.restricted',
	])->group(function () {
		// ВАЖНО: статический роут должен стоять ДО параметрического {event}
		Route::get('/events/registrations/manage', [\App\Http\Controllers\EventRegistrationsOverviewController::class, 'index'])
        ->name('events.registrations.manage');

		Route::get('/events/{event}/registrations', [EventRegistrationsManagementController::class, 'index'])
        ->name('events.registrations.index');
		
		Route::get('/events/{event}/registrations/teams-search', [EventRegistrationsManagementController::class, 'searchTeams'])
        ->name('events.registrations.teams-search');

		Route::post('/events/{event}/registrations/add', [EventRegistrationsManagementController::class, 'addPlayer'])
        ->name('events.registrations.add');
		
		Route::patch('/events/{event}/registrations/{registration}/position', [EventRegistrationsManagementController::class, 'updatePosition'])
        ->name('events.registrations.position');

		Route::post('/events/{event}/registrations/swap', [EventRegistrationsManagementController::class, 'swapPositions'])
        ->name('events.registrations.swap');

		Route::patch('/events/{event}/registrations/{registration}/cancel', [EventRegistrationsManagementController::class, 'cancel'])
        ->name('events.registrations.cancel');

		Route::patch('/events/{event}/registrations/{registration}/note', [EventRegistrationsManagementController::class, 'updateNote'])
        ->name('events.registrations.note');

		Route::get('/events/{event}/registrations/pdf', [EventRegistrationsManagementController::class, 'exportPdf'])
        ->name('events.registrations.pdf');

		Route::get('/events/{event}/registrations/txt', [EventRegistrationsManagementController::class, 'exportTxt'])
        ->name('events.registrations.txt');

		Route::delete('/events/{event}/registrations/{registration}', [EventRegistrationsManagementController::class, 'destroy'])
        ->name('events.registrations.destroy');

		Route::get('/events/{event}/registrations/broadcast', [EventRegistrationsManagementController::class, 'broadcastForm'])
        ->name('events.registrations.broadcast.form');

		Route::post('/events/{event}/registrations/broadcast', [EventRegistrationsManagementController::class, 'broadcastSend'])
        ->name('events.registrations.broadcast.send');
		
		Route::post('/events/{event}/registrations/{registration}/group/create', [EventRegistrationsManagementController::class, 'createGroup'])
        ->name('events.registrations.group.create');
		
		Route::post('/events/{event}/registrations/group/invite', [EventRegistrationsManagementController::class, 'inviteToGroup'])
        ->name('events.registrations.group.invite');
		
		Route::patch('/events/{event}/registrations/{registration}/group/leave', [EventRegistrationsManagementController::class, 'leaveGroup'])
        ->name('events.registrations.group.leave');

		// Лист ожидания — управление организатором
		Route::post('/events/{event}/waitlist/management', [EventWaitlistManagementController::class, 'store'])
			->name('events.waitlist.management.store');

		Route::delete('/events/{event}/waitlist/management/{entry}', [EventWaitlistManagementController::class, 'destroy'])
			->name('events.waitlist.management.destroy');

		Route::patch('/events/{event}/waitlist/management/{entry}/positions', [EventWaitlistManagementController::class, 'updatePositions'])
			->name('events.waitlist.management.positions');

		Route::post('/events/{event}/waitlist/management/{entry}/move', [EventWaitlistManagementController::class, 'move'])
			->name('events.waitlist.management.move');
	});
	
	/*
		|--------------------------------------------------------------------------
		| Profile completion / extra data (auth)
		|--------------------------------------------------------------------------
	*/
	
	Route::middleware(['auth'])->group(function () {
		Route::get('/profile/complete', [\App\Http\Controllers\ProfileCompletionController::class, 'show'])
        ->middleware('no-store-html')
        ->name('profile.complete');
		
		// Аккаунты-«пустышки» организатора/админа (контроллер сам проверяет роль)
		Route::get('/my/placeholders', [\App\Http\Controllers\PlaceholderUserController::class, 'index'])->name('placeholders.index');
		Route::post('/my/placeholders', [\App\Http\Controllers\PlaceholderUserController::class, 'store'])->middleware('throttle:30,1')->name('placeholders.store');
		Route::delete('/my/placeholders/{user}', [\App\Http\Controllers\PlaceholderUserController::class, 'destroy'])->name('placeholders.destroy');
		Route::get('/my/placeholders/{user}/merge', [\App\Http\Controllers\PlaceholderUserController::class, 'mergeForm'])->name('placeholders.merge');
		Route::post('/my/placeholders/{user}/merge', [\App\Http\Controllers\PlaceholderUserController::class, 'mergeDo'])->name('placeholders.merge.do');

		Route::post('/profile/extra', [\App\Http\Controllers\ProfileExtraController::class, 'update'])
        ->name('profile.extra.update');

		Route::post('/profile/geo', [\App\Http\Controllers\ProfileGeoController::class, 'store'])
        ->name('profile.geo.store')->middleware('throttle:20,60');
		Route::delete('/profile/geo', [\App\Http\Controllers\ProfileGeoController::class, 'destroy'])
        ->name('profile.geo.destroy');

		Route::post('/profile/notification-settings', [\App\Http\Controllers\ProfileNotificationSettingsController::class, 'update'])
        ->name('profile.notification_settings.update');
		
		// edit other (admin/organizer only)
		Route::post('/profile/extra/{user}', [\App\Http\Controllers\ProfileExtraController::class, 'updateOther'])
        ->whereNumber('user')
        ->name('profile.extra.update.other')
        ->middleware('can:edit-user-profile-extra,user');
	});
	
	/*
	|--------------------------------------------------------------------------
	| Organizer Pro (монетизация)
	|--------------------------------------------------------------------------
	*/
	Route::get('/organizer-pro',
	    [\App\Http\Controllers\OrganizerProController::class, 'index'])
	    ->name('organizer_pro.index');

	Route::middleware([
	    'auth:sanctum',
	    config('jetstream.auth_session'),
	    'verified',
	])->group(function () {
	    Route::post('/organizer-pro/activate',
	        [\App\Http\Controllers\OrganizerProController::class, 'activate'])
	        ->name('organizer_pro.activate');

	    Route::post('/organizer-pro/pay',
	        [\App\Http\Controllers\OrganizerProController::class, 'pay'])
	        ->name('organizer_pro.pay');
	    Route::post('/organizer-pro/payments/{payment}/confirm',
	        [\App\Http\Controllers\OrganizerProController::class, 'confirmPayment'])
	        ->name('organizer_pro.confirm_payment');
	});

	/*
	|--------------------------------------------------------------------------
	| Organizer Widget (Виджет на сайт)
	|--------------------------------------------------------------------------
	*/
	Route::middleware([
	    'auth:sanctum',
	    config('jetstream.auth_session'),
	    'verified',
	])->group(function () {
	    Route::post('/profile/levels', [\App\Http\Controllers\LevelSchemeController::class, 'updateOrganizer'])->name('profile.levels.update');
	    Route::post('/users/{user}/confirm-level', \App\Http\Controllers\PlayerLevelConfirmController::class)->name('users.confirm-level');
	    Route::get('/user/{user}/rating-history', [\App\Http\Controllers\PlayerRatingAdjustmentController::class, 'history'])->name('users.rating-history');
	    Route::post('/rating-adjustments/{adjustment}/revert', [\App\Http\Controllers\PlayerRatingAdjustmentController::class, 'revert'])->whereNumber('adjustment')->name('rating-adjustments.revert');
	    Route::get('/profile/widget',
	        [\App\Http\Controllers\OrganizerWidgetController::class, 'index'])
	        ->name('profile.widget');

	    Route::post('/profile/widget',
	        [\App\Http\Controllers\OrganizerWidgetController::class, 'store'])
	        ->name('profile.widget.store');

	    Route::post('/profile/widget/regenerate-key',
	        [\App\Http\Controllers\OrganizerWidgetController::class, 'regenerateKey'])
	        ->name('profile.widget.regenerate_key');

	    Route::post('/profile/widget/toggle',
	        [\App\Http\Controllers\OrganizerWidgetController::class, 'toggle'])
	        ->name('profile.widget.toggle');

	    Route::post('/profile/widget/preview',
	        [\App\Http\Controllers\OrganizerWidgetController::class, 'preview'])
	        ->name('profile.widget.preview');

	    // Виджет аренды кортов и площадок (Организатор Pro + управляющий клубом)
	    Route::get('/profile/rental-widget', [\App\Http\Controllers\RentalWidgetController::class, 'index'])->name('profile.rental_widget');
	    Route::post('/profile/rental-widget', [\App\Http\Controllers\RentalWidgetController::class, 'store'])->name('profile.rental_widget.store');
	    Route::post('/profile/rental-widget/regenerate-key', [\App\Http\Controllers\RentalWidgetController::class, 'regenerateKey'])->name('profile.rental_widget.regenerate_key');
	    Route::post('/profile/rental-widget/toggle', [\App\Http\Controllers\RentalWidgetController::class, 'toggle'])->name('profile.rental_widget.toggle');
	    Route::post('/profile/rental-widget/preview', [\App\Http\Controllers\RentalWidgetController::class, 'preview'])->name('profile.rental_widget.preview');
	    Route::get('/profile/rental-widget/timeline-data', [\App\Http\Controllers\RentalWidgetController::class, 'timelineData'])->name('profile.rental_widget.timeline_data');
	});

	// Публичные роуты виджета (без auth, без CSRF)
	Route::get('/embed/org/{userId}',
	    [\App\Http\Controllers\WidgetPublicController::class, 'iframe'])
	    ->name('widget.iframe');

	Route::get('/api/widget/events',
	    [\App\Http\Controllers\WidgetPublicController::class, 'json'])
	    ->name('widget.json');

	Route::get('/widget/events.js',
	    [\App\Http\Controllers\WidgetPublicController::class, 'script'])
	    ->name('widget.script');

	// Виджет аренды кортов: публичные адреса (iframe / JSON / JS)
	Route::get('/widget/rental/{userId}', [\App\Http\Controllers\RentalWidgetPublicController::class, 'iframe'])->whereNumber('userId')->name('rental_widget.iframe');
	Route::get('/api/widget/rental', [\App\Http\Controllers\RentalWidgetPublicController::class, 'json'])->name('rental_widget.json');
	Route::get('/widget/rental.js', [\App\Http\Controllers\RentalWidgetPublicController::class, 'script'])->name('rental_widget.script');

	// Бронирование гостем из таймлайна (форма в виджете): POST с CORS, страница статуса заказа по токену
	Route::options('/api/widget/rental-timeline/book', [\App\Http\Controllers\RentalBookingPublicController::class, 'preflight']);
	Route::post('/api/widget/rental-timeline/book', [\App\Http\Controllers\RentalBookingPublicController::class, 'store'])
		->middleware('throttle:30,1')->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class])->name('rental_booking.store');
	Route::get('/widget/rental-booking/{token}', [\App\Http\Controllers\RentalBookingPublicController::class, 'status'])->where('token', '[A-Za-z0-9]{40}')->name('rental_booking.status');
	Route::post('/widget/rental-booking/{token}/pay', [\App\Http\Controllers\RentalBookingPublicController::class, 'pay'])->where('token', '[A-Za-z0-9]{40}')->name('rental_booking.pay');

	// Виджет «Таймлайн бронирования»: публичные адреса (iframe / JSON / JS)
	Route::get('/widget/rental-timeline/{userId}', [\App\Http\Controllers\RentalTimelinePublicController::class, 'iframe'])->whereNumber('userId')->name('rental_timeline.iframe');
	Route::get('/api/widget/rental-timeline', [\App\Http\Controllers\RentalTimelinePublicController::class, 'data'])->middleware('throttle:120,1')->name('rental_timeline.data');
	Route::get('/widget/rental-timeline.js', [\App\Http\Controllers\RentalTimelinePublicController::class, 'script'])->name('rental_timeline.script');

	/*
	|--------------------------------------------------------------------------
	| Personal Bot (Организатор Pro — свой бот)
	|--------------------------------------------------------------------------
	*/
	Route::middleware([
	    'auth:sanctum',
	    config('jetstream.auth_session'),
	    'verified',
	])->group(function () {
	    Route::post('/profile/channels/personal-bot/telegram',
	        [\App\Http\Controllers\PersonalBotController::class, 'storeTelegram'])
	        ->name('profile.personal_bot.telegram');

	    Route::post('/profile/channels/personal-bot/max',
	        [\App\Http\Controllers\PersonalBotController::class, 'storeMax'])
	        ->name('profile.personal_bot.max');

	    Route::patch('/profile/channels/{channel}/update-token',
	        [\App\Http\Controllers\PersonalBotController::class, 'updateToken'])
	        ->name('profile.personal_bot.update_token');

	    Route::post('/profile/channels/{channel}/recheck',
	        [\App\Http\Controllers\PersonalBotController::class, 'recheck'])
	        ->name('profile.personal_bot.recheck');
	});

	/*
		|--------------------------------------------------------------------------
		| Organizer request (public)
		|--------------------------------------------------------------------------
	*/
	
	// Заявки больше не принимаются: роль выдаётся самоназначением (окно «Хотите стать организатором?»)
	Route::post('/organizer/request', fn () => redirect()->route('organizer.become'))
    ->name('organizer.request');
	
	/*
		|--------------------------------------------------------------------------
		| ADMIN
		|--------------------------------------------------------------------------
	*/
	
	// Список локаций: администратор — все, владелец площадки — только свои (проверка и фильтр в контроллере)
	Route::middleware(['auth'])->get('/admin/locations', [AdminLocationController::class, 'index'])->name('admin.locations.index');

	// Настройки локации: администратор или владелец площадки (с журналом изменений)
	Route::middleware(['auth', 'location.manage'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/locations/{location}/edit', [AdminLocationController::class, 'edit'])->name('locations.edit');
        Route::put('/locations/{location}', [AdminLocationController::class, 'update'])->name('locations.update');
        Route::post('/locations/{location}/photos/reorder', [AdminLocationPhotoController::class, 'reorder'])
		->name('locations.photos.reorder');
		
        Route::delete('/locations/{location}/photos/{media}', [AdminLocationPhotoController::class, 'destroy'])
		->name('locations.photos.destroy');

        Route::post('/locations/{location}/directions', [AdminLocationController::class, 'saveDirections'])
            ->name('locations.directions.save');

        Route::post('/locations/{location}/price-rules', [AdminLocationController::class, 'savePriceRules'])
            ->name('locations.price_rules.save');

        Route::post('/locations/{location}/trust', [AdminLocationController::class, 'saveTrust'])
            ->name('locations.trust.save');
        Route::delete('/locations/{location}/trust/{trust}', [AdminLocationController::class, 'destroyTrust'])
            ->name('locations.trust.destroy');

    });

	
	Route::middleware(['auth', 'can:is-admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
		
        Route::post('/broadcasts/dry-run', [AdminBroadcastController::class, 'dryRun'])
		->name('broadcasts.dry_run');
        Route::post('/broadcasts/preview-audience', [AdminBroadcastController::class, 'previewAudience'])
		->name('broadcasts.preview_audience');
        
        Route::post('/broadcasts/test-send', [AdminBroadcastController::class, 'testSend'])
		->name('broadcasts.test_send');
		
        Route::post('/broadcasts/{broadcast}/launch', [AdminBroadcastController::class, 'launch'])
		->name('broadcasts.launch');
        
        Route::get('/broadcasts', [AdminBroadcastController::class, 'index'])
		->name('broadcasts.index');
        
        Route::get('/broadcasts/create', [AdminBroadcastController::class, 'create'])
		->name('broadcasts.create');
        
        Route::post('/broadcasts/upload-image', [AdminBroadcastController::class, 'uploadImage'])
		->name('broadcasts.upload_image');

        Route::post('/broadcasts', [AdminBroadcastController::class, 'store'])
		->name('broadcasts.store');
        
        Route::get('/broadcasts/{broadcast}/edit', [AdminBroadcastController::class, 'edit'])
		->name('broadcasts.edit');
        
        Route::patch('/broadcasts/{broadcast}', [AdminBroadcastController::class, 'update'])
		->name('broadcasts.update');
        Route::get('/notification-templates', [AdminNotificationTemplateController::class, 'index'])
		->name('notification_templates.index');
		
        Route::get('/notification-templates/{template}/edit', [AdminNotificationTemplateController::class, 'edit'])
		->name('notification_templates.edit');
        
        Route::patch('/notification-templates/{template}', [AdminNotificationTemplateController::class, 'update'])
		->name('notification_templates.update');
		
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::post('/settings/deletion-delay', [AdminDashboardController::class, 'updateDeletionDelay'])->name('settings.deletion_delay');
		
        Route::get('/audits', [AdminAuditController::class, 'index'])->name('audits.index');

        Route::get('/apps', [AdminAppController::class, 'index'])->name('apps.index');
        Route::get('/apps/{brand}', [AdminAppController::class, 'edit'])->name('apps.edit');
        Route::post('/apps/{brand}', [AdminAppController::class, 'update'])->name('apps.update');
        Route::post('/apps/{brand}/preview-css', [AdminAppController::class, 'previewCss'])->name('apps.preview_css');

        Route::get('/level-scales', [\App\Http\Controllers\Admin\AdminLevelScalesController::class, 'index'])->name('level_scales.index');
        Route::get('/level-scales/new-region', [\App\Http\Controllers\Admin\AdminLevelScalesController::class, 'newRegion'])->name('level_scales.new_region');
        Route::post('/level-scales/new-region', [\App\Http\Controllers\Admin\AdminLevelScalesController::class, 'createRegion'])->name('level_scales.create_region');
        Route::get('/level-scales/{type}/{ref}', [\App\Http\Controllers\Admin\AdminLevelScalesController::class, 'edit'])->name('level_scales.edit');
        Route::post('/level-scales/{type}/{ref}', [\App\Http\Controllers\Admin\AdminLevelScalesController::class, 'update'])->name('level_scales.update');
        Route::post('/level-scales/{type}/{ref}/reset', [\App\Http\Controllers\Admin\AdminLevelScalesController::class, 'reset'])->name('level_scales.reset');
        Route::post('/level-scales/{type}/{ref}/restore/{change}', [\App\Http\Controllers\Admin\AdminLevelScalesController::class, 'restore'])->name('level_scales.restore');
		
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
        Route::post('/users/{user}/role', [AdminRoleController::class, 'updateUserRole'])->name('users.role.update');
        Route::post('/users/{user}/rating-adjust', [AdminRoleController::class, 'updateRatingAdjust'])->name('users.rating-adjust.update');
        Route::post('/users/{user}/club-manager', [AdminRoleController::class, 'updateClubManager'])->name('users.club-manager.update');
        Route::post('/users/{user}/brand', [AdminRoleController::class, 'updateUserBrand'])->name('users.brand.update');
        Route::post('/users/{user}/pro', [\App\Http\Controllers\Admin\AdminSubscriptionController::class, 'grantPro'])->name('users.pro.grant');
        Route::delete('/users/{user}/purge', [AdminUserController::class, 'purge'])->name('users.purge');

        Route::get('/users/duplicates', [\App\Http\Controllers\Admin\AdminUserDuplicatesController::class, 'index'])
            ->name('users.duplicates');
        Route::post('/users/duplicates/merge', [\App\Http\Controllers\Admin\AdminUserDuplicatesController::class, 'merge'])
            ->name('users.duplicates.merge');

        Route::get('/debtor-matches/{key}/{user}', [\App\Http\Controllers\Admin\AdminDebtorMatchController::class, 'show'])->name('debtor_matches.show');
        Route::post('/debtor-matches/{key}/{user}', [\App\Http\Controllers\Admin\AdminDebtorMatchController::class, 'confirm'])->name('debtor_matches.confirm');

        // Рекламные мероприятия
        Route::get('/events/{event}/ad/confirm', [\App\Http\Controllers\Admin\AdminAdEventController::class, 'confirm'])->name('events.ad.confirm');
        Route::get('/events/{event}/ad/reject',  [\App\Http\Controllers\Admin\AdminAdEventController::class, 'reject'])->name('events.ad.reject');

        // Premium / PRO подписки
        Route::get('/subscriptions/premium/{payment}/confirm', [\App\Http\Controllers\Admin\AdminSubscriptionController::class, 'confirmPremium'])
            ->name('subscriptions.premium_confirm');
        Route::get('/subscriptions/pro/{payment}/confirm', [\App\Http\Controllers\Admin\AdminSubscriptionController::class, 'confirmPro'])
            ->name('subscriptions.pro_confirm');
        Route::post('/subscriptions/premium/{premiumSubscription}/deactivate', [\App\Http\Controllers\Admin\AdminSubscriptionController::class, 'deactivatePremium'])
            ->name('subscriptions.premium_deactivate');
        Route::post('/subscriptions/pro/{organizerSubscription}/deactivate', [\App\Http\Controllers\Admin\AdminSubscriptionController::class, 'deactivatePro'])
            ->name('subscriptions.pro_deactivate');
		
        Route::post('/users/{user}/restrictions/events', [AdminUserRestrictionController::class, 'banEvents'])
		->name('users.restrictions.events');
		
        Route::post('/users/{user}/restrictions/clear', [AdminUserRestrictionController::class, 'clearAll'])
		->name('users.restrictions.clear');
		
        Route::get('/organizer-requests', [OrganizerRequestAdminController::class, 'index'])
		->name('organizer_requests.index');
		
        Route::post('/organizer-requests/{request}/approve', [OrganizerRequestAdminController::class, 'approve'])
		->name('organizer_requests.approve');
		
        Route::post('/organizer-requests/{request}/reject', [OrganizerRequestAdminController::class, 'reject'])
		->name('organizer_requests.reject');
		
        // Locations CRUD
        Route::get('/locations/create', [AdminLocationController::class, 'create'])->name('locations.create');
        Route::post('/locations', [AdminLocationController::class, 'store'])->name('locations.store');

        // Platform payment settings (Premium + ads)
        Route::get('/platform-payment', [\App\Http\Controllers\Admin\AdminPlatformPaymentController::class, 'edit'])
            ->name('platform_payment_settings');
        Route::post('/platform-payment', [\App\Http\Controllers\Admin\AdminPlatformPaymentController::class, 'update'])
            ->name('platform_payment_settings.update');
        // Общий Telegram-канал платформы для анонсов организаторов
        Route::get('/platform-channel', [\App\Http\Controllers\Admin\AdminPlatformChannelController::class, 'index'])->name('platform_channel.index');
        Route::post('/platform-channel', [\App\Http\Controllers\Admin\AdminPlatformChannelController::class, 'store'])->name('platform_channel.store');
        Route::post('/platform-channel/ban', [\App\Http\Controllers\Admin\AdminPlatformChannelController::class, 'ban'])->name('platform_channel.ban');
        Route::delete('/platform-channel/ban/{userId}', [\App\Http\Controllers\Admin\AdminPlatformChannelController::class, 'unban'])->whereNumber('userId')->name('platform_channel.unban');
        Route::post('/platform-channel/{channel}/toggle', [\App\Http\Controllers\Admin\AdminPlatformChannelController::class, 'toggle'])->name('platform_channel.toggle');
        Route::post('/platform-channel/{channel}/check', [\App\Http\Controllers\Admin\AdminPlatformChannelController::class, 'check'])->name('platform_channel.check');
        Route::delete('/platform-channel/{channel}', [\App\Http\Controllers\Admin\AdminPlatformChannelController::class, 'detach'])->name('platform_channel.detach');
        Route::delete('/locations/{location}', [AdminLocationController::class, 'destroy'])->name('locations.destroy');
		
        Route::get('/impersonate', [ImpersonationController::class, 'index'])->name('impersonate.index');
        Route::post('/impersonate/start/{user}', [ImpersonationController::class, 'start'])->name('impersonate.start');
        Route::get('/impersonate/search', [ImpersonationController::class, 'search'])->name('impersonate.search');
	});

// Выход из режима impersonation — БЕЗ can:is-admin (вошли как другой пользователь)
Route::post('/admin/impersonate/leave', [ImpersonationController::class, 'leave'])
    ->middleware(['auth'])
    ->name('admin.impersonate.leave');


/*
|--------------------------------------------------------------------------
| Tournament PUBLIC pages
|--------------------------------------------------------------------------
*/
Route::get('/events/{event}/game/results', [\App\Http\Controllers\FriendlyGameController::class, 'results'])
    ->name('game.results');

// Расширенная статистика матча (турниры — публично, товарищеские — как game.results)
Route::get('/matches/{match}/stats', [\App\Http\Controllers\MatchStatsPageController::class, 'show'])
    ->whereNumber('match')->name('match.stats');
Route::get('/matches/{match}/stats.pdf', [\App\Http\Controllers\MatchStatsPageController::class, 'pdf'])
    ->whereNumber('match')->name('match.stats.pdf');

Route::get('/events/{event}/tournament', [TournamentPublicController::class, 'show'])
    ->name('tournament.public.show');

Route::get('/events/{event}/tournament/live', [TournamentPublicController::class, 'liveData'])
    ->name('tournament.public.live');

Route::get('/events/{event}/tournament/bracket/{stage}', [TournamentPublicController::class, 'bracket'])
    ->name('tournament.public.bracket');

// Live-фрагмент ленты "ход матча" — дёргается JS по WebSocket-сигналу
// TournamentMatchRallyUpdated, без этого live-обновление недоступно.
Route::get('/events/{event}/tournament/matches/{match}/progress', [TournamentPublicController::class, 'matchProgressFragment'])
    ->name('tournament.public.match_progress');

// whereNumber: краулеры/битые относительные src (например "null") иначе дают 500 (SQLSTATE 22P02),
// а не 404 (GlitchTip VOLLEYPLAY-BACKEND-M: /events/561/tournament/teams/null).
Route::get('/events/{event}/tournament/teams/{team}', [TournamentPublicController::class, 'teamRoster'])
    ->whereNumber('team')
    ->name('tournament.public.team');

Route::get('/organizer/{organizer}/tournaments', [TournamentPublicController::class, 'organizerTournaments'])
    ->name('tournament.organizer');


Route::get('/events/{event}/tournament/tv', [TournamentTvController::class, 'tv'])
    ->name('tournament.tv');
Route::get('/events/{event}/tournament/tv/live', [TournamentTvController::class, 'tvLive'])
    ->middleware('throttle:120,1')->name('tournament.tv.live');

Route::get('/events/{event}/tournament/pdf/schedule', [TournamentTvController::class, 'pdfSchedule'])
    ->name('tournament.pdf.schedule');

Route::get('/events/{event}/tournament/pdf/results', [TournamentTvController::class, 'pdfResults'])
    ->name('tournament.pdf.results');

// Публичная PNG-карточка матча для шаринга (Web Share API / OG:image) — без авторизации.
Route::get('/tournament-matches/{match}/share-card', [TournamentController::class, 'shareCard'])
    ->name('tournament.matches.share_card');



/*
|--------------------------------------------------------------------------
| Tournament management (AUTH + VERIFIED + RESTRICTED + organizer/admin)
|--------------------------------------------------------------------------
*/
Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
    'user.restricted',
])->group(function () {
    // «Игра со статистикой» (обычное мероприятие с events.collect_stats): доступ владелец/staff — в контроллере
    Route::get('/events/{event}/game', [\App\Http\Controllers\FriendlyGameController::class, 'manage'])
        ->name('game.manage');
    Route::post('/events/{event}/game/matches', [\App\Http\Controllers\FriendlyGameController::class, 'storeMatch'])
        ->name('game.matches.store');
    Route::post('/events/{event}/game/bot-team', [\App\Http\Controllers\FriendlyGameController::class, 'addBotTeam'])
        ->name('game.bot-team.add');
    Route::post('/events/{event}/game/config', [\App\Http\Controllers\FriendlyGameController::class, 'updateConfig'])
        ->name('game.config.update');
    Route::post('/events/{event}/game/draft', [\App\Http\Controllers\FriendlyGameController::class, 'saveDraft'])
        ->name('game.draft.save');
    Route::delete('/game-matches/{match}', [\App\Http\Controllers\FriendlyGameController::class, 'destroyMatch'])
        ->name('game.matches.destroy');

    Route::get('/events/{event}/tournament/setup', [TournamentController::class, 'setup'])
        ->name('tournament.setup');

    // Трансляция: «Настройка стрима» (она же пульт). Права — canManageEvent внутри контроллера.
    Route::prefix('/events/{event}/broadcast')->name('broadcast.setup')->group(function () {
        $c = \App\Http\Controllers\BroadcastSetupController::class;
        Route::get('/', [$c, 'show']);
        Route::post('/courts', [$c, 'storeCourt'])->name('.courts.store');
        Route::patch('/courts/{court}', [$c, 'updateCourt'])->whereNumber('court')->name('.courts.update');
        Route::delete('/courts/{court}', [$c, 'destroyCourt'])->whereNumber('court')->name('.courts.destroy');
        Route::post('/courts/{court}/link', [$c, 'issueLink'])->whereNumber('court')->name('.link.issue');
        Route::post('/day-court/link', [$c, 'issueDayLink'])->name('.daylink.issue');
        Route::delete('/courts/{court}/link', [$c, 'revokeLink'])->whereNumber('court')->name('.link.revoke');
        Route::post('/courts/{court}/scorer-link', [$c, 'issueScorerLink'])->whereNumber('court')->name('.scorer.issue');
        Route::post('/courts/{court}/scorer-invite', [$c, 'inviteScorer'])->whereNumber('court')->name('.scorer.invite');
        Route::delete('/courts/{court}/scorer-links/{link}', [$c, 'revokeScorerLink'])->whereNumber(['court', 'link'])->name('.scorer.revoke');
        Route::post('/courts/{court}/control', [$c, 'control'])->whereNumber('court')->name('.control');
        Route::post('/courts/{court}/streams', [$c, 'streams'])->whereNumber('court')->name('.streams');
        Route::post('/courts/{court}/channel', [$c, 'selectChannel'])->whereNumber('court')->name('.channel.select');
        Route::post('/courts/{court}/destinations', [$c, 'storeDestination'])->whereNumber('court')->name('.dest.store');
        Route::post('/courts/{court}/destinations/{destination}/default', [$c, 'defaultDestination'])->whereNumber(['court', 'destination'])->name('.dest.default');
        Route::post('/courts/{court}/destinations/{destination}/reveal', [$c, 'revealDestination'])->whereNumber(['court', 'destination'])->name('.dest.reveal');
        Route::delete('/courts/{court}/destinations/{destination}', [$c, 'destroyDestination'])->whereNumber(['court', 'destination'])->name('.dest.destroy');
        Route::post('/matches/{match}/court', [$c, 'assignMatch'])->whereNumber('match')->name('.match.court');
        Route::post('/theme', [$c, 'saveTheme'])->name('.theme');
        Route::post('/splash', [$c, 'saveSplash'])->name('.splash');
        Route::post('/music', [$c, 'saveMusic'])->name('.music');
        Route::post('/music/file', [$c, 'uploadMusic'])->name('.music.upload');
        Route::delete('/music/file', [$c, 'deleteMusic'])->name('.music.delete');
        Route::post('/bg', [$c, 'uploadBg'])->name('.bg.upload');
        Route::delete('/bg', [$c, 'deleteBg'])->name('.bg.delete');
        Route::post('/teams/{team}/color', [$c, 'teamColor'])->whereNumber('team')->name('.team.color');
        Route::post('/teams/{team}/short-name', [$c, 'teamShortName'])->whereNumber('team')->name('.team.short');
        Route::post('/teams/{team}/logo', [$c, 'teamLogo'])->whereNumber('team')->name('.team.logo');
        Route::delete('/teams/{team}/logo', [$c, 'deleteTeamLogo'])->whereNumber('team')->name('.team.logo.delete');
    });
    // Трансляция из приложения: экран выбора площадки и старт эфира. Права — canManageEvent внутри контроллера.
    Route::prefix('/broadcast/channels')->name('broadcast.channels')->group(function () {
        $c = \App\Http\Controllers\BroadcastChannelController::class;
        Route::get('/', [$c, 'index']);
        Route::post('/', [$c, 'store'])->name('.store');
        Route::patch('/{channel}', [$c, 'update'])->whereNumber('channel')->name('.update');
        Route::post('/{channel}/default', [$c, 'makeDefault'])->whereNumber('channel')->name('.default');
        Route::post('/{channel}/reveal', [$c, 'reveal'])->whereNumber('channel')->name('.reveal');
        Route::delete('/{channel}', [$c, 'destroy'])->whereNumber('channel')->name('.destroy');
    });
    Route::get('/broadcast/camera', [\App\Http\Controllers\BroadcastCameraController::class, 'index'])->name('broadcast.camera');
    Route::post('/broadcast/camera/{court}/start', [\App\Http\Controllers\BroadcastCameraController::class, 'start'])
        ->whereNumber('court')->name('broadcast.camera.start');
    Route::post('/broadcast/camera/{court}/key', [\App\Http\Controllers\BroadcastCameraController::class, 'replaceKey'])
        ->whereNumber('court')->name('broadcast.camera.key');
    Route::post('/events/{event}/tournament/sync-league', [TournamentController::class, 'syncAllTeamsToLeague'])
        ->name('tournament.syncLeague');

    Route::post('/events/{event}/tournament/stages', [TournamentController::class, 'createStage'])
        ->name('tournament.stages.store');

    Route::post('/events/{event}/tournament/applications/{application}/approve', [TournamentController::class, 'approveApplication'])
        ->name('tournament.application.approve');

    Route::post('/events/{event}/tournament/applications/{application}/reject', [TournamentController::class, 'rejectApplication'])
        ->name('tournament.application.reject');

    Route::post('/events/{event}/tournament/draw', [TournamentController::class, 'draw'])
        ->name('tournament.draw');

    Route::post('/events/{event}/tournament/king-beach/groups', [TournamentController::class, 'kingBeachCreateGroup'])
        ->name('tournament.kingBeach.createGroup');

    Route::post('/events/{event}/tournament/king-beach/distribute', [TournamentController::class, 'kingBeachDistributeRandom'])
        ->name('tournament.kingBeach.distribute');

    Route::post('/events/{event}/tournament/king-beach/assign-manual', [TournamentController::class, 'kingBeachAssignManual'])
        ->name('tournament.kingBeach.assignManual');

    Route::get('/events/{event}/played', [\App\Http\Controllers\MatchPlayedController::class, 'show'])->whereNumber('event')->name('tournament.played');
    Route::post('/events/{event}/played', [\App\Http\Controllers\MatchPlayedController::class, 'save'])->whereNumber('event')->name('tournament.played.save');

    Route::get('/tournament-matches/{match}/score', [TournamentController::class, 'scoreForm'])
        ->name('tournament.matches.score.form');

    Route::patch('/tournament-matches/{match}/score', [TournamentController::class, 'score'])
        ->name('tournament.matches.score');

    Route::patch('/tournament-matches/{match}/rescore', [TournamentController::class, 'rescoreMatch'])
        ->name('tournament.matches.rescore');

    // Player match stats (detailed)
    Route::get('/events/{event}/tournament/start-scoring', [TournamentController::class, 'startScoring'])
        ->name('tournament.start_scoring');

    Route::get('/tournament-matches/{match}/player-stats', [TournamentController::class, 'playerStatsForm'])
        ->name('tournament.matches.player_stats.form');
    Route::post('/tournament-matches/{match}/player-stats', [TournamentController::class, 'playerStatsSave'])
        ->name('tournament.matches.player_stats.save');

    Route::get('/tournament-matches/{match}/pdf-stats', [TournamentController::class, 'pdfMatchStats'])
        ->name('tournament.matches.pdf_stats');

    // Поочковый ввод счёта со статистикой (rally-режим)
    Route::get('/tournament-matches/{match}/score/rally', [TournamentController::class, 'rallyForm'])
        ->name('tournament.matches.rally.form');
    Route::post('/tournament-matches/{match}/score/rally/point', [TournamentController::class, 'rallyRecordPoint'])
        ->name('tournament.matches.rally.point');
    Route::post('/tournament-matches/{match}/score/rally/undo', [TournamentController::class, 'rallyUndoLastPoint'])
        ->name('tournament.matches.rally.undo');
    Route::get('/tournament-matches/{match}/score/rally/fragment', [TournamentController::class, 'rallyFragment'])
        ->name('tournament.matches.rally.fragment');
    Route::post('/tournament-matches/{match}/score/rally/lineup/start', [TournamentController::class, 'rallySetStart'])
        ->name('tournament.matches.rally.lineup.start');
    Route::post('/tournament-matches/{match}/score/rally/lineup/event', [TournamentController::class, 'rallyLineupEvent'])
        ->name('tournament.matches.rally.lineup.event');
    Route::post('/tournament-matches/{match}/score/rally/jersey', [TournamentController::class, 'rallyJersey'])
        ->name('tournament.matches.rally.jersey');
    Route::post('/tournament-matches/{match}/score/rally/serve-first', [TournamentController::class, 'rallyServeFirst'])
        ->name('tournament.matches.rally.serve.first');
    Route::post('/tournament-matches/{match}/score/rally/match-start', [TournamentController::class, 'rallyMatchStart'])
        ->name('tournament.matches.rally.match.start');
    Route::post('/tournament-matches/{match}/score/rally/match-unstart', [TournamentController::class, 'rallyMatchUnstart'])
        ->name('tournament.matches.rally.match.unstart');
    Route::post('/tournament-matches/{match}/score/rally/serve-mark', [TournamentController::class, 'rallyServeMark'])
        ->name('tournament.matches.rally.serve.mark');
    Route::post('/tournament-matches/{match}/score/rally/finalize', [TournamentController::class, 'rallyFinalize'])
        ->name('tournament.matches.rally.finalize');
    Route::post('/tournament-matches/{match}/score/rally/reopen', [TournamentController::class, 'rallyReopen'])
        ->name('tournament.matches.rally.reopen');

    Route::post('/events/{event}/tournament/apply-promotion', [TournamentController::class, 'applyDivisionPromotion'])
        ->name('tournament.applyPromotion');

    Route::post('/tournament-tiebreakers/{tiebreaker}/match', [TournamentController::class, 'tiebreakerCreateMatch'])
        ->name('tournament.tiebreaker.match.create');

    Route::post('/tournament-tiebreakers/{tiebreaker}/lot', [TournamentController::class, 'tiebreakerResolveLot'])
        ->name('tournament.tiebreaker.lot.resolve');

    Route::post('/tournament-tiebreaker-sets/{set}/full-diff', [TournamentController::class, 'tiebreakerSetResolveFullDiff'])
        ->name('tournament.tiebreaker.set.fullDiff');
    Route::post('/tournament-tiebreaker-sets/{set}/matches', [TournamentController::class, 'tiebreakerSetCreateMatches'])
        ->name('tournament.tiebreaker.set.matches');
    Route::post('/tournament-tiebreaker-sets/{set}/lottery', [TournamentController::class, 'tiebreakerSetResolveLottery'])
        ->name('tournament.tiebreaker.set.lottery');

    Route::post('/tournament-stages/{stage}/form-divisions', [TournamentController::class, 'formDivisions'])
        ->name('tournament.stages.formDivisions');

    Route::post('/tournament-stages/{stage}/king-beach-form-divisions', [TournamentController::class, 'kingBeachFormDivisions'])
        ->name('tournament.kingBeach.formDivisions');

    Route::post('/tournament-stages/{stage}/advance', [TournamentController::class, 'advance'])
        ->name('tournament.stages.advance');

    Route::post('/tournament-stages/{stage}/advance-crossover', [TournamentController::class, 'advanceCrossover'])
        ->name('tournament.stages.advanceCrossover');

    // Кусок 2, шаг 2а (2026-08-15): новая модель "скелет → запуск" — не
    // заменяет advance/advanceCrossover/formDivisions выше (те продолжают
    // обслуживать companion-стадии, созданные до этого рефакторинга).
    Route::post('/tournament-stages/{stage}/launch', [TournamentController::class, 'launchStage'])
        ->name('tournament.stages.launch');


    Route::post('/tournament-stages/{stage}/schedule', [TournamentController::class, 'generateSchedule'])
        ->name('tournament.stages.schedule');

    Route::post('/tournament-stages/{stage}/assign-courts', [TournamentController::class, 'assignCourts'])
        ->name('tournament.stages.assignCourts');

    Route::post('/tournament-stages/{stage}/next-round', [TournamentController::class, 'nextRound'])
        ->name('tournament.stages.nextRound');

    Route::post('/tournament-stages/{stage}/finish', [TournamentController::class, 'finishStage'])
        ->name('tournament.stages.finish');

    Route::post('/tournament-stages/{stage}/finish-force', [TournamentController::class, 'finishStageForce'])
        ->name('tournament.stages.finishForce');


    Route::post('/events/{event}/tournament/mvp', [TournamentController::class, 'setMvp'])
        ->name('tournament.mvp');

    Route::post('/events/{event}/tournament/photos', [TournamentController::class, 'uploadPhotos'])
        ->name('tournament.photos.store');

    Route::delete('/events/{event}/tournament/photos/{mediaId}', [TournamentController::class, 'deletePhoto'])
        ->name('tournament.photos.destroy');

    Route::post('/tournament-stages/{stage}/revert', [TournamentController::class, 'revertStage'])
        ->name('tournament.stages.revert');

    Route::post('/tournament-stages/{stage}/quick-create-finals', [TournamentController::class, 'quickCreateFinals'])
        ->name('tournament.stages.quickCreateFinals');

    Route::delete('/tournament-stages/{stage}', [TournamentController::class, 'destroyStage'])
        ->name('tournament.stages.destroy');

    // King of the Court — переделано под официальные правила 2026-09-07,
    // отдельный контроллер (TournamentController.php уже >3800 строк).
    Route::get('/tournament-stages/{stage}/king-of-court/assign', [TournamentKingOfCourtController::class, 'assignForm'])
        ->name('tournament.kingOfCourt.assignForm');
    Route::post('/tournament-stages/{stage}/king-of-court/assign', [TournamentKingOfCourtController::class, 'assign'])
        ->name('tournament.kingOfCourt.assign');
    Route::get('/tournament-stages/{stage}/king-of-court/score', [TournamentKingOfCourtController::class, 'scoreForm'])
        ->name('tournament.kingOfCourt.scoreForm');
    Route::post('/tournament-stages/{stage}/king-of-court/point', [TournamentKingOfCourtController::class, 'point'])
        ->name('tournament.kingOfCourt.point');
    Route::post('/tournament-stages/{stage}/king-of-court/undo', [TournamentKingOfCourtController::class, 'undo'])
        ->name('tournament.kingOfCourt.undo');
    Route::post('/tournament-stages/{stage}/king-of-court/end-round', [TournamentKingOfCourtController::class, 'endRound'])
        ->name('tournament.kingOfCourt.endRound');
    Route::post('/tournament-stages/{stage}/king-of-court/next-round', [TournamentKingOfCourtController::class, 'nextRound'])
        ->name('tournament.kingOfCourt.nextRound');
    Route::post('/tournament-stages/{stage}/king-of-court/colors', [TournamentKingOfCourtController::class, 'saveColors'])
        ->name('tournament.kingOfCourt.saveColors');
    // Групповой этап (несколько кортов сразу) + финал по итогам групп.
    Route::get('/events/{event}/tournament/king-of-court/form-courts', [TournamentKingOfCourtController::class, 'formCourtsForm'])
        ->name('tournament.kingOfCourt.formCourtsForm');
    Route::post('/events/{event}/tournament/king-of-court/form-courts', [TournamentKingOfCourtController::class, 'formCourtsStore'])
        ->name('tournament.kingOfCourt.formCourtsStore');
    Route::post('/tournament-stages/{stage}/king-of-court/form-final', [TournamentKingOfCourtController::class, 'formFinal'])
        ->name('tournament.kingOfCourt.formFinal');
});


/*
|--------------------------------------------------------------------------
| Leagues & Seasons management (AUTH + VERIFIED + RESTRICTED)
|--------------------------------------------------------------------------
*/
Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
    'user.restricted',
])->group(function () {
    // Лиги — CRUD
    Route::get('/leagues', [LeagueController::class, 'index'])
        ->name('leagues.index');
    Route::get('/leagues/create', [LeagueController::class, 'create'])
        ->name('leagues.create');
    Route::post('/leagues', [LeagueController::class, 'store'])
        ->name('leagues.store');
    Route::get('/leagues/{league}/edit', [LeagueController::class, 'edit'])
        ->name('leagues.edit');
    Route::put('/leagues/{league}', [LeagueController::class, 'update'])
        ->name('leagues.update.league');
    Route::delete('/leagues/{league}', [LeagueController::class, 'destroy'])
        ->name('leagues.destroy');

    // Сезоны — CRUD (внутри лиги)
    Route::get('/leagues/{league}/seasons/create', [TournamentSeasonController::class, 'create'])
        ->name('seasons.create');
    Route::post('/leagues/{league}/seasons', [TournamentSeasonController::class, 'store'])
        ->name('seasons.store');
    Route::get('/seasons/{season}/edit', [TournamentSeasonController::class, 'edit'])
        ->name('seasons.edit');
    Route::put('/seasons/{season}', [TournamentSeasonController::class, 'update'])
        ->name('seasons.update');
    Route::delete('/seasons/{season}', [TournamentSeasonController::class, 'destroy'])
        ->name('seasons.destroy');

    // Сезон — статус
    Route::post('/seasons/{season}/activate', [TournamentSeasonController::class, 'activate'])
        ->name('seasons.activate');
    Route::post('/seasons/{season}/complete', [TournamentSeasonController::class, 'complete'])
        ->name('seasons.complete');
    Route::post('/seasons/{season}/promote', [TournamentSeasonController::class, 'executePromotion'])
        ->name('seasons.promote');
    Route::post('/promotions/{promotionHistory}/decline', [TournamentSeasonController::class, 'declineTransfer'])
        ->name('promotions.decline');

    // Ручное управление командами в лиге
    Route::post('/seasons/{season}/teams/{leagueTeam}/relegate', [TournamentSeasonController::class, 'relegateTeam'])
        ->name('seasons.teams.relegate');
    Route::post('/seasons/{season}/teams/{leagueTeam}/transfer', [TournamentSeasonController::class, 'transferTeam'])
        ->name('seasons.teams.transfer');
    Route::post('/seasons/{season}/teams/{leagueTeam}/activate', [TournamentSeasonController::class, 'activateTeam'])
        ->name('seasons.teams.activate');

    // Дивизионы (бывшие "лиги" внутри сезона) — CRUD
    Route::post('/seasons/{season}/divisions', [TournamentSeasonController::class, 'storeLeague'])
        ->name('seasons.divisions.store');
    Route::put('/divisions/{league}', [TournamentSeasonController::class, 'updateLeague'])
        ->name('divisions.update');
    Route::delete('/divisions/{league}', [TournamentSeasonController::class, 'destroyLeague'])
        ->name('divisions.destroy');

    // Команды в дивизионе
    Route::post('/divisions/{league}/teams', [TournamentSeasonController::class, 'addTeamToLeague'])
        ->name('divisions.teams.store');
    Route::delete('/division-teams/{leagueTeam}', [TournamentSeasonController::class, 'removeTeamFromLeague'])
        ->name('divisions.teams.destroy');

    // Управление статусом команды в дивизионе
    Route::post('/division-teams/{leagueTeam}/to-reserve', [TournamentSeasonController::class, 'toReserve'])
        ->name('divisions.teams.toReserve');
    Route::post('/division-teams/{leagueTeam}/activate', [TournamentSeasonController::class, 'activateLeagueTeam'])
        ->name('divisions.teams.activate');
    Route::post('/division-teams/{leagueTeam}/move-reserve', [TournamentSeasonController::class, 'moveReserve'])
        ->name('divisions.teams.moveReserve');
    Route::post('/divisions/{league}/create-and-add', [TournamentSeasonController::class, 'createAndAddToLeague'])
        ->name('divisions.createAndAdd');

    // Замены в лиговых турнирах
    Route::post('/leagues/{league}/substitutions', [\App\Http\Controllers\TeamSubstitutionController::class, 'store'])
        ->name('leagues.substitutions.store');
    Route::post('/leagues/{league}/substitutions/request', [\App\Http\Controllers\TeamSubstitutionController::class, 'requestAsSubstitute'])
        ->name('leagues.substitutions.request');
    Route::post('/substitutions/{substitution}/confirm', [\App\Http\Controllers\TeamSubstitutionController::class, 'confirm'])
        ->name('substitutions.confirm');
    Route::post('/substitutions/{substitution}/cancel', [\App\Http\Controllers\TeamSubstitutionController::class, 'cancel'])
        ->name('substitutions.cancel');

    // Привязка турниров к сезону
    Route::post('/seasons/{season}/events', [TournamentSeasonController::class, 'attachEvent'])
        ->name('seasons.events.attach');
    Route::delete('/seasons/{season}/events/{event}', [TournamentSeasonController::class, 'detachEvent'])
        ->name('seasons.events.detach');

    // Редирект со старого /seasons
    Route::get('/seasons', fn() => redirect()->route('leagues.index'))
        ->name('seasons.index');
});

/*
|--------------------------------------------------------------------------
| Leagues & Seasons PUBLIC pages
|--------------------------------------------------------------------------
*/
Route::get('/leagues/all', [LeagueController::class, 'publicIndex'])
    ->name('leagues.public');
Route::get('/l/{slug}', [LeagueController::class, 'showBySlug'])
    ->name('leagues.show.slug');
Route::get('/seasons/{season}', [TournamentSeasonController::class, 'show'])
    ->name('seasons.show');
Route::get('/l/{leagueSlug}/s/{slug}', [TournamentSeasonController::class, 'showBySlug'])
    ->name('seasons.show.slug');

// Редирект со старого формата /s/{slug}
Route::get('/s/{slug}', function (string $slug) {
    $season = App\Models\TournamentSeason::where('slug', $slug)->firstOrFail();
    $leagueSlug = $season->league?->slug ?? 'league';
    return redirect()->route('seasons.show.slug', [$leagueSlug, $slug], 301);
})->where('slug', '(?![A-Za-z0-9]{40}$)[^/]+') // 40 симв. [A-Za-z0-9] — токен ведущего матча (/s/{token}, routes/broadcast.php)
    ->name('seasons.show.slug.legacy');


/*
|--------------------------------------------------------------------------
| Players rating (PUBLIC)
|--------------------------------------------------------------------------
*/
Route::get('/players/rating', [PlayerRatingController::class, 'index'])
    ->name('players.rating');
Route::get('/players/rating/count', [PlayerRatingController::class, 'count'])
    ->name('players.rating.count');
Route::get('/players/teams/count', [PlayerRatingController::class, 'teamsCount'])->name('players.teams.count');
Route::get('/players/teams', [PlayerRatingController::class, 'teams'])
    ->name('players.teams');
Route::get('/pages/rating-info', fn() => view('pages.rating_info'))
    ->name('pages.rating_info');

/*
|--------------------------------------------------------------------------
| Team stats + Excel export (PUBLIC)
|--------------------------------------------------------------------------
*/
Route::get('/teams/{team}/stats', [TeamStatsController::class, 'show'])
    ->name('teams.stats');
Route::get('/events/{event}/tournament/excel/results', [TeamStatsController::class, 'exportResults'])
    ->name('tournament.excel.results');
Route::get('/seasons/{season}/excel', [TeamStatsController::class, 'exportSeasonStats'])
    ->name('seasons.excel');

	/*
		|--------------------------------------------------------------------------
		| Public users
		|--------------------------------------------------------------------------
	*/
	
	Route::get('/users', [UserDirectoryController::class, 'index'])->name('users.index');
	
	Route::get('/user/{user}', [UserPublicController::class, 'show'])
    ->whereNumber('user')
    ->middleware('track.view:user,user')
    ->name('users.show');
	
	/*
		|--------------------------------------------------------------------------
		| Public pages
		|--------------------------------------------------------------------------
	*/
	
	Route::get('/level_players', \App\Http\Controllers\LevelPlayersController::class)->name('level_players');
	Route::get('/level-test', [\App\Http\Controllers\LevelTestController::class, 'show'])->name('level_test');
	Route::post('/level-test/result', [\App\Http\Controllers\LevelTestController::class, 'result'])->middleware('throttle:60,1')->name('level_test.result');
Route::get('/tournament-formats', fn () => view('pages.tournament_formats'))->name('tournament_formats');
	
	Route::view('/personal_data_agreement', 'pages.personal_data_agreement')
    ->name('personal_data_agreement');
Route::view('/user_agreement', 'pages.user_agreement')->name('user_agreement');
	
	
Route::view('/rules', 'pages.rules')->name('rules');
Route::view('/help', 'pages.help')->name('help');
Route::view('/about', 'pages.about')->name('about');
	
/*
|--------------------------------------------------------------------------
| User Social (votes + likes)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {
    Route::post('/user/{user}/vote', [\App\Http\Controllers\UserSocialController::class, 'vote'])
        ->whereNumber('user')
        ->name('user.vote');
    Route::post('/user/{user}/like', [\App\Http\Controllers\UserSocialController::class, 'like'])
        ->whereNumber('user')
        ->name('user.like');
    Route::post('/premium/trial', [PremiumController::class, 'activateTrial'])
        ->name('premium.trial');
    Route::post('/premium/pay', [PremiumController::class, 'pay'])
        ->name('premium.pay');
    Route::post('/premium/confirm/{payment}', [PremiumController::class, 'confirmPayment'])
        ->name('premium.confirm');
    Route::post('/premium/renew', [PremiumController::class, 'renew'])
        ->name('premium.renew');
});

/*
|--------------------------------------------------------------------------
| Volleyball Schools
|--------------------------------------------------------------------------
*/
// Статичные роуты ПЕРЕД динамическим {slug}
Route::get('/volleyball_school', [\App\Http\Controllers\VolleyballSchoolController::class, 'index'])
    ->name('volleyball_school.index');

Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {
    Route::get('/volleyball_school/create', [\App\Http\Controllers\VolleyballSchoolController::class, 'create'])
        ->name('volleyball_school.create');
    Route::post('/volleyball_school', [\App\Http\Controllers\VolleyballSchoolController::class, 'store'])
        ->name('volleyball_school.store');
    Route::get('/volleyball_school/my/edit', [\App\Http\Controllers\VolleyballSchoolController::class, 'edit'])
        ->name('volleyball_school.edit');
    Route::put('/volleyball_school/my/edit', [\App\Http\Controllers\VolleyballSchoolController::class, 'update'])
        ->name('volleyball_school.update');
    Route::delete('/volleyball_school/{school}', [\App\Http\Controllers\VolleyballSchoolController::class, 'destroy'])
        ->name('volleyball_school.destroy');

    // Ростер тренеров школы (организатор школы / админ)
    Route::get('/volleyball_school/{school}/trainers', [\App\Http\Controllers\SchoolTrainerController::class, 'index'])
        ->name('volleyball_school.trainers.index');
    Route::post('/volleyball_school/{school}/trainers', [\App\Http\Controllers\SchoolTrainerController::class, 'store'])
        ->name('volleyball_school.trainers.store');
    Route::patch('/volleyball_school/{school}/trainers/{membership}', [\App\Http\Controllers\SchoolTrainerController::class, 'updatePermissions'])
        ->name('volleyball_school.trainers.update');
    Route::delete('/volleyball_school/{school}/trainers/{membership}', [\App\Http\Controllers\SchoolTrainerController::class, 'destroy'])
        ->name('volleyball_school.trainers.destroy');
    Route::post('/volleyball_school/{school}/trainers/{membership}/rate', [\App\Http\Controllers\SchoolTrainerController::class, 'rate'])
        ->name('volleyball_school.trainers.rate');
    Route::get('/volleyball_school/{school}/trainers/{membership}/analytics', [\App\Http\Controllers\SchoolTrainerController::class, 'analytics'])
        ->name('volleyball_school.trainers.analytics');

    // Подтверждение/отказ приглашения тренером
    Route::post('/trainers/memberships/{membership}/confirm', [\App\Http\Controllers\TrainerMembershipController::class, 'confirm'])
        ->name('trainer.memberships.confirm');
    Route::post('/trainers/memberships/{membership}/decline', [\App\Http\Controllers\TrainerMembershipController::class, 'decline'])
        ->name('trainer.memberships.decline');

    // Оценка тренера игроком
    Route::post('/occurrences/{occurrence}/trainers/{trainer}/rating', [\App\Http\Controllers\TrainerRatingController::class, 'store'])
        ->name('occurrences.trainers.rating');
});

// Динамический {slug} — ПОСЛЕ статичных
Route::get('/volleyball_school/{slug}', [\App\Http\Controllers\VolleyballSchoolController::class, 'show'])
    ->name('volleyball_school.show');

/*
|--------------------------------------------------------------------------
| Payment Settings
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {
    Route::get('/profile/payment-settings', [\App\Http\Controllers\PaymentSettingsController::class, 'show'])
        ->name('profile.payment_settings');
    Route::post('/profile/payment-settings', [\App\Http\Controllers\PaymentSettingsController::class, 'update'])
        ->name('profile.payment_settings.update')
        ->middleware('block.impersonation');

    Route::post('/payments/{payment}/user-confirm', [\App\Http\Controllers\PaymentController::class, 'userConfirm'])
        ->name('payments.user_confirm')
        ->middleware('block.impersonation');
    Route::post('/payments/{payment}/org-confirm', [\App\Http\Controllers\PaymentController::class, 'orgConfirm'])
        ->name('payments.org_confirm');
});

// Дополнительные роуты платежей
Route::post('/payments/yoomoney/webhook', [\App\Http\Controllers\PaymentController::class, 'yoomoneyWebhook'])
    ->name('payments.yoomoney.webhook')
    ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class]);

Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {
    Route::post('/payments/{payment}/org-reject', [\App\Http\Controllers\PaymentController::class, 'orgReject'])
        ->name('payments.org_reject');
    Route::get('/profile/transactions', [\App\Http\Controllers\PaymentController::class, 'transactions'])
        ->name('profile.transactions');
    // Статичный сегмент — ДО {event}, иначе Route Model Binding попытается резолвить
    // "cash-control" как id мероприятия.
    Route::get('/profile/transactions/cash-control', [\App\Http\Controllers\PaymentController::class, 'cashControlIndex'])
        ->name('payments.cash_control_index');
    Route::get('/profile/transactions/{event}', [\App\Http\Controllers\PaymentController::class, 'eventPaymentControl'])
        ->name('payments.event_control');
    Route::post('/profile/transactions/{event}', [\App\Http\Controllers\PaymentController::class, 'eventPaymentControlSave'])
        ->name('payments.event_control.save')
        ->middleware('block.impersonation');
    Route::get('/wallet', [\App\Http\Controllers\PaymentController::class, 'wallet'])
        ->name('wallet.index');
});

Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {
    Route::post('/payments/{payment}/refund', [\App\Http\Controllers\PaymentController::class, 'refund'])
        ->name('payments.refund')
        ->middleware('block.impersonation');
});

/*
|--------------------------------------------------------------------------
| Dashboards
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {
    Route::get('/org/dashboard', [\App\Http\Controllers\OrgDashboardController::class, 'index'])
        ->name('org.dashboard');
    // Подростки: одобрение на взрослые мероприятия и подтверждение уровня (не за Organizer Pro)
    Route::get('/org/minors', [\App\Http\Controllers\OrgMinorsController::class, 'index'])->name('org.minors');
    // Игроки без подтверждения рейтинга (организатор/помощник с правом can_adjust_rating, админ)
    Route::get('/org/ratings', [\App\Http\Controllers\OrgRatingsController::class, 'index'])->name('org.ratings');
    Route::post('/org/ratings/confirm', [\App\Http\Controllers\OrgRatingsController::class, 'confirm'])->middleware('throttle:60,1')->name('org.ratings.confirm');
    Route::post('/org/ratings/undo', [\App\Http\Controllers\OrgRatingsController::class, 'undo'])->middleware('throttle:60,1')->name('org.ratings.undo');
    Route::post('/org/minors/{approval}/approve', [\App\Http\Controllers\OrgMinorsController::class, 'approve'])->name('org.minors.approve');
    Route::post('/org/minors/{approval}/reject', [\App\Http\Controllers\OrgMinorsController::class, 'reject'])->name('org.minors.reject');
    Route::post('/org/minors/{approval}/revoke', [\App\Http\Controllers\OrgMinorsController::class, 'revoke'])->name('org.minors.revoke');
    Route::get('/org/players', [\App\Http\Controllers\OrgPlayersController::class, 'index'])
        ->middleware('organizer.pro')
        ->name('org.players');
    Route::get('/org/players/audience', [\App\Http\Controllers\OrgPlayersController::class, 'audienceData'])
        ->middleware('organizer.pro')
        ->name('org.players.audience');
    Route::get('/org/players/audience/export/csv', [\App\Http\Controllers\OrgPlayersController::class, 'audienceExportCsv'])
        ->middleware('organizer.pro')
        ->name('org.players.audience.export_csv');
    Route::get('/org/players/audience/export/pdf', [\App\Http\Controllers\OrgPlayersController::class, 'audienceExportPdf'])
        ->middleware('organizer.pro')
        ->name('org.players.audience.export_pdf');
    Route::get('/org/players/history/search', [\App\Http\Controllers\OrgPlayersController::class, 'historySearch'])
        ->middleware('organizer.pro')
        ->name('org.players.history.search');
    Route::get('/org/players/history', [\App\Http\Controllers\OrgPlayersController::class, 'historyData'])
        ->middleware('organizer.pro')
        ->name('org.players.history');
    Route::get('/org/players/history/export/pdf', [\App\Http\Controllers\OrgPlayersController::class, 'historyExportPdf'])
        ->middleware('organizer.pro')
        ->name('org.players.history.export_pdf');
    Route::get('/org/players/history/export/xlsx', [\App\Http\Controllers\OrgPlayersController::class, 'historyExportXlsx'])
        ->middleware('organizer.pro')
        ->name('org.players.history.export_xlsx');
    Route::get('/org/tournament-analytics', [\App\Http\Controllers\OrgTournamentAnalyticsController::class, 'index'])
        ->middleware('organizer.pro')
        ->name('org.tournament-analytics');
    // «Профиль игрока» — дашборд (меню «Мой профиль»).
    Route::get('/profile', [\App\Http\Controllers\PlayerProfileDashboardController::class, 'show'])
        ->name('profile.dashboard');
    Route::get('/profile/rating', [\App\Http\Controllers\PlayerProfileDashboardController::class, 'rating'])
        ->name('profile.rating');
    Route::get('/profile/rating/chart', [\App\Http\Controllers\PlayerProfileDashboardController::class, 'ratingChart'])
        ->name('profile.rating.chart');
    // «Моя статистика»: бывший /player/dashboard (301 бессрочно, с query).
    Route::get('/profile/stats', [\App\Http\Controllers\PlayerDashboardController::class, 'index'])
        ->name('profile.stats');
    Route::get('/player/dashboard', function (\Illuminate\Http\Request $request) {
        $qs = $request->getQueryString();
        return redirect()->to('/profile/stats' . ($qs ? '?' . $qs : ''), 301);
    })->name('player.dashboard');

    // /my/bookings — личные записи игрока на мероприятия (бывший /my/events, URL отдан под "Мои брони").
    Route::get('/my/bookings', [\App\Http\Controllers\PlayerDashboardController::class, 'myEvents'])
        ->name('player.my-bookings');

    // /my/events — мероприятия организатора (доступ: organizer/admin, проверка внутри контроллера — как в EventRegistrationsOverviewController).
    Route::get('/my/events', [\App\Http\Controllers\OrgDashboardController::class, 'myEvents'])
        ->name('organizer.my-events');
});

/*
|--------------------------------------------------------------------------
| Абонементы и купоны
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {

    // Шаблоны абонементов (организатор/админ)
    Route::get('/subscriptions/templates', [\App\Http\Controllers\SubscriptionTemplateController::class, 'index'])
        ->name('subscription_templates.index');
    Route::get('/subscriptions/templates/create', [\App\Http\Controllers\SubscriptionTemplateController::class, 'create'])
        ->name('subscription_templates.create');
    Route::post('/subscriptions/templates', [\App\Http\Controllers\SubscriptionTemplateController::class, 'store'])
        ->name('subscription_templates.store');
    Route::get('/subscriptions/templates/{subscriptionTemplate}/edit', [\App\Http\Controllers\SubscriptionTemplateController::class, 'edit'])
        ->name('subscription_templates.edit');
    Route::put('/subscriptions/templates/{subscriptionTemplate}', [\App\Http\Controllers\SubscriptionTemplateController::class, 'update'])
        ->name('subscription_templates.update');
    Route::delete('/subscriptions/templates/{subscriptionTemplate}', [\App\Http\Controllers\SubscriptionTemplateController::class, 'destroy'])
        ->name('subscription_templates.destroy');
    Route::delete('/subscriptions/templates/{subscriptionTemplate}/force', [\App\Http\Controllers\SubscriptionTemplateController::class, 'forceDelete'])
        ->name('subscription_templates.force_delete');

    // Выданные абонементы
    Route::get('/subscriptions', [\App\Http\Controllers\SubscriptionController::class, 'index'])
        ->name('subscriptions.index');
    Route::get('/subscriptions/export/pdf', [\App\Http\Controllers\SubscriptionController::class, 'exportPdf'])
        ->name('subscriptions.export_pdf');
    Route::get('/subscriptions/export/xlsx', [\App\Http\Controllers\SubscriptionController::class, 'exportXlsx'])
        ->name('subscriptions.export_xlsx');
    Route::post('/subscriptions/{subscription}/cancel', [\App\Http\Controllers\SubscriptionController::class, 'cancel'])
        ->name('subscriptions.cancel');
    Route::get('/subscriptions/my', [\App\Http\Controllers\SubscriptionController::class, 'my'])
        ->name('subscriptions.my');
    Route::post('/subscriptions/issue', [\App\Http\Controllers\SubscriptionController::class, 'issue'])
        ->name('subscriptions.issue');
    Route::post('/subscriptions/{subscription}/extend', [\App\Http\Controllers\SubscriptionController::class, 'extend'])
        ->name('subscriptions.extend');
    Route::post('/subscriptions/{subscription}/freeze', [\App\Http\Controllers\SubscriptionController::class, 'freeze'])
        ->name('subscriptions.freeze');
    Route::post('/subscriptions/{subscription}/unfreeze', [\App\Http\Controllers\SubscriptionController::class, 'unfreeze'])
        ->name('subscriptions.unfreeze');
    Route::post('/subscriptions/{subscription}/transfer', [\App\Http\Controllers\SubscriptionController::class, 'transfer'])
        ->name('subscriptions.transfer');
    Route::post('/subscriptions/{subscription}/auto-bookings', [\App\Http\Controllers\SubscriptionAutoBookingController::class, 'store'])
        ->name('subscriptions.auto_bookings.store');
    Route::delete('/subscriptions/auto-bookings/{autoBooking}', [\App\Http\Controllers\SubscriptionAutoBookingController::class, 'destroy'])
        ->name('subscriptions.auto_bookings.destroy');
    Route::get('/subscriptions/{subscription}/usages', [\App\Http\Controllers\SubscriptionController::class, 'usages'])
        ->name('subscriptions.usages');

    // Шаблоны купонов
    Route::get('/coupons/templates', [\App\Http\Controllers\CouponTemplateController::class, 'index'])
        ->name('coupon_templates.index');
    Route::get('/coupons/templates/create', [\App\Http\Controllers\CouponTemplateController::class, 'create'])
        ->name('coupon_templates.create');
    Route::post('/coupons/templates', [\App\Http\Controllers\CouponTemplateController::class, 'store'])
        ->name('coupon_templates.store');
    Route::get('/coupons/templates/{couponTemplate}/edit', [\App\Http\Controllers\CouponTemplateController::class, 'edit'])
        ->name('coupon_templates.edit');
    Route::put('/coupons/templates/{couponTemplate}', [\App\Http\Controllers\CouponTemplateController::class, 'update'])
        ->name('coupon_templates.update');
    Route::post('/coupons/templates/{couponTemplate}/issue', [\App\Http\Controllers\CouponTemplateController::class, 'issue'])
        ->name('coupon_templates.issue');

    // Купоны пользователя
    Route::get('/coupons/my', [\App\Http\Controllers\CouponController::class, 'my'])
        ->name('coupons.my');
    Route::get('/coupons/activate/{code}', [\App\Http\Controllers\CouponController::class, 'activate'])
        ->name('coupons.activate');
    Route::post('/coupons/{coupon}/transfer', [\App\Http\Controllers\CouponController::class, 'transfer'])
        ->name('coupons.transfer');
    Route::get('/coupons/org', [\App\Http\Controllers\CouponController::class, 'orgIndex'])
        ->name('coupons.org_index');
});

// Подтверждение автозаписи
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {
    Route::post('/registrations/{registration}/confirm', function(\App\Models\EventRegistration $registration, \Illuminate\Http\Request $request) {
        if ($registration->user_id !== $request->user()->id) abort(403);
        $registration->update(['confirmed_at' => now()]);
        return back()->with('status', '✅ Участие подтверждено!');
    })->name('registrations.confirm');
});

// Покупка абонемента
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {
    Route::post('/subscriptions/{template}/buy', [\App\Http\Controllers\SubscriptionController::class, 'buy'])
        ->name('subscriptions.buy');
});

// Массовая выдача купонов + активация по коду
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {
    Route::post('/coupons/templates/{couponTemplate}/bulk-issue', [\App\Http\Controllers\CouponTemplateController::class, 'bulkIssue'])
        ->name('coupon_templates.bulk_issue');
});

// Активация купона по коду (публичный — но требует авторизации)
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {
    Route::get('/coupon/{code}', [\App\Http\Controllers\CouponController::class, 'activate'])
        ->name('coupons.activate.short');
});

Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {
    Route::post('/coupons/templates/{couponTemplate}/issue-link', [\App\Http\Controllers\CouponTemplateController::class, 'issueLink'])
        ->name('coupon_templates.issue_link');
});

/*
|--------------------------------------------------------------------------
| Friends + Profile visitors (auth + verified)
|--------------------------------------------------------------------------
*/
Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/friends', [\App\Http\Controllers\FriendshipController::class, 'index'])
        ->name('friends.index');
    Route::post('/friends/{user}', [\App\Http\Controllers\FriendshipController::class, 'store'])
        ->name('friends.store');
    Route::delete('/friends/{user}', [\App\Http\Controllers\FriendshipController::class, 'destroy'])
        ->name('friends.destroy');

    Route::get('/profile/visitors', [\App\Http\Controllers\ProfileVisitController::class, 'index'])
        ->name('profile.visitors');
});

/*
|--------------------------------------------------------------------------
| Premium settings (auth + verified)
|--------------------------------------------------------------------------
*/
Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/premium/settings', [\App\Http\Controllers\PremiumSettingsController::class, 'edit'])
        ->name('premium.settings');
    Route::post('/premium/settings', [\App\Http\Controllers\PremiumSettingsController::class, 'update'])
        ->name('premium.settings.update');

    // Подписки на записи игроков (Premium)
    Route::post('/premium/follows/{user}', [\App\Http\Controllers\PlayerFollowController::class, 'store'])
        ->name('premium.follows.store');
    Route::delete('/premium/follows/{user}', [\App\Http\Controllers\PlayerFollowController::class, 'destroy'])
        ->name('premium.follows.destroy');

    // Авто-запись на мероприятия (Premium)
    Route::get('/premium/auto-bookings/search-events', [\App\Http\Controllers\PremiumAutoBookingController::class, 'searchEvents'])
        ->name('premium.auto_bookings.search_events');
    Route::post('/premium/auto-bookings', [\App\Http\Controllers\PremiumAutoBookingController::class, 'store'])
        ->name('premium.auto_bookings.store');
    Route::delete('/premium/auto-bookings/{autoBooking}', [\App\Http\Controllers\PremiumAutoBookingController::class, 'destroy'])
        ->name('premium.auto_bookings.destroy');
});

/*
|--------------------------------------------------------------------------
| Тренерский профиль
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])
    ->group(function () {
        Route::get('/trainer/profile/edit', [\App\Http\Controllers\TrainerProfileController::class, 'edit'])
            ->name('trainer.profile.edit');
    });

/*
|--------------------------------------------------------------------------
| Staff (помощники организатора)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])
    ->group(function () {
        Route::get('/staff', [\App\Http\Controllers\StaffController::class, 'index'])->name('staff.index');
        Route::post('/staff', [\App\Http\Controllers\StaffController::class, 'store'])->name('staff.store');
        Route::post('/staff/{assignment}/master', [\App\Http\Controllers\StaffController::class, 'toggleMaster'])->name('staff.master');
        Route::delete('/staff/{assignment}', [\App\Http\Controllers\StaffController::class, 'destroy'])->name('staff.destroy');
        Route::get('/staff/logs', [\App\Http\Controllers\StaffController::class, 'logs'])->name('staff.logs');
    });

Route::middleware(['web', 'auth'])->group(function () {
    Route::post('/payments/platform/{payment}/pay', [\App\Http\Controllers\PlatformPaymentController::class, 'pay'])
        ->whereNumber('payment')->name('platform.payment.pay');
    Route::get('/payments/{payment}/online', [\App\Http\Controllers\OnlinePaymentController::class, 'choose'])
        ->whereNumber('payment')->name('payments.online.choose');
    Route::post('/payments/{payment}/online', [\App\Http\Controllers\OnlinePaymentController::class, 'start'])
        ->whereNumber('payment')->name('payments.online.start');
    Route::post('/events/{event}/ad-method', [\App\Http\Controllers\OnlinePaymentController::class, 'adMethod'])
        ->whereNumber('event')->name('ads.pay.method');
    Route::get('/events/{event}/ad-pay', [\App\Http\Controllers\OnlinePaymentController::class, 'adChoose'])
        ->whereNumber('event')->name('ads.pay.choose');
    Route::post('/events/{event}/ad-pay', [\App\Http\Controllers\OnlinePaymentController::class, 'adStart'])
        ->whereNumber('event')->name('ads.pay.start');
    Route::get('/payments/platform/{payment}/return', [\App\Http\Controllers\PlatformPaymentController::class, 'back'])
        ->whereNumber('payment')->name('platform.payment.return');
});

// ЮKassa webhook (без auth, без CSRF — исключён в bootstrap/app.php)
Route::post('/yookassa/webhook', [YookassaWebhookController::class, 'handle'])
    ->name('yookassa.webhook');

Route::get('/ajax/users/search', [UserSearchController::class, 'search'])
    ->middleware(['web', 'auth', 'throttle:30,1'])
    ->name('ajax.users.search');

/*
|--------------------------------------------------------------------------
| Locale switch (доступен всем — гостям и авторизованным)
|--------------------------------------------------------------------------
*/
Route::post('/lang/{locale}', [\App\Http\Controllers\LocaleController::class, 'switch'])
    ->whereIn('locale', ['ru', 'en'])
    ->name('locale.switch');

