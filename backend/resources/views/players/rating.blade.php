@php
    $__dir = $f['direction'];
    $__q = request()->query();
    $__without = function (array $drop, array $add = []) use ($__q) { return route('players.rating', array_merge(collect($__q)->except(array_merge($drop, ['page', 'prelim_page']))->all(), $add)); };
    $__sortUrl = fn (string $s) => route('players.rating', array_merge(collect($__q)->except(['page', 'prelim_page'])->all(), ['sort' => $s, 'dir' => 'desc']));
    $__colUrl = fn (string $s) => route('players.rating', array_merge(collect($__q)->except(['page', 'prelim_page'])->all(), ['sort' => $s, 'dir' => ($f['sort'] === $s && $f['dir'] === 'desc') ? 'asc' : 'desc']));
    $__hcell = function (string $key, string $label) use ($f, $__colUrl, $isSeasonMode) {
        if ($isSeasonMode && $key === 'meetings') return '<span class="pr-hcell">' . e($label) . '</span>';
        $on = $f['sort'] === $key;
        return '<a class="pr-hcell' . ($on ? ' is-sorted' : '') . '" href="' . e($__colUrl($key)) . '">' . e($label) . ($on ? ' <i aria-hidden="true">' . ($f['dir'] === 'asc' ? '▲' : '▼') . '</i>' : '') . '</a>';
    };
    $__sorts = ['rating' => __('players.pr_sort_rating'), 'growth' => __('players.pr_sort_growth'), 'wins' => __('players.pr_sort_wins'), 'meetings' => __('players.pr_sort_meetings'), 'games' => __('players.pr_sort_games')];
    if ($isSeasonMode) unset($__sorts['meetings']);
    $__min = (int) config('rating.preliminary_min_matches', 5);
    $__schemeLabels = ['4x4' => '4×4', '4x2' => '4-2', '5x1' => '5-1', '5x1_libero' => __('players.pr_scheme_libero')];
    $__fmtRating = fn ($v) => number_format((float) $v, 2, '.', '');
    $__ago = function ($t) {
        if (!$t) return null;
        $m = (int) $t->diffInMinutes(now());
        $s = $m < 1 ? __('players.pr_updated_now') : ($m < 60 ? __('players.pr_min_ago', ['n' => $m]) : ($m < 1440 ? __('players.pr_h_ago', ['n' => intdiv($m, 60)]) : __('players.pr_d_ago', ['n' => intdiv($m, 1440)])));
        return __('players.pr_updated', ['t' => $s]);
    };
    // активные фильтры (чипы)
    $__chips = [];
    if ($f['city'] !== null) $__chips[] = [$selectedCity['name'] ?? ('#' . $f['city']), $__without(['city'], ['city' => 0])];
    if ($f['school'] !== null) $__chips[] = [$selectedSchool['name'] ?? ('#' . $f['school']), $__without(['school'])];
    if ($f['rmin'] !== null || $f['rmax'] !== null) $__chips[] = [($f['rmin'] !== null ? $__fmtRating($f['rmin']) : '1.00') . '–' . ($f['rmax'] !== null ? $__fmtRating($f['rmax']) : '7.00'), $__without(['rmin', 'rmax'])];
    if ($f['scheme'] !== null) $__chips[] = [$__schemeLabels[$f['scheme']] ?? $f['scheme'], $__without(['scheme'])];
    if ($f['gender'] !== null) $__chips[] = [$f['gender'] === 'm' ? __('players.pr_f_men') : __('players.pr_f_women'), $__without(['gender'])];
    if ($f['partners']) $__chips[] = [__('players.pr_f_partners'), $__without(['partners'])];
    if ($f['confirmed']) $__chips[] = [__('players.pr_f_confirmed'), $__without(['confirmed'])];
    $__viewer = auth()->user();
    // реальное фото (не заглушка ui-avatars) — иначе показываем инициалы
    $__realPhoto = function ($u) { if (!$u || !$u->avatar_media_id) return null; $url = (string) $u->profile_photo_url; return ($url === '' || str_starts_with($url, 'https://ui-avatars.com')) ? null : $url; };
    $__scale = \App\Services\LevelScaleService::resolve(['scope' => $levelScope]);
@endphp
<x-voll-layout body_class="rating-page pr-page">
<x-slot name="title">{{ __('players.rating_title') }}</x-slot>
<x-slot name="h1">{{ __('players.rating_title') }}</x-slot>
<x-slot name="breadcrumbs">
    <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
        <span itemprop="name">{{ __('players.rating_title') }}</span>
        <meta itemprop="position" content="2">
    </li>
