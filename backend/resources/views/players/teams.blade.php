@php
    $__dir = $f['direction'];
    $__q = request()->query();
    $__without = function (array $drop, array $add = []) use ($__q) { return route('players.teams', array_merge(collect($__q)->except(array_merge($drop, ['page']))->all(), $add)); };
    $__sortUrl = fn (string $s) => route('players.teams', array_merge(collect($__q)->except(['page'])->all(), ['sort' => $s, 'dir' => 'desc']));
    $__colUrl = fn (string $s) => route('players.teams', array_merge(collect($__q)->except(['page'])->all(), ['sort' => $s, 'dir' => ($f['sort'] === $s && $f['dir'] === 'desc') ? 'asc' : 'desc']));
    $__hcell = function (string $key, string $label) use ($f, $__colUrl) {
        $on = $f['sort'] === $key;
        return '<a class="pr-hcell' . ($on ? ' is-sorted' : '') . '" href="' . e($__colUrl($key)) . '">' . e($label) . ($on ? ' <i aria-hidden="true">' . ($f['dir'] === 'asc' ? '▲' : '▼') . '</i>' : '') . '</a>';
    };
    $__sorts = ['winrate' => __('players.pt_sort_winrate'), 'matches' => __('players.pt_sort_games'), 'wins' => __('players.pt_sort_wins')];
    $__schemeLabel = fn ($v) => volley_scheme_label($v);
    $__chips = [];
    if ($f['city'] !== null) $__chips[] = [$selectedCity['name'] ?? ('#' . $f['city']), $__without(['city'], ['city' => 0])];
    if ($f['school'] !== null) $__chips[] = [$selectedSchool['name'] ?? ('#' . $f['school']), $__without(['school'])];
    if ($f['scheme'] !== null) $__chips[] = [$__schemeLabel($f['scheme']), $__without(['scheme'])];
    if ($f['mine']) $__chips[] = [__('players.pt_f_mine'), $__without(['mine'])];
    $__viewer = auth()->user();
    $__mainRows = array_values(array_filter($rows, fn ($r) => !$r['few']));
    $__fewRows = array_values(array_filter($rows, fn ($r) => $r['few']));
    $__total = $pairs->total() + count($few);
    $__filtersOn = $activeFilters > 0 || $f['search'];
@endphp
<x-voll-layout body_class="teams-page pr-page">
<x-slot name="title">{{ __('players.teams_title') }}</x-slot>
<x-slot name="h1">{{ __('players.teams_title') }}</x-slot>
<x-slot name="breadcrumbs">
    <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
        <a href="{{ route('players.rating') }}" itemprop="item"><span itemprop="name">{{ __('players.rating_title') }}</span></a>
        <meta itemprop="position" content="2">
    </li>
    <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
        <span itemprop="name">{{ __('players.teams_title') }}</span>
        <meta itemprop="position" content="3">
    </li>
</x-slot>

