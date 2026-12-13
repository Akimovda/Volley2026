{{-- «Оценка уровня игроками» на публичном профиле: оба направления, шкала контекста ($levelScope), 8 уровней.
     Параметры: $user, $isSelf, $levelScope, $classicVotes, $beachVotes, $classicAvg, $beachAvg, $myClassicVote, $myBeachVote --}}
@php
	$__lvNums = level_numbers();
	$__lvN = count($__lvNums);
	$__lvDirs = [
		'classic' => ['title' => 'Классический волейбол', 'votes' => $classicVotes, 'avg' => $classicAvg, 'mine' => $myClassicVote],
		'beach'   => ['title' => 'Пляжный волейбол',      'votes' => $beachVotes,   'avg' => $beachAvg,   'mine' => $myBeachVote],
	];
@endphp
<div class="ramka">
	{{-- Свёрнут по умолчанию, состояние не запоминаем: виден заголовок с подписью и стрелка --}}
	<details class="lvv-det">
		<summary class="lvv-sum">
			<span class="lvv-sum-t"><h2 class="-mt-05 h2-ico lvv-h"><x-ico name="chart" size="1.2em" /> {{ __('profile.lv_title') }}</h2><small class="f-14" style="opacity:.7">{{ __('profile.lv_note') }}</small></span>
		</summary>
	<div class="row mt-1">
		@foreach($__lvDirs as $__dk => $__d)
			@php
				$__avg = $__d['avg'];
				$__avgLevel = is_null($__avg) ? null : max(1, min($__lvN, (int) round($__avg)));
				// позиция флажка: уровень n занимает долю [(n-1)/N, n/N] полосы; ограничено краями полосы
				$__pct = is_null($__avg) ? 0 : max(0, min(100, (($__avg - 0.5) / $__lvN) * 100));
			@endphp
			<div class="col-md-6">
				<div class="card">
					<p class="b-600 mb-1">{{ $__d['title'] }}</p>

					@if(auth()->check() && !$isSelf)
						<form method="POST" action="{{ route('user.vote', $user->id) }}">
							@csrf
							<input type="hidden" name="direction" value="{{ $__dk }}">
							<div class="f-16">
								@if($__d['mine']) {{ __('profile.lv_my') }}: <strong>{{ level_name($__d['mine'], $levelScope) }}</strong>
								@else {{ __('profile.lv_choose') }} @endif
							</div>
							<div class="d-flex flex-wrap gap-1 mb-2 mt-2 lv-vote-row">
								@foreach($__lvNums as $__l)
									<button type="submit" name="level" value="{{ $__l }}"
										class="lv-vote-btn {{ $__d['mine'] == $__l ? 'is-mine' : '' }}"
										style="background: {{ level_color($__l, $levelScope) }}"
										title="{{ $__l }} — {{ level_name($__l, $levelScope) }}"
										aria-label="{{ level_name($__l, $levelScope) }}">{{ $__l }}</button>
								@endforeach
							</div>
						</form>
					@elseif($isSelf)
						<div class="mb-1">{{ __('profile.lv_self') }}</div>
					@else
						<div class="mb-1"><a href="{{ route('login') }}">{{ __('profile.lv_login') }}</a> {{ __('profile.lv_login_tail') }}</div>
					@endif

					@if(!is_null($__avg))
						<div>
							<div class="d-flex between mb-1 f-16">
								<span><span class="b-600 cd">{{ $__d['votes']->count() }}</span> {{ trans_choice('profile.lv_votes_n', $__d['votes']->count()) }}</span>
								<span>{{ __('profile.lv_avg') }}: <span class="b-600 cd">{{ level_name($__avgLevel, $levelScope) }}</span></span>
							</div>
							<div class="gradient-indicator">
								<div class="gradient-bar">
									@foreach($__lvNums as $__l)
										<div style="flex:1; background: {{ level_color($__l, $levelScope) }};"></div>
									@endforeach
								</div>
								<div class="gradient-overlay-light" style="left: {{ $__pct }}%;"></div>
								<div class="gradient-marker" style="left: clamp(1.8rem, {{ $__pct }}%, calc(100% - .2rem));"><div class="gradient-marker-line"></div></div>
							</div>
						</div>
					@else
						<div class="mt-1">{{ __('profile.lv_none') }}</div>
					@endif
				</div>
			</div>
		@endforeach
	</div>
	</details>
</div>
