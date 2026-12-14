{{-- resources/views/games/manage.blade.php — страница организатора «Игра со статистикой» --}}
<x-voll-layout body_class="friendly-game-page">

    <x-slot name="title">{{ __('games.manage_title') }} — {{ $event->title }}</x-slot>
    <x-slot name="h1">📊 {{ __('games.manage_title') }}</x-slot>
    <x-slot name="h2">{{ $event->title }}</x-slot>
    <x-slot name="t_description">{{ __('games.manage_h2') }}</x-slot>

    <x-slot name="breadcrumbs">
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <a href="{{ route('events.show', $event) }}?occurrence={{ $occurrence->id }}" itemprop="item"><span itemprop="name">{{ __('games.breadcrumb_event') }}</span></a>
            <meta itemprop="position" content="2">
        </li>
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <span itemprop="name">{{ __('games.manage_title') }}</span>
            <meta itemprop="position" content="3">
        </li>
    </x-slot>

    <x-slot name="style">
        @include('games._styles')
        <style>
            .gm-row { display:flex; align-items:center; justify-content:space-between; gap:1rem; padding:.7rem 0; border-bottom:1px solid rgba(0,0,0,.06); }
            body.dark .gm-row { border-bottom-color: rgba(255,255,255,.08); }
            .gm-row .gm-who { display:flex; align-items:center; gap:.9rem; min-width:0; }
            .gm-row img { width:3.4rem; height:3.4rem; border-radius:50%; object-fit:cover; flex-shrink:0; }
            .gm-seg { display:inline-flex; flex-shrink:0; }
            .gm-seg label { cursor:pointer; margin:0; }
            .gm-seg input { display:none; }
            .gm-seg span { display:block; padding:.5rem 1.3rem; border:1px solid rgba(0,0,0,.18); font-weight:600; font-size:1.4rem; }
            body.dark .gm-seg span { border-color: rgba(255,255,255,.25); }
            .gm-seg label:first-child span { border-radius:.8rem 0 0 .8rem; }
            .gm-seg label:last-child span { border-radius:0 .8rem .8rem 0; }
            .gm-seg input:checked + span { background:#2967BA; color:#fff; border-color:#2967BA; }
            .gm-seg label.gm-away input:checked + span { background:#E7612F; border-color:#E7612F; }
            .gm-seg label.gm-none input:checked + span { background:rgba(120,120,128,.25); color:inherit; border-color:rgba(120,120,128,.35); }
            .gm-actions { display:flex; flex-wrap:wrap; gap:.8rem; }
            .gm-lvl { font-size:1.2rem; opacity:.6; }
            .gm-page .form-select-wrapper { min-height:0; }
            .gm-page .form-select-custom { height:4.2rem; box-sizing:border-box; padding:0 1.4rem; font-size:1.5rem; line-height:3.8rem; }
            @media (hover:none) and (pointer:coarse) { .gm-page .form select { height:4.2rem; box-sizing:border-box; font-size:1.5rem; } }
            .gm-page .btn { height:4.2rem; box-sizing:border-box; padding:0 2rem; font-size:1.5rem; line-height:1; }
            .gm-cl-step { display:flex; align-items:center; gap:1.2rem; padding:1rem 0; border-bottom:1px solid rgba(128,128,128,.2); flex-wrap:nowrap; }
            .gm-cl-step:last-of-type { border-bottom:0; }
            .gm-cl-mark { flex:0 0 2.8rem; height:2.8rem; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:700; background:rgba(128,128,128,.25); }
            .gm-cl-step.done .gm-cl-mark { background:#2e7d32; color:#fff; }
            .gm-cl-body { flex:1 1 0; min-width:0; font-size:1.5rem; }
            .gm-cl-note { font-size:1.3rem; opacity:.7; margin-top:.2rem; }
            .gm-cl-opt { font-weight:400; font-size:1.3rem; opacity:.6; }
            .gm-cl-actions { display:flex; flex-direction:column; gap:.5rem; flex:0 0 auto; align-items:stretch; }
            .gm-page .gm-cl-actions .btn { height:auto; min-height:0; padding:.6rem 1rem; font-size:1.1rem; line-height:1.1; white-space:nowrap; text-align:center; }
            .gm-cl-ready { font-weight:700; font-size:1.7rem; color:#2e7d32; cursor:pointer; }
            .gm-color-row { display:flex; gap:1.5rem; flex-wrap:wrap; align-items:center; }
        </style>
    </x-slot>

    <div class="container gm-page">

        @if(session('success'))<div class="alert alert-success mb-2">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="alert alert-danger mb-2">{{ session('error') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger mb-2">{{ $errors->first() }}</div>@endif

        {{-- Чек-лист: свёрнут, когда обязательные шаги выполнены --}}
        @if(\App\Services\MatchPlayedService::matchesOf((int) $event->id, (int) $occurrence->id)->isNotEmpty())
        <div class="ramka">
            <a href="{{ route('tournament.played', ['event' => $event->id, 'occurrence' => $occurrence->id]) }}" class="btn btn-secondary">{{ __('tournaments.played_btn') }}</a>
        </div>
        @endif

        <div class="ramka" id="gm-checklist">
            @if($checklist['ready'])
            <details>
                <summary class="gm-cl-ready">✓ {{ __('games.cl_ready') }}</summary>
                @include('games._checklist')
            </details>
            @else
            <h2 class="-mt-05">{{ __('games.cl_h') }}</h2>
            @include('games._checklist')
            @endif
        </div>

        {{-- Тур + ссылки --}}
        <div class="ramka">
            <div class="d-flex between fvc" style="flex-wrap:wrap;gap:1rem">
                <div>
                    <div class="b-600 f-16">{{ $occurrence->starts_at?->copy()->timezone($occurrence->timezone ?? 'UTC')->format('d.m.Y H:i') }}</div>
                    @if($event->stats_rated)<div class="f-13 mt-05" style="opacity:.7">{{ __('games.rated_note') }}</div>@endif
                </div>
                <div class="gm-actions">
                    @if($occurrences->count() > 1)
                    <form method="GET" action="{{ route('game.manage', $event) }}" class="form">
                        <select name="occurrence" onchange="this.form.submit()">
                            @foreach($occurrences as $o)
                            <option value="{{ $o->id }}" @selected($o->id === $occurrence->id)>{{ $o->starts_at?->copy()->timezone($o->timezone ?? 'UTC')->format('d.m.Y H:i') }}</option>
                            @endforeach
                        </select>
                    </form>
                    @endif
                    <a class="btn btn-outline" href="{{ route('game.results', $event) }}?occurrence={{ $occurrence->id }}">{{ __('games.btn_results') }}</a>
                    <span class="d-inline-flex" style="flex-direction:column;align-items:flex-start;gap:.2rem">
                        <a class="btn btn-outline" href="{{ route('broadcast.setup', $event) }}?occurrence_id={{ $occurrence->id }}">📡 {{ __('stream.btn_setup') }} <x-beta-badge /></a>
                        @unless(\App\Services\Broadcast\StreamChecklist::hasMatches($event, $occurrence->id))<span class="bc-hint f-13" style="opacity:.7">{{ __('stream.cl_create_match_first') }}</span>@endunless
                    </span>
                    <a class="btn btn-outline" href="{{ route('events.registrations.index', $event) }}?occurrence={{ $occurrence->id }}">{{ __('games.roster_add_link') }}</a>
                </div>
            </div>
        </div>

        {{-- Команда из ботов --}}
        <div class="ramka">
            <h2 class="-mt-05">🤖 {{ __('games.bot_team_add') }}</h2>
            <div class="f-14 mb-1" style="opacity:.65">{{ __('games.bot_team_hint') }}</div>
            <form method="POST" action="{{ route('game.bot-team.add', $event) }}" class="form gm-color-row">
                @csrf
                <input type="hidden" name="occurrence_id" value="{{ $occurrence->id }}">
                <input type="text" name="team_name" maxlength="60" value="{{ old('team_name') }}" placeholder="{{ __('games.bot_team_name_ph') }}" style="max-width:32rem">
                <button type="submit" class="btn btn-outline">{{ __('games.bot_team_btn') }}</button>
            </form>
        </div>

        {{-- Новый матч: формат + составы --}}
        <div class="ramka" id="gm-new">
            <h2 class="-mt-05">{{ __('games.new_match_title') }}</h2>

            <form method="POST" action="{{ route('game.config.update', $event) }}" id="gm-cfg" class="form gm-color-row gm-cfg-form mb-2" style="align-items:flex-start"> 
                @csrf
                <input type="hidden" name="occurrence_id" value="{{ $occurrence->id }}">
                <div class="w-100 b-600">{{ __('games.format_title') }}</div>
                <div class="w-100 f-14" style="opacity:.65;margin-top:-.8rem">{{ __('games.format_hint') }}</div>
                <div style="min-width:18rem">
                    <div class="f-14 mb-05">&nbsp;</div>
                    <select name="match_format">
                        @foreach(['bo1' => __('games.format_bo1'), 'bo3' => __('games.format_bo3'), 'bo5' => __('games.format_bo5')] as $k => $label)
                        <option value="{{ $k }}" @selected(($config['match_format'] ?? 'bo1') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <div class="f-14 mb-05">{{ __('games.set_points') }}</div>
                    @php $cur = (int)($config['set_points'] ?? 25); $opts = range(5, 50); @endphp
                    <select name="set_points">
                        @foreach($opts as $n)
                        <option value="{{ $n }}" @selected($cur === $n)>{{ $n }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <div class="f-14 mb-05">{{ __('games.deciding_points') }}</div>
                    @php $cur = (int)($config['deciding_set_points'] ?? 15); $opts = range(5, 50); @endphp
                    <select name="deciding_set_points">
                        @foreach($opts as $n)
                        <option value="{{ $n }}" @selected($cur === $n)>{{ $n }}</option>
                        @endforeach
                    </select>
                </div>
                @if($event->direction === 'beach')
                <div class="w-100">
                    <input type="hidden" name="tech_timeout" value="0">
<label class="checkbox-item">
                        <input type="checkbox" name="tech_timeout" value="1" @checked(!empty($config['tech_timeout']))>
                        <div class="custom-checkbox"></div>
                        <span>{{ __('games.tech_timeout') }}</span>
                    </label>
                    <div class="f-13" style="opacity:.65">{{ __('games.tech_timeout_hint') }}</div>
                </div>
                @endif
                <div>
                    <div class="f-14 mb-05">&nbsp;</div>
                    <button class="btn btn-outline btn-small" type="submit">{{ __('games.save') }}</button>
                </div>
            </form>

            <hr class="mb-2">
            <div class="b-600">{{ __('games.new_match_title') }}</div>
            <div class="f-14 mb-2" style="opacity:.65">{{ __('games.new_match_hint') }}</div>

            @if($roster->isEmpty() && $eventTeams->isEmpty())
                <div class="f-15" style="opacity:.75">{{ __('games.roster_empty') }}</div>
            @else
            <form method="POST" action="{{ route('game.matches.store', $event) }}" id="gm-form" class="form">
                @csrf
                <input type="hidden" name="occurrence_id" value="{{ $occurrence->id }}">
                {{-- Формат из формы выше едет вместе с матчем (синхронизируется скриптом) --}}
                <input type="hidden" name="match_format" id="gm-fmt-format" value="{{ $config['match_format'] ?? 'bo1' }}">
                <input type="hidden" name="set_points" id="gm-fmt-set" value="{{ (int) ($config['set_points'] ?? 25) }}">
                <input type="hidden" name="deciding_set_points" id="gm-fmt-dec" value="{{ (int) ($config['deciding_set_points'] ?? 15) }}">
                <input type="hidden" name="tech_timeout" id="gm-fmt-tt" value="{{ !empty($config['tech_timeout']) ? 1 : 0 }}">

                @unless($autoPair)
                <div class="gm-actions mb-2">
                    <button type="button" class="btn btn-outline btn-small" id="gm-split-level">⚖️ {{ __('games.split_level') }}</button>
                    <button type="button" class="btn btn-outline btn-small" id="gm-split-random">🎲 {{ __('games.split_random') }}</button>
                    <button type="button" class="btn btn-outline btn-small" id="gm-reset">{{ __('games.reset') }}</button>
                </div>
                @endunless

                <div class="gm-color-row mb-2">
                    <div class="gm-color-field">{{ $event->direction === 'beach' ? __('games.pair_a') : __('games.team_a') }}:
                        <select name="home_color">@foreach($colors as $k => $label)<option value="{{ $k }}" @selected(old('home_color', $draft['home_color'] ?? 'red') === $k)>{{ $label }}</option>@endforeach</select>
                    </div>
                    <div class="gm-color-field">{{ $event->direction === 'beach' ? __('games.pair_b') : __('games.team_b') }}:
                        <select name="away_color">@foreach($colors as $k => $label)<option value="{{ $k }}" @selected(old('away_color', $draft['away_color'] ?? 'blue') === $k)>{{ $label }}</option>@endforeach</select>
                    </div>
                    @unless($autoPair)
                    <span class="f-14" style="align-self:center">
                        {{ $event->direction === 'beach' ? __('games.pair_a') : __('games.count_home') }}: <b id="gm-cnt-home">0</b> · {{ $event->direction === 'beach' ? __('games.pair_b') : __('games.count_away') }}: <b id="gm-cnt-away">0</b>
                    </span>
                    @if($event->registersByBeachRoles())
                    <span class="f-13" id="gm-roles-warn" style="display:none;align-self:center;color:#dc2626">⚠ {{ __('games.roles_pair_warn') }}</span>
                    @endif
                    @endunless
                </div>

                @if($autoPair)
                @php
                    $pairA = $eventTeams->values()[0]; $pairB = $eventTeams->values()[1];
                    // кто «Команда 1»: из черновика/old, иначе первая в списке
                    $homeId = (int) old('auto_home_team', ($draft['team_side'][$pairB->id] ?? '') === 'home' ? $pairB->id : $pairA->id);
                    if ($homeId !== (int) $pairB->id) { $homeId = (int) $pairA->id; }
                @endphp
                <div class="mb-2" id="gm-auto-pair">
                    <div class="b-600">{{ __('games.auto_pair_title') }}</div>
                    <input type="hidden" name="team_side[{{ $pairA->id }}]" id="gm-auto-side-{{ $pairA->id }}" value="{{ $homeId === (int) $pairA->id ? 'home' : 'away' }}">
                    <input type="hidden" name="team_side[{{ $pairB->id }}]" id="gm-auto-side-{{ $pairB->id }}" value="{{ $homeId === (int) $pairB->id ? 'home' : 'away' }}">
                    <div class="gm-color-row mt-05">
                        <div class="gm-color-field">{{ __('games.auto_pair_first') }}:
                            <select name="auto_home_team" id="gm-auto-home">
                                <option value="{{ $pairA->id }}" @selected($homeId === (int) $pairA->id)>{{ $pairA->name }}</option>
                                <option value="{{ $pairB->id }}" @selected($homeId === (int) $pairB->id)>{{ $pairB->name }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="f-15 mt-05" id="gm-auto-line"></div>
                    <div class="f-13" style="opacity:.65">{{ __('games.auto_pair_hint') }}</div>
                </div>
                <script>
                (function () {
                    var sel = document.getElementById('gm-auto-home'); if (!sel) return;
                    var ids = [{{ (int) $pairA->id }}, {{ (int) $pairB->id }}];
                    var names = {!! json_encode([(int) $pairA->id => $pairA->name, (int) $pairB->id => $pairB->name], JSON_UNESCAPED_UNICODE) !!};
                    var lbl = {!! json_encode([__('games.auto_pair_n1'), __('games.auto_pair_n2')], JSON_UNESCAPED_UNICODE) !!};
                    function apply() {
                        var home = parseInt(sel.value, 10), away = ids[0] === home ? ids[1] : ids[0];
                        document.getElementById('gm-auto-side-' + home).value = 'home';
                        document.getElementById('gm-auto-side-' + away).value = 'away';
                        document.getElementById('gm-auto-line').textContent = lbl[0] + ': ' + names[home] + ' — ' + lbl[1] + ': ' + names[away];
                    }
                    sel.addEventListener('change', apply); apply();
                })();
                </script>
                @elseif($eventTeams->isNotEmpty())
                <div class="mb-2">
                    <div class="b-600">{{ __('games.event_teams_title') }}</div>
                    <div class="f-14 mb-1" style="opacity:.65">{{ __('games.event_teams_hint') }}</div>
                    @foreach($eventTeams as $t)
                    @php $chosenT = old("team_side.{$t->id}", $draft['team_side'][$t->id] ?? ''); @endphp
                    <div class="gm-row">
                        <div class="gm-who">
                            <div style="min-width:0">
                                <div class="b-600"><a class="blink" href="{{ route('tournamentTeams.show', [$event, $t]) }}">{{ $t->name }}</a></div>
                                <div class="gm-lvl">
                                    {{ __('games.event_team_players', ['n' => $t->members->count()]) }}
                                    @if(!$t->is_complete)
                                        · ⚠️ {{ __('games.event_team_incomplete') }}
                                        · <a class="blink" href="{{ route('tournamentTeams.show', [$event, $t]) }}">{{ __('games.event_team_complete_link') }} →</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <span class="gm-seg">
                            <label class="gm-none"><input type="radio" name="team_side[{{ $t->id }}]" value="" @checked($chosenT === '')><span>—</span></label>
                            <label class="gm-home"><input type="radio" name="team_side[{{ $t->id }}]" value="home" @checked($chosenT === 'home')><span>1</span></label>
                            <label class="gm-away"><input type="radio" name="team_side[{{ $t->id }}]" value="away" @checked($chosenT === 'away')><span>2</span></label>
                        </span>
                    </div>
                    @endforeach
                </div>
                @endif

                @unless($autoPair)
                <div id="gm-roster">
                    @foreach($roster as $u)
                    @php
                        $lvl   = $event->direction === 'beach' ? $u->beach_level : $u->classic_level;
                        $chosen = old("side.{$u->id}", in_array($u->id, $prefill['home']) ? 'home' : (in_array($u->id, $prefill['away']) ? 'away' : ''));
                    @endphp
                    <div class="gm-row" data-level="{{ (int) $lvl }}" data-pos="{{ $positions[$u->id] ?? '' }}">
                        <div class="gm-who">
                            <img src="{{ $u->profile_photo_url }}" alt="">
                            <div style="min-width:0">
                                <div class="b-600">{{ trim(($u->last_name ?? '') . ' ' . ($u->first_name ?? '')) ?: $u->name }}</div>
                                @php
                                    $pos = $positions[$u->id] ?? null;
                                    $posText = ($pos && !($event->direction === 'beach' && $pos === 'player'))
                                        ? __('events.positions.' . ($pos === 'middle' ? 'middle_full' : $pos)) : null;
                                @endphp
                                <div class="gm-lvl">
                                    @if($posText){{ $posText }}@endif
                                    @if($posText && $lvl) · @endif
                                    @if($lvl){{ __('games.level_short') }} {{ $lvl }}@endif
                                </div>
                            </div>
                        </div>
                        <span class="gm-seg">
                            <label class="gm-none"><input type="radio" name="side[{{ $u->id }}]" value="" @checked($chosen === '')><span>—</span></label>
                            <label class="gm-home"><input type="radio" name="side[{{ $u->id }}]" value="home" @checked($chosen === 'home')><span>1</span></label>
                            <label class="gm-away"><input type="radio" name="side[{{ $u->id }}]" value="away" @checked($chosen === 'away')><span>2</span></label>
                        </span>
                    </div>
                    @endforeach
                </div>
                @endunless

                @php $fmtText = app(\App\Services\FriendlyGameService::class)->formatSentence($config ?? []); @endphp
                <div class="f-14 mt-2" style="opacity:.85">{{ __('games.new_match_format') }}: <b id="gm-fmt-text">{{ $fmtText }}</b>
                    <span id="gm-fmt-saved" style="opacity:0;transition:opacity .3s;color:#16a34a">✓ {{ __('games.format_autosaved') }}</span></div>
                <button type="submit" class="btn mt-2">▶ {{ __('games.create_match') }}</button>
            </form>
            @endif
        </div>

        {{-- Матчи --}}
        <div class="ramka">
            <h2 class="-mt-05">{{ __('games.matches_title') }}</h2>
            @forelse($matches as $m)
            @php
                $statusLabel = match($m->status) { 'completed' => __('games.status_completed'), 'live' => __('games.status_live'), default => __('games.status_scheduled') };
                $setsText = $m->status === 'completed'
                    ? collect($m->score_home ?? [])->map(fn($h, $i) => $h . ':' . ($m->score_away[$i] ?? 0))->implode('  ')
                    : '';
            @endphp
            <div class="card mb-2">
                <div class="d-flex between fvc mb-1" style="flex-wrap:wrap;gap:.8rem">
                    <div class="b-700 f-16">{{ __('games.match_n', ['n' => $m->match_number]) }}</div>
                    <span class="badge badge-sm {{ $m->status === 'completed' ? 'status-finished' : ($m->status === 'live' ? 'status-live' : 'status-open') }}">{{ $statusLabel }}</span>
                </div>
                <div class="row">
                    @foreach([[$m->teamHome, $m->sets_home], [$m->teamAway, $m->sets_away]] as [$team, $sets])
                    <div class="col-md-5 mb-1">
                        @if($team)
                        <span class="gm-team-tag gm-c-{{ $team->meta['color'] ?? 'white' }}">{{ $team->name }}</span>
                        <div class="f-14 mt-05" style="opacity:.8">
                            {{ $team->members->map(fn($x) => trim(($x->user->last_name ?? '') . ' ' . mb_substr($x->user->first_name ?? '', 0, 1)) . ($x->user?->first_name ? '.' : ''))->implode(', ') }}
                        </div>
                        @endif
                    </div>
                    @if($loop->first)
                    <div class="col-md-2 mb-1" style="text-align:center">
                        @if($m->status === 'completed')
                        <div class="gm-match-score">{{ $m->sets_home }} : {{ $m->sets_away }}</div>
                        <div class="f-12" style="opacity:.6">{{ $setsText }}</div>
                        @else
                        <div class="gm-match-score" style="opacity:.3">—</div>
                        @endif
                    </div>
                    @endif
                    @endforeach
                </div>
                @if($m->status !== 'completed')
                <div class="f-12 mt-1" style="opacity:.6">{{ __('games.rally_hint') }}</div>
                @endif
                <div class="gm-actions mt-1">
                    @if($m->status !== 'completed')
                    <a class="btn btn-small" href="{{ route('tournament.matches.score.form', $m) }}">{{ __('games.btn_score') }}</a>
                    <a class="btn btn-small btn-outline" href="{{ route('tournament.matches.rally.form', $m) }}">📊 {{ __('games.btn_rally') }}</a>
                    @else
                    <a class="btn btn-small btn-outline" href="{{ route('tournament.matches.player_stats.form', $m) }}">📊 {{ __('games.btn_stats') }}</a>
                    @endif
                    <a class="btn btn-small btn-outline" href="{{ route('game.manage', $event) }}?occurrence={{ $occurrence->id }}&from={{ $m->id }}#gm-form">🔁 {{ __('games.btn_rematch') }}</a>
                    <form method="POST" action="{{ route('game.matches.destroy', $m) }}" style="display:inline">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-small btn-danger btn-alert"
                            data-title="{{ __('games.delete_title') }}" data-text="{{ __('games.delete_text') }}" data-icon="warning"
                            data-confirm-text="{{ __('games.delete_yes') }}" data-cancel-text="{{ __('games.cancel') }}">🗑 {{ __('games.btn_delete') }}</button>
                    </form>
                </div>
            </div>
            @empty
            <div class="f-14" style="opacity:.6">{{ __('games.matches_empty') }}</div>
            @endforelse
        </div>

        {{-- Итоги вечера --}}
        <div class="ramka">
            <h2 class="-mt-05">{{ __('games.board_title') }}</h2>
            @include('games._board', ['board' => $board])
        </div>

    </div>

    <x-slot name="script">
    @php $fmtJs = ['one' => __('games.format_words_one'), 'multi' => __('games.format_words_multi')]; @endphp
    <script>
    // Формат матча: смена в форме «Формат» сразу копируется в форму создания матча и автосохраняется на сервере.
    (function () {
        var form = document.querySelector('.gm-cfg-form'), create = document.getElementById('gm-form');
        if (!form || !create) return;
        var T = {!! json_encode($fmtJs) !!};
        var selF = form.querySelector('[name=match_format]'), selS = form.querySelector('[name=set_points]'), selD = form.querySelector('[name=deciding_set_points]');
        var hF = document.getElementById('gm-fmt-format'), hS = document.getElementById('gm-fmt-set'), hD = document.getElementById('gm-fmt-dec');
        var selT = form.querySelector('input[type=checkbox][name=tech_timeout]'), hT = document.getElementById('gm-fmt-tt');
        var txt = document.getElementById('gm-fmt-text'), mark = document.getElementById('gm-fmt-saved'), tmr = null;
        function sentence() {
            if (selF.value === 'bo1') return T.one.replace(':pts', selS.value);
            return T.multi.replace(':wins', selF.value === 'bo5' ? 3 : 2).replace(':pts', selS.value).replace(':dec', selD.value);
        }
        function sync() { hF.value = selF.value; hS.value = selS.value; hD.value = selD.value; if (hT && selT) hT.value = selT.checked ? 1 : 0; if (txt) txt.textContent = sentence(); }
        function save() {
            sync();
            clearTimeout(tmr);
            tmr = setTimeout(function () {
                fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (j) { if (j && mark) { if (txt && j.text) txt.textContent = j.text; mark.style.opacity = 1; setTimeout(function () { mark.style.opacity = 0; }, 1800); } })
                    .catch(function () {});
            }, 400);
        }
        [selF, selS, selD, selT].forEach(function (s) { if (s) s.addEventListener('change', save); });
        sync();
    })();
    </script>
    <script>
    (function () {
        var roster = document.getElementById('gm-roster');
        if (!roster) return;
        var rows = Array.prototype.slice.call(roster.querySelectorAll('.gm-row'));

        function setSide(row, side) {
            var r = row.querySelector('input[type=radio][value="' + side + '"]');
            if (r) r.checked = true;
        }
        function sideOf(row) {
            var c = row.querySelector('input[type=radio]:checked');
            return c ? c.value : '';
        }
        function recount() {
            var h = 0, a = 0;
            rows.forEach(function (r) { var s = sideOf(r); if (s === 'home') h++; else if (s === 'away') a++; });
            document.getElementById('gm-cnt-home').textContent = h;
            document.getElementById('gm-cnt-away').textContent = a;
            var warn = document.getElementById('gm-roles-warn');
            if (warn) {
                // «Бл + Защ»: в паре не должно быть двух одинаковых амплуа (подсказка, не блокировка)
                var bad = ['home', 'away'].some(function (side) {
                    var pos = rows.filter(function (r) { return sideOf(r) === side; }).map(function (r) { return r.dataset.pos; });
                    return pos.filter(function (x) { return x === 'blocker'; }).length > 1 || pos.filter(function (x) { return x === 'defender'; }).length > 1;
                });
                warn.style.display = bad ? '' : 'none';
            }
        }
        function shuffle(arr) { for (var i = arr.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)); var t = arr[i]; arr[i] = arr[j]; arr[j] = t; } return arr; }
        // Делим тех, кто уже отмечен; если никого не отметили — всех записанных
        function pool() {
            var chosen = rows.filter(function (r) { return sideOf(r) !== ''; });
            return chosen.length ? chosen : rows.slice();
        }
        // Пляжка «По амплуа»: делим отдельно Блокирующих и Защитников, чтобы в каждой паре был Бл + Защ
        function hasRoles(p) {
            return p.some(function (r) { return r.dataset.pos === 'blocker'; }) && p.some(function (r) { return r.dataset.pos === 'defender'; });
        }
        function splitByRoles(p, byLevel) {
            // Каждого игрока кладём в ту сторону, где меньше игроков с его амплуа; затем — где меньше игроков всего;
            // затем (по уровню) — где ниже сумма уровней, иначе случайно. Так пары получаются Бл + Защ, а размеры равны
            var cnt = { home: { all: 0, lvl: 0 }, away: { all: 0, lvl: 0 } };
            function put(r, side) { setSide(r, side); var role = r.dataset.pos || '-'; cnt[side][role] = (cnt[side][role] || 0) + 1; cnt[side].all++; cnt[side].lvl += parseInt(r.dataset.level) || 0; }
            var order = [];
            ['blocker', 'defender'].forEach(function (role) {
                var g = p.filter(function (r) { return r.dataset.pos === role; });
                if (byLevel) g.sort(function (a, b) { return (parseInt(b.dataset.level) || 0) - (parseInt(a.dataset.level) || 0); });
                order = order.concat(g);
            });
            order = order.concat(p.filter(function (r) { return r.dataset.pos !== 'blocker' && r.dataset.pos !== 'defender'; }));
            order.forEach(function (r) {
                var role = r.dataset.pos || '-', h = cnt.home, a = cnt.away, side;
                if ((h[role] || 0) !== (a[role] || 0)) side = (h[role] || 0) < (a[role] || 0) ? 'home' : 'away';
                else if (h.all !== a.all) side = h.all < a.all ? 'home' : 'away';
                else if (byLevel && h.lvl !== a.lvl) side = h.lvl < a.lvl ? 'home' : 'away';
                else side = Math.random() < 0.5 ? 'home' : 'away';
                put(r, side);
            });
        }
        document.getElementById('gm-split-random').addEventListener('click', function () {
            var p = shuffle(pool());
            if (hasRoles(p)) { splitByRoles(p, false); recount(); return; }
            p.forEach(function (r, i) { setSide(r, i % 2 === 0 ? 'home' : 'away'); });
            recount();
        });
        document.getElementById('gm-split-level').addEventListener('click', function () {
            // по убыванию уровня (равные — случайно), «змейкой» 1-2-2-1-1-2…, чтобы составы были равны по силе
            var p = shuffle(pool());
            if (hasRoles(p)) { splitByRoles(p, true); recount(); return; }
            p.sort(function (a, b) { return (parseInt(b.dataset.level) || 0) - (parseInt(a.dataset.level) || 0); });
            p.forEach(function (r, i) { var k = i % 4; setSide(r, (k === 0 || k === 3) ? 'home' : 'away'); });
            recount();
        });
        document.getElementById('gm-reset').addEventListener('click', function () {
            rows.forEach(function (r) { setSide(r, ''); });
            recount();
        });
        // Автосохранение разделения на команды/пары (черновик на сервере): после перезагрузки страницы выбор на месте
        var draftTmr = null, draftUrl = {!! json_encode(route('game.draft.save', $event)) !!};
        function saveDraft() {
            clearTimeout(draftTmr);
            draftTmr = setTimeout(function () {
                var f = document.getElementById('gm-form'); if (!f) return;
                var fd = new FormData();
                fd.append('occurrence_id', f.querySelector('[name=occurrence_id]').value);
                fd.append('_token', f.querySelector('[name=_token]').value);
                f.querySelectorAll('input[type=radio]:checked').forEach(function (r) { if (r.name.indexOf('side[') === 0 || r.name.indexOf('team_side[') === 0) fd.append(r.name, r.value); });
                ['home_color', 'away_color'].forEach(function (n) { var s = f.querySelector('[name=' + n + ']'); if (s) fd.append(n, s.value); });
                fetch(draftUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).catch(function () {});
            }, 500);
        }
        roster.addEventListener('change', function () { recount(); saveDraft(); });
        ['gm-split-random', 'gm-split-level', 'gm-reset'].forEach(function (id) { document.getElementById(id).addEventListener('click', saveDraft); });
        var gmForm = document.getElementById('gm-form');
        if (gmForm) gmForm.addEventListener('change', function (e) { if (e.target.name && (e.target.name.indexOf('team_side[') === 0 || e.target.name.indexOf('_color') > 0)) saveDraft(); });
        recount();
    })();
    </script>
    </x-slot>

</x-voll-layout>
