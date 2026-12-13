@forelse($items as $it)
@php
	$u = $it['user'];
	$nm = trim(($u->last_name ?? '') . ' ' . ($u->first_name ?? '')) ?: ($u->name ?: ('#' . $u->id));
	if ($it['source'] === 'geo' && $it['km'] !== null) { $cap = __('invite_window.cap_geo', ['n' => \App\Services\InviteCandidatesService::roundKm($it['km'])]); }
	elseif ($it['same_venue']) { $cap = __('invite_window.cap_venue'); }
	elseif ($it['source'] === 'area' && $it['km'] !== null) { $cap = __('invite_window.cap_km', ['n' => \App\Services\InviteCandidatesService::roundKm($it['km'])]); }
	elseif ($it['city_name'] !== '') { $cap = $it['city_name']; }
	else { $cap = ''; }
@endphp
<label class="invw-row" data-uid="{{ $u->id }}">
	<input type="checkbox" class="invw-chk" value="{{ $u->id }}" data-name="{{ $nm }}">
	<img class="invw-ava" src="{{ $u->profile_photo_url }}" alt="" loading="lazy" width="40" height="40">
	<span class="invw-main">
		<span class="invw-name">{{ $nm }}</span>
		@if($cap !== '')<span class="invw-cap">{{ $cap }}</span>@endif
	</span>
	<span class="invw-pill"><x-level-pill :user="$u" :dir="$dir" :scope="$scope" /></span>
</label>
@empty
<p class="invw-empty">{{ __('invite_window.empty') }}</p>
@endforelse
