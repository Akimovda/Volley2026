<x-voll-layout body_class="tournament-played-page">
	<x-slot name="title">{{ __('tournaments.played_page_title') }} — {{ $event->title }}</x-slot>
	<x-slot name="h1">{{ __('tournaments.played_page_title') }}</x-slot>

	<div class="container">
		@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
		<div class="ramka">
			<p class="mb-2">{{ __('tournaments.played_page_hint') }}</p>
			@if($matches->isEmpty())
				<div class="card p-3">{{ __('tournaments.played_none') }}</div>
			@else
			<form method="POST" action="{{ route('tournament.played.save', ['event' => $event->id, 'occurrence' => $occurrenceId]) }}" id="playedForm">
				@csrf
				@foreach($matches as $m)
				<div class="card played-match" data-match="{{ $m->id }}">
					<div class="b-700 f-18 mb-1">
						{{ __('tournaments.played_match') }} {{ $m->match_number }}
						@if(in_array($m->id, $pending, true))<span class="score-pill score-pill--orange">⚠</span>@endif
					</div>
					@foreach(['home' => $m->team_home_id, 'away' => $m->team_away_id] as $side => $tid)
					<div class="mb-2" data-team="{{ $tid }}">
						<div class="d-flex between fvc mb-1" style="gap:1rem;flex-wrap:wrap">
							<div class="b-600">{{ $side === 'home' ? ($m->teamHome->name ?? '') : ($m->teamAway->name ?? '') }}
								@if(isset($protocol[$m->id][$tid]))<span class="score-pill score-pill--green" title="{{ __('tournaments.played_protocol_hint') }}">{{ __('tournaments.played_protocol_known') }}</span>@elseif(isset($auto[$m->id][$tid]))<span class="score-pill score-pill--green" title="{{ __('tournaments.played_auto_hint') }}">{{ __('tournaments.played_auto_known', ['n' => $auto[$m->id][$tid]]) }}</span>@endif
							</div>
							<button type="button" class="btn btn-secondary played-same" data-team="{{ $tid }}" data-match="{{ $m->id }}">{{ __('tournaments.played_same') }}</button>
						</div>
						<div class="played-list">
							@foreach($rosters[$tid] as $uid => $nm)
							<label class="played-item">
								<input type="checkbox" name="m[{{ $m->id }}][{{ $side }}][]" value="{{ $uid }}" data-uid="{{ $uid }}" @checked(in_array($uid, $state[$m->id][$side] ?? [], true))>
								<span>{{ $nm }}</span>
							</label>
							@endforeach
						</div>
					</div>
					@endforeach
					@php $__max = \App\Services\MatchPlayedService::maxSets($m); $__bySet = !empty($setsState[$m->id]); @endphp
					@if($__max > 1)
					<label class="played-item mb-1" style="display:inline-flex">
						<input type="checkbox" name="by_set[{{ $m->id }}]" value="1" class="played-byset" data-match="{{ $m->id }}" @checked($__bySet)>
						<span>{{ __('tournaments.played_by_set') }}</span>
					</label>
					<div class="played-sets" data-sets-of="{{ $m->id }}" @if(!$__bySet) hidden @endif>
						@for($n = 1; $n <= $__max; $n++)
						<div class="mb-2"><div class="b-600 mb-1">{{ __('tournaments.played_set_n', ['n' => $n]) }}</div>
						@foreach(['home' => $m->team_home_id, 'away' => $m->team_away_id] as $side => $tid)
							<div class="f-14 mb-1" style="opacity:.7">{{ $side === 'home' ? ($m->teamHome->name ?? '') : ($m->teamAway->name ?? '') }}</div>
							<div class="played-list mb-1">
								@foreach($rosters[$tid] as $uid => $nm)
								<label class="played-item"><input type="checkbox" name="ms[{{ $m->id }}][{{ $n }}][{{ $side }}][]" value="{{ $uid }}" @checked(in_array($uid, $setsState[$m->id][$side][$n] ?? $state[$m->id][$side] ?? [], true)) @disabled(!$__bySet)><span>{{ $nm }}</span></label>
								@endforeach
							</div>
						@endforeach
						</div>
						@endfor
					</div>
					@endif
				</div>
				@endforeach
				<button type="submit" class="btn btn-primary w-100">{{ __('tournaments.played_save') }}</button>
			</form>
			@endif
		</div>
	</div>

	<script>
	(function () {
		var form = document.getElementById('playedForm');
		if (!form) return;
		form.addEventListener('change', function (e) {
			var t = e.target.closest('.played-byset');
			if (!t) return;
			var box = form.querySelector('[data-sets-of="' + t.getAttribute('data-match') + '"]');
			box.hidden = !t.checked;
			box.querySelectorAll('input[type=checkbox]').forEach(function (c) { c.disabled = !t.checked; });
		});
		form.addEventListener('click', function (e) {
			var btn = e.target.closest('.played-same');
			if (!btn) return;
			var team = btn.getAttribute('data-team'), src = btn.getAttribute('data-match');
			var chosen = {};
			form.querySelectorAll('.played-match[data-match="' + src + '"] [data-team="' + team + '"] input[type=checkbox]').forEach(function (c) { chosen[c.value] = c.checked; });
			form.querySelectorAll('.played-match [data-team="' + team + '"] input[type=checkbox]').forEach(function (c) {
				if (c.value in chosen) c.checked = chosen[c.value];
			});
		});
	})();
	</script>
</x-voll-layout>
