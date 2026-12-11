<x-voll-layout body_class="seasons-page">
	<x-slot name="title">{{ $season->name }}</x-slot>
	<x-slot name="h1">{{ $season->name }}</x-slot>
	
	<x-slot name="breadcrumbs">
		<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
			<a href="{{ route('leagues.public') }}" itemprop="item">
				<span itemprop="name">{{ __('seasons.leagues_show_breadcrumb') }}</span>
			</a>
			<meta itemprop="position" content="2">
		</li>
		@if($season->league)
		<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
			<a href="{{ route('leagues.show.slug', $season->league->slug) }}" itemprop="item">
				<span itemprop="name">{{ $season->league->name }}</span>
			</a>
			<meta itemprop="position" content="3">
		</li>
		@endif
		<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
			<span itemprop="name">{{ $season->name }}</span>
			<meta itemprop="position" content="{{ $season->league ? 4 : 3 }}">
		</li>
	</x-slot>
	<x-slot name="h2">
		{{ __('seasons.leagues_organizer_label') }} {{ trim(($season->organizer->first_name ?? '') . ' ' . ($season->organizer->last_name ?? '')) ?: $season->organizer->name }}
	</x-slot>
	<x-slot name="style">
		<style>
			.si { display:flex; flex-wrap:wrap; gap:1rem; margin-bottom:2rem; font-size:1.4rem; align-items:center; }
			.sb { display:inline-block; padding:.3rem 1.2rem; border-radius:1.2rem; font-size:1.2rem; font-weight:600; }
			.sb-a { background:#dcfce7; color:#166534; }
			.sb-c { background:#e5e7eb; color:#374151; }
			.sb-d { background:#fef3c7; color:#92400e; }
			.lc { border:1px solid #e5e7eb; border-radius:1.2rem; overflow:hidden; margin-bottom:2rem; }
			.lch { padding:1.4rem 1.6rem; background:#f9fafb; border-bottom:1px solid #e5e7eb; }
			.ts { display:inline-block; padding: 0.5rem 1rem; border-radius:1rem; font-size: 1.5rem; font-weight: 600 }
			.tm { font-size:1.3rem; color:#6b7280; margin-top:2px; }
			.tm a { color:#6b7280; }
			.tm a:hover { color:#4f46e5; }
			.tn { font-weight:600; }
			.wr { font-weight:600; }
			.wp { color:#16a34a; }
			.wn { color:#dc2626; }
			@media (max-width:640px) {
			.hm { display:none; }
			}
		</style>
	</x-slot>
	
    <x-slot name="t_description">
		<div class="d-flex">
			<span class="emo" style="flex: 0 0 4rem"><x-ico :name="$season->direction === 'beach' ? 'beach' : 'ball'" size="1.6em" /></span> {{ $season->direction === 'beach' ? __('seasons.leagues_dir_beach_short') : __('seasons.leagues_dir_classic_short') }}
		</div>			
		<div class="d-flex">				
			@if($season->starts_at)	
			<span class="emo" style="flex: 0 0 4rem">📅</span> {{ $season->starts_at->format('d.m.Y') }}@if($season->ends_at) — {{ $season->ends_at->format('d.m.Y') }}@endif
			@endif
		</div>
	</x-slot>
	
    <x-slot name="d_description">
		<div class="mt-2" data-aos-delay="250" data-aos="fade-up">
			<span class="d-inline-block pt-1 pb-1 alert alert-{{
			substr($season->status, 0, 1) === 'a' ? 'success' : 
			(substr($season->status, 0, 1) === 'c' ? 'danger' : 'warning')
			}}">
				{{ $season->status === 'active' ? __('seasons.status_active') : ($season->status === 'completed' ? __('seasons.status_completed') : __('seasons.status_draft')) }}
			</span>
		</div>		
	</x-slot>	
	
	<div class="container">

		{{-- Нативная кнопка Share --}}
		<div class="native-actions">
			<button type="button" class="btn btn-secondary btn-haptic" id="btn-share-season">{{ __('seasons.btn_share') }}</button>
		</div>

		{{-- Баннер pending transfer для игрока --}}
		@auth
		@php
			$pendingTransfer = \App\Models\PromotionHistory::where('user_id', auth()->id())
				->where('season_id', $season->id)
				->whereIn('action', [
					\App\Models\PromotionHistory::ACTION_RELEGATED_FEEDER,
					\App\Models\PromotionHistory::ACTION_PROMOTED_UPPER,
					\App\Models\PromotionHistory::ACTION_PROMOTED_PARENT,
				])
				->where('status', \App\Models\PromotionHistory::STATUS_COMPLETED)
				->where('created_at', '>=', now()->subDays(7))
				->with('toDivision')
				->latest()
				->first();
		@endphp
		@if($pendingTransfer)
		<div class="ramka" style="background:rgba(59,130,246,.06);border:1px solid rgba(59,130,246,.2)">
			<div class="d-flex between fvc" style="flex-wrap:wrap;gap:1.2rem">
				<div>
					@if(str_starts_with($pendingTransfer->action, 'relegated'))
					<span class="b-600">{{ __('tournaments.you_were_relegated', ['to' => $pendingTransfer->toDivision?->name ?? '']) }}</span>
					@else
					<span class="b-600">{{ __('tournaments.you_were_promoted', ['to' => $pendingTransfer->toDivision?->name ?? '']) }}</span>
					@endif
					<div class="f-13 cd mt-05">{{ __('tournaments.confirm_decline') }}</div>
				</div>
				<form method="POST" action="{{ route('promotions.decline', $pendingTransfer) }}"
					onsubmit="return confirm({!! json_encode(__('tournaments.confirm_decline')) !!})">
					@csrf
					<button type="submit" class="btn btn-secondary">{{ __('tournaments.decline_transfer') }}</button>
				</form>
			</div>
		</div>
		@endif
		@endauth

		{{-- Расписание туров --}}
		@if(isset($occurrences) && $occurrences->count())
		<div class="ramka">	
			<h2 class="-mt-05">{{ __('seasons.show_rounds_h2') }}</h2>
			<div class="table-scrollable mb-0">
				<div class="table-drag-indicator"></div>
				<table class="table">
					<thead>
						<tr>
							<th style="width:4rem">{{ __('seasons.col_round') }}</th>
							<th>{{ __('seasons.col_date') }}</th>
							<th class="text-center">{{ __('seasons.col_time') }}</th>
							<th style="width:10rem">{{ __('seasons.col_status') }}</th>
						</tr>
					</thead>
					<tbody>
						@foreach($occurrences as $occ)
						@php
						$tz = $sourceEvent->timezone ?? 'Europe/Moscow';
						$dt = \Carbon\Carbon::parse($occ->starts_at)->setTimezone($tz);
						$isToday = $dt->isToday();
						$isPast = $dt->isPast();
						$hasStages = \App\Models\TournamentStage::where('event_id', $sourceEvent->id)
						->where('occurrence_id', $occ->id)
						->where('status', 'completed')
						->exists();
						@endphp
						<tr>
							<td class="b-600 text-center">{{ $loop->iteration }}</td>
							<td>
								<a href="{{ $hasStages ? route('tournament.public.show', $sourceEvent) . '?tab=overview&occurrence_id=' . $occ->id : route('events.show', $sourceEvent) }}" class="blink" style="font-weight:500">
									{{ $dt->translatedFormat('d M, l') }}
								</a>
							</td>
							<td class="text-center">{{ $dt->format('H:i') }}</td>
							<td>
								@if($hasStages)
								<span class="ts alert-success">✓ {{ __('seasons.round_played') }}</span>
								@elseif($isToday)
								<span class="ts alert-info">{{ __('seasons.round_today') }}</span>
								@elseif($isPast)
								<span class="ts alert-warning">—</span>
								@else
								<span class="ts alert-info">{{ __('seasons.round_upcoming') }}</span>
								@endif
							</td>
						</tr>
						@endforeach
					</tbody>
				</table>
			</div>
		</div>
		@endif
		
		{{-- Лиги --}}
		@foreach($season->leagues as $league)
		<div class="ramka">
			<div class="d-flex between">
				<h2 class="-mt-05">{{ $league->name }}</h2>
				<span class="b-600 cd">
					— {{ $league->activeTeams->count() }} {{ __('seasons.teams_short') }}
					@if($league->reserveTeams->count())
					/ {{ $league->reserveTeams->count() }} {{ __('seasons.teams_reserve') }}
					@endif
				</span>				
			</div>
			
			@if($league->activeTeams->isNotEmpty())
			<div class="table-scrollable mb-0">
				<div class="table-drag-indicator"></div>
				<table class="table">
					<thead>
						<tr>
							<th style="width:3rem">#</th>
							<th>{{ __('tournaments.standings_col_team') }}</th>
							<th>{{ __('seasons.col_players') }}</th>
						</tr>
					</thead>
					<tbody>
						@foreach($league->activeTeams as $i => $lt)
						<tr>
							<td>{{ $i + 1 }}</td>
							@if($lt->team)
								<td><strong>{{ $lt->team->name }}</strong></td>
								<td>
									@foreach($lt->team->members as $mi => $m)
										@if($m->user)
											<a class="blink" href="{{ route('users.show', $m->user) }}">{{ $m->user->last_name }} {{ $m->user->first_name }}</a>{{ $mi < $lt->team->members->count() - 1 ? ' / ' : '' }}
										@endif
									@endforeach
								</td>
							@elseif($lt->user)
								<td>
									<a class="blink" href="{{ route('users.show', $lt->user) }}">
										<strong>{{ $lt->user->last_name }} {{ $lt->user->first_name }}</strong>
									</a>
								</td>
								<td class="text-muted">{{ __('seasons.col_solo_player') }}</td>
							@else
								<td colspan="2" class="text-muted">—</td>
							@endif
						</tr>
						@endforeach
						</tbody>
					</table>
				</div>
				@else
				<div class="alert alert-info">{{ __('seasons.no_teams') }}</div>
				@endif
			</div>
			@endforeach
			
			{{-- Рейтинг игроков --}}
			@if($season->stats->isNotEmpty())
			<div class="ramka">	
				<h2 class="-mt-05">{{ __('seasons.show_player_rating') }}</h2>
				<div class="table-scrollable mb-0">
					<div class="table-drag-indicator"></div>
					<table class="table">
						<thead>
							<tr>
								<th style="width:3rem">#</th>
								<th>{{ __('seasons.col_player') }}</th>
								<th>{{ __('players.player_rating') }}</th>
								<th>{{ __('seasons.col_matches') }}</th>
								<th>{{ __('seasons.col_wins') }}</th>
								<th>WinRate</th>
								<th class="hm">{{ __('tournaments.pub_sets_col') }}</th>
								<th class="hm">{{ __('seasons.col_points_diff') }}</th>
							</tr>
						</thead>
						<tbody>
							@foreach($season->stats->sortByDesc(fn($s) => (float) ($s->user?->{($season->direction ?? 'classic') . '_rating'} ?? 0))->take(20) as $i => $stat)
							<tr>
								<td>{{ $i + 1 }}</td>
								<td><a href="{{ route('users.show', $stat->user_id) }}" class="blink">{{ $stat->user->first_name ?? '' }} {{ $stat->user->last_name ?? '' }}</a></td>
								<td class="text-center">
									@php $__d = in_array($season->direction ?? '', ['classic', 'beach'], true) ? $season->direction : 'classic'; $cr = $stat->user?->{$__d . '_rating'}; $crP = (bool) ($stat->user?->{$__d . '_rating_provisional'} ?? false); @endphp
									@if($cr !== null)<strong style="color:#E7612F"><x-info-tip :text="$crP ? __('players.rating_provisional_hint') : ''">@if($crP)≈@endif{{ number_format((float) $cr, 2, '.', '') }}</x-info-tip></strong>@else<span style="opacity:.3">—</span>@endif
								</td>
								<td class="text-center">{{ $stat->matches_played }}</td>
								<td class="text-center">{{ $stat->matches_won }}</td>
								<td class="text-center"><span class="wr">{{ number_format($stat->match_win_rate, 1) }}%</span></td>
								<td class="text-center">{{ $stat->sets_won }}:{{ $stat->sets_lost }}</td>
								<td class="text-center">
									@php $pd = $stat->points_scored - $stat->points_conceded; @endphp
									<span style="padding:0.2rem 1rem; border-radius: 0.6rem;" class="{{ $pd >= 0 ? 'alert-success' : 'alert-danger' }}">{{ $pd >= 0 ? '+' : '' }}{{ $pd }}</span>
								</td>
							</tr>
							@endforeach
						</tbody>
					</table>
				</div>
			</div>
			@endif
			
		</div>
	</div>

	<x-slot name="script">
	<script>
	(function () {
		if (!window.VolleyNative || !window.VolleyNative.isApp) return;
		var btn = document.getElementById('btn-share-season');
		if (!btn) return;
		btn.addEventListener('click', function () {
			window.VolleyNative.share({
				title: @json($season->name ?? ''),
				text: @json(__('seasons.share_season_text')),
				url: window.location.href
			});
		});
	})();
	</script>
	</x-slot>

</x-voll-layout>