<div class="container">
<div class="ramka pr">
<form id="prf" method="GET" action="{{ route('players.teams') }}" data-count-url="{{ route('players.teams.count') }}" data-live-search="1">
    <input type="hidden" name="direction" value="{{ $__dir }}">
    <input type="hidden" name="sort" value="{{ $f['sort'] }}">
    <input type="hidden" name="dir" value="{{ $f['dir'] }}">

    <div class="pr-layout">
        {{-- Фильтр: окно fancybox inline (как на рейтинге и /events); от 1024px — тот же блок слева --}}
        <aside class="pr-fhost" id="prFilter" style="display:none" aria-label="{{ __('players.pr_filter') }}">
            <div class="pr-fmodal">
                <button type="button" class="pt-x pr-fx" data-pr-close aria-label="{{ __('players.pr_close') }}"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
                <h2 class="title-h -mt-05">{{ __('players.pr_filter') }}</h2>
                <div class="form" style="overflow: visible">
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label mb-1">{{ __('players.pr_f_city') }}</label>
                            <div class="fgx-dd" data-pr-dd="city"><button type="button" class="fgx-btn" aria-haspopup="listbox" aria-expanded="false"></button><div class="fgx-list" role="listbox" hidden></div></div>
                            <input type="hidden" name="city" id="prCityVal" value="{{ $f['city'] ?? 0 }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label mb-1">{{ __('players.pr_f_school') }}</label>
                            <div class="fgx-dd" data-pr-dd="school"><button type="button" class="fgx-btn" aria-haspopup="listbox" aria-expanded="false"></button><div class="fgx-list" role="listbox" hidden></div></div>
                            <input type="hidden" name="school" id="prSchoolVal" value="{{ $f['school'] ?? '' }}">
                            <div class="pr-hint">{{ __('players.pr_school_hint', ['m' => (int) config('rating.school_activity_months', 6)]) }}</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label mb-1">{{ __('players.pr_f_scheme') }}</label>
                            <div class="pr-seg-group">
                                <label class="pr-seg"><input type="radio" name="scheme" value="" @checked($f['scheme'] === null)><span>{{ __('players.pr_f_all') }}</span></label>
                                @foreach($availableSchemes as $__k)
                                <label class="pr-seg"><input type="radio" name="scheme" value="{{ $__k }}" @checked($f['scheme'] === $__k)><span>{{ $__schemeLabel($__k) }}</span></label>
                                @endforeach
                            </div>
                        </div>
                        @if($__viewer)
                        <div class="col-12">
                            <label class="checkbox-item"><input type="checkbox" name="mine" value="1" @checked($f['mine'])><div class="custom-checkbox"></div><span>{{ __('players.pt_f_mine') }}</span></label>
                        </div>
                        @endif
                        <div class="col-12 fgx-actions pr-actions">
                            <a href="{{ route('players.teams', ['direction' => $__dir, 'city' => 0]) }}" class="btn btn-outline" id="prReset">{{ __('players.pr_reset') }}</a>
                            <button type="submit" form="prf" class="btn" id="prShow" data-tpl="{{ __('players.pr_show', ['n' => ':n']) }}">{{ __('players.pr_show', ['n' => $__total]) }}</button>
                        </div>
                        <div class="col-12 pr-links pr-links--panel">
                            <a href="{{ route('players.rating', ['direction' => $__dir]) }}">{{ __('players.rating_title') }}</a>
                            <x-rating-info-button :label="true" :plain="true" class="pr-linkbtn" />
                            <a href="{{ route('level_players') }}">{{ __('levelinfo.to_levels') }}</a>
                        </div>
                    </div>
                </div>
            </div>
        </aside>

        <section class="pr-main">
            <div class="pr-toolbar">
                <div class="pr-dirseg" role="tablist">
                    <a href="{{ route('players.teams', array_merge(collect($__q)->except(['page', 'scheme', 'school'])->all(), ['direction' => 'classic'])) }}" class="{{ $__dir === 'classic' ? 'is-on' : '' }}" role="tab">{{ __('players.pr_classic') }}</a>
                    <a href="{{ route('players.teams', array_merge(collect($__q)->except(['page', 'scheme', 'school'])->all(), ['direction' => 'beach'])) }}" class="{{ $__dir === 'beach' ? 'is-on' : '' }}" role="tab">{{ __('players.pr_beach') }}</a>
                </div>
                <div class="pr-toolbar-icons">
                    <button type="button" class="pr-icon-btn" id="prSearchBtn" aria-label="{{ __('players.pr_search') }}" aria-expanded="{{ $f['search'] ? 'true' : 'false' }}"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg></button>
                    <button type="button" class="pr-icon-btn pr-filter-btn" id="prFilterBtn" aria-label="{{ __('players.pr_filter') }}"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h18M6 12h12M10 19h4"/></svg>@if($activeFilters)<span class="pr-badge">{{ $activeFilters }}</span>@endif</button>
                </div>
            </div>

            <div class="pr-search {{ $f['search'] ? 'is-open' : '' }}" id="prSearch">
                <input type="search" name="search" value="{{ $f['search'] }}" placeholder="{{ __('players.pt_search_ph') }}" class="pr-search-input" autocomplete="off">
            </div>

            <div class="pr-chips" aria-label="{{ __('players.pr_filter') }}">
                @foreach($__chips as [$__cl, $__cu])
                <a class="pr-chip" href="{{ $__cu }}" title="{{ __('players.pr_remove') }}">{{ $__cl }} <span aria-hidden="true">×</span></a>
                @endforeach
                @if($f['school'] === null)<button type="button" class="pr-chip pr-chip--add" data-open-filter="school">{{ __('players.pr_add_school') }}</button>@endif
            </div>

            <div class="pr-tabs-wrap"><div class="pr-tabs" role="tablist">
                @foreach($__sorts as $__k => $__l)
                <a href="{{ $__sortUrl($__k) }}" class="pr-tab {{ $f['sort'] === $__k ? 'is-on' : '' }}" role="tab">{{ $__l }}</a>
                @endforeach
            </div></div>

            <div class="pr-meta">{{ trans_choice('players.pt_count_' . $__dir, $__total, ['n' => $__total]) }}</div>

            @if(empty($rows))
                <div class="pr-empty">
                    @if($__filtersOn)
                        {{ __('players.pt_empty_filtered') }}
                        <div class="mt-2"><a class="btn btn-outline" href="{{ route('players.teams', ['direction' => $__dir, 'city' => 0]) }}">{{ __('players.pt_reset_filters') }}</a></div>
                    @else
                        {{ __('players.pt_empty_' . $__dir) }}
                    @endif
                </div>
            @else
            @foreach([['rows' => $__mainRows, 'ranked' => true], ['rows' => $__fewRows, 'ranked' => false]] as $__sec)
            @php $__rowsSec = $__sec['rows']; $__ranked = $__sec['ranked']; @endphp
            @if($__rowsSec)
            @if(!$__ranked)
                @if(empty($__mainRows))<p class="pr-hint">{{ __('players.pt_none_main_' . $__dir, ['n' => $minMatches]) }}</p>@endif
                <h3 class="pr-subtitle">{{ __('players.pt_few_title') }}</h3>
                <p class="pr-hint">{{ __('players.pt_few_hint', ['n' => $minMatches]) }}</p>
            @endif
            <div class="pr-list pt-list" data-tab="{{ $f['sort'] === 'matches' ? 'games' : $f['sort'] }}">
                <div class="pr-row pt-row pr-row--head">
                    <span class="pr-c-place">#</span><span class="pr-c-ava pt-c-ava"></span><span class="pr-c-name">{{ __('players.pt_col_pair') }}</span>
                    <span class="pt-c-scheme">{{ __('players.pt_col_scheme') }}</span>
                    <span class="pt-c-games">{!! $__hcell('matches', __('players.pt_sort_games')) !!}</span>
                    <span class="pt-c-wins">{!! $__hcell('wins', __('players.pt_sort_wins')) !!} · {!! $__hcell('winrate', '%') !!}</span>
                    <span class="pt-c-tour">{{ __('players.pt_col_tournaments') }}</span>
                    <span class="pt-c-last">{{ __('players.pt_col_last') }}</span>
                </div>
                @foreach($__rowsSec as $__i => $__r)
                @php
                    $__place = $__ranked ? $pairs->firstItem() + $__i : null;
                    $__loss = max(0, $__r['matches'] - $__r['wins']);
                    $__pct = (int) round($__r['winrate']);
                    $__val = match ($f['sort']) { 'wins' => (string) $__r['wins'], 'matches' => (string) $__r['matches'], default => $__pct . '%' };
                    $__small = match ($f['sort']) { 'wins' => $__pct . '%', 'matches' => $__pct . '%', default => trans('players.pt_games_n', ['n' => $__r['matches']]) };
                @endphp
                <div class="pr-row pt-row {{ $__r['mine'] ? 'is-mine' : '' }}" data-key="{{ $__r['key'] }}" data-m="{{ $__r['matches'] }}" data-w="{{ $__r['wins'] }}" role="button" tabindex="0">
                    <span class="pr-c-place">@if($__place === null)@elseif($__place <= 3)<span class="pr-medal pr-medal--{{ $__place }}">{{ $__place }}</span>@else{{ $__place }}@endif</span>
                    <span class="pr-c-ava pt-c-ava {{ count($__r['avatars']) > 1 ? 'pt-ava2' : '' }}">
                        @foreach($__r['avatars'] as $__a)@if($__a['url'])<img src="{{ $__a['url'] }}" alt="" loading="lazy" width="36" height="36">@else<span class="pr-ini">{{ $__a['ini'] }}</span>@endif @endforeach
                    </span>
                    <span class="pr-c-name"><a href="#" class="pt-name-link" data-roster="{{ $__r['key'] }}"><b>{{ $__r['title'] }}</b></a><small>@if($__r['city']){{ $__r['city'] }}@endif</small><em class="pt-sub">{{ $__r['sub'] }}</em></span>
                    <span class="pt-c-scheme">@if($__r['scheme'])<i class="pt-chip-s">{{ $__schemeLabel($__r['scheme']) }}</i>@else<span class="pt-dim">—</span>@endif</span>
                    <span class="pt-tabval"><b>{{ $__val }}</b><small>{{ $__small }}</small></span>
                    <span class="pt-c-games"><a href="#" class="pt-games-link" data-games="{{ $__r['key'] }}">{{ $__r['matches'] }}</a></span>
                    <span class="pt-c-wins">{{ $__r['wins'] }}–{{ $__loss }} · {{ $__pct }}%<i class="pr-w-bar"><b style="width:{{ $__pct }}%"></b></i></span>
                    <span class="pt-c-tour">{{ $__r['tournaments'] ?: '—' }}</span>
                    <span class="pt-c-last">{{ $__r['last'] ?: '—' }}</span>
                </div>
                @endforeach
            </div>
            @if($__ranked)<div class="pr-pages">{{ $pairs->links() }}</div>@endif
            @endif
            @endforeach
            @endif

            @if($best)
            @php $__b = $best['row']; $__bp = (int) round((float) $__b->winrate); @endphp
            <div class="pr-me">
                <span class="pr-me-you">{{ $__dir === 'classic' ? __('players.pt_you_best_team') : __('players.pt_you_best') }} · {{ $best['place'] }}</span>
                <span class="pr-me-name">{{ $__dir === 'classic' ? ($__b->team_name ?: '') : (trim($__b->p1_last . ' ' . mb_substr((string) $__b->p1_first, 0, 1)) . '. + ' . trim($__b->p2_last . ' ' . mb_substr((string) $__b->p2_first, 0, 1)) . '.') }}</span>
                <b class="pr-me-rating">{{ $__bp }}%</b>
            </div>
            @endif

            <div class="pr-links pr-links--page">
                <a href="{{ route('players.rating', ['direction' => $__dir]) }}">{{ __('players.rating_title') }}</a>
                <x-rating-info-button :label="true" :plain="true" class="pr-linkbtn" />
                <a href="{{ route('level_players') }}">{{ __('levelinfo.to_levels') }}</a>
            </div>
        </section>
    </div>
