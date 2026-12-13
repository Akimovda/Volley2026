@php
    $menuUser = $menuUser ?? auth()->user();
    $isEditingOther = $isEditingOther ?? false;
    $activeMenu = $activeMenu ?? '';
    $isStaffHelper = ($menuUser->role ?? 'user') === 'staff' && $menuUser->staffAssignment()->exists();
    $isStaffMaster = $isStaffHelper && (bool) $menuUser->staffAssignment()->value('can_manage_subs');
    $isOrgOrAdmin = ($menuUser->isOrganizer() || $menuUser->isAdmin() || $isStaffHelper) && \App\Support\BrandAccess::actsAsOrganizer($menuUser);
@endphp

                    <div class="menu-move">
                        <button class="menu-move-btn menu-move-left">◀</button>
                        <button class="menu-move-btn menu-move-right">▶</button>
                    </div>


<div class="profile-avatar mb-1 f-0 text-center">
    <img src="{{ $menuUser->profile_photo_url }}" alt="avatar" class="avatar"/>
</div>
<div class="text-center mb-1">
    <div class="b-600 cd mt-2">{{ $menuUser->name }}</div>
</div>	
{{-- Чужая страница (редактирование) --}}
@if($isEditingOther)
<nav class="menu-nav sidebar-menu">
    <a href="{{ route('users.show', ['user' => $menuUser->id]) }}" class="menu-item">
        <span class="menu-text"><x-ico name="eye" /> {{ __('profile.menu_public_profile_other') }}</span>
    </a>
    <a href="{{ url('/profile/complete?user_id=' . $menuUser->id) }}" class="menu-item">
        <span class="menu-text"><x-ico name="pencil" /> {{ __('profile.menu_edit_user') }}</span>
    </a>
    <a href="{{ url('/user/photos?user_id=' . $menuUser->id) }}"
       class="menu-item {{ $activeMenu === 'photos' ? 'active' : '' }}">
        @if($activeMenu === 'photos')
            <strong class="cd menu-text"><x-ico name="image" /> {{ __('profile.menu_edit_user_photos') }}</strong>
        @else
            <span class="menu-text"><x-ico name="image" /> {{ __('profile.menu_edit_user_photos') }}</span>
        @endif
    </a>
</nav>

