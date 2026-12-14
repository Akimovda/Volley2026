@php
	// «Кто играл»: по умолчанию отмечены все заявленные; если состав уже сохраняли — текущие отметки.
	$__pl = [];
	if ($match->team_home_id && $match->team_away_id && ($stage->type ?? null) !== 'king_beach' && !$match->is_tiebreaker) {
		foreach (['home' => $match->team_home_id, 'away' => $match->team_away_id] as $__side => $__tid) {
			$__roster = \App\Services\MatchPlayedService::roster((int) $__tid);
			$__sel = \App\Services\MatchPlayedService::marked($match->id, (int) $__tid) ?? \App\Services\MatchPlayedService::teamDefault((int) $__tid) ?? $__roster->keys()->all();
			$__sets = \App\Services\MatchPlayedService::markedSets($match->id, (int) $__tid);
			$__pl[$__side] = ['sets' => $__sets, 'name' => $__side === 'home' ? ($match->teamHome->name ?? '') : ($match->teamAway->name ?? ''), 'roster' => $__roster, 'sel' => $__sel];
		}
	}
@endphp
@php
	$__maxSets = $__pl ? \App\Services\MatchPlayedService::maxSets($match) : 1;
	$__bySet = $__pl && (!empty($__pl['home']['sets']) || !empty($__pl['away']['sets']));
@endphp
@if($__pl)
<div class="card p-3 mt-2 played-block" data-played-block>
	<div class="b-700 f-18 mb-1">{{ __('tournaments.played_title') }}</div>
	<p class="f-14 mb-2" style="opacity:.75">{{ __('tournaments.played_hint') }}</p>
	@foreach($__pl as $__side => $__t)
	<div class="mb-2">
		<div class="b-600 mb-1">{{ $__t['name'] }}</div>
		<div class="played-list">
			@foreach($__t['roster'] as $__uid => $__nm)
			<label class="played-item">
				<input type="checkbox" name="played[{{ $__side }}][]" value="{{ $__uid }}" @checked(in_array($__uid, $__t['sel'], true))>
				<span>{{ $__nm }}</span>
			</label>
			@endforeach
		</div>
	</div>
	@endforeach
	@if($__maxSets > 1)
	<label class="played-item mb-1" style="display:inline-flex">
		<input type="checkbox" name="played_by_set" value="1" data-played-byset @checked($__bySet)>
		<span>{{ __('tournaments.played_by_set') }}</span>
	</label>
	<div class="played-sets" data-played-sets @if(!$__bySet) hidden @endif>
		@for($__n = 1; $__n <= $__maxSets; $__n++)
		<div class="mb-2">
			<div class="b-600 mb-1">{{ __('tournaments.played_set_n', ['n' => $__n]) }}</div>
			@foreach($__pl as $__side => $__t)
			<div class="f-14 mb-1" style="opacity:.7">{{ $__t['name'] }}</div>
			<div class="played-list mb-1">
				@foreach($__t['roster'] as $__uid => $__nm)
				<label class="played-item">
					<input type="checkbox" name="played_sets[{{ $__n }}][{{ $__side }}][]" value="{{ $__uid }}" @checked(in_array($__uid, $__t['sets'][$__n] ?? $__t['sel'], true)) @disabled(!$__bySet)>
					<span>{{ $__nm }}</span>
				</label>
				@endforeach
			</div>
			@endforeach
		</div>
		@endfor
	</div>
	<script>
	(function () {
		var blk = document.currentScript.closest('[data-played-block]');
		var tg = blk.querySelector('[data-played-byset]'), box = blk.querySelector('[data-played-sets]');
		tg.addEventListener('change', function () {
			box.hidden = !tg.checked;
			box.querySelectorAll('input[type=checkbox]').forEach(function (c) { c.disabled = !tg.checked; });
		});
	})();
	</script>
	@endif
</div>
@endif
