<x-voll-layout body_class="org-dashboard-page">

    <x-slot name="title">{{ __('profile.dash_org_title') }}</x-slot>
    <x-slot name="h1">{{ __('profile.dash_org_title') }}</x-slot>
    <x-slot name="t_description">{{ __('profile.dash_org_t_description') }}</x-slot>
    <x-slot name="image">
		<div class="top-section-img" data-aos="fade" data-aos-duration="1000">
			<div class="top-section-light-img">
				<img src="/img/top/dashboard-2.webp" alt="img">
			</div>	
			<div class="top-section-dark-img">
				<img src="/img/top/dashboard-2-dark.webp" alt="img">
			</div>
		</div>	
	</x-slot>	
    <x-slot name="breadcrumbs">
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <a href="{{ route('profile.dashboard') }}" itemprop="item"><span itemprop="name">{{ __('profile.nch_breadcrumb') }}</span></a>
            <meta itemprop="position" content="2">
        </li>
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <span itemprop="name">{{ __('profile.dash_org_breadcrumb_self') }}</span>
            <meta itemprop="position" content="3">
        </li>
    </x-slot>

    <x-slot name="d_description">
        <div class="org-nav-grid">
            <a href="{{ route('events.create.event_management') }}" class="btn btn-secondary"><x-ico name="clipboard" /> {{ __('profile.dash_org_btn_my_events') }}</a>
            <a href="{{ route('org.players') }}" class="btn btn-secondary">@unless($proAnalytics)<x-ico name="lock" /> @endunless<x-ico name="users" /> Аналитика игроков</a>
            <a href="{{ route('org.minors') }}" class="btn btn-secondary"><x-ico name="users" /> {{ __('levelscheme.minors_menu') }}</a>
            @if(\App\Services\RatingAdjustAccess::organizerIds(auth()->user()))
            <a href="{{ route('org.ratings') }}" class="btn btn-secondary"><x-ico name="check" /> {{ __('orgratings.menu') }}</a>
            @endif
            <a href="{{ route('profile.payment_settings') }}" class="btn btn-secondary"><x-ico name="card" /> {{ __('profile.dash_org_btn_pay_settings') }}</a>
            <a href="{{ route('profile.transactions') }}" class="btn btn-secondary"><x-ico name="wallet" /> {{ __('profile.dash_org_btn_transactions') }}</a>
            @if(auth()->user()?->is_club_manager && auth()->user()->ownedLocations()->exists())
            <a href="{{ route('club.bookings.index') }}" class="btn btn-secondary"><x-ico name="building" /> {{ __('club.court_bookings') }}</a>
            <a href="{{ route('club.analytics.index') }}" class="btn btn-secondary"><x-ico name="chart" /> {{ __('club.analytics') }}</a>
            <a href="{{ route('admin.locations.index') }}" class="btn btn-secondary"><x-ico name="sliders" /> {{ __('club.my_locations') }}</a>
            @endif
        </div>
    </x-slot>

    <div class="container">

        {{-- СВОДКА --}}
        <div class="ramka">
            <h2 class="-mt-05 h2-ico"><x-ico name="chart" size="1.2em" /> {{ __('profile.dash_org_h2_summary') }}</h2>
            <div class="row">
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>{{ __('profile.dash_org_total_events') }}</div>
                        <div style="font-size: 3rem" class="b-600 cd">{{ $totalEvents }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>{{ __('profile.dash_org_active_events') }}</div>
                        <div style="font-size: 3rem" class="b-600 cd">{{ $activeEvents }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>{{ __('profile.dash_org_recurring') }}</div>
                        <div style="font-size: 3rem" class="b-600 cd">{{ $recurringEvents }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>{{ __('profile.dash_org_one_time') }}</div>
                        <div style="font-size: 3rem" class="b-600 cd">{{ $oneTimeEvents }}</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ИГРОКИ --}}
        <div class="ramka">
            <h2 class="-mt-05 h2-ico"><x-ico name="users" size="1.2em" /> {{ __('profile.dash_org_h2_players') }}</h2>
            <div class="row">
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>{{ __('profile.dash_org_unique_players') }}</div>
                         <div style="font-size: 3rem" class="b-600 cd">{{ $playersStats->unique_players ?? 0 }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>{{ __('profile.dash_org_total_regs') }}</div>
                         <div style="font-size: 3rem" class="b-600 cd">{{ $playersStats->total_registrations ?? 0 }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>{{ __('profile.dash_org_new_30d') }}</div>
                         <div style="font-size: 3rem" class="b-600 cd">{{ $newPlayers ?? 0 }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>{{ __('profile.dash_org_pageviews_30d') }}</div>
                         <div style="font-size: 3rem" class="b-600 cd">{{ $pageViews }}</div>
                        <div class="f-13" style="opacity:.5">{{ __('profile.dash_org_profile_views') }} {{ $profileViews }}</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ДИНАМИКА ЗАПИСЕЙ --}}
        <div class="ramka">
            <div class="section-title-row">
                <h2 class="-mt-05 h2-ico"><x-ico name="trend" size="1.2em" /> {{ __('profile.dash_org_h2_dynamics') }}</h2>
                <div class="filter-tabs" id="dynamics-period-tabs">
                    <button class="filter-tab dynamics-period-btn" data-period="30d">30 дней</button>
                    <button class="filter-tab dynamics-period-btn" data-period="90d">3 месяца</button>
                    <button class="filter-tab dynamics-period-btn" data-period="180d">6 месяцев</button>
                    <button class="filter-tab dynamics-period-btn active" data-period="365d">Год</button>
                    <button class="filter-tab dynamics-period-btn" data-period="all">Всё время</button>
                </div>
            </div>
            <div class="card">
                <canvas id="monthlyChart" height="80"></canvas>
            </div>
        </div>

        {{-- ЗАГРУЗКА МЕРОПРИЯТИЙ --}}
        @if($occurrenceLoad->count() > 0)
        <div class="ramka">
            <div class="section-title-row">
                <h2 class="-mt-05 h2-ico"><x-ico name="ball" size="1.2em" /> {{ __('profile.dash_org_h2_load') }}</h2>
                <div class="filter-tabs" id="load-period-tabs">
                    <button class="filter-tab load-period-btn" data-period="30d">30 дней</button>
                    <button class="filter-tab load-period-btn active" data-period="90d">3 месяца</button>
                    <button class="filter-tab load-period-btn" data-period="180d">6 месяцев</button>
                    <button class="filter-tab load-period-btn" data-period="365d">Год</button>
                    <button class="filter-tab load-period-btn" data-period="all">Всё время</button>
                </div>
            </div>
            <div class="card">
                <canvas id="loadChart" height="100"></canvas>
            </div>
            <div class="table-scrollable mt-2">
                <table class="table f-16">
                    <thead>
                        <tr>
                            <th>{{ __('profile.dash_org_col_event') }}</th>
                            <th>{{ __('profile.dash_org_col_repeats') }}</th>
                            <th>{{ __('profile.dash_org_col_total_regs') }}</th>
                            <th>{{ __('profile.dash_org_col_avg_load') }}</th>
                        </tr>
                    </thead>
                    <tbody id="load-table-body">
                        {{-- рендерится через JS --}}
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        {{-- БОТЫ --}}
        @if($botEffect)
        
        {{-- ТУРНИРЫ --}}
        @php
            $orgId = auth()->id();
            $orgTournaments = \App\Models\Event::where('organizer_id', $orgId)
                ->where('format', 'tournament')
                ->whereHas('tournamentStages')
                ->with(['tournamentStages' => fn($q) => $q->withCount('matches'), 'location:id,name'])
                ->orderByDesc('starts_at')
                ->limit(10)
                ->get();
        @endphp

        @if($orgTournaments->isNotEmpty())
        <div class="ramka">
            <div class="section-title-row">
                <h2 class="-mt-05 h2-ico"><x-ico name="trophy" size="1.2em" /> Турниры</h2>
                <a href="{{ route('org.tournament-analytics') }}" class="btn btn-outline-primary btn-sm">@unless($proAnalytics)<x-ico name="lock" /> @endunless<x-ico name="chart" /> Аналитика турниров</a>
            </div>
            <div class="row mb-2">
                <div class="col-md-4">
                    <div class="card text-center">
                        <div class="f-24 b-800" style="color:#E7612F">{{ $orgTournaments->count() }}</div>
                        <div class="f-12" style="opacity:.5">Турниров</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card text-center">
                        <div class="f-24 b-800">{{ $orgTournaments->sum(fn($t) => $t->tournamentStages->sum('matches_count')) }}</div>
                        <div class="f-12" style="opacity:.5">Матчей</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card text-center">
                        <div class="f-24 b-800">{{ $orgTournaments->filter(fn($t) => $t->tournamentStages->where('status','in_progress')->isNotEmpty())->count() }}</div>
                        <div class="f-12" style="opacity:.5">Активных</div>
                    </div>
                </div>
            </div>
            @foreach($orgTournaments as $tourn)
                @php
                    $matchesCount = $tourn->tournamentStages->sum('matches_count');
                    $isActive = $tourn->tournamentStages->where('status', 'in_progress')->isNotEmpty();
                    $isComplete = $tourn->tournamentStages->every(fn($s) => $s->status === 'completed');
                @endphp
                <div class="d-flex f-14" style="padding:8px 0;border-bottom:1px solid rgba(128,128,128,.08);gap:10px;align-items:center;flex-wrap:wrap">
                    <div style="flex:1;min-width:150px">
                        <a href="{{ route('tournament.setup', $tourn->id) }}" class="blink b-600">{{ $tourn->title }}</a>
                        <div class="f-12" style="opacity:.5">
                            {{ $tourn->starts_at ? $tourn->starts_at->format('d.m.Y') : '' }}
                            @if($tourn->location) · {{ $tourn->location->name }} @endif
                        </div>
                    </div>
                    <a href="{{ route('tournament.public.show', $tourn->id) }}" class="f-12">Публичная →</a>
                    @if($isActive)
                        <span class="f-12 p-1 px-2 b-600" style="background:rgba(16,185,129,.15);border-radius:6px;color:#10b981">LIVE</span>
                    @elseif($isComplete)
                        <span class="f-12 p-1 px-2 b-600" style="background:rgba(128,128,128,.1);border-radius:6px">Завершён</span>
                    @else
                        <span class="f-12 p-1 px-2 b-600" style="background:rgba(255,193,7,.15);border-radius:6px;color:#ca8a04">Настройка</span>
                    @endif
                </div>
            @endforeach
        </div>
        @endif

<div class="ramka">
            <h2 class="-mt-05 h2-ico"><x-ico name="robot" size="1.2em" /> Эффективность ботов</h2>
            <div class="row">
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>Мероприятий с ботами</div>
                        <div style="font-size: 3rem" class="b-600 cd">{{ $botEffect->occurrences_with_bots }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>Без ботов</div>
                        <div style="font-size: 3rem" class="b-600 cd">{{ $botEffect->occurrences_without_bots }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>Ср. записей с ботами</div>
                        <div style="font-size: 3rem" class="b-600 cd">{{ round($botEffect->avg_with_bots ?? 0, 1) }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>Ср. записей без ботов</div>
                        <div style="font-size: 3rem" class="b-600 cd">{{ round($botEffect->avg_without_bots ?? 0, 1) }}</div>
                    </div>
                </div>
            </div>
            @php
                $withBots = round($botEffect->avg_with_bots ?? 0, 1);
                $withoutBots = round($botEffect->avg_without_bots ?? 0, 1);
                $diff = $withBots - $withoutBots;
            @endphp
            <div class="alert alert-info mt-2">
                @if($diff > 0)
                    <x-ico name="dot-green" /> Боты привлекают в среднем <strong>+{{ round($diff, 1) }}</strong> дополнительных записей на мероприятие
                @elseif($diff < 0)
                    <x-ico name="dot-red" /> Мероприятия без ботов набирают больше участников (+{{ round(abs($diff), 1) }})
                @else
                    <x-ico name="dot-gray" /> Боты не влияют на количество записей
                @endif
            </div>
        </div>
        @endif

        {{-- ТОП ИГРОКОВ --}}
    
            <div class="row">
                <div class="col-md-6">
				<div class="ramka">
                    <div class="section-title-row">
                        <h2 class="-mt-05 h2-ico"><x-ico name="trophy" size="1.2em" /> Самые активные игроки</h2>
                        <a href="{{ route('org.players') }}" class="btn btn-outline-primary btn-sm">@unless($proAnalytics)<x-ico name="lock" /> @endunless<x-ico name="users" /> Подробнее</a>
                    </div>
                    
                        @forelse($topPlayers as $i => $player)
                        <div class="d-flex between fvc py-1 {{ $i > 0 ? 'border-top' : '' }}">
                            <div class="d-flex fvc gap-2">
                                <span class="f-14 b-600" style="width:20px;opacity:.5">{{ $i+1 }}</span>
                                <a href="{{ route('users.show', $player->id) }}" class="f-16">
                                    {{ trim($player->first_name . ' ' . $player->last_name) ?: '#'.$player->id }}
                                </a>
                            </div>
                            <div class="text-right">
                                <span class="f-16 b-600">{{ $player->visits }}</span>
                                <span style="opacity:.5"> игр</span>
                                @if($player->visits_30d > 0)
                                <span class="f-13 cs"> +{{ $player->visits_30d }} за 30д</span>
                                @endif
                            </div>
                        </div>
                        @empty
                        <div>Нет данных</div>
                        @endforelse
                    </div>
                </div>
                <div class="col-md-6">
				  <div class="ramka">
                    <h2 class="-mt-05 h2-ico"><x-ico name="x" size="1.2em" /> Часто отменяют</h2>
                  
                        @forelse($topCancellers as $i => $player)
                        <div class="d-flex between fvc py-1 {{ $i > 0 ? 'border-top' : '' }}">
                            <div class="d-flex fvc gap-2">
                                <span class="f-14 b-600" style="width:20px;opacity:.5">{{ $i+1 }}</span>
                                <a href="{{ route('users.show', $player->id) }}" class="f-16">
                                    {{ trim($player->first_name . ' ' . $player->last_name) ?: '#'.$player->id }}
                                </a>
                            </div>
                            <div class="text-right">
                                <span class="f-16 b-600 red">{{ $player->cancellations }}</span>
                                <span> отмен</span>
                            </div>
                        </div>
                        @empty
                        <div>Нет данных</div>
                        @endforelse
                    </div>
                </div>
            </div>

        {{-- ЧАСТО ЗАДЕРЖИВАЮТ ОПЛАТУ (наличные) --}}
        @if($topLatePayers->count() > 0)
        <div class="ramka">
            <div class="section-title-row">
                <h2 class="-mt-05 h2-ico"><x-ico name="warn" size="1.2em" /> {{ __('profile.dash_org_h2_late_payers') }}</h2>
                <div class="filter-tabs" id="late-payers-period-tabs">
                    <button class="filter-tab late-payers-period-btn active" data-period="30d">30 дней</button>
                    <button class="filter-tab late-payers-period-btn" data-period="60d">60 дней</button>
                    <button class="filter-tab late-payers-period-btn" data-period="180d">Полгода</button>
                </div>
            </div>
            <div id="late-payers-list">
                {{-- рендерится через JS --}}
            </div>
        </div>
        @endif


        {{-- АБОНЕМЕНТЫ И КУПОНЫ --}}
        @if(isset($subStats) && $subStats->total > 0)
        <div class="ramka">
            <h2 class="-mt-05 h2-ico"><x-ico name="ticket" size="1.2em" /> Абонементы</h2>
            <div class="row">
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>Всего выдано</div>
                        <div class="f-32 b-700">{{ $subStats->total }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>{{ __('profile.dash_org_active_events') }}</div>
                        <div class="f-32 b-700 cs">{{ $subStats->active }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>Посещений использовано</div>
                        <div class="f-32 b-700 cd">{{ $subStats->total_visits_used ?? 0 }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>Доход (оплаченные)</div>
                        <div class="f-32 b-700">{{ number_format(($subRevenue ?? 0)/100, 0) }} ₽</div>
                    </div>
                </div>
            </div>

            @if($topSubTemplates->isNotEmpty())
            <h3 class="mt-2">Топ шаблонов</h3>
            <div class="table-scrollable">
                <table class="table f-16">
                    <thead>
                        <tr><th>Шаблон</th><th>Продано</th><th>Посещений использовано</th></tr>
                    </thead>
                    <tbody>
                        @foreach($topSubTemplates as $t)
                        <tr>
                            <td>{{ $t->name }}</td>
                            <td class="b-600">{{ $t->sold }}</td>
                            <td>{{ $t->visits_used ?? 0 }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif

            <div class="d-flex gap-2 mt-2">
                <a href="{{ route('subscriptions.index') }}" class="btn btn-secondary btn-small"><x-ico name="clipboard" /> Все абонементы</a>
                <a href="{{ route('subscription_templates.index') }}" class="btn btn-secondary btn-small"><x-ico name="file-text" /> Шаблоны</a>
            </div>
        </div>
        @endif

        @if(isset($couponStats) && $couponStats->total > 0)
        <div class="ramka">
            <h2 class="-mt-05 h2-ico"><x-ico name="tag" size="1.2em" /> Купоны</h2>
            <div class="row">
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>Всего выдано</div>
                        <div class="f-32 b-700">{{ $couponStats->total }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>{{ __('profile.dash_org_active_events') }}</div>
                        <div class="f-32 b-700 cs">{{ $couponStats->active }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>Использовано</div>
                        <div class="f-32 b-700 cd">{{ $couponStats->used }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div>Всего применений</div>
                        <div class="f-32 b-700">{{ $couponStats->total_uses ?? 0 }}</div>
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2 mt-2">
                <a href="{{ route('coupons.org_index') }}" class="btn btn-secondary btn-small"><x-ico name="clipboard" /> Все купоны</a>
                <a href="{{ route('coupon_templates.index') }}" class="btn btn-secondary btn-small"><x-ico name="tag" /> Шаблоны купонов</a>
            </div>
        </div>
        @endif

    <div class="ramka text-center">
        <a href="{{ route('staff.index') }}" class="btn btn-secondary mr-2"><x-ico name="user-check" /> Мои помощники</a>
        <a href="{{ route('staff.logs') }}" class="btn btn-secondary"><x-ico name="clipboard" /> Логи действий Staff</a>
    </div>

    </div>

    <x-slot name="script">
    <script src="/assets/vendor/chart-4.4.0.umd.min.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {

        // --- ДИНАМИКА ЗАПИСЕЙ — переключатель периодов ---
        // Один запрос тянет всю историю по месяцам (уже отфильтрованную на сервере: только
        // прошедшие occurrences с закрытой регистрацией), период меняет только окно показа.
        const monthlyData = @json($monthlyStats);
        const monthlyPeriodDays = { '30d': 30, '90d': 90, '180d': 180, '365d': 365, 'all': null };
        const monthlyCtx = document.getElementById('monthlyChart');
        let monthlyChart = null;

        function renderMonthly(period) {
            if (!monthlyCtx) return;
            const days = monthlyPeriodDays[period];
            let filtered = monthlyData;
            if (days !== null) {
                const cutoff = new Date();
                cutoff.setDate(cutoff.getDate() - days);
                const cutoffMonth = cutoff.getFullYear() + '-' + String(cutoff.getMonth() + 1).padStart(2, '0');
                filtered = monthlyData.filter(r => r.month >= cutoffMonth);
            }
            if (monthlyChart) monthlyChart.destroy();
            if (!filtered.length) return;
            monthlyChart = new Chart(monthlyCtx, {
                type: 'bar',
                data: {
                    labels: filtered.map(r => r.month),
                    datasets: [
                        {
                            label: 'Записи',
                            data: filtered.map(r => r.registrations),
                            backgroundColor: 'rgba(40, 167, 69, 0.7)',
                            borderRadius: 4,
                        },
                        {
                            label: 'Отмены',
                            data: filtered.map(r => r.cancellations),
                            backgroundColor: 'rgba(220, 53, 69, 0.5)',
                            borderRadius: 4,
                        }
                    ]
                },
                options: {
                    responsive: true,
                    plugins: { legend: { position: 'top' } },
                    scales: { x: { stacked: false }, y: { beginAtZero: true } }
                }
            });
        }

        const dynamicsTabs = document.getElementById('dynamics-period-tabs');
        if (dynamicsTabs) {
            dynamicsTabs.addEventListener('click', function(e) {
                const btn = e.target.closest('.dynamics-period-btn');
                if (!btn) return;
                this.querySelectorAll('.dynamics-period-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                renderMonthly(btn.dataset.period);
            });
        }
        renderMonthly('365d');

        // --- ЗАГРУЗКА МЕРОПРИЯТИЙ — переключатель периодов ---
        // Один запрос считает агрегаты сразу для всех периодов (occurrences_count_*,
        // total_registered_*, avg_load_pct_*), JS выбирает нужный набор полей, пересортировывает
        // топ-10 по числу записей и перерисовывает таблицу+график без похода на сервер.
        const loadData = @json($occurrenceLoad);
        const loadCtx = document.getElementById('loadChart');
        const loadTableBody = document.getElementById('load-table-body');
        let loadChart = null;

        function renderLoad(period) {
            const rows = loadData
                .map(r => ({
                    title: r.title,
                    occurrences_count: r['occurrences_count_' + period] || 0,
                    total_registered: r['total_registered_' + period] || 0,
                    avg_load_pct: r['avg_load_pct_' + period] || 0,
                }))
                .filter(r => r.occurrences_count > 0)
                .sort((a, b) => b.total_registered - a.total_registered)
                .slice(0, 10);

            if (loadTableBody) {
                let html = '';
                rows.forEach(r => {
                    const pct = Math.round(r.avg_load_pct || 0);
                    const color = pct >= 75 ? '#28a745' : (pct >= 40 ? '#ffc107' : '#dc3545');
                    html += '<tr>'
                        + '<td>' + r.title.replace(/</g, '&lt;') + '</td>'
                        + '<td>' + r.occurrences_count + '</td>'
                        + '<td>' + r.total_registered + '</td>'
                        + '<td><div style="display:flex;align-items:center;gap:8px">'
                        + '<div style="flex:1;background:#eee;border-radius:4px;height:8px">'
                        + '<div style="width:' + Math.min(100, pct) + '%;background:' + color + ';height:8px;border-radius:4px"></div>'
                        + '</div><span class="f-14 b-600">' + pct + '%</span></div></td>'
                        + '</tr>';
                });
                loadTableBody.innerHTML = html || '<tr><td colspan="4" class="text-center" style="opacity:.5">Нет данных за этот период</td></tr>';
            }

            if (loadChart) loadChart.destroy();
            if (!loadCtx || !rows.length) return;
            loadChart = new Chart(loadCtx, {
                type: 'bar',
                data: {
                    labels: rows.map(r => r.title.length > 25 ? r.title.substring(0, 25) + '…' : r.title),
                    datasets: [{
                        label: 'Средняя загрузка %',
                        data: rows.map(r => Math.round(r.avg_load_pct || 0)),
                        backgroundColor: rows.map(r => {
                            const pct = r.avg_load_pct || 0;
                            return pct >= 75 ? 'rgba(40,167,69,0.7)' : pct >= 40 ? 'rgba(255,193,7,0.7)' : 'rgba(220,53,69,0.7)';
                        }),
                        borderRadius: 4,
                    }]
                },
                options: {
                    responsive: true,
                    indexAxis: 'y',
                    plugins: { legend: { display: false } },
                    scales: { x: { beginAtZero: true, max: 100 } }
                }
            });
        }

        const loadTabs = document.getElementById('load-period-tabs');
        if (loadTabs) {
            loadTabs.addEventListener('click', function(e) {
                const btn = e.target.closest('.load-period-btn');
                if (!btn) return;
                this.querySelectorAll('.load-period-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                renderLoad(btn.dataset.period);
            });
        }
        renderLoad('90d');

        // --- ЧАСТО ЗАДЕРЖИВАЮТ ОПЛАТУ — переключатель периодов ---
        // Один запрос считает count сразу для 30/60/180 дней (late_count_*), JS выбирает
        // нужное поле, пересортировывает и режет топ-10 без похода на сервер.
        const latePayersData = @json($topLatePayers);
        const latePayersList = document.getElementById('late-payers-list');

        function pluralRaz(n) {
            const mod100 = Math.abs(n) % 100;
            const mod10 = mod100 % 10;
            if (mod100 > 10 && mod100 < 20) return 'раз';
            if (mod10 > 1 && mod10 < 5) return 'раза';
            return 'раз';
        }

        function renderLatePayers(period) {
            if (!latePayersList) return;
            const rows = latePayersData
                .map(r => ({
                    id: r.id,
                    name: (r.first_name + ' ' + r.last_name).trim() || ('#' + r.id),
                    count: r['late_count_' + period] || 0,
                }))
                .filter(r => r.count > 0)
                .sort((a, b) => b.count - a.count)
                .slice(0, 10);

            let html = '';
            rows.forEach((r, i) => {
                html += '<div class="d-flex between fvc py-1' + (i > 0 ? ' border-top' : '') + '">'
                    + '<div class="d-flex fvc gap-2">'
                    + '<span class="f-14 b-600" style="width:20px;opacity:.5">' + (i + 1) + '</span>'
                    + '<a href="/user/' + r.id + '" class="f-16">' + r.name.replace(/</g, '&lt;') + '</a>'
                    + '</div>'
                    + '<div class="text-right">'
                    + '<span class="f-16 b-600 red">' + r.count + '</span>'
                    + ' <span>' + pluralRaz(r.count) + '</span>'
                    + '</div>'
                    + '</div>';
            });
            latePayersList.innerHTML = html || '<div style="opacity:.5">Нет данных за этот период</div>';
        }

        const latePayersTabs = document.getElementById('late-payers-period-tabs');
        if (latePayersTabs) {
            latePayersTabs.addEventListener('click', function(e) {
                const btn = e.target.closest('.late-payers-period-btn');
                if (!btn) return;
                this.querySelectorAll('.late-payers-period-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                renderLatePayers(btn.dataset.period);
            });
        }
        renderLatePayers('30d');
    });
    </script>
    </x-slot>

</x-voll-layout>