</form>

{{-- окна: «Совместные игры» и «Состав» (fancybox inline без панели fancybox, свой крестик; содержимое строит players-teams.js из #ptData) --}}
<div id="ptGamesModal" style="display:none; max-width: 52rem; width: 100%">
    <div class="pt-modal">
        <button type="button" class="pt-x" data-pt-close aria-label="{{ __('players.pr_close') }}"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        <div class="pt-mhead" id="ptGamesHead"></div>
        <div class="pt-tiles" id="ptGamesTiles"></div>
        <div class="pt-mlist" id="ptGamesList"></div>
        <div class="pt-more" id="ptGamesMore" hidden><button type="button" class="btn btn-outline">{{ __('players.pt_more') }}</button></div>
        <div class="pt-mfoot fgx-actions" id="ptGamesFoot"></div>
    </div>
</div>
<div id="ptRosterModal" style="display:none; max-width: 48rem; width: 100%">
    <div class="pt-modal">
        <button type="button" class="pt-x" data-pt-close aria-label="{{ __('players.pr_close') }}"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        <div class="pt-mhead" id="ptRosterHead"></div>
        <div class="pt-tiles" id="ptRosterTiles"></div>
        <div class="pt-mlist" id="ptRosterList"></div>
        <div class="pt-mfoot fgx-actions" id="ptRosterFoot"></div>
    </div>
</div>
@php
    $__pickData = ['city' => ['title' => __('players.pr_pick_city'), 'any' => __('players.pr_f_any_city'), 'val' => (int) ($f['city'] ?? 0), 'items' => $cities],
                   'school' => ['title' => __('players.pr_pick_school'), 'any' => __('players.pr_f_any_school'), 'val' => (int) ($f['school'] ?? 0), 'items' => $schools],
                   'i18n' => ['search' => __('players.pr_pick_search'), 'empty' => __('players.pr_pick_none')]];
    $__ptData = ['modals' => $modals, 'games' => $gamesData, 'dir' => $__dir, 'dirLabel' => $__dir === 'classic' ? __('players.pr_classic') : __('players.pr_beach'),
        'i18n' => ['place' => __('players.games_modal_place'), 'empty' => __('players.games_modal_empty'), 'playersN' => __('players.pt_players_n'),
            'captain' => __('players.team_captain'), 'teamPage' => __('players.pt_team_page'), 'unrated' => __('players.pt_unrated'), 'open' => __('players.games_modal_open'),
            'gamesTogether' => __('players.pt_tile_games'), 'matches' => __('players.pt_tile_matches'), 'winrate' => __('players.pt_tile_winrate'), 'avg' => __('players.pt_tile_avg'),
            'btnRoster' => __('players.pt_btn_roster'), 'btnGames' => __('players.pt_btn_games'), 'resChip' => __('players.pt_res_chip'), 'row' => __('players.pt_game_row')]];
@endphp
<script type="application/json" id="prPickData">@json($__pickData)</script>
<script type="application/json" id="ptData">@json($__ptData)</script>
</div>
</div>
<x-slot name="script">
    <script src="/assets/fas.js"></script>
    <script src="@asset_v('js/players-rating.js')" defer></script>
    <script src="@asset_v('js/players-teams.js')" defer></script>
</x-slot>
</x-voll-layout>
