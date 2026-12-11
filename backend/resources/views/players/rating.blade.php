<x-voll-layout body_class="rating-page">
<x-slot name="title">{{ __('players.rating_title') }}</x-slot>
<x-slot name="h1">{{ __('players.rating_title') }}</x-slot>
<x-slot name="t_description">OpenSkill — честный рейтинг с учётом опыта и силы соперников</x-slot>
<x-slot name="breadcrumbs">
    <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
        <span itemprop="name">{{ __('players.rating_title') }}</span>
        <meta itemprop="position" content="2">
    </li>
</x-slot>
<x-slot name="d_description">
    <div class="d-flex gap-1 mt-2 flex-wrap">
        <a href="{{ route('players.teams') }}" class="btn btn-secondary"><x-ico name="users" /> {{ __('players.teams_title') }}</a>
        <x-rating-info-button :label="true" :plain="true" class="btn btn-secondary" />
        <a href="{{ route('level_players') }}" class="btn btn-secondary"><x-ico name="medal" /> {{ __('levelinfo.to_levels') }}</a>
    </div>
</x-slot>

<x-slot name="style">
    <style>
        @media (min-width: 768px) {
            /* колонка «Игрок» — по содержимому: «Фамилия Имя» не переносится и не залезает на соседнюю колонку */
            .rating-player-cell { white-space: nowrap; width: 1%; }
            th.rating-player-cell { text-align: left; }
        }
    </style>
</x-slot>

