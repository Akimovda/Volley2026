<x-voll-layout body_class="tournament-public-page">
	<x-slot name="title">{{ $event->title }} — {{ __('tournaments.pub_title') }}</x-slot>
	<x-slot name="description">{{ $event->title }} — {{ __('tournaments.pub_description') }}</x-slot>
	<x-slot name="canonical">{{ route('tournament.public.show', $event) }}</x-slot>
	<x-slot name="h1">{{ $event->title }}</x-slot>

	@php
		$ogImage = null;
		if (!empty($event->event_photos) && count($event->event_photos) > 0) {
			$ogFirstPhoto = \Spatie\MediaLibrary\MediaCollections\Models\Media::find($event->event_photos[0]);
			if ($ogFirstPhoto) {
				$ogImage = $ogFirstPhoto->getUrl('event_thumb');
			}
		}
		if (!$ogImage) {
			$ogImage = asset('img/' . ($event->direction === 'beach' ? 'beach.webp' : 'classic.webp'));
		}
	@endphp
	<x-slot name="og_image">{{ $ogImage }}</x-slot>
	
	{{-- Активный тур --}}
	@if($selectedOccurrence)
	@php
	$occDate = \Carbon\Carbon::parse($selectedOccurrence->starts_at)->setTimezone($event->timezone ?? 'Europe/Moscow');
	$tourNumber = $occurrences->search(fn($occ) => $occ->id === $selectedOccurrence->id) + 1;
	@endphp
	<x-slot name="h2">
		@if($currentSeason){{ $currentSeason->name }} · @endif Тур {{ $tourNumber }} ({{ $occDate->format('d.m.Y') }})
	</x-slot>
	@endif
	
	<x-slot name="breadcrumbs">
		<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
			<a href="{{ route('events.index') }}" itemprop="item"><span itemprop="name">{{ __('events.index_title') }}</span></a>
			<meta itemprop="position" content="2">
		</li>
		<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
			<a href="{{ route('events.show', $event) }}" itemprop="item"><span itemprop="name">{{ $event->title }}</span></a>
			<meta itemprop="position" content="3">
		</li>
		<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
			<span itemprop="name">{{ __('tournaments.pub_title') }}</span>
			<meta itemprop="position" content="4">
		</li>
	</x-slot>
	
	<x-slot name="t_description">
		{{-- Мета --}}
		<div class="d-flex gap-1">
			<span class="p-1 pt-05 pb-05 alert-info">{{ $event->direction === 'beach' ? __('locations.tournaments_dir_beach') : __('locations.tournaments_dir_classic') }}</span>
			<span class="p-1 pt-05 pb-05 alert-success">{{ $totalTeams }} {{ __('tournaments.pub_teams_count_short') }}</span>
			<span class="p-1 pt-05 pb-05 alert-warning">{{ $totalMatches }} {{ __('tournaments.pub_matches_played') }}</span>
		</div>	
	</x-slot>
	
	<x-slot name="d_description">
		<div class="d-flex flex-wrap gap-1 m-center">
			<div class="mt-2" data-aos-delay="250" data-aos="fade-up">
				<button class="btn ufilter-btn">{{ __('tournaments.setup_pick_round') }}</button>
			</div>
			<!--
				<div class="mt-2" data-aos-delay="350" data-aos="fade-up">
				<a href="/" class="btn btn-secondary">тут ссылка вернуться</a>
				</div>	
			-->
		</div>
	</x-slot>
	
	{{-- Выбор тура — для сезонных турниров ($occurrences = все туры серии) и для
	несезонных ($occurrences = только туры, где реально есть tournament_stages,
	см. TournamentPublicController::show()) --}}
	@if($occurrences->count() > 1)
	<div class="users-filter">
		<div class="container">
			<div class="ramka">	
				<div class="d-flex text-center" style="gap:1rem; flex-wrap:wrap;">
					@foreach($occurrences as $occ)
					@php
					$isSelected = $selectedOccurrence && $selectedOccurrence->id === $occ->id;
					$occDate = \Carbon\Carbon::parse($occ->starts_at)->setTimezone($event->timezone ?? 'Europe/Moscow');
					@endphp
					<a href="{{ route('tournament.public.show', [$event, 'tab' => $tab, 'occurrence_id' => $occ->id]) }}"
					class="btn {{ !$isSelected ? 'btn-secondary' : '' }}">
						<span class="b-600">{{ $loop->iteration }}</span> - ({{ $occDate->format('d.m') }})
					</a>
					@endforeach
				</div>
			</div>
		</div>
	</div>
	@endif	
	
	<div class="container">
		<div class="ramka">
			
			@include('tournaments._partials.flip_score_css')
			{{-- TV Mode + PDF --}}
			<div class="d-flex mb-2 text-center gap-1" style="flex-wrap:wrap">
				<a href="{{ route('tournament.tv', [$event, 'occurrence_id' => $selectedOccurrence?->id]) }}" target="_blank" class="btn btn-secondary">
					<x-ico name="tv" size="1.1em" /> TV Mode
				</a>
				@php $__courtStreams = app(\App\Services\Broadcast\StreamLinksService::class)->forEvent((int) $event->id, $selectedOccurrence?->id); @endphp
				@include('broadcast._watch', ['event' => $event, 'occurrenceId' => $selectedOccurrence?->id])
				<a href="{{ route('tournament.pdf.schedule', [$event, 'occurrence_id' => $selectedOccurrence?->id]) }}" data-file-download class="btn btn-secondary">
					<x-ico name="file-text" size="1.1em" /> {{ __('tournaments.pub_pdf_schedule_short') }}
				</a>
				<a href="{{ route('tournament.pdf.results', [$event, 'occurrence_id' => $selectedOccurrence?->id]) }}" data-file-download class="btn btn-secondary">
					<x-ico name="chart" size="1.1em" /> {{ __('tournaments.pub_pdf_results_short') }}
				</a>
				@auth
				@if(auth()->user()->role === 'admin' || (int)($event->organizer_id ?? 0) === auth()->id())
				<a href="{{ route('tournament.setup', [$event, 'occurrence_id' => $selectedOccurrence?->id]) }}"
				class="btn btn-primary f-13" style="padding:.6rem 1.2rem">
					<x-ico name="settings" size="1.1em" /> {{ __('tournaments.pub_setup_btn') }}
				</a>
				@endif
				@endauth
			</div>
			
			{{-- Табы --}}
			@php
			// double_elim вернулся: _bracket.blade.php теперь раскладывает
			// upper/lower/Гранд-финал отдельными секциями (заход 2).
			$hasBracketStages = $stages->whereIn('type', ['single_elim', 'double_elim'])->isNotEmpty();
			$tabs = [
            'overview' => __('tournaments.pub_tab_overview'),
			];
			// Вкладка "Группы" — только если реально есть групповая стадия (round_robin/
			// groups_playoff/thai, trait group_stage). Standalone bracket (single/double_elim
			// без companion-группового этапа) групп не имеет — раньше вкладка показывалась
			// всегда и вела на пустую страницу.
			if ($stages->contains(fn($s) => $s->isGroupStage())) {
            $tabs['groups'] = __('tournaments.pub_tab_groups');
			}
			if ($hasBracketStages) {
            $tabs['bracket'] = __('tournaments.pub_tab_bracket');
			}
			$tabs += [
            'results'  => __('tournaments.pub_tab_results'),
            'stats'    => __('tournaments.pub_tab_stats'),
            'photos'   => __('tournaments.pub_tab_photos'),
			];
			if ($event->season_id) {
            $tabs['season'] = __('tournaments.pub_tab_season');
			}
			@endphp
			
			<div class="tourn-tabs" id="tournTabs">
				@foreach($tabs as $key => $label)
				<a href="{{ route('tournament.public.show', [$event, 'tab' => $key, 'occurrence_id' => $selectedOccurrence?->id]) }}"
				class="tourn-tab b-600 {{ $tab === $key ? 'tourn-tab--active' : '' }}">
					{{ $label }}
				</a>
				@endforeach
			</div>
		</div>
		
		
		{{-- ============================================================
		TAB: Обзор
		============================================================ --}}
		@if($tab === 'overview')
		@php
		// Bracket/placement-финал (single_elim/double_elim) НЕ имеет TournamentGroup —
		// TournamentBracketService создаёт только TournamentMatch, поэтому ветка ниже
		// по $stage->groups для такого финала пуста и пьедестал не рисовался вообще
		// (диагностика: баг общий для любого одиночного турнира с сеткой/placement-
		// финалом, не частность одного турнира). Переиспользуем ТОТ ЖЕ источник
		// призёров, что и вкладка «Результаты» (calculateFinalClassification) — не
		// дублируем логику определения победителя сетки. "Последняя" bracket-стадия —
		// та же, что подставит сам calculateFinalClassification() внутри (берёт
		// ->filter(isBracketStage())->last()) — сверяем по id, чтобы при нескольких
		// bracket-стадиях в одном occurrence пьедестал не рисовался на каждой из них.
		$overviewFinalBracketStageId = $stages->filter(fn($s) => $s->isBracketStage())->last()?->id;
		$overviewClassification = $overviewFinalBracketStageId
		    ? app(\App\Services\TournamentStatsService::class)->calculateFinalClassification($event, $selectedOccurrence?->id)
		    : [];
		$overviewClassificationTeams = \App\Models\EventTeam::whereIn('id', collect($overviewClassification)->pluck('team_id'))
		    ->with(['members.user', 'captain'])
		    ->get()
		    ->keyBy('id');
		// rank — локальный индекс (i+1), не сквозной 'place' — тот же нюанс, что и на
		// вкладке «Результаты» (там же и объяснение, почему).
		$overviewToPodiumItems = fn($rows) => collect($rows)->values()->map(fn($c, $i) => (object) [
		    'rank'               => $i + 1,
		    'team'               => $overviewClassificationTeams->get($c['team_id']),
		    'team_name_fallback' => $c['team_name'] ?? null,
		    'wins'               => $c['wins'] ?? null,
		    'losses'             => $c['losses'] ?? null,
		]);
		@endphp
		@foreach($stages as $stage)
		<div class="ramka">
			<h2 class="-mt-05">{{ $stage->name }}</h2>
			<div class="mb-2">
				{{ $stage->type }} · {{ strtoupper($stage->matchFormat()) }} · {{ __('tournaments.score_to_pts') }} {{ $stage->setPoints() }} {{ __('tournaments.pub_pts_label') }}
				·
				@if($stage->isCompleted()) <x-ico name="check" size="1em" /> {{ __('tournaments.stages_status_completed') }}
				@elseif($stage->isInProgress()) <x-ico name="refresh" size="1em" /> {{ __('tournaments.stages_status_in_progress') }}
				@else <x-ico name="clock" size="1em" /> {{ __('tournaments.stages_status_pending') }}
				@endif
			</div>

			{{-- Мини-таблица групп --}}
			@if($stage->groups->isNotEmpty())
			<div class="row">
				@foreach($stage->groups as $group)
				<div class="{{ $stage->groups->count() > 1 ? 'col-md-6' : 'col-md-12' }}">
					<div class="card">
						<div class="b-600 cd mb-1">{{ $group->name }}</div>
						@if($group->standings->isNotEmpty())
						@include('tournaments._partials.podium', ['group' => $group, 'stage' => $stage])
						@else
						<div class="f-13">
							{{ $group->teams->pluck('name')->implode(', ') }}
						</div>
						@endif
					</div>
				</div>
				@endforeach
			</div>
			@elseif($stage->id === $overviewFinalBracketStageId && !empty($overviewClassification))
			{{-- Финал-сетка/placement без групп — призёры из общей классификации турнира --}}
			<div class="card">
				@include('tournaments._partials.podium', ['items' => $overviewToPodiumItems($overviewClassification)])
			</div>
			@endif
			
			{{-- Последние результаты --}}
			@php $recent = $stage->matches->where('status', 'completed')->sortByDesc('scored_at')->take(3); @endphp
			@if($recent->isNotEmpty())
			<div class="mt-2">
				<div class="cd b-600 mb-1">{{ __('tournaments.pub_recent_results') }}</div>
				@foreach($recent as $m)
				<div class="d-flex gap-1" style="padding:.3rem 0;border-bottom:1px solid rgba(128,128,128,.08)">
					<span class="{{ $m->winner_team_id === $m->team_home_id ? 'b-600' : '' }}">{{ $m->teamHome->name ?? '?' }}</span>
					<span>vs</span>
					<span class="{{ $m->winner_team_id === $m->team_away_id ? 'b-600' : '' }}">{{ $m->teamAway->name ?? '?' }}</span>
					<span style="margin-left:auto;">{{ $m->setsScore() }}</span>
				</div>
				@endforeach
			</div>
			@endif
		</div>
		@endforeach
		
		@if($stages->isEmpty())
		<div class="ramka">
            <div style="alert alert-info">{{ __('tournaments.pub_not_setup') }}</div>
		</div>
		@endif
		
		{{-- ============================================================
		TAB: Группы
		============================================================ --}}
		@elseif($tab === 'groups')
		@foreach($stages as $stage)
		@if($stage->type === 'king_of_court')
		{{-- King of the Court: нет групп/мест 1-2-3-4, только рейтинг по очкам. --}}
		@php
		$kocColors = (array) $stage->cfg('team_colors', []);
		$kocTeamsById = \App\Models\EventTeam::whereIn('id', (array) $stage->cfg('court_team_ids', []))->get()->keyBy('id');
		$kocStandings = \App\Models\TournamentStanding::where('stage_id', $stage->id)->where('group_id', null)
			->orderByDesc('points_scored')->get();
		@endphp
		@if($kocTeamsById->isNotEmpty())
		<div class="ramka">
			<h2 class="-mt-05">{{ $stage->name }}</h2>
			<div class="card p-3">
				@if($kocStandings->isEmpty())
				<div class="f-13" style="opacity:.5">{{ __('tournaments.pub_no_finished_matches') }}</div>
				@else
				<div class="b-700 f-16 mb-2"><x-ico name="trophy" size="1.1em" /> {{ __('tournaments.koc_lbl_final_standings') }}</div>
				<div class="table-scrollable">
					<table class="table f-14">
						<tbody>
							@foreach($kocStandings as $i => $s)
							<tr>
								<td class="b-700" style="width:2rem">{{ $i + 1 }}</td>
								<td>
									<span class="badge badge-sm" style="{{ !empty($kocColors[$s->team_id]) ? 'background:'.$kocColors[$s->team_id].';color:#fff' : '' }}">
										@include('tournaments._partials.team_name_link', ['team' => $kocTeamsById->get($s->team_id), 'fallback' => '?'])
									</span>
								</td>
								<td class="b-700" style="text-align:right">{{ $s->points_scored }} {{ __('tournaments.pub_pts_label') }}</td>
							</tr>
							@endforeach
						</tbody>
					</table>
				</div>
				@endif
			</div>
		</div>
		@endif
		@continue
		@endif
		@if($stage->groups->isNotEmpty())
		@php
		$stageTiebreakers = \App\Models\TournamentTiebreaker::where('stage_id', $stage->id)
		->whereIn('status', ['pending', 'resolved'])
		->get()
		->groupBy('group_id');
		@endphp
		<div class="ramka">
			<h2 class="-mt-05">{{ $stage->name }}</h2>
			<div class="row">
				@foreach($stage->groups as $group)
				@php
				$groupTbs = $stageTiebreakers[$group->id] ?? collect();
				$pendingTbTeamIds = $groupTbs->where('status', 'pending')
				->flatMap(fn($tb) => [$tb->team_a_id, $tb->team_b_id])
				->unique()->toArray();
				// Финальный дивизион (Hard/Medium/Lite), сыгранный сеткой на выбывание
				// (не Round Robin) — у него никогда не будет TournamentStanding
				// (initStandings() требует round_robin), а матчи сетки пишутся БЕЗ
				// group_id (generateSingleElimination()/generateDoubleElimination()
				// используют только stage_id) — раздел "Матчи групповой стадии" ниже
				// (фильтр whereNotNull('group_id')) их тоже не находит. Без этой
				// ветки карточка дивизиона на вкладке «Группы» была пустой — только
				// название, ни таблицы, ни матчей.
				$isDivisionBracket = $stage->division_tier !== null
				&& in_array($stage->type, ['single_elim', 'double_elim'], true);
				@endphp
				<div class="col-md-12">
					<div class="card">
						<div class="b-600 cd mb-2">{{ $group->name }}</div>
						@if($isDivisionBracket)
						@php
						// group_id НЕ проставляется генератором сетки (см. комментарий
						// выше) — берём все матчи стадии напрямую, не фильтруя по группе
						// (в архитектуре дивизионов на bracket-стадию всегда ровно 1 группа).
						$divMatches = $stage->matches->sortBy(['round', 'match_number']);
						$isDoubleElim = $stage->type === \App\Models\TournamentStage::TYPE_DOUBLE_ELIM;

						// double_elim — секции (Верхняя/Нижняя сетка, Гранд-финал), внутри
						// секции группировка по раунду. single_elim — только по раунду
						// (единая "main"-секция без заголовка).
						if ($isDoubleElim) {
							$divSections = [
								'upper' => [
									'label' => 'Верхняя сетка',
									'matches' => $divMatches->filter(fn($m) =>
										$m->bracket_position === 'upper'
										&& !in_array($m->court, ['Grand Final', 'Grand Final Reset'])
									),
								],
								'lower' => [
									'label' => 'Нижняя сетка',
									'matches' => $divMatches->filter(fn($m) => $m->bracket_position === 'lower'),
								],
								'finals' => [
									'label' => 'Гранд-финал',
									'matches' => $divMatches->filter(fn($m) =>
										in_array($m->court, ['Grand Final', 'Grand Final Reset'])
									),
								],
							];
						} else {
							$divSections = [
								'main' => ['label' => null, 'matches' => $divMatches],
							];
						}
						@endphp

						@foreach($divSections as $sectionKey => $section)
						@if($section['matches']->isNotEmpty())
						@if($section['label'])
						<div class="b-600 cd mb-1 mt-2" style="font-size:.8rem;text-transform:uppercase;letter-spacing:.03em">
							{{ $section['label'] }}
						</div>
						@endif

						@foreach($section['matches']->groupBy('round') as $round => $roundMatches)
						@php
						// roundLabelFor() — единая точка правды (TournamentStage), уже
						// используется в _bracket.blade.php/score.blade.php. Для GF/GF-reset
						// она сама читает court и возвращает готовый лейбл; для остального
						// double_elim (upper/lower не-финальные раунды) возвращает null —
						// фолбэк на обычный "Раунд N".
						$roundLabel = $stage->roundLabelFor($roundMatches->first()) ?? 'Раунд ' . $round;
						@endphp
						<div class="b-600 cd mb-2 mt-2">{{ $roundLabel }}</div>

						@foreach($roundMatches->sortBy('match_number') as $m)
						<div class="d-flex f-14 match-row" style="padding:.5rem 0;border-bottom:1px solid rgba(128,128,128,.08);gap:.8rem;align-items:center">
							<span class="match-team-cell match-team-cell--right {{ $m->winner_team_id === $m->team_home_id ? 'b-700' : '' }}">
								@include('tournaments._partials.team_name_link', ['team' => $m->teamHome, 'fallback' => 'TBD'])
								@include('tournaments._partials.team_roster_line', ['team' => $m->teamHome, 'class' => 'f-11', 'style' => 'color:#6b7280'])
							</span>
							<span class="match-score-cell match-score-cell--sm b-700">@include('tournaments._partials.match_score_board', ['m' => $m])</span>
							<span class="match-team-cell {{ $m->winner_team_id === $m->team_away_id ? 'b-700' : '' }}">
								@include('tournaments._partials.team_name_link', ['team' => $m->teamAway, 'fallback' => 'TBD'])
								@include('tournaments._partials.team_roster_line', ['team' => $m->teamAway, 'class' => 'f-11', 'style' => 'color:#6b7280'])
							</span>
						</div>
						@if($m->isCompleted() && !empty($matchStatsByMatchId[$m->id]['has_stats']))
						<div style="text-align:center;margin:2px 0 .8rem">
							<button type="button" class="btn btn-small btn-secondary" onclick="toggleMatchStats({{ $m->id }})"><x-ico name="chart" size="1.1em" /> {{ __('tournaments.pub_match_stats_toggle') }}</button>
						</div>
						<div id="match-stats-{{ $m->id }}" class="card mb-2" style="display:none">
							@include('tournaments._partials.match_stats_pretty', ['statsData' => $matchStatsByMatchId[$m->id], 'match' => $m, 'stage' => $stage, 'event' => $event])
						</div>
						@endif
						@endforeach
						@endforeach
						@endif
						@endforeach
						@elseif($group->standings->isNotEmpty())
						<div class="table-scrollable">
							<div class="table-drag-indicator"></div>
							<table class="table">
								<thead>
									<tr>
										<th style="text-align:left">#</th>
										<th style="text-align:left">{{ __('tournaments.standings_col_team') }}</th>
										<th style="text-align:center">{{ __('tournaments.standings_col_played') }}</th>
										<th style="text-align:center">{{ __('tournaments.standings_col_w') }}</th>
										<th style="text-align:center">{{ __('tournaments.standings_col_l') }}</th>
										<th style="text-align:center">{{ __('tournaments.pub_sets_col') }}</th>
										<th style="text-align:center">{{ __('tournaments.tv_diff_col') }}</th>
										<th style="text-align:center">{{ __('tournaments.tv_pts_col') }}</th>
									</tr>
								</thead>
								<tbody>
									@foreach($group->standings->sortBy('rank') as $s)
									@php $inTb = in_array($s->team_id, $pendingTbTeamIds); @endphp
									<tr>
										<td>{{ $s->rank }}@if($inTb) <x-ico name="dice" size="1em" />@endif</td>
										<td>
											<div class="cd b-600">@include('tournaments._partials.team_name_link', ['team' => $s->team])</div>
											@include('tournaments._partials.team_roster_line', ['team' => $s->team, 'class' => 'f-13'])
										</td>
										<td style="text-align:center">{{ $s->played }}</td>
										<td style="text-align:center;color:#10b981">{{ $s->wins }}</td>
										<td style="text-align:center;color:#dc2626">{{ $s->losses }}</td>
										<td style="text-align:center">{{ $s->sets_won }}:{{ $s->sets_lost }}</td>
										<td style="text-align:center">{{ $s->pointDiff() > 0 ? '+' : '' }}{{ $s->pointDiff() }}</td>
										<td class="b-600" style="text-align:center">{{ $s->rating_points }}</td>
									</tr>
									@endforeach
								</tbody>
							</table>
						</div>
						@if($groupTbs->where('status', 'pending')->isNotEmpty())
						<div class="alert alert-info">
							<x-ico name="dice" size="1.1em" /> {{ __('tournaments.pub_tiebreak_pending') }}
						</div>
						@endif
						@endif
					</div>
				</div>
				@endforeach
			</div>
			
			{{-- Матчи групповой стадии --}}
			@php $groupMatches = $stage->matches->whereNotNull('group_id'); @endphp
			@if($groupMatches->isNotEmpty())
			@foreach($groupMatches->groupBy('group_id') as $gId => $gMatches)
			@php $gName = $stage->groups->firstWhere('id', $gId)?->name ?? ''; @endphp
			<div class="card mt-2">
				<div class="b-600 cd mb-2">{{ $gName ? 'Матчи ' . $gName : 'Матчи' }}</div>
				@foreach($gMatches->sortBy('round')->groupBy('round') as $round => $matches)
				<div class="b-600 f-13 mb-1 mt-2" style="opacity:.5">Тур {{ $round }}</div>
				@foreach($matches->sortBy('match_number') as $m)
				<div class="d-flex f-14 match-row" style="padding:.5rem 0;border-bottom:1px solid rgba(128,128,128,.08);gap:.8rem;align-items:center">
					<span class="match-team-cell match-team-cell--right {{ $m->winner_team_id === $m->team_home_id ? 'b-700' : '' }}">
						@include('tournaments._partials.team_name_link', ['team' => $m->teamHome, 'fallback' => 'TBD'])
						@include('tournaments._partials.team_roster_line', ['team' => $m->teamHome, 'class' => 'f-11', 'style' => 'color:#6b7280'])
					</span>
					<span class="match-score-cell match-score-cell--sm b-700">@include('tournaments._partials.match_score_board', ['m' => $m])</span>
					<span class="match-team-cell {{ $m->winner_team_id === $m->team_away_id ? 'b-700' : '' }}">
						@include('tournaments._partials.team_name_link', ['team' => $m->teamAway, 'fallback' => 'TBD'])
						@include('tournaments._partials.team_roster_line', ['team' => $m->teamAway, 'class' => 'f-11', 'style' => 'color:#6b7280'])
					</span>
				</div>
				@if($m->isCompleted() && !empty($matchStatsByMatchId[$m->id]['has_stats']))
				<div style="text-align:center;margin:2px 0 .8rem">
					<button type="button" class="btn btn-small btn-secondary" onclick="toggleMatchStats({{ $m->id }})"><x-ico name="chart" size="1.1em" /> {{ __('tournaments.pub_match_stats_toggle') }}</button>
				</div>
				<div id="match-stats-{{ $m->id }}" class="card mb-2" style="display:none">
					@include('tournaments._partials.match_stats_pretty', ['statsData' => $matchStatsByMatchId[$m->id], 'match' => $m, 'stage' => $stage, 'event' => $event])
				</div>
				@endif
				@endforeach
				@endforeach
			</div>
			@endforeach
			@endif
		</div>
		@endif
		@endforeach
		
		{{-- ============================================================
		TAB: Сетка (Bracket)
		============================================================ --}}
		@elseif($tab === 'bracket')
		<div class="ramka">
		@include('tournaments.public._bracket_groups', ['stages' => $stages])
		@foreach($stages as $stage)
		@if(in_array($stage->type, ['single_elim', 'double_elim']))
		<div class="mb-3">
			<div class="b-700 f-16 mb-2">{{ $stage->name }}</div>
			@include('tournaments.public._bracket', ['stage' => $stage, 'matches' => $stage->matches])
		</div>
		@endif
		@endforeach
		
		@php $hasBracket = $stages->whereIn('type', ['single_elim', 'double_elim'])->isNotEmpty(); @endphp
		@if(!$hasBracket)
		<div style="text-align:center;opacity:.5;padding:3rem 0">{{ __('tournaments.pub_no_playoff') }}</div>
	
		@endif
		</div>
		{{-- ============================================================
		TAB: Результаты
		============================================================ --}}
		@elseif($tab === 'results')
		<div class="ramka">
		{{-- Итоговая классификация --}}
		@php
		$classification = app(\App\Services\TournamentStatsService::class)->calculateFinalClassification($event, $selectedOccurrence?->id);
		@endphp
		@if(!empty($classification))
		@php
		// Группируем по группам
		$hasDivisions = isset($classification[0]['division']);
		$divisions = $hasDivisions
		? collect($classification)->groupBy('division')
		: collect(['all' => collect($classification)]);

		// Пачкой грузим команды классификации одним запросом (вместо find() внутри циклов)
		$classificationTeams = \App\Models\EventTeam::whereIn('id', collect($classification)->pluck('team_id'))
		    ->with(['members.user', 'captain'])
		    ->get()
		    ->keyBy('id');
		@endphp
		
		@php
		// calculateFinalClassification() отдаёт ВСЕГДА готовую финальную классификацию
		// (дивизион или общий финал турнира) — не квалификационные группы, поэтому
		// здесь пьедестал (podium.blade.php, режим $items) уместен без дополнительной
		// structural-проверки по стадии, в отличие от вкладки «Обзор».
		// rank — ВСЕГДА локальный индекс внутри переданного списка (i+1), не глобальное
		// 'place' из classification: для дивизионов 'place' сквозной по всему турниру
		// (Hard 1-4, Lite 5-8, ...) — если взять его как rank, podium.blade.php
		// (keyBy('rank'), ищет 1/2/3) не найдёт медальные места ни у одного дивизиона,
		// кроме первого.
		$toPodiumItems = fn($rows) => collect($rows)->values()->map(fn($c, $i) => (object) [
		    'rank'               => $i + 1,
		    'team'               => $classificationTeams->get($c['team_id']),
		    'team_name_fallback' => $c['team_name'] ?? null,
		    'wins'               => $c['wins'] ?? null,
		    'losses'             => $c['losses'] ?? null,
		]);
		@endphp
		@if($hasDivisions)
		<div class="row mb-3" id="division_results">
			@foreach($divisions as $divName => $divTeams)
			<div class="col-md-{{ (int)(12 / $divisions->count()) }}" style="margin-bottom:1.6rem">
				<div class="card p-3">
					<div class="b-700 f-16 mb-2"><x-ico name="trophy" size="1.1em" /> Итоги дивизиона {{ $divName }}</div>
					@include('tournaments._partials.podium', ['items' => $toPodiumItems($divTeams)])
				</div>
			</div>
			@endforeach
		</div>
		@else
		{{-- Обычный турнир без дивизионов --}}
		<div class="card p-3 mb-3">
			<div class="b-700 f-16 mb-2"><x-ico name="trophy" size="1.1em" /> {{ __('tournaments.pub_final_standings') }}</div>
			@include('tournaments._partials.podium', ['items' => $toPodiumItems($classification)])
		</div>
		@endif
		
		{{-- MVP --}}
		@if($event->tournament_mvp_user_id)
		@php $mvp = \App\Models\User::find($event->tournament_mvp_user_id); @endphp
		@if($mvp)
		<div class="card p-3 mb-3" style="text-align:center">
			<div class="f-13 b-600 mb-1" style="opacity:.5">{{ __('tournaments.tv_mvp') }}</div>
			<div class="f-20 b-800"><x-ico name="star" size="1.1em" /> {{ $mvp->displayName() }}</div>
		</div>
		@endif
		@endif
		@else
		<div class="alert alert-info">{{ __('tournaments.pub_results_not_ready') }}</div>
		@endif


		@foreach($stages as $stage)
		<div class="card p-3 mb-3">
			<div class="b-700 f-16 mb-2">{{ $stage->name }}</div>
			@foreach($stage->matches->whereIn('status', ['completed', 'live'])->sortBy(['round', 'match_number']) as $m)
			@php
			// placement-финал (finals_mode='placement', см. TournamentBracketService::
			// generateGroupCrossover()) — оба матча имеют round=1, стандартный "R1"
			// не различает "за 1-2 место" и "за 3-4 место", организатор видел два
			// неотличимых матча в одном блоке "Финал" (задача 2026-09-07). Для
			// остальных типов стадий placementLabelFor() возвращает null — вид не
			// меняется.
			//
			// Метка — ВНУТРИ .match-row (после R-бейджа), не отдельной строкой перед
			// ним: на узких экранах строка распадается в столбец (.match-row в колонку,
			// см. .match-row в style.css) и порядок DOM-детей становится порядком строк
			// — R1, метка места, команда+капитан, счёт, команда+капитан (запрошенный
			// порядок, а не R1+счёт в одну строку с обрезкой длинных имён).
			$placementLabel = $stage->placementLabelFor($m);
			@endphp
			<div class="d-flex f-14 match-row" style="padding:.5rem 0;border-bottom:1px solid rgba(128,128,128,.08);gap:.8rem;align-items:center">
				<div class="match-row-meta">
					<span class="f-12 match-row-badge">R{{ $m->round }}</span>
					@if($placementLabel)
					<span class="f-12 cd b-600 match-row-placement">{{ $placementLabel }}</span>
					@endif
				</div>
				<span class="match-team-cell match-team-cell--right {{ $m->winner_team_id === $m->team_home_id ? 'b-700' : '' }}">
					@include('tournaments._partials.team_name_link', ['team' => $m->teamHome, 'fallback' => '—'])
					@include('tournaments._partials.team_roster_line', ['team' => $m->teamHome, 'class' => 'f-11', 'style' => 'color:#6b7280'])
				</span>
				<span class="match-score-cell b-700">
					@if($m->isLive())
					<span class="pub-live-badge" data-match-live-badge="{{ $m->id }}"><x-ico name="dot-red" size="1em" /> {{ __('tournaments.pub_match_live') }}</span>
					@if($m->teamHome && $m->teamAway)@include('tournaments._partials.match_score_live', ['m' => $m])@endif
					@php $__ls = $m->court_id ? ($__courtStreams[$m->court_id] ?? null) : null; @endphp
					@if($__ls)<a href="{{ $__ls['links'][0]['url'] }}" target="_blank" rel="noopener nofollow" class="blink b-600 f-12" style="display:block"><x-ico name="broadcast" size="1.1em" /> {{ __('stream.watch') }}</a>@endif
					@elseif(!$m->teamHome || !$m->teamAway)
					—
					@else
					@include('tournaments._partials.match_score_board', ['m' => $m])
					@endif
				</span>
				<span class="match-team-cell {{ $m->winner_team_id === $m->team_away_id ? 'b-700' : '' }}">
					@include('tournaments._partials.team_name_link', ['team' => $m->teamAway, 'fallback' => '—'])
					@include('tournaments._partials.team_roster_line', ['team' => $m->teamAway, 'class' => 'f-11', 'style' => 'color:#6b7280'])
				</span>
			</div>
			@if(!empty($matchStatsByMatchId[$m->id]['has_stats']))
			<div style="text-align:center;margin:2px 0 .8rem">
				<button type="button" class="btn btn-small btn-secondary" onclick="toggleMatchStats({{ $m->id }})"><x-ico name="chart" size="1.1em" /> {{ __('tournaments.pub_match_stats_toggle') }}</button>
			</div>
			<div id="match-stats-r-{{ $m->id }}" class="card mb-2" style="display:none">
				@include('tournaments._partials.match_stats_pretty', ['statsData' => $matchStatsByMatchId[$m->id], 'match' => $m, 'stage' => $stage, 'event' => $event])
			</div>
			@endif
			<div style="text-align:center;margin:2px 0 .8rem">
				<button type="button" class="btn btn-small btn-secondary" onclick="toggleMatchProgress({{ $m->id }})"><x-ico name="play" size="1em" /> @if($m->isLive())<x-ico name="dot-red" size="1em" /> {{ __('tournaments.pub_match_progress_toggle_live') }}@else{{ __('tournaments.pub_match_progress_toggle') }}@endif</button>
			</div>
			<div id="match-progress-r-{{ $m->id }}" class="card mb-2" data-match-progress="{{ $m->id }}" data-match-live="{{ $m->isLive() ? '1' : '0' }}" style="display:none">
				@include('tournaments._partials.match_progress_fragment', ['matchProgress' => $matchProgressByMatchId[$m->id] ?? ['has_progress' => false], 'match' => $m, 'event' => $event])
			</div>
			@endforeach

			@if($stage->matches->whereIn('status', ['completed', 'live'])->isEmpty())
			<div class="f-13" style="opacity:.5">{{ __('tournaments.pub_no_finished_matches') }}</div>
			@endif
		</div>
		@endforeach
		</div>
		
		{{-- ============================================================
		TAB: Статистика
		============================================================ --}}
		@elseif($tab === 'stats')
		<div class="ramka">

		@include('tournaments._partials.participant_rating_table', ['event' => $event])

		<div class="card p-3 mb-3">
			<div class="b-700 f-16 mb-2"><x-ico name="chart" size="1.1em" /> {{ __('tournaments.pub_match_stats_toggle') }}</div>
			@php $anyCompletedForStatsTab = false; @endphp
			@foreach($stages as $stage)
			@php $stageCompletedForStatsTab = $stage->matches->where('status', 'completed')->sortBy(['round', 'match_number']); @endphp
			@if($stageCompletedForStatsTab->isNotEmpty())
			@php $anyCompletedForStatsTab = true; @endphp
			<div class="mb-2">
				<div class="cd b-600 mb-1" style="opacity:.6">{{ $stage->name }}</div>
				@foreach($stageCompletedForStatsTab as $m)
				<div class="d-flex f-14 match-row" style="padding:.5rem 0;border-bottom:1px solid rgba(128,128,128,.08);gap:.8rem;align-items:center">
					<span class="match-team-cell match-team-cell--right {{ $m->winner_team_id === $m->team_home_id ? 'b-700' : '' }}">
						@include('tournaments._partials.team_name_link', ['team' => $m->teamHome, 'fallback' => '?'])
					</span>
					<span class="match-score-cell match-score-cell--sm b-700">@include('tournaments._partials.match_score_board', ['m' => $m])</span>
					<span class="match-team-cell {{ $m->winner_team_id === $m->team_away_id ? 'b-700' : '' }}">
						@include('tournaments._partials.team_name_link', ['team' => $m->teamAway, 'fallback' => '?'])
					</span>
				</div>
				@if(!empty($matchStatsByMatchId[$m->id]['has_stats']))
				<div style="text-align:center;margin:2px 0 .8rem">
					<button type="button" class="btn btn-small btn-secondary" onclick="toggleMatchStats({{ $m->id }})"><x-ico name="chart" size="1.1em" /> {{ __('tournaments.pub_match_stats_toggle') }}</button>
				</div>
				<div id="match-stats-s-{{ $m->id }}" class="card mb-2" style="display:none">
					@include('tournaments._partials.match_stats_pretty', ['statsData' => $matchStatsByMatchId[$m->id], 'match' => $m, 'stage' => $stage, 'event' => $event])
				</div>
				@endif
				@endforeach
			</div>
			@endif
			@endforeach
			@if(!$anyCompletedForStatsTab)
			<div class="f-13" style="opacity:.5">{{ __('tournaments.pub_no_finished_matches') }}</div>
			@endif
		</div>
		</div>
		{{-- ============================================================
		TAB: Фото
		============================================================ --}}
		@elseif($tab === 'photos')
		<div class="ramka">
		@php $tournamentPhotos = $event->getMedia('tournament_photos'); @endphp
		
		@if($tournamentPhotos->isNotEmpty())
		<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(20rem,1fr));gap:1.2rem">
			@foreach($tournamentPhotos as $media)
			<a href="{{ $media->getUrl() }}" data-fancybox="tournament-gallery">
				<img src="{{ $media->getUrl('thumb') }}" style="width:100%;height:18rem;object-fit:cover;border-radius:1rem" loading="lazy">
			</a>
			@endforeach
		</div>
		@else
		<div style="text-align:center;opacity:.5;padding:3rem 0">Фотографии пока не добавлены.</div>
		@endif
		</div>
		@elseif($tab === 'season')
		<div class="ramka">
		@if($event->season_id && $seasonStats->isNotEmpty())
		@php
		$season = \App\Models\TournamentSeason::find($event->season_id);
		$playedRounds = $seasonStats->max('rounds_played');
		@endphp
		<div class="card p-3 mb-3">
			<div class="b-700 f-16 mb-1"><x-ico name="trophy" size="1.1em" /> {{ $season->name ?? 'Сезон' }}</div>
			<div class="f-13 mb-3" style="opacity:.5">
				Сыграно туров: {{ $playedRounds }}
				· Игроков: {{ $seasonStats->count() }}
			</div>
			