</x-slot>

<div class="container">
<div class="ramka pr">
<form id="prf" method="GET" action="{{ route('players.rating') }}" data-count-url="{{ route('players.rating.count') }}" data-reset-url="{{ route('players.rating', ['direction' => $__dir, 'city' => 0]) }}">
    <input type="hidden" name="direction" value="{{ $__dir }}">
    <input type="hidden" name="sort" value="{{ $f['sort'] }}">
    <input type="hidden" name="dir" value="{{ $f['dir'] }}">

    <div class="pr-layout">
        {{-- ───── Фильтры: нижняя шторка (телефон) / левая панель (широкий экран) ───── --}}
        <div class="pr-backdrop" id="prBackdrop" hidden></div>
        <aside class="pr-filter" id="prFilter" aria-label="{{ __('players.pr_filter') }}">
            <div class="pr-sheet-head">
                <div class="pr-sheet-title">{{ __('players.pr_filter') }}</div>
                <button type="button" class="pr-icon-btn" id="prFilterClose" aria-label="{{ __('players.pr_close') }}"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
            </div>
            <div class="pr-filter-body">
                <div class="pr-fblock">
                    <div class="pr-flabel">{{ __('players.pr_f_rating') }}</div>
                    <x-rating-slider min-name="rmin" max-name="rmax" :min="$f['rmin']" :max="$f['rmax']" :ctx="['scope' => $levelScope]" id="prRs" />
                </div>

                <div class="pr-fblock">
                    <div class="pr-flabel">{{ __('players.pr_f_city') }}</div>
                    <input type="hidden" name="city" id="prCityVal" value="{{ $f['city'] ?? 0 }}">
                    <button type="button" class="pr-pick" data-pick="city"><span class="pr-pick-val" id="prCityLbl">{{ $selectedCity['name'] ?? __('players.pr_f_any_city') }}</span><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
                </div>

                <div class="pr-fblock">
                    <div class="pr-flabel">{{ __('players.pr_f_school') }}</div>
                    <input type="hidden" name="school" id="prSchoolVal" value="{{ $f['school'] ?? '' }}">
                    <button type="button" class="pr-pick" data-pick="school"><span class="pr-pick-val" id="prSchoolLbl">{{ $selectedSchool['name'] ?? __('players.pr_f_any_school') }}</span><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
                    <div class="pr-hint">{{ __('players.pr_school_hint', ['m' => (int) config('rating.school_activity_months', 6)]) }}</div>
                </div>

                <div class="pr-fblock">
                    <div class="pr-flabel">{{ __('players.pr_f_period') }}</div>
                    <select name="season_id" class="pr-select" id="prSeason">
                        <option value="">{{ __('players.pr_period_all') }}</option>
                        @foreach($seasons as $s)<option value="{{ $s->id }}" @selected($f['season_id'] == $s->id)>{{ $s->name }}</option>@endforeach
                    </select>
                </div>

                @if($__dir === 'classic' && !$isSeasonMode)
                <div class="pr-fblock">
                    <div class="pr-flabel">{{ __('players.pr_f_scheme') }}</div>
                    <div class="pr-seg-group">
                        <label class="pr-seg"><input type="radio" name="scheme" value="" @checked($f['scheme'] === null)><span>{{ __('players.pr_f_all') }}</span></label>
                        @foreach($__schemeLabels as $__k => $__l)
                        <label class="pr-seg"><input type="radio" name="scheme" value="{{ $__k }}" @checked($f['scheme'] === $__k)><span>{{ $__l }}</span></label>
                        @endforeach
                    </div>
                </div>
                @endif

                <div class="pr-fblock">
                    <div class="pr-flabel">{{ __('players.pr_f_gender') }}</div>
                    <div class="pr-seg-group">
                        <label class="pr-seg"><input type="radio" name="gender" value="" @checked($f['gender'] === null)><span>{{ __('players.pr_f_all') }}</span></label>
                        <label class="pr-seg"><input type="radio" name="gender" value="m" @checked($f['gender'] === 'm')><span>{{ __('players.pr_f_men') }}</span></label>
                        <label class="pr-seg"><input type="radio" name="gender" value="f" @checked($f['gender'] === 'f')><span>{{ __('players.pr_f_women') }}</span></label>
                    </div>
                </div>

                <div class="pr-fblock pr-checks">
                    @if($__viewer)
                    <label class="pr-check"><input type="checkbox" name="partners" value="1" @checked($f['partners'])><span>{{ __('players.pr_f_partners') }}</span></label>
                    @endif
                    <label class="pr-check"><input type="checkbox" name="confirmed" value="1" @checked($f['confirmed'])><span>{{ __('players.pr_f_confirmed') }}</span></label>
                </div>

                <div class="pr-links pr-links--panel">
                    <a href="{{ route('players.teams') }}">{{ __('players.teams_title') }}</a>
                    <x-rating-info-button :label="true" :plain="true" class="pr-linkbtn" />
                    <a href="{{ route('level_players') }}">{{ __('levelinfo.to_levels') }}</a>
                </div>
            </div>
            <div class="pr-filter-foot">
                <a href="{{ route('players.rating', ['direction' => $__dir, 'city' => 0]) }}" class="pr-btn pr-btn--ghost" id="prReset">{{ __('players.pr_reset') }}</a>
                <button type="submit" class="pr-btn pr-btn--main" id="prShow" data-tpl="{{ __('players.pr_show', ['n' => ':n']) }}">{{ __('players.pr_show', ['n' => $total]) }}</button>
            </div>

            {{-- выбор города / школы: полноэкранный список с поиском --}}
            <div class="pr-picker" id="prPicker" hidden>
                <div class="pr-sheet-head">
                    <button type="button" class="pr-icon-btn" id="prPickBack" aria-label="{{ __('players.pr_close') }}"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M12 19l-7-7 7-7"/></svg></button>
                    <div class="pr-sheet-title" id="prPickTitle"></div>
                </div>
                <input type="search" class="pr-search-input" id="prPickSearch" placeholder="{{ __('players.pr_pick_search') }}" autocomplete="off">
                <div class="pr-pick-list" id="prPickList" data-none="{{ __('players.pr_pick_none') }}"></div>
            </div>
        </aside>

        {{-- ───── Основная колонка ───── --}}
        <section class="pr-main">
            <div class="pr-toolbar">
                <div class="pr-dirseg" role="tablist">
                    <a href="{{ route('players.rating', array_merge(collect($__q)->except(['page', 'prelim_page', 'scheme', 'season_id', 'school'])->all(), ['direction' => 'classic'])) }}" class="{{ $__dir === 'classic' ? 'is-on' : '' }}" role="tab">{{ __('players.pr_classic') }}</a>
                    <a href="{{ route('players.rating', array_merge(collect($__q)->except(['page', 'prelim_page', 'scheme', 'season_id', 'school'])->all(), ['direction' => 'beach'])) }}" class="{{ $__dir === 'beach' ? 'is-on' : '' }}" role="tab">{{ __('players.pr_beach') }}</a>
                </div>
                <div class="pr-toolbar-icons">
                    <button type="button" class="pr-icon-btn" id="prSearchBtn" aria-label="{{ __('players.pr_search') }}" aria-expanded="{{ $f['search'] ? 'true' : 'false' }}"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg></button>
                    <button type="button" class="pr-icon-btn pr-filter-btn" id="prFilterBtn" aria-label="{{ __('players.pr_filter') }}"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h18M6 12h12M10 19h4"/></svg>@if($activeFilters)<span class="pr-badge">{{ $activeFilters }}</span>@endif</button>
                </div>
            </div>

            <div class="pr-search {{ $f['search'] ? 'is-open' : '' }}" id="prSearch">
                <input type="search" name="search" value="{{ $f['search'] }}" placeholder="{{ __('players.pr_search_ph') }}" class="pr-search-input" autocomplete="off">
            </div>

            <div class="pr-chips" aria-label="{{ __('players.pr_filter') }}">
                @foreach($__chips as [$__cl, $__cu])
                <a class="pr-chip" href="{{ $__cu }}" title="{{ __('players.pr_remove') }}">{{ $__cl }} <span aria-hidden="true">×</span></a>
                @endforeach
                @if($f['school'] === null)<button type="button" class="pr-chip pr-chip--add" data-open-filter="school">{{ __('players.pr_add_school') }}</button>@endif
                <button type="button" class="pr-chip pr-chip--muted" data-open-filter="period">{{ $seasonName ?: __('players.pr_period_all') }}</button>
            </div>

            <div class="pr-tabs-wrap"><div class="pr-tabs" role="tablist">
                @foreach($__sorts as $__k => $__l)
                <a href="{{ $__sortUrl($__k) }}" class="pr-tab {{ $f['sort'] === $__k ? 'is-on' : '' }}" role="tab">{{ $__l }}</a>
                @endforeach
            </div></div>

            <div class="pr-meta">{{ $__ago($updatedAt) }}@if($__ago($updatedAt)) · @endif{{ trans_choice('players.pr_players', $total, ['n' => $total]) }}</div>

            @if($players->isEmpty() && (!$prelim || $prelim->isEmpty()))
                @if(!$isSeasonMode && !$activeFilters && !$f['search'] && !$f['city'])
                    {{-- пустое состояние направления: пока нет ни одного игрока с учтёнными матчами --}}
                    <div class="rating-empty">
                        <p class="rating-empty-text">{{ __('players.rating_empty_' . $__dir) }}</p>
                        <div class="d-flex gap-1 flex-wrap">
                            <a href="{{ route('events.index', ['direction' => $__dir, 'format' => 'tournament']) }}" class="btn btn-secondary">{{ __('players.rating_empty_cta_' . $__dir) }}</a>
                        </div>
                    </div>
                @else
                    <div class="pr-empty">{{ __('players.pr_empty') }}</div>
                @endif
            @endif

            @foreach([['rows' => $players, 'ranked' => true], ['rows' => $prelim, 'ranked' => false]] as $__sec)
            @php $__rows = $__sec['rows']; $__ranked = $__sec['ranked']; @endphp
            @if($__rows && $__rows->isNotEmpty())
            @if(!$__ranked)
                <h3 class="pr-subtitle">{{ __('players.rating_prelim_title', ['n' => $__min]) }}</h3>
                <p class="pr-hint">{{ __('players.rating_prelim_hint', ['n' => $__min]) }}</p>
            @endif
            <div class="pr-list" data-tab="{{ $f['sort'] }}">
                <div class="pr-row pr-row--head">
                    <span class="pr-c-place">#</span><span class="pr-c-ava"></span><span class="pr-c-name">{{ __('players.pr_col_player') }}</span>
                    <span class="pr-c-lvl">{{ __('players.pr_col_level') }}</span>
                    <span class="pr-c-rating">{!! $__hcell('rating', __('players.pr_col_rating')) !!}</span>
                    <span class="pr-c-growth">{!! $__hcell('growth', __('players.pr_col_growth')) !!}</span>
                    <span class="pr-c-games">{!! $__hcell('games', __('players.pr_col_games')) !!}</span>
                    <span class="pr-c-meet">{!! $__hcell('meetings', __('players.pr_sort_meetings')) !!}</span>
                    <span class="pr-c-wins">{!! $__hcell('wins', __('players.pr_sort_wins')) !!}</span>
                </div>
                @foreach($__rows as $__i => $__r)
                @php
                    $__uid = (int) $__r->user_id;
                    $__place = $__ranked ? ($__rows->firstItem() + $__i) : null;
                    $__u = $ratingUsers[$__uid] ?? null;
                    $__photo = $__u ? $__realPhoto($__u) : null;
                    $__name = trim(($__r->last_name ?? '') . ' ' . ($__r->first_name ?? '')) ?: ('#' . $__uid);
                    $__ini = mb_strtoupper(mb_substr((string) $__r->last_name, 0, 1) . mb_substr((string) $__r->first_name, 0, 1)) ?: '·';
                    $__lv = (int) ($__r->level ?? 0);
                    $__lvOk = $__lv >= 1 && $__lv <= \App\Services\LevelScaleService::PLATFORM_LEVELS;
                    $__lvColor = $__lvOk ? level_color($__lv, $levelScope) : '#9e9e9e';
                    $__lvName = $__lvOk ? level_name($__lv, $levelScope) : '';
                    $__d = \App\Services\RatingDeltaService::get($__uid, $dataDir);
                    $__growth = $__r->growth !== null ? (float) $__r->growth : null;
                    $__fmtSigned = fn ($v) => $v === null || abs($v) < 0.005 ? '—' : (($v > 0 ? '+' : '−') . number_format(abs($v), 2, '.', ''));
                    $__g = (int) $__r->games; $__w = (int) $__r->wins; $__l = max(0, $__g - $__w); $__pct = $__g > 0 ? (int) round($__w / $__g * 100) : 0;
                    $__tabval = match ($f['sort']) { 'growth' => $__fmtSigned($__growth), 'wins' => (string) (int) $__r->wins, 'meetings' => (string) (int) $__r->meetings, 'games' => (string) (int) $__r->games, default => '' };
                    $__prov = $__r->rating !== null && (!$__ranked || $__r->provisional);
                    $__ex = $seasonExtra[$__uid] ?? null;
                @endphp
                <a class="pr-row" href="{{ route('users.show', $__uid) }}">
                    <span class="pr-c-place">@if($__place !== null)@if($__place <= 3)<span class="pr-medal pr-medal--{{ $__place }}">{{ $__place }}</span>@else{{ $__place }}@endif @endif</span>
                    <span class="pr-c-ava">@if($__photo)<img src="{{ $__photo }}" alt="" loading="lazy" width="36" height="36">@else<span class="pr-ini">{{ $__ini }}</span>@endif</span>
                    <span class="pr-c-name"><b>{{ $__name }}</b><small>@if($__ex){{ $__ex['league'] ?: '' }}@if($__ex['league'] && $__ex['rounds']) · @endif{{ $__ex['rounds'] ? __('players.pr_rounds') . ' ' . $__ex['rounds'] : '' }}@else{{ $__r->city_name }}@endif</small></span>
                    <span class="pr-c-delta">@if($__d)<span class="{{ $__d['delta'] > 0 ? 'is-up' : 'is-down' }}">{{ $__d['delta'] > 0 ? '▲' : '▼' }}{{ number_format(abs($__d['delta']), 2, '.', '') }}</span>@endif</span>
                    <span class="pr-c-lvl"><i class="pr-dot" style="background:{{ $__lvColor }}"></i><em>{{ $__lvName }}</em></span>
                    <span class="pr-c-rating {{ $__prov ? 'is-prov' : '' }}"><span>@if($__r->rating !== null){{ $__prov ? '≈ ' : '' }}{{ $__fmtRating($__r->rating) }}@else—@endif</span>@if($__d)<span class="pr-rd"><span class="{{ $__d['delta'] > 0 ? 'is-up' : 'is-down' }}">{{ $__d['delta'] > 0 ? '▲' : '▼' }}{{ number_format(abs($__d['delta']), 2, '.', '') }}</span></span>@endif</span>
                    @if($__tabval !== '')<span class="pr-tabval">{{ $__tabval }}</span>@endif
                    <span class="pr-c-growth">{{ $__fmtSigned($__growth) }}</span>
                    <span class="pr-c-games">{{ $__g }}</span>
                    <span class="pr-c-meet">{{ $isSeasonMode ? '—' : (int) $__r->meetings }}</span>
                    <span class="pr-c-wins">@if($__g > 0){{ $__w }}–{{ $__l }} · {{ $__pct }}%<i class="pr-w-bar"><b style="width:{{ $__pct }}%"></b></i>@else—@endif</span>
                </a>
                @endforeach
            </div>
            <div class="pr-pages">{{ $__rows->links() }}</div>
            @endif
            @endforeach

            @if($viewerRow)
            <div class="pr-me">
                @if($viewerRow['in_list'])
                    <span class="pr-me-you">{{ __('players.pr_you') }} · {{ $viewerRow['place'] }}</span>
                    <span class="pr-me-ava">@if($__realPhoto($__viewer))<img src="{{ $__realPhoto($__viewer) }}" alt="" width="28" height="28">@else<span class="pr-ini">{{ mb_strtoupper(mb_substr((string) $__viewer->last_name, 0, 1) . mb_substr((string) $__viewer->first_name, 0, 1)) }}</span>@endif</span>
                    <span class="pr-me-name">{{ trim(($__viewer->last_name ?? '') . ' ' . ($__viewer->first_name ?? '')) }}</span>
                    <b class="pr-me-rating">{{ $viewerRow['provisional'] ? '≈ ' : '' }}{{ $__fmtRating($viewerRow['rating']) }}</b>
                @else
                    <span class="pr-me-text">{{ $viewerRow['rating'] !== null ? __('players.pr_not_in_list', ['r' => $__fmtRating($viewerRow['rating'])]) : __('players.pr_not_rated') }}</span>
                @endif
            </div>
            @endif

            <div class="pr-links pr-links--page">
                <a href="{{ route('players.teams') }}">{{ __('players.teams_title') }}</a>
                <x-rating-info-button :label="true" :plain="true" class="pr-linkbtn" />
                <a href="{{ route('level_players') }}">{{ __('levelinfo.to_levels') }}</a>
            </div>
        </section>
    </div>
</form>
@php
    $__pickData = ['city' => ['title' => __('players.pr_pick_city'), 'any' => __('players.pr_f_any_city'), 'val' => (int) ($f['city'] ?? 0), 'items' => $cities],
                   'school' => ['title' => __('players.pr_pick_school'), 'any' => __('players.pr_f_any_school'), 'val' => (int) ($f['school'] ?? 0), 'items' => $schools]];
@endphp
<script type="application/json" id="prPickData">@json($__pickData)</script>
</div>
</div>
<x-slot name="script">
    <script src="/assets/fas.js"></script>
    <script src="@asset_v('js/players-rating.js')" defer></script>
</x-slot>
</x-voll-layout>