@php $gamesHeads = []; @endphp
<div class="container">
<div class="ramka">

    {{-- Вкладки направления --}}
    <div class="filter-tabs mb-1">
        <a href="{{ route('players.rating', array_merge(request()->query(), ['direction'=>'beach'])) }}"
           class="filter-tab {{ $direction === 'beach' ? 'active' : '' }}">{!! ico_text(__('players.beach')) !!}</a>
        <a href="{{ route('players.rating', array_merge(request()->query(), ['direction'=>'classic'])) }}"
           class="filter-tab {{ $direction === 'classic' ? 'active' : '' }}">{!! ico_text(__('players.classic')) !!}</a>
    </div>
    @if(!$isSeasonMode)
    @php $schemes = $direction === 'beach' ? ['2×2', '3×3', '4×4'] : ['4×4', '4-2', '5-1', '5-1 ' . __('events.libero_word')]; @endphp
    <div class="scheme-pills mb-3" aria-label="{{ __('players.rating_schemes') }}">
        @foreach($schemes as $__sc)<span class="scheme-pill scheme-pill--{{ $direction }}">{{ $__sc }}</span>@endforeach
    </div>
    @else
    <div class="mb-3"></div>
    @endif

    {{-- Сезонный фильтр + поиск --}}
    <form method="GET" action="{{ route('players.rating') }}" class="d-flex gap-1 mb-3 flex-wrap">
        <input type="hidden" name="direction" value="{{ $direction }}">
        <select name="season_id" class="form-select f-14" style="max-width:200px" onchange="this.form.submit()">
            <option value="">Карьерный рейтинг</option>
            @foreach($seasons as $s)
                <option value="{{ $s->id }}" {{ $seasonId == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
            @endforeach
        </select>
        <input type="text" name="search" value="{{ $search }}" placeholder="{{ __('players.search_placeholder') }}"
               class="form-select f-14" style="max-width:200px">
        <input type="hidden" name="sort" value="{{ $sort }}">
        <button type="submit" class="btn btn-outline btn-small">{{ __('profile.rating_btn_apply') }}</button>
    </form>

    {{-- Сортировка --}}
    @php
        if (!function_exists('ratingSortUrl')) {
            function ratingSortUrl($field, $current, $currentDir, $params) {
                $d = ($field === $current && $currentDir === 'desc') ? 'asc' : 'desc';
                return url()->current() . '?' . http_build_query(array_merge($params, ['sort' => $field, 'dir' => $d]));
            }
        }
        $qp = request()->except(['sort','dir']);
    @endphp
    <div class="f-13 mb-05" style="opacity:.5">Сортировка:</div>
    <div class="filter-tabs mb-3">
        @foreach([
            'rating'   => __('players.player_rating'),
            'wins'     => __('players.wins'),
            'meetings' => __('players.meetings'),
            'games'    => __('players.games'),
        ] as $key => $label)
        <a href="{{ ratingSortUrl($key, $sort, $dir, $qp) }}"
           class="filter-tab {{ $sort === $key ? 'active' : '' }}">{{ $label }}@if($sort === $key) <x-ico :name="$dir === 'desc' ? 'arrow-down' : 'arrow-up'" size="1.3em" />@endif</a>
        @endforeach
    </div>

    {{-- Таблица --}}
    @php
        // основная таблица (с местами) + блок «Предварительный рейтинг» (1–4 учтённых матча, без мест и медалей)
        $__sections = [];
        if ($players->isNotEmpty()) { $__sections[] = ['rows' => $players, 'ranked' => true]; }
        if (!$isSeasonMode && ($prelim ?? null) && $prelim->isNotEmpty()) { $__sections[] = ['rows' => $prelim, 'ranked' => false]; }
    @endphp
    @if(empty($__sections) && !$isSeasonMode && !$search)
        {{-- пустое состояние вкладки: пока нет ни одного игрока с учтёнными матчами в этом направлении --}}
        <div class="rating-empty">
            <p class="rating-empty-text">{{ __('players.rating_empty_' . $direction) }}</p>
            <div class="d-flex gap-1 flex-wrap">
                <a href="{{ route('events.index', ['direction' => $direction, 'format' => 'tournament']) }}" class="btn btn-secondary">{{ __('players.rating_empty_cta_' . $direction) }}</a>
                <x-rating-info-button :label="true" :plain="true" class="btn btn-outline" />
            </div>
        </div>
    @elseif(empty($__sections))
        <div class="alert alert-info">{{ __('players.no_data') }}</div>
    @else
    @foreach($__sections as $__sec)
    @php $__rows = $__sec['rows']; $__ranked = $__sec['ranked']; @endphp
    @if(!$__ranked)
        <h3 class="mt-3 mb-1 rating-prelim-title">{{ __('players.rating_prelim_title', ['n' => (int) config('rating.preliminary_min_matches', 5)]) }}</h3>
        <p class="f-13 mb-2" style="opacity:.7">{{ __('players.rating_prelim_hint', ['n' => (int) config('rating.preliminary_min_matches', 5)]) }}
            <a href="{{ route('pages.rating_info') }}" class="blink b-600 js-open-level-info" data-target="rating-rules-modal">{{ __('levelinfo.how_link') }}</a></p>
    @endif
    <div class="table-scrollable">
        <table class="table f-14">
            <thead>
                <tr>
                    @if($__ranked)<th style="width:32px">{{ __('players.rank') }}</th>@endif
                    <th class="rating-player-cell">{{ __('players.player') }}</th>
                    @if($isSeasonMode)
                        <th>Дивизион</th>
                        <th class="text-center">Туры</th>
                    @endif
                    <th class="b-600 text-center">{{ __('players.player_rating') }}</th>
                    <th class="text-center">{{ __('players.games') }}</th>
                    <th class="text-center">{{ __('players.wins') }}</th>
                    <th class="hm text-center">WinRate</th>
                    <th class="hm text-center">{{ __('players.meetings') }}</th>
                    <th class="hm text-center">{{ __('players.oz_op') }}</th>
                </tr>
            </thead>
            <tbody>
            @foreach($__rows as $i => $stat)
                @php
                    $rank = $__rows->firstItem() + $i;
                    // публично — рейтинг игрока 1.00–7.00 (из игр), не CR и не Эло
                    $__rd = $isSeasonMode ? ($seasonDirection ?? 'classic') : $direction;
                    $__ru = $isSeasonMode ? ($stat->user ?? null) : null;
                    $cr = $isSeasonMode ? ($__ru?->{$__rd . '_rating'}) : $stat->player_rating;
                    $crProv = $isSeasonMode ? (bool) ($__ru?->{$__rd . '_rating_provisional'}) : (bool) $stat->player_provisional;
                    $uid   = $isSeasonMode ? $stat->user_id : $stat->user_id;
                    $fname = $isSeasonMode ? ($stat->user->first_name ?? '') : ($stat->first_name ?? '');
                    $lname = $isSeasonMode ? ($stat->user->last_name ?? '') : ($stat->last_name ?? '');
                    $matches = $isSeasonMode ? $stat->matches_played : $stat->total_matches;
                    $wins    = $isSeasonMode ? $stat->matches_won    : $stat->total_wins;
                    $wr      = $matches > 0 ? round($wins / $matches * 100, 1) : 0;
                    $pd      = $isSeasonMode
                        ? ($stat->points_scored ?? 0) - ($stat->points_conceded ?? 0)
                        : (($stat->total_points_scored ?? 0) - ($stat->total_points_conceded ?? 0));
                    $scored    = $isSeasonMode ? ($stat->points_scored ?? 0) : ($stat->total_points_scored ?? 0);
                    $conceded  = $isSeasonMode ? ($stat->points_conceded ?? 0) : ($stat->total_points_conceded ?? 0);
                    $ratio = $conceded > 0 ? round($scored / $conceded, 2) : 1.0;
                @endphp
                <tr>
                    @if($__ranked)
                    <td>
                        @if($rank <= 3)
                            <x-rank-medal :rank="$rank" size="3.2rem" />
                        @else
                            <span style="opacity:.5">{{ $rank }}</span>
                        @endif
                    </td>
                    @endif
                    <td class="rating-player-cell">
                        <a href="{{ route('users.show', $uid) }}" class="blink b-600">
                            {{ trim($lname . ' ' . $fname) ?: '#'.$uid }}
                        </a>
                    </td>
                    @if($isSeasonMode)
                        <td class="f-13" style="opacity:.7">{{ $stat->league?->name ?? '—' }}</td>
                        <td class="text-center">{{ $stat->rounds_played }}</td>
                    @endif
                    <td class="text-center">
                        @if($cr !== null)
                            <span class="rating-num-line f-16"><span class="b-700" style="color:#E7612F"><x-info-tip :text="$crProv ? __('players.rating_provisional_hint') : ''">@if($crProv)≈@endif{{ number_format((float) $cr, 2, '.', '') }}</x-info-tip></span>@if(!$isSeasonMode)<x-rating-delta :user-id="$uid" :dir="$direction" class="rdelta-below" />@endif</span>
                        @else
                            <span style="opacity:.3">—</span>
                        @endif
                    </td>
                    @php $gamesHeads[(int) $uid] = [[trim($lname . ' ' . $fname) ?: '#'.$uid, ($ratingUsers[$uid] ?? null)?->profile_photo_url]]; @endphp
                    <td class="text-center"><a href="javascript:void(0)" class="blink b-600 games-link" data-key="{{ (int) $uid }}" data-title="{{ trim($lname . ' ' . $fname) ?: '#'.$uid }}" data-count="{{ (int) $matches }}">{{ $matches }}</a></td>
                    <td class="cs b-600 text-center">{{ $wins }}</td>
                    <td class="hm f-13 text-center">{{ $wr }}%</td>
                    <td class="hm f-13 text-center" style="opacity:.7">{{ $isSeasonMode ? '—' : ($stat->unique_opponents ?? 0) }}</td>
                    <td class="hm f-13 text-center {{ $ratio >= 1.0 ? 'cs' : 'red' }}">{{ number_format($ratio, 2) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $__rows->links() }}
    @endforeach
    @endif

</div>
</div>
@include('players._games_modal')
<x-slot name="script">
    <script src="/assets/fas.js"></script>
    @include('players._games_script')
</x-slot>
</x-voll-layout>
