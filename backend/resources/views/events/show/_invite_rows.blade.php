@forelse($items as $it)
@php
	$u = $it['user'];
	$nm = trim(($u->last_name ?? '') . ' ' . ($u->first_name ?? '')) ?: ($u->name ?: ('#' . $u->id));
	// подпись: по геопозиции «📍 ~N км»; играет на другой площадке рядом «~N км»; иначе город из профиля
	if ($it['source'] === 'geo' && $it['km'] !== null) { $cap = __('invite_window.cap_geo', ['n' => \App\Services\InviteCandidatesService::roundKm($it['km'])]); }
	elseif ($it['source'] === 'area' && !$it['same_venue'] && $it['km'] !== null) { $cap = __('invite_window.cap_km', ['n' => \App\Services\InviteCandidatesService::roundKm($it['km'])]); }
	else { $cap = (string) ($it['city_name'] ?? ''); }
@endphp
<label class="invw-row" data-uid="{{ $u->id }}">
	<input type="checkbox" class="invw-chk" value="{{ $u->id }}" data-name="{{ $nm }}">
	<img class="invw-ava" src="{{ $u->profile_photo_url }}" alt="" loading="lazy" width="40" height="40">
	<span class="invw-main">
		<span class="invw-name">{{ $nm }}</span>
		@if($cap !== '')<span class="invw-cap">{{ $cap }}</span>@endif
	</span>
	<span class="invw-pill"><x-level-pill :user="$u" :dir="$dir" :scope="$scope" /><x-rating-badge :user="$u" :dir="$dir" /></span>
</label>
@empty
<p class="invw-empty">{{ __('invite_window.empty') }}</p>
@endforelse
