{{-- Карточки режима «Игры рядом со мной» (POST /events/nearby): те же карточки, что в ленте; подпись «~N км» — в _card.blade.php по $occ->nearby_km --}}
@php
	// контекст карточки (как в events/index.blade.php)
	$userTz        = \App\Support\DateTime::effectiveUserTz(auth()->user());
	$userHasCityTz = !is_null(auth()->user()?->city?->timezone);
	$nowUtc        = \Illuminate\Support\Carbon::now('UTC');
	$fmtDate = function ($occ) use ($userTz, $userHasCityTz) {
		$eventTz = $occ->timezone ?: ($occ->event?->timezone ?: 'UTC');
		$effectiveTz = $userHasCityTz ? $userTz : $eventTz;
		$sUser = $occ->starts_at ? \Illuminate\Support\Carbon::parse($occ->starts_at, 'UTC')->setTimezone($effectiveTz) : null;
		if (!$sUser) {
			return ['date' => '—', 'time' => '—', 'tz' => $effectiveTz, 'tzLabel' => $effectiveTz, 'eventTz' => $eventTz];
		}
		return ['date' => $sUser->format('d.m.Y'), 'time' => $sUser->format('H:i'), 'tz' => $effectiveTz,
			'tzLabel' => $sUser->format('T') . ' (UTC' . $sUser->format('P') . ')', 'eventTz' => $eventTz];
	};
	$trainersById   = [];
	$usersById      = [];
	$trainerColumn  = null;
	$trainerIconUrl = asset('icons/trainer.png');
	$__card = (array) ($card ?? []);
@endphp
@if(count($occurrences) === 0)
<div class="nearby-empty">{{ __('events.nearby_empty') }}</div>
@else
<div class="row mb-0">
	@foreach($occurrences as $occ)
	@include('events._card', array_merge($__card, ['occ' => $occ, 'cardLinkOnly' => false]))
	@endforeach
</div>
@endif
