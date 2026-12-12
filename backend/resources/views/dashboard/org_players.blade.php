<x-voll-layout body_class="org-players-page">

    <x-slot name="title">Аналитика игроков</x-slot>
    <x-slot name="h1">Аналитика игроков</x-slot>
    <x-slot name="t_description">Детальная статистика по аудитории ваших мероприятий</x-slot>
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
            <a href="{{ route('profile.dashboard') }}" itemprop="item"><span itemprop="name">{{ __('profile.menu_my_profile') }}</span></a>
            <meta itemprop="position" content="2">
        </li>
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <a href="{{ route('org.dashboard') }}" itemprop="item"><span itemprop="name">Дашборд</span></a>
            <meta itemprop="position" content="3">
        </li>
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <span itemprop="name">Аналитика игроков</span>
            <meta itemprop="position" content="4">
        </li>
    </x-slot>
    <x-slot name="d_description">
        <div class="d-flex gap-1 mt-2 flex-wrap">
            <a href="{{ route('org.dashboard') }}" class="btn btn-secondary">← Дашборд</a>
        </div>
    </x-slot>

    <div class="container">

        {{-- СВОДКА --}}
        <div class="ramka">
            <h2 class="-mt-05">📊 Сводка по аудитории</h2>
            <div class="row row2">
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div class="f-13" style="opacity:.6">Уникальных игроков</div>
                        <div class="f-32 b-700 cd">{{ $topPlayers->count() > 0 ? number_format($topPlayers->sum('v_all') > 0 ? $topPlayers->count() : 0) : 0 }}</div>
                        @php $totalUnique = $topPlayers->count(); @endphp
                        <div class="f-13" style="opacity:.6">из топ-50 активных</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div class="f-13" style="opacity:.6">Новых за 30 дней</div>
                        <div class="f-32 b-700" style="color:#10b981">{{ $newPlayers->count() }}</div>
                        <div class="f-13" style="opacity:.6">первый визит</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div class="f-13" style="opacity:.6">Риск оттока</div>
                        <div class="f-32 b-700" style="color:#f59e0b">{{ $churnRisk->count() }}</div>
                        <div class="f-13" style="opacity:.6">не приходили 60+ дней</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div class="f-13" style="opacity:.6">Часто в резерве</div>
                        <div class="f-32 b-700" style="color:#6366f1">{{ $reservePlayers->count() }}</div>
                        <div class="f-13" style="opacity:.6">игроков</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ТОП АКТИВНЫХ С ПЕРИОДАМИ --}}
        <div class="ramka">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h2 class="-mt-05">🏆 Самые активные игроки</h2>
                <div class="filter-tabs" id="period-tabs">
                    <button class="filter-tab period-btn active" data-period="30d">30 дней</button>
                    <button class="filter-tab period-btn" data-period="90d">3 месяца</button>
                    <button class="filter-tab period-btn" data-period="180d">6 месяцев</button>
                    <button class="filter-tab period-btn" data-period="365d">Год</button>
                    <button class="filter-tab period-btn" data-period="all">Всё время</button>
                </div>
            </div>

            <div id="top-players-list">
                {{-- рендерится через JS --}}
                <div class="text-center" style="opacity:.4;padding:2rem">Загрузка...</div>
            </div>
        </div>

        {{-- ВСЯ АУДИТОРИЯ + РАЗРЕЗ ПО ЛОКАЦИЯМ --}}
        <div class="ramka" style="overflow:visible">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h2 class="-mt-05">👥 Вся ваша аудитория</h2>
                <div class="d-flex gap-1 flex-wrap">
                    <a href="#" id="audience-export-pdf" data-file-download class="btn btn-sm btn-secondary" target="_blank">📄 PDF</a>
                    <a href="#" id="audience-export-csv" data-file-download class="btn btn-sm btn-secondary" target="_blank">📊 Excel (CSV)</a>
                </div>
            </div>

            @if($locations->count() > 1)
            <div class="filter-tabs mt-2" id="audience-location-tabs">
                <button class="filter-tab audience-location-btn active" data-location="all">Все локации</button>
                @foreach($locations as $loc)
                <button class="filter-tab audience-location-btn" data-location="{{ $loc->id }}">{{ $loc->name }}</button>
                @endforeach
            </div>
            @endif

            <div class="filter-tabs mt-2" id="audience-period-tabs">
                <button class="filter-tab audience-period-btn" data-period="30d">30 дней</button>
                <button class="filter-tab audience-period-btn" data-period="90d">3 месяца</button>
                <button class="filter-tab audience-period-btn" data-period="180d">6 месяцев</button>
                <button class="filter-tab audience-period-btn" data-period="365d">Год</button>
                <button class="filter-tab audience-period-btn active" data-period="all">Всё время</button>
            </div>

            <div class="f-13 mt-2" style="opacity:.6" id="audience-total-line"></div>

            <div class="mt-2" id="audience-list">
                <div class="text-center" style="opacity:.4;padding:2rem">Загрузка...</div>
            </div>

            <div class="d-flex justify-content-between align-items-center mt-2" id="audience-pagination" style="display:none">
                <button class="btn btn-sm btn-secondary" id="audience-prev">← Назад</button>
                <span class="f-13" style="opacity:.6" id="audience-page-info"></span>
                <button class="btn btn-sm btn-secondary" id="audience-next">Вперёд →</button>
            </div>
        </div>

        {{-- ИСТОРИЯ ПОСЕЩЕНИЙ --}}
        <div class="ramka" style="overflow:visible">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h2 class="-mt-05">🕘 История посещений</h2>
                <div class="d-flex gap-1 flex-wrap" id="hist-export" style="display:none">
                    <a href="#" id="hist-export-pdf" data-file-download class="btn btn-sm btn-secondary" target="_blank">📄 PDF</a>
                    <a href="#" id="hist-export-xlsx" data-file-download class="btn btn-sm btn-secondary" target="_blank">📊 Excel</a>
                </div>
            </div>

            <div class="form mt-2">
                <div style="position:relative">
                    <input type="text" id="hist-search" placeholder="Начните вводить ФИО игрока" autocomplete="off">
                    <div id="hist-dd" style="display:none;position:absolute;left:0;right:0;top:100%;margin-top:.4rem;z-index:50;background:var(--bg-card,#fff);border:.1rem solid var(--border-color,#eee);border-radius:1.2rem;box-shadow:0 1rem 3rem rgba(0,0,0,.1);max-height:22rem;overflow-y:auto"></div>
                </div>
                <div class="d-flex gap-2 flex-wrap mt-2">
                    <label class="f-13">С <input type="date" id="hist-from"></label>
                    <label class="f-13">По <input type="date" id="hist-to"></label>
                </div>
            </div>

            <div class="f-13 mt-2" style="opacity:.6" id="hist-total-line">Выберите игрока, чтобы увидеть историю.</div>
            <div class="mt-2" id="hist-list"></div>

            <div class="d-flex justify-content-between align-items-center mt-2" id="hist-pagination" style="display:none">
                <button class="btn btn-sm btn-secondary" id="hist-prev">← Назад</button>
                <span class="f-13" style="opacity:.6" id="hist-page-info"></span>
                <button class="btn btn-sm btn-secondary" id="hist-next">Вперёд →</button>
            </div>
        </div>

        {{-- НОВЫЕ ИГРОКИ --}}
        <div class="ramka">
            <h2 class="-mt-05">🆕 Новые игроки за 30 дней</h2>
            @forelse($newPlayers as $i => $p)
            <div class="d-flex between fvc py-1 {{ $i > 0 ? 'border-top' : '' }}">
                <div class="d-flex fvc gap-2">
                    <span class="f-13 b-600" style="width:24px;opacity:.4">{{ $i+1 }}</span>
                    <div>
                        <a href="{{ route('users.show', $p->id) }}" class="f-15 b-600">
                            {{ trim(($p->last_name ?? '') . ' ' . ($p->first_name ?? '')) ?: '#'.$p->id }}
                        </a>
                        <div class="f-12" style="opacity:.5">первый визит {{ \Carbon\Carbon::parse($p->first_visit)->format('d.m.Y') }}</div>
                    </div>
                </div>
                <div class="text-right">
                    <span class="f-15 b-600 cs">{{ $p->visit_count }}</span>
                    <span class="f-13" style="opacity:.5"> визит{{ $p->visit_count == 1 ? '' : ($p->visit_count < 5 ? 'а' : 'ов') }}</span>
                </div>
            </div>
            @empty
            <div class="text-center" style="opacity:.5;padding:1rem">За последние 30 дней новых игроков не было</div>
            @endforelse
        </div>

        {{-- РИСК ОТТОКА --}}
        @if($churnRisk->isNotEmpty())
        <div class="ramka">
            <h2 class="-mt-05">⚠️ Риск оттока</h2>
            <div class="f-14 mb-2" style="opacity:.6">Игроки с 3+ визитами, которые не приходили более 60 дней</div>
            @foreach($churnRisk as $i => $p)
            <div class="d-flex between fvc py-1 {{ $i > 0 ? 'border-top' : '' }}">
                <div class="d-flex fvc gap-2">
                    <span class="f-13 b-600" style="width:24px;opacity:.4">{{ $i+1 }}</span>
                    <div>
                        <a href="{{ route('users.show', $p->id) }}" class="f-15 b-600">
                            {{ trim(($p->last_name ?? '') . ' ' . ($p->first_name ?? '')) ?: '#'.$p->id }}
                        </a>
                        <div class="f-12" style="opacity:.5">всего визитов: {{ $p->visits_total }}</div>
                    </div>
                </div>
                <div class="text-right">
                    @php $days = round((now()->timestamp - \Carbon\Carbon::parse($p->last_visit)->timestamp) / 86400, 1); @endphp
                    <span class="f-14 b-600" style="color:#f59e0b">{{ $days }} дн.</span>
                    <div class="f-12" style="opacity:.5">назад</div>
                </div>
            </div>
            @endforeach
        </div>
        @endif

        {{-- РАСПРЕДЕЛЕНИЕ --}}
        @if($genderStats->isNotEmpty() || $classicLevels->isNotEmpty() || $beachLevels->isNotEmpty())
        <div class="ramka">
            <h2 class="-mt-05">📈 Распределение аудитории</h2>
            <div class="row row2">

                {{-- Пол --}}
                @if($genderStats->isNotEmpty())
                <div class="col-md-4">
                    <div class="card">
                        <div class="f-14 b-600 mb-2">По полу</div>
                        @php
                            $male   = $genderStats->get('m')?->cnt ?? 0;
                            $female = $genderStats->get('f')?->cnt ?? 0;
                            $total  = $male + $female;
                        @endphp
                        @if($total > 0)
                        <div class="mb-1">
                            <div class="d-flex between f-13 mb-1">
                                <span>👨 Мужчины</span>
                                <span class="b-600">{{ $male }} ({{ $total ? round($male/$total*100) : 0 }}%)</span>
                            </div>
                            <div style="background:#eee;border-radius:4px;height:8px">
                                <div style="width:{{ $total ? round($male/$total*100) : 0 }}%;background:#3b82f6;height:8px;border-radius:4px"></div>
                            </div>
                        </div>
                        <div>
                            <div class="d-flex between f-13 mb-1">
                                <span>👩 Женщины</span>
                                <span class="b-600">{{ $female }} ({{ $total ? round($female/$total*100) : 0 }}%)</span>
                            </div>
                            <div style="background:#eee;border-radius:4px;height:8px">
                                <div style="width:{{ $total ? round($female/$total*100) : 0 }}%;background:#ec4899;height:8px;border-radius:4px"></div>
                            </div>
                        </div>
                        @endif
                    </div>
                </div>
                @endif

                {{-- Уровни классика --}}
                @if($classicLevels->isNotEmpty())
                <div class="col-md-4">
                    <div class="card">
                        <div class="f-14 b-600 mb-2">По уровню (классика)</div>
                        <canvas id="classicLevelChart" height="160"></canvas>
                    </div>
                </div>
                @endif

                {{-- Уровни пляжка --}}
                @if($beachLevels->isNotEmpty())
                <div class="col-md-4">
                    <div class="card">
                        <div class="f-14 b-600 mb-2">По уровню (пляжка)</div>
                        <canvas id="beachLevelChart" height="160"></canvas>
                    </div>
                </div>
                @endif

            </div>
        </div>
        @endif

        {{-- ЧАСТО В РЕЗЕРВЕ --}}
        @if($reservePlayers->isNotEmpty())
        <div class="ramka">
            <h2 class="-mt-05">📋 Часто попадают в резерв</h2>
            <div class="f-14 mb-2" style="opacity:.6">Игроки, которые записываются позже всех и чаще оказываются на резервной позиции</div>
            <div class="row row2">
                <div class="col-md-6">
                    @foreach($reservePlayers as $i => $p)
                    <div class="d-flex between fvc py-1 {{ $i > 0 ? 'border-top' : '' }}">
                        <div class="d-flex fvc gap-2">
                            <span class="f-13 b-600" style="width:24px;opacity:.4">{{ $i+1 }}</span>
                            <a href="{{ route('users.show', $p->id) }}" class="f-15">
                                {{ trim(($p->last_name ?? '') . ' ' . ($p->first_name ?? '')) ?: '#'.$p->id }}
                            </a>
                        </div>
                        <div class="text-right">
                            <span class="f-15 b-600" style="color:#6366f1">{{ $p->reserve_count }}</span>
                            <span class="f-13" style="opacity:.5"> раз</span>
                            @if($p->reserve_90d > 0)
                            <div class="f-12" style="opacity:.5">+{{ $p->reserve_90d }} за 3 мес.</div>
                            @endif
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
        @endif

    </div>

    <x-slot name="script">
    <script src="/assets/vendor/chart-4.4.0.umd.min.js"></script>
    <script>
    (function() {
        // ТОП ИГРОКОВ — переключатель периодов
        const players = @json($topPlayers);
        const fieldMap = {
            '30d':  'v_30d',
            '90d':  'v_90d',
            '180d': 'v_180d',
            '365d': 'v_365d',
            'all':  'v_all',
        };
        const labelMap = {
            '30d':  'за 30 дней',
            '90d':  'за 3 месяца',
            '180d': 'за 6 месяцев',
            '365d': 'за год',
            'all':  'за всё время',
        };

        function renderTopPlayers(period) {
            const field = fieldMap[period];
            const sorted = players
                .filter(p => p[field] > 0)
                .sort((a, b) => b[field] - a[field])
                .slice(0, 10);

            const list = document.getElementById('top-players-list');
            if (!sorted.length) {
                list.innerHTML = '<div style="opacity:.4;text-align:center;padding:2rem">Нет данных за выбранный период</div>';
                return;
            }

            let html = '';
            sorted.forEach((p, i) => {
                const name = ((p.last_name || '') + ' ' + (p.first_name || '')).trim() || '#' + p.id;
                const visits = p[field];
                html += `
                <div class="d-flex between fvc py-1 ${i > 0 ? 'border-top' : ''}">
                    <div class="d-flex fvc gap-2">
                        <span class="f-14 b-600" style="width:24px;opacity:.4">${i+1}</span>
                        <a href="/users/${p.id}" class="f-16">${name}</a>
                    </div>
                    <div class="text-right">
                        <span class="f-16 b-600">${visits}</span>
                        <span style="opacity:.5"> игр ${labelMap[period]}</span>
                    </div>
                </div>`;
            });
            list.innerHTML = html;
        }

        document.getElementById('period-tabs').addEventListener('click', function(e) {
            const btn = e.target.closest('.period-btn');
            if (!btn) return;
            this.querySelectorAll('.period-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            renderTopPlayers(btn.dataset.period);
        });

        renderTopPlayers('30d');

        // ВСЯ АУДИТОРИЯ — локация + период + пагинация
        (function() {
            const listEl   = document.getElementById('audience-list');
            const totalEl  = document.getElementById('audience-total-line');
            const pagEl    = document.getElementById('audience-pagination');
            const pageInfo = document.getElementById('audience-page-info');
            const prevBtn  = document.getElementById('audience-prev');
            const nextBtn  = document.getElementById('audience-next');
            const pdfLink  = document.getElementById('audience-export-pdf');
            const csvLink  = document.getElementById('audience-export-csv');
            const locTabs  = document.getElementById('audience-location-tabs');
            const perTabs  = document.getElementById('audience-period-tabs');

            let state = { location: 'all', period: 'all', page: 1 };

            function updateExportLinks() {
                const qs = 'location=' + encodeURIComponent(state.location) + '&period=' + encodeURIComponent(state.period);
                pdfLink.href = '{{ route('org.players.audience.export_pdf') }}?' + qs;
                csvLink.href = '{{ route('org.players.audience.export_csv') }}?' + qs;
            }

            function load() {
                listEl.innerHTML = '<div class="text-center" style="opacity:.4;padding:2rem">Загрузка...</div>';
                pagEl.style.display = 'none';
                const url = '{{ route('org.players.audience') }}?location=' + encodeURIComponent(state.location)
                    + '&period=' + encodeURIComponent(state.period) + '&page=' + state.page;

                fetch(url, { headers: { 'Accept': 'application/json' } })
                    .then(r => r.json())
                    .then(data => {
                        totalEl.textContent = 'Всего игроков: ' + data.total;

                        if (!data.items.length) {
                            listEl.innerHTML = '<div class="text-center" style="opacity:.5;padding:1rem">Нет данных за выбранный период</div>';
                            return;
                        }

                        let html = '';
                        const offset = (data.current_page - 1) * 15;
                        data.items.forEach((p, i) => {
                            html += `
                            <div class="d-flex between fvc py-1 ${i > 0 ? 'border-top' : ''}">
                                <div class="d-flex fvc gap-2">
                                    <span class="f-13 b-600" style="width:28px;opacity:.4">${offset + i + 1}</span>
                                    <a href="/users/${p.id}" class="f-15">${p.name}</a>
                                </div>
                                <div class="text-right">
                                    <span class="f-15 b-600">${p.visits}</span>
                                    <span class="f-13" style="opacity:.5"> визит${p.visits == 1 ? '' : (p.visits < 5 ? 'а' : 'ов')}</span>
                                </div>
                            </div>`;
                        });
                        listEl.innerHTML = html;

                        if (data.last_page > 1) {
                            pagEl.style.display = '';
                            pageInfo.textContent = 'Стр. ' + data.current_page + ' из ' + data.last_page;
                            prevBtn.disabled = data.current_page <= 1;
                            nextBtn.disabled = data.current_page >= data.last_page;
                        }

                        updateExportLinks();
                    });
            }

            if (locTabs) {
                locTabs.addEventListener('click', function(e) {
                    const btn = e.target.closest('.audience-location-btn');
                    if (!btn) return;
                    this.querySelectorAll('.audience-location-btn').forEach(b => b.classList.remove('active'));
                    btn.classList.add('active');
                    state.location = btn.dataset.location;
                    state.page = 1;
                    load();
                });
            }

            perTabs.addEventListener('click', function(e) {
                const btn = e.target.closest('.audience-period-btn');
                if (!btn) return;
                this.querySelectorAll('.audience-period-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                state.period = btn.dataset.period;
                state.page = 1;
                load();
            });

            prevBtn.addEventListener('click', function() {
                if (state.page > 1) { state.page--; load(); }
            });
            nextBtn.addEventListener('click', function() {
                state.page++; load();
            });

            updateExportLinks();
            load();
        })();

        // ИСТОРИЯ ПОСЕЩЕНИЙ — игрок + диапазон дат + пагинация
        (function() {
            const input = document.getElementById('hist-search');
            const dd    = document.getElementById('hist-dd');
            const fromEl = document.getElementById('hist-from');
            const toEl   = document.getElementById('hist-to');
            const listEl = document.getElementById('hist-list');
            const totalEl = document.getElementById('hist-total-line');
            const pagEl  = document.getElementById('hist-pagination');
            const pageInfo = document.getElementById('hist-page-info');
            const prevBtn = document.getElementById('hist-prev');
            const nextBtn = document.getElementById('hist-next');
            const expBox = document.getElementById('hist-export');
            const pdfLink = document.getElementById('hist-export-pdf');
            const xlsLink = document.getElementById('hist-export-xlsx');
            if (!input) return;
            const state = { user: null, page: 1 };
            let timer = null;
            const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

            function qs() {
                return 'user_id=' + state.user + '&from=' + encodeURIComponent(fromEl.value)
                    + '&to=' + encodeURIComponent(toEl.value);
            }
            function load() {
                if (!state.user) return;
                pdfLink.href = '{{ route('org.players.history.export_pdf') }}?' + qs();
                xlsLink.href = '{{ route('org.players.history.export_xlsx') }}?' + qs();
                expBox.style.display = '';
                listEl.innerHTML = '<div class="text-center" style="opacity:.4;padding:2rem">Загрузка...</div>';
                pagEl.style.display = 'none';
                fetch('{{ route('org.players.history') }}?' + qs() + '&page=' + state.page, { headers: { 'Accept': 'application/json' } })
                    .then(r => r.json())
                    .then(data => {
                        totalEl.textContent = 'Всего посещений: ' + data.total;
                        if (!data.items.length) {
                            listEl.innerHTML = '<div class="text-center" style="opacity:.5;padding:1rem">Нет посещений за выбранный период</div>';
                            return;
                        }
                        const offset = (data.current_page - 1) * 10;
                        listEl.innerHTML = data.items.map((p, i) => `
                            <div class="d-flex between fvc py-1 ${i > 0 ? 'border-top' : ''}">
                                <div class="d-flex fvc gap-2">
                                    <span class="f-13 b-600" style="width:28px;opacity:.4">${offset + i + 1}</span>
                                    <span class="f-15">${esc(p.title)}, ${esc(p.when)} - ${esc(p.position)}</span>
                                </div>
                            </div>`).join('');
                        if (data.last_page > 1) {
                            pagEl.style.display = '';
                            pageInfo.textContent = 'Стр. ' + data.current_page + ' из ' + data.last_page;
                            prevBtn.disabled = data.current_page <= 1;
                            nextBtn.disabled = data.current_page >= data.last_page;
                        }
                    });
            }
            function closeDd() { dd.style.display = 'none'; }
            input.addEventListener('input', function() {
                clearTimeout(timer);
                const q = input.value.trim();
                if (q.length < 2) { closeDd(); return; }
                timer = setTimeout(function() {
                    fetch('{{ route('org.players.history.search') }}?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
                        .then(r => r.json())
                        .then(data => {
                            if (!data.items.length) { dd.innerHTML = '<div class="py-1" style="padding:.8rem 1.2rem;cursor:pointer" style="opacity:.5">Не найдено</div>'; }
                            else dd.innerHTML = data.items.map(p => `<div class="py-1" style="padding:.8rem 1.2rem;cursor:pointer" data-id="${p.id}" data-label="${esc(p.label)}">${esc(p.label)}</div>`).join('');
                            dd.style.display = 'block';
                        });
                }, 250);
            });
            dd.addEventListener('click', function(e) {
                const o = e.target.closest('[data-id]');
                if (!o) return;
                state.user = o.dataset.id;
                input.value = o.dataset.label;
                state.page = 1;
                closeDd();
                load();
            });
            document.addEventListener('click', function(e) { if (!e.target.closest('#hist-dd, #hist-search')) closeDd(); });
            [fromEl, toEl].forEach(el => el.addEventListener('change', function() { state.page = 1; load(); }));
            prevBtn.addEventListener('click', function() { if (state.page > 1) { state.page--; load(); } });
            nextBtn.addEventListener('click', function() { state.page++; load(); });
        })();

        // ГРАФИКИ УРОВНЕЙ
        const isDark = document.body.classList.contains('dark');
        const textColor = isDark ? 'rgba(255,255,255,.7)' : 'rgba(0,0,0,.6)';

        const classicData = @json($classicLevels);
        const beachData   = @json($beachLevels);

        const barColors = [
            'rgba(59,130,246,.75)', 'rgba(16,185,129,.75)', 'rgba(245,158,11,.75)',
            'rgba(239,68,68,.75)',  'rgba(139,92,246,.75)', 'rgba(236,72,153,.75)',
            'rgba(20,184,166,.75)', 'rgba(251,146,60,.75)',
        ];

        function makeBarChart(id, data) {
            const ctx = document.getElementById(id);
            if (!ctx || !data.length) return;
            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: data.map(r => r.level),
                    datasets: [{
                        data: data.map(r => r.cnt),
                        backgroundColor: data.map((_, i) => barColors[i % barColors.length]),
                        borderRadius: 4,
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: { display: false },
                    },
                    scales: {
                        x: { ticks: { color: textColor, font: { size: 11 } } },
                        y: { beginAtZero: true, ticks: { color: textColor } }
                    }
                }
            });
        }

        makeBarChart('classicLevelChart', classicData);
        makeBarChart('beachLevelChart', beachData);
    })();
    </script>
    </x-slot>

</x-voll-layout>