<div class="table-scrollable">
	<div class="table-drag-indicator"></div>
	<table class="table">
					<thead>
						<tr style="border-bottom:2px solid rgba(128,128,128,.2)">
							<th class="p-1" style="text-align:left">#</th>
							<th class="p-1" style="text-align:left">{{ __('tournaments.stats_col_player') }}</th>
							<th class="p-1" style="text-align:center">Туров</th>
							<th class="p-1" style="text-align:center">Матчей</th>
							<th class="p-1" style="text-align:center">Побед</th>
							<th class="p-1" style="text-align:center">WinRate</th>
							<th class="p-1" style="text-align:center">{{ __('tournaments.pub_sets_col') }}</th>
							<th class="p-1" style="text-align:center">Разн. оч.</th>
							<th class="p-1" style="text-align:center">Серия</th>
						</tr>
					</thead>
					<tbody>
						@foreach($seasonStats as $i => $ss)
						<tr style="border-bottom:1px solid rgba(128,128,128,.1)">
							<td class="p-1 b-700">{{ $i + 1 }}</td>
							<td class="p-1">
								@if($ss->user)
								<a href="{{ route('users.show', $ss->user_id) }}" class="blink">
									{{ $ss->user->last_name }} {{ $ss->user->first_name }}
								</a>
								@else
								?
								@endif
							</td>
							<td class="p-1" style="text-align:center">{{ $ss->rounds_played }}</td>
							<td class="p-1" style="text-align:center">{{ $ss->matches_played }}</td>
							<td class="p-1" style="text-align:center;color:#10b981">{{ $ss->matches_won }}</td>
							<td class="p-1 b-700" style="text-align:center;color:#E7612F">{{ number_format($ss->match_win_rate, 1) }}%</td>
							<td class="p-1" style="text-align:center">{{ $ss->sets_won }}:{{ $ss->sets_lost }}</td>
							<td class="p-1" style="text-align:center">{{ ($ss->points_scored - $ss->points_conceded) > 0 ? '+' : '' }}{{ $ss->points_scored - $ss->points_conceded }}</td>
							<td class="p-1" style="text-align:center">
								@if($ss->current_streak > 0)
								<span style="color:#10b981">W{{ $ss->current_streak }}</span>
								@elseif($ss->current_streak < 0)
								<span style="color:#dc2626">L{{ abs($ss->current_streak) }}</span>
								@else
								—
								@endif
							</td>
						</tr>
						@endforeach
					</tbody>
				</table>
			</div>
		</div>
		
		@if($season)
		<div class="mt-2" style="text-align:center">
			<a href="{{ route('seasons.show.slug', [$season->league?->slug ?? 'league', $season->slug]) }}" class="btn btn-secondary f-13">
				Страница сезона →
			</a>
		</div>
		@endif
		@else
		<div style="text-align:center;opacity:.5;padding:3rem 0">
			{{ $event->season_id ? 'Нет данных по сезону.' : 'Этот турнир не привязан к сезону.' }}
		</div>
		@endif
		</div>
		@endif
		
		
	</div>
	
	{{-- Live polling --}}
	<x-slot name="script">
		@include('tournaments._partials.flip_score_js')
		@php $hasLiveMatch = $stages->flatMap->matches->contains(fn($m) => $m->isLive()); @endphp
		@if($hasLiveMatch)
		<script src="/js/pusher.min.js"></script>
		<script src="/js/echo.iife.js"></script>
		@endif
		@php
			$liveUrl = route('tournament.public.live', array_filter([
				'event' => $event->id,
				'occurrence_id' => $selectedOccurrence?->id ?? null,
			]));
		@endphp
		<script>
			(function() {
				var liveUrl = @json($liveUrl);
				var pollInterval = 15000; // 15 сек
				
				function pollLive() {
					fetch(liveUrl)
					.then(function(r) { return r.json(); })
					.then(function(data) {
						// Для MVP: просто перезагружаем при изменениях
						// В будущем — точечное обновление DOM
						console.log('[Tournament Live]', data.stages.length, 'stages');
					})
					.catch(function(e) { console.warn('[Tournament Live] Error:', e); });
				}
				
				// Запускаем polling только если турнир в процессе
				@if($stages->where('status', 'in_progress')->isNotEmpty())
				setInterval(pollLive, pollInterval);
				@endif
			})();

			// Активная вкладка турнирной навигации может быть за краем горизонтального скролла — центрируем её
			(function() {
				var activeTab = document.querySelector('#tournTabs .tourn-tab--active');
				if (activeTab) activeTab.scrollIntoView({ behavior: 'instant', inline: 'center', block: 'nearest' });
			})();

			function toggleMatchStats(id) {
				var el = document.getElementById('match-stats-' + id) || document.getElementById('match-stats-r-' + id) || document.getElementById('match-stats-s-' + id);
				if (el) el.style.display = (el.style.display === 'none') ? '' : 'none';
			}

			function toggleMatchProgress(id) {
				var el = document.getElementById('match-progress-r-' + id);
				if (el) el.style.display = (el.style.display === 'none') ? '' : 'none';
			}

			function rpShowSet(matchId, setNumber) {
				var key = matchId + '-' + setNumber;
				document.querySelectorAll('[data-rp-set^="' + matchId + '-"]').forEach(function(el) {
					el.classList.toggle('rp-set--hidden', el.getAttribute('data-rp-set') !== key);
				});
				document.querySelectorAll('[data-rp-tab^="' + matchId + '-"]').forEach(function(el) {
					el.classList.toggle('rp-tab--active', el.getAttribute('data-rp-tab') === key);
				});
			}

			{{-- Live "ход матча" — подписка на живые матчи через Reverb. Без этого блока
			лента всё равно появляется (пусть и после перезагрузки страницы) — это
			чисто UX-улучшение, поэтому вся инициализация обёрнута в try/catch и не
			должна ронять остальной JS страницы, если WebSocket недоступен. --}}
			@if($hasLiveMatch)
			(function() {
				var progressUrlTemplate = @json(route('tournament.public.match_progress', [$event, '__MATCH_ID__']));
				var refreshTimers = {};

				function refreshMatchProgress(matchId) {
					var container = document.querySelector('[data-match-progress="' + matchId + '"]');
					if (!container) return;
					fetch(progressUrlTemplate.replace('__MATCH_ID__', matchId), {
						headers: { 'Accept': 'text/html' },
						credentials: 'same-origin'
					})
					.then(function(r) { return r.text(); })
					.then(function(html) { container.innerHTML = html; })
					.catch(function(e) { console.warn('[MatchProgress] refresh error:', e); });
				}

				function scheduleRefresh(matchId) {
					clearTimeout(refreshTimers[matchId]);
					// Небольшой дебаунс — гасит всплеск, если несколько очков/отмен
					// прилетают почти одновременно (не дёргаем fetch на каждое).
					refreshTimers[matchId] = setTimeout(function() {
						refreshMatchProgress(matchId);
					}, 400);
				}

				try {
					window.Echo = window.Echo || new Echo({
						broadcaster: 'reverb',
						key: '{{ config('reverb.apps.apps.0.key') }}',
						wsHost: window.location.hostname,
						wsPort: 80,
						wssPort: 443,
						forceTLS: window.location.protocol === 'https:',
						enabledTransports: ['ws', 'wss']
					});

					document.querySelectorAll('[data-match-live="1"]').forEach(function(el) {
						var matchId = el.getAttribute('data-match-progress');
						if (!matchId) return;
						Echo.channel('tournament-match.' + matchId).listen('.rally.updated', function() {
							scheduleRefresh(matchId);
						});
					});
				} catch (e) {
					console.warn('[MatchProgress] realtime init failed:', e);
				}
			})();
			@endif

			// Живой счёт идущих матчей в списках: очки переворачиваются без перезагрузки; старт/конец матча — перезагрузка страницы
			(function () {
				if (!document.querySelector('[id^="pub-pts-"]')) return;
				var url = @json(route('tournament.tv.live', array_filter(['event' => $event->id, 'occurrence_id' => $selectedOccurrence?->id])));
				var setTpl = @json(__('tournaments.rally_set_n', ['n' => '__N__']));
				var sig = null;
				setInterval(function () {
					fetch(url, { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (d) {
						if (sig === null) sig = d.sig; else if (sig !== d.sig) { location.reload(); return; }
						d.matches.forEach(function (m) {
							var b = document.getElementById('pub-pts-' + m.id);
							if (b && window.FlipScore) FlipScore.update(b, m.pts_home, m.pts_away);
							var l = document.getElementById('pub-setlbl-' + m.id);
							if (l) l.textContent = setTpl.replace('__N__', m.set);
						});
					}).catch(function () {});
				}, 6000);
			})();

			// В приложении файл скачивается/сохраняется через общий обработчик (script.js, [data-file-download])
			document.querySelectorAll('a[href*="/pdf/"]').forEach(function(link) {
				link.setAttribute('data-file-download', '');
			});
		</script>
	</x-slot>
	
</x-voll-layout>