{{-- Организатор или Админ — табы --}}
@elseif($isOrgOrAdmin)
<nav class="menu-nav sidebar-menu">
    <div class="tabs-content">
        <div class="tabs w-100">
            <div class="tab active" data-tab="player-menu">{{ __('profile.menu_tab_player') }}</div>
            <div class="tab" data-tab="org-menu">{{ __('profile.menu_tab_organizer') }}</div>
            <div class="tab-highlight"></div>
        </div>
        <div class="tab-panes">

            {{-- Таб: Игрок --}}
            <div class="tab-pane active" id="player-menu">
                <a href="{{ route('profile.dashboard') }}"
                   class="menu-item {{ $activeMenu === 'dashboard' ? 'active' : '' }}">
                    @if($activeMenu === 'dashboard')
                        <strong class="cd menu-text"><x-ico name="user" /> {{ __('profile.menu_my_profile') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="user" /> {{ __('profile.menu_my_profile') }}</span>
                    @endif
                </a>
                <a href="{{ url('/profile/complete') }}"
                   class="menu-item {{ $activeMenu === 'profile_edit' ? 'active' : '' }}">
                    @if($activeMenu === 'profile_edit')
                        <strong class="cd menu-text"><x-ico name="pencil" /> {{ __('profile.menu_edit_profile') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="pencil" /> {{ __('profile.menu_edit_profile') }}</span>
                    @endif
                </a>
                <a href="{{ route('profile.settings') }}"
                   class="menu-item {{ $activeMenu === 'settings' ? 'active' : '' }}">
                    @if($activeMenu === 'settings')
                        <strong class="cd menu-text"><x-ico name="settings" /> {{ __('profile.menu_settings') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="settings" /> {{ __('profile.menu_settings') }}</span>
                    @endif
                </a>
                <a href="{{ route('users.show', ['user' => $menuUser->id]) }}"
                   class="menu-item {{ $activeMenu === 'public_profile' ? 'active' : '' }}">
                    @if($activeMenu === 'public_profile')
                        <strong class="cd menu-text"><x-ico name="eye" /> {{ __('profile.menu_public_profile') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="eye" /> {{ __('profile.menu_public_profile') }}</span>
                    @endif
                </a>
                <a href="{{ route('user.photos') }}"
                   class="menu-item {{ $activeMenu === 'photos' ? 'active' : '' }}">
                    @if($activeMenu === 'photos')
                        <strong class="cd menu-text"><x-ico name="image" /> {{ __('profile.menu_my_photos') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="image" /> {{ __('profile.menu_my_photos') }}</span>
                    @endif
                </a>
                <a href="{{ route('notifications.index') }}"
                   class="menu-item {{ $activeMenu === 'notifications' ? 'active' : '' }}">
                    @if($activeMenu === 'notifications')
                        <strong class="cd menu-text"><x-ico name="bell" /> {{ __('profile.menu_notifications') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="bell" /> {{ __('profile.menu_notifications') }}</span>
                    @endif
                </a>
                <a href="{{ route('subscriptions.my') }}"
                   class="menu-item {{ $activeMenu === 'subscriptions' ? 'active' : '' }}">
                    @if($activeMenu === 'subscriptions')
                        <strong class="cd menu-text"><x-ico name="id-card" /> {{ __('profile.menu_my_subs') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="id-card" /> {{ __('profile.menu_my_subs') }}</span>
                    @endif
                </a>
                <a href="{{ route('coupons.my') }}"
                   class="menu-item {{ $activeMenu === 'coupons' ? 'active' : '' }}">
                    @if($activeMenu === 'coupons')
                        <strong class="cd menu-text"><x-ico name="ticket" /> {{ __('profile.menu_my_coupons') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="ticket" /> {{ __('profile.menu_my_coupons') }}</span>
                    @endif
                </a>
                <a href="{{ route('player.my-bookings') }}"
                   class="menu-item {{ $activeMenu === 'my_bookings' ? 'active' : '' }}">
                    @if($activeMenu === 'my_bookings')
                        <strong class="cd menu-text"><x-ico name="calendar" /> {{ __('club.my_bookings') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="calendar" /> {{ __('club.my_bookings') }}</span>
                    @endif
                </a>
                @if($menuUser->courtBookings()->exists())
                <a href="{{ route('player.my-court-bookings') }}"
                   class="menu-item {{ $activeMenu === 'my_court_bookings' ? 'active' : '' }}">
                    @if($activeMenu === 'my_court_bookings')
                        <strong class="cd menu-text"><x-ico name="calendar-check" /> {{ __('club.my_court_bookings') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="calendar-check" /> {{ __('club.my_court_bookings') }}</span>
                    @endif
                </a>
                @endif
                <a href="{{ route('profile.stats') }}"
                   class="menu-item {{ $activeMenu === 'player_dashboard' ? 'active' : '' }}">
                    @if($activeMenu === 'player_dashboard')
                        <strong class="cd menu-text"><x-ico name="chart" /> {{ __('profile.menu_my_stats') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="chart" /> {{ __('profile.menu_my_stats') }}</span>
                    @endif
                </a>
                @if(config('activity.recording_open') || $menuUser->isAdmin())
                <a href="{{ route('activity.index') }}"
                   class="menu-item {{ $activeMenu === 'activity' ? 'active' : '' }}">
                    @if($activeMenu === 'activity')
                        <strong class="cd menu-text"><x-ico name="heart" /> {{ __('activity.my_activity') }} <x-beta-badge /></strong>
                    @else
                        <span class="menu-text"><x-ico name="heart" /> {{ __('activity.my_activity') }} <x-beta-badge /></span>
                    @endif
                </a>
                @endif
                <a href="{{ route('friends.index') }}"
                   class="menu-item {{ $activeMenu === 'friends' ? 'active' : '' }}">
                    @if($activeMenu === 'friends')
                        <strong class="cd menu-text"><x-ico name="users" /> {{ __('profile.menu_my_friends') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="users" /> {{ __('profile.menu_my_friends') }}</span>
                    @endif
                </a>
                @if($menuUser->isPremium())
                <a href="{{ route('profile.visitors') }}"
                   class="menu-item {{ $activeMenu === 'visitors' ? 'active' : '' }}">
                    @if($activeMenu === 'visitors')
                        <strong class="cd menu-text">{{ __('profile.menu_my_visitors') }} <x-ico name="crown" /></strong>
                    @else
                        <span class="menu-text">{{ __('profile.menu_my_visitors') }} <x-ico name="crown" /></span>
                    @endif
                </a>
                @else
                <a href="{{ route('premium.index') }}" class="menu-item" style="opacity:.6;">
                    <span class="menu-text">{{ __('profile.menu_my_visitors_premium') }} <x-ico name="crown" /></span>
                </a>
                @endif
                <a href="{{ url('/profile/complete?section=trainer#trainer') }}"
                   class="menu-item {{ $activeMenu === 'trainer_profile' ? 'active' : '' }}">
                    @if($activeMenu === 'trainer_profile')
                        <strong class="cd menu-text"><x-ico name="user-check" /> {{ __('trainers.menu_profile') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="user-check" /> {{ __('trainers.menu_profile') }}</span>
                    @endif
                </a>
                <form method="POST" action="{{ route('logout') }}" class="logout-form" x-data>
                    @csrf
                    <button type="submit" class="menu-item"><x-ico name="door" /> {{ __('profile.menu_logout') }}</button>
                </form>
            </div>

            {{-- Таб: Организатор --}}
            <div class="tab-pane" id="org-menu">
                @if(!$isStaffHelper) {{-- 1. Панель организатора — не для помощника --}}
                <a href="{{ route('org.dashboard') }}"
                   class="menu-item {{ $activeMenu === 'org_dashboard' ? 'active' : '' }}">
                    @if($activeMenu === 'org_dashboard')
                        <strong class="cd menu-text"><x-ico name="chart" /> {{ __('profile.menu_org_dashboard') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="chart" /> {{ __('profile.menu_org_dashboard') }}</span>
                    @endif
                </a>
                @endif
                @php $__mp = \App\Services\MinorsAccessService::pendingCountCached($menuUser); @endphp
                <a href="{{ route('org.minors') }}" class="menu-item {{ $activeMenu === 'org_minors' ? 'active' : '' }}">
                    <span class="menu-text"><x-ico name="users" /> {{ __('levelscheme.minors_menu') }}@if($__mp > 0) <span class="badge badge-sm">{{ $__mp }}</span>@endif</span>
                </a>
                @if(\App\Services\RatingAdjustAccess::organizerIds($menuUser))
                @php $__or = \App\Services\OrgRatingsService::countCached($menuUser); @endphp
                <a href="{{ route('org.ratings') }}" class="menu-item {{ $activeMenu === 'org_ratings' ? 'active' : '' }}">
                    <span class="menu-text"><x-ico name="check" /> {{ __('orgratings.menu') }}@if($__or > 0) <span class="badge badge-sm">{{ $__or }}</span>@endif</span>
                </a>
                @endif
                {{-- 2. Панель арендатора — только для арендодателей кортов --}}
                @if($menuUser->is_club_manager && $menuUser->ownedLocations()->exists())
                <a href="{{ route('club.analytics.index') }}"
                   class="menu-item {{ $activeMenu === 'club_analytics' ? 'active' : '' }}">
                    @if($activeMenu === 'club_analytics')
                        <strong class="cd menu-text"><x-ico name="trend" /> {{ __('club.analytics') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="trend" /> {{ __('club.analytics') }}</span>
                    @endif
                </a>
                @endif
                {{-- 3. Управление мероприятиями --}}
                <a href="{{ route('events.create.event_management') }}"
                   class="menu-item {{ $activeMenu === 'event_management' ? 'active' : '' }}">
                    @if($activeMenu === 'event_management')
                        <strong class="cd menu-text"><x-ico name="sliders" /> {{ __('ui.org_events_management') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="sliders" /> {{ __('ui.org_events_management') }}</span>
                    @endif
                </a>
                {{-- 4. Управление регистрациями --}}
                <a href="{{ route('events.registrations.manage') }}"
                   class="menu-item {{ $activeMenu === 'regs_manage' ? 'active' : '' }}">
                    @if($activeMenu === 'regs_manage')
                        <strong class="cd menu-text"><x-ico name="clipboard-check" /> {{ __('profile.menu_org_regs_manage') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="clipboard-check" /> {{ __('profile.menu_org_regs_manage') }}</span>
                    @endif
                </a>
                {{-- 5. Мои мероприятия --}}
                <a href="{{ route('organizer.my-events') }}"
                   class="menu-item {{ $activeMenu === 'organizer_my_events' ? 'active' : '' }}">
                    @if($activeMenu === 'organizer_my_events')
                        <strong class="cd menu-text"><x-ico name="calendar" /> {{ __('profile.menu_my_events') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="calendar" /> {{ __('profile.menu_my_events') }}</span>
                    @endif
                </a>
                {{-- Трансляция (камера в приложении) --}}
                <a href="{{ route('broadcast.camera') }}"
                   class="menu-item {{ $activeMenu === 'broadcast_camera' ? 'active' : '' }}">
                    @if($activeMenu === 'broadcast_camera')
                        <strong class="cd menu-text"><x-ico name="video" /> {{ __('ui.org_broadcast') }} <x-beta-badge /></strong>
                    @else
                        <span class="menu-text"><x-ico name="video" /> {{ __('ui.org_broadcast') }} <x-beta-badge /></span>
                    @endif
                </a>
                {{-- Аккаунты-пустышки (не для помощника) --}}
                @if(!$isStaffHelper)
                <a href="{{ route('placeholders.index') }}"
                   class="menu-item {{ $activeMenu === 'placeholders' ? 'active' : '' }}">
                    <span class="menu-text"><x-ico name="ghost" /> {{ __('placeholders.menu') }}</span>
                </a>
                @endif
                {{-- 6. Брони кортов — только для арендодателей кортов --}}
                @if($menuUser->is_club_manager && $menuUser->ownedLocations()->exists())
                <a href="{{ route('club.bookings.index') }}"
                   class="menu-item {{ $activeMenu === 'club_bookings' ? 'active' : '' }}">
                    @if($activeMenu === 'club_bookings')
                        <strong class="cd menu-text"><x-ico name="calendar-check" /> {{ __('club.bookings_title') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="calendar-check" /> {{ __('club.bookings_title') }}</span>
                    @endif
                </a>
                <a href="{{ route('club.clients.index') }}" class="menu-item {{ $activeMenu === 'club_clients' ? 'active' : '' }}">
                    <span class="menu-text"><x-ico name="users" /> {{ __('club.clients_title') }}</span>
                </a>
                @endif
                {{-- 6а. Локации владельца площадки (только свои) --}}
                @if($menuUser->is_club_manager && $menuUser->ownedLocations()->exists())
                <a href="{{ route('admin.locations.index') }}" class="menu-item">
                    <span class="menu-text"><x-ico name="building" /> {{ __('club.my_locations') }}</span>
                </a>
                @endif
                {{-- 7. Создать мероприятие --}}
                <a href="{{ route('events.create') }}"
                   class="menu-item {{ $activeMenu === 'event_create' ? 'active' : '' }}">
                    @if($activeMenu === 'event_create')
                        <strong class="cd menu-text"><x-ico name="calendar-plus" /> {{ __('profile.menu_org_create_event') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="calendar-plus" /> {{ __('profile.menu_org_create_event') }}</span>
                    @endif
                </a>
                @if(!$isStaffHelper || $isStaffMaster) {{-- абонементы и купоны: организатору и помощнику-мастеру --}}
                {{-- 8. Абонементы --}}
                <a href="{{ route('subscription_templates.index') }}"
                   class="menu-item {{ $activeMenu === 'sub_templates' ? 'active' : '' }}">
                    @if($activeMenu === 'sub_templates')
                        <strong class="cd menu-text"><x-ico name="id-card" /> {{ __('ui.org_subscriptions') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="id-card" /> {{ __('ui.org_subscriptions') }}</span>
                    @endif
                </a>
                {{-- 9. Купоны --}}
                <a href="{{ route('coupon_templates.index') }}"
                   class="menu-item {{ $activeMenu === 'coupon_templates' ? 'active' : '' }}">
                    @if($activeMenu === 'coupon_templates')
                        <strong class="cd menu-text"><x-ico name="ticket" /> {{ __('ui.org_coupons') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="ticket" /> {{ __('ui.org_coupons') }}</span>
                    @endif
                </a>
                @endif
                @if(!$isStaffHelper) {{-- лиги и каналы — только организатору --}}
                {{-- 10. Мои лиги и сезоны --}}
                <a href="{{ route('leagues.index') }}"
                   class="menu-item {{ $activeMenu === 'org_leagues' ? 'active' : '' }}">
                    @if($activeMenu === 'org_leagues')
                        <strong class="cd menu-text"><x-ico name="trophy" /> {{ __('ui.org_my_leagues') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="trophy" /> {{ __('ui.org_my_leagues') }}</span>
                    @endif
                </a>
                {{-- 11. Каналы уведомлений --}}
                <a href="{{ route('profile.notification_channels') }}"
                   class="menu-item {{ $activeMenu === 'org_notif_channels' ? 'active' : '' }}">
                    @if($activeMenu === 'org_notif_channels')
                        <strong class="cd menu-text"><x-ico name="megaphone" /> {{ __('ui.org_notif_channels') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="megaphone" /> {{ __('ui.org_notif_channels') }}</span>
                    @endif
                </a>
                @endif
                @if(!$isStaffHelper) {{-- помощнику Виджет и Pro не показываем --}}
                {{-- 12. Виджет на сайт --}}
                <a href="{{ route('profile.widget') }}"
                   class="menu-item {{ $activeMenu === 'org_widget' ? 'active' : '' }}">
                    @if($activeMenu === 'org_widget')
                        <strong class="cd menu-text"><x-ico name="globe" /> {{ __('ui.org_widget') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="globe" /> {{ __('ui.org_widget') }}</span>
                    @endif
                </a>
                @if($menuUser->is_club_manager && $menuUser->ownedLocations()->exists())
                <a href="{{ route('profile.rental_widget') }}" class="menu-item {{ $activeMenu === 'org_rental_widget' ? 'active' : '' }}">
                    <span class="menu-text"><x-ico name="building" /> {{ __('ui.org_rental_widget') }}</span>
                </a>
                @endif
                {{-- 13. Организатор Pro --}}
                <a href="{{ route('organizer_pro.index') }}"
                   class="menu-item {{ $activeMenu === 'org_pro' ? 'active' : '' }}">
                    @if($activeMenu === 'org_pro')
                        <strong class="cd menu-text"><x-ico name="star" /> {{ __('ui.org_pro') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="star" /> {{ __('ui.org_pro') }}</span>
                    @endif
                </a>
                @endif

                {{-- Доп. пункты профиля-организатора, не входящие в единый порядок орг. меню (см. CLAUDE.md) --}}
                @if(!$isStaffHelper || $isStaffMaster)
                <a href="{{ route('subscriptions.index') }}"
                   class="menu-item {{ $activeMenu === 'org_subscriptions' ? 'active' : '' }}">
                    @if($activeMenu === 'org_subscriptions')
                        <strong class="cd menu-text"><x-ico name="id-card" /> {{ __('profile.menu_org_subs') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="id-card" /> {{ __('profile.menu_org_subs') }}</span>
                    @endif
                </a>
                @endif
                @if(!$isStaffHelper) {{-- помощники/логи/школа — только организатору --}}
                <a href="{{ route('staff.index') }}"
                   class="menu-item {{ $activeMenu === 'staff' ? 'active' : '' }}">
                    @if($activeMenu === 'staff')
                        <strong class="cd menu-text"><x-ico name="user-check" /> {{ __('profile.menu_org_staff') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="user-check" /> {{ __('profile.menu_org_staff') }}</span>
                    @endif
                </a>
                <a href="{{ route('staff.logs') }}"
                   class="menu-item {{ $activeMenu === 'staff_logs' ? 'active' : '' }}">
                    @if($activeMenu === 'staff_logs')
                        <strong class="cd menu-text"><x-ico name="clipboard" /> {{ __('profile.menu_org_staff_logs') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="clipboard" /> {{ __('profile.menu_org_staff_logs') }}</span>
                    @endif
                </a>

                @php
                    $mySchool = \App\Models\VolleyballSchool::where('organizer_id', $menuUser->id)->first();
                @endphp
                @if($mySchool)
                <a href="{{ route('volleyball_school.edit') }}"
                   class="menu-item {{ $activeMenu === 'school' ? 'active' : '' }}">
                    @if($activeMenu === 'school')
                        <strong class="cd menu-text"><x-ico name="building" /> {{ __('profile.menu_school_edit') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="building" /> {{ __('profile.menu_school_edit') }}</span>
                    @endif
                </a>
                <a href="{{ route('volleyball_school.trainers.index', $mySchool) }}"
                   class="menu-item {{ $activeMenu === 'school_trainers' ? 'active' : '' }}">
                    @if($activeMenu === 'school_trainers')
                        <strong class="cd menu-text"><x-ico name="users" /> {{ __('trainers.school_roster_title') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="users" /> {{ __('trainers.school_roster_title') }}</span>
                    @endif
                </a>
                <a href="{{ route('volleyball_school.show', $mySchool->slug) }}"
                   class="menu-item">
                    <span class="menu-text"><x-ico name="building" /> {{ __('profile.menu_school_show') }}</span>
                </a>
                @else
                <a href="{{ route('volleyball_school.create') }}"
                   class="menu-item {{ $activeMenu === 'school' ? 'active' : '' }}">
                    @if($activeMenu === 'school')
                        <strong class="cd menu-text"><x-ico name="plus" /> {{ __('profile.menu_school_create') }}</strong>
                    @else
                        <span class="menu-text"><x-ico name="plus" /> {{ __('profile.menu_school_create') }}</span>
                    @endif
                </a>
                @endif
                @endif
                <form method="POST" action="{{ route('logout') }}" class="logout-form" x-data>
                    @csrf
                    <button type="submit" class="menu-item"><x-ico name="door" /> {{ __('profile.menu_logout') }}</button>
                </form>
            </div>

        </div>
    </div>
</nav>

{{-- Обычный пользователь --}}
@else
<nav class="menu-nav sidebar-menu">
    @if(($menuUser->role ?? 'user') === 'user' && \App\Support\BrandAccess::isMainBrand())
    {{-- /events/create отправит обычного пользователя на заявку организатора в профиле --}}
    <a href="/events/create" class="menu-item js-open-level-info" data-target="organizer-become-modal">
        <span class="menu-text"><x-ico name="calendar-plus" /> {{ __('ui.org_create_event') }}</span>
    </a>
    @endif
    <a href="{{ route('profile.dashboard') }}"
       class="menu-item {{ $activeMenu === 'dashboard' ? 'active' : '' }}">
        @if($activeMenu === 'dashboard')
            <strong class="cd menu-text"><x-ico name="user" /> {{ __('profile.menu_my_profile') }}</strong>
        @else
            <span class="menu-text"><x-ico name="user" /> {{ __('profile.menu_my_profile') }}</span>
        @endif
    </a>
    <a href="{{ url('/profile/complete') }}"
       class="menu-item {{ $activeMenu === 'profile_edit' ? 'active' : '' }}">
        @if($activeMenu === 'profile_edit')
            <strong class="cd menu-text"><x-ico name="pencil" /> {{ __('profile.menu_edit_profile') }}</strong>
        @else
            <span class="menu-text"><x-ico name="pencil" /> {{ __('profile.menu_edit_profile') }}</span>
        @endif
    </a>
    <a href="{{ route('profile.settings') }}"
       class="menu-item {{ $activeMenu === 'settings' ? 'active' : '' }}">
        @if($activeMenu === 'settings')
            <strong class="cd menu-text"><x-ico name="settings" /> {{ __('profile.menu_settings') }}</strong>
        @else
            <span class="menu-text"><x-ico name="settings" /> {{ __('profile.menu_settings') }}</span>
        @endif
    </a>
    <a href="{{ route('users.show', ['user' => $menuUser->id]) }}"
       class="menu-item {{ $activeMenu === 'public_profile' ? 'active' : '' }}">
        @if($activeMenu === 'public_profile')
            <strong class="cd menu-text"><x-ico name="eye" /> {{ __('profile.menu_public_profile') }}</strong>
        @else
            <span class="menu-text"><x-ico name="eye" /> {{ __('profile.menu_public_profile') }}</span>
        @endif
    </a>
    <a href="{{ route('user.photos') }}"
       class="menu-item {{ $activeMenu === 'photos' ? 'active' : '' }}">
        @if($activeMenu === 'photos')
            <strong class="cd menu-text"><x-ico name="image" /> {{ __('profile.menu_my_photos') }}</strong>
        @else
            <span class="menu-text"><x-ico name="image" /> {{ __('profile.menu_my_photos') }}</span>
        @endif
    </a>
    <a href="{{ route('notifications.index') }}"
       class="menu-item {{ $activeMenu === 'notifications' ? 'active' : '' }}">
        @if($activeMenu === 'notifications')
            <strong class="cd menu-text"><x-ico name="bell" /> {{ __('profile.menu_notifications') }}</strong>
        @else
            <span class="menu-text"><x-ico name="bell" /> {{ __('profile.menu_notifications') }}</span>
        @endif
    </a>
    <a href="{{ route('subscriptions.my') }}"
       class="menu-item {{ $activeMenu === 'subscriptions' ? 'active' : '' }}">
        @if($activeMenu === 'subscriptions')
            <strong class="cd menu-text"><x-ico name="id-card" /> {{ __('profile.menu_my_subs') }}</strong>
        @else
            <span class="menu-text"><x-ico name="id-card" /> {{ __('profile.menu_my_subs') }}</span>
        @endif
    </a>
    <a href="{{ route('coupons.my') }}"
       class="menu-item {{ $activeMenu === 'coupons' ? 'active' : '' }}">
        @if($activeMenu === 'coupons')
            <strong class="cd menu-text"><x-ico name="ticket" /> {{ __('profile.menu_my_coupons') }}</strong>
        @else
            <span class="menu-text"><x-ico name="ticket" /> {{ __('profile.menu_my_coupons') }}</span>
        @endif
    </a>
    <a href="{{ route('player.my-bookings') }}"
       class="menu-item {{ $activeMenu === 'my_bookings' ? 'active' : '' }}">
        @if($activeMenu === 'my_bookings')
            <strong class="cd menu-text"><x-ico name="calendar" /> {{ __('club.my_bookings') }}</strong>
        @else
            <span class="menu-text"><x-ico name="calendar" /> {{ __('club.my_bookings') }}</span>
        @endif
    </a>
    @if($menuUser->courtBookings()->exists())
    <a href="{{ route('player.my-court-bookings') }}"
       class="menu-item {{ $activeMenu === 'my_court_bookings' ? 'active' : '' }}">
        @if($activeMenu === 'my_court_bookings')
            <strong class="cd menu-text"><x-ico name="calendar-check" /> {{ __('club.my_court_bookings') }}</strong>
        @else
            <span class="menu-text"><x-ico name="calendar-check" /> {{ __('club.my_court_bookings') }}</span>
        @endif
    </a>
    @endif
    <a href="{{ route('profile.stats') }}"
       class="menu-item {{ $activeMenu === 'player_dashboard' ? 'active' : '' }}">
        @if($activeMenu === 'player_dashboard')
            <strong class="cd menu-text"><x-ico name="chart" /> {{ __('profile.menu_my_stats') }}</strong>
        @else
            <span class="menu-text"><x-ico name="chart" /> {{ __('profile.menu_my_stats') }}</span>
        @endif
    </a>
    @if(config('activity.recording_open') || $menuUser->isAdmin())
    <a href="{{ route('activity.index') }}"
       class="menu-item {{ $activeMenu === 'activity' ? 'active' : '' }}">
        @if($activeMenu === 'activity')
            <strong class="cd menu-text"><x-ico name="heart" /> {{ __('activity.my_activity') }} <x-beta-badge /></strong>
        @else
            <span class="menu-text"><x-ico name="heart" /> {{ __('activity.my_activity') }} <x-beta-badge /></span>
        @endif
    </a>
    @endif
    <a href="{{ route('friends.index') }}"
       class="menu-item {{ $activeMenu === 'friends' ? 'active' : '' }}">
        @if($activeMenu === 'friends')
            <strong class="cd menu-text"><x-ico name="users" /> {{ __('profile.menu_my_friends') }}</strong>
        @else
            <span class="menu-text"><x-ico name="users" /> {{ __('profile.menu_my_friends') }}</span>
        @endif
    </a>
    @if($menuUser->isPremium())
    <a href="{{ route('profile.visitors') }}"
       class="menu-item {{ $activeMenu === 'visitors' ? 'active' : '' }}">
        @if($activeMenu === 'visitors')
            <strong class="cd menu-text">{{ __('profile.menu_my_visitors') }} <x-ico name="crown" /></strong>
        @else
            <span class="menu-text">{{ __('profile.menu_my_visitors') }} <x-ico name="crown" /></span>
        @endif
    </a>
    @else
    <a href="{{ route('premium.index') }}" class="menu-item" style="opacity:.6;">
        <span class="menu-text">{{ __('profile.menu_my_visitors_premium') }} <x-ico name="crown" /></span>
    </a>
    @endif
    <a href="{{ url('/profile/complete?section=trainer#trainer') }}"
       class="menu-item {{ $activeMenu === 'trainer_profile' ? 'active' : '' }}">
        @if($activeMenu === 'trainer_profile')
            <strong class="cd menu-text"><x-ico name="user-check" /> {{ __('trainers.menu_profile') }}</strong>
        @else
            <span class="menu-text"><x-ico name="user-check" /> {{ __('trainers.menu_profile') }}</span>
        @endif
    </a>
    <a href="{{ route('profile.settings') }}#delete-account"
       class="menu-item {{ $activeMenu === 'delete_account' ? 'active' : '' }}"
       style="color:#e53e3e">
        <span class="menu-text"><x-ico name="trash" /> {{ __('profile.menu_delete_account') }}</span>
    </a>
    <form method="POST" action="{{ route('logout') }}" class="logout-form" x-data>
        @csrf
        <button type="submit" class="menu-item"><x-ico name="door" /> {{ __('profile.menu_logout') }}</button>
    </form>
</nav>
@endif
