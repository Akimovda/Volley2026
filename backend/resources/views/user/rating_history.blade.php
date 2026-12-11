<x-voll-layout body_class="user-public-page">
	<x-slot name="title">{{ __('levelscheme.rating_history_title') }}</x-slot>
	<div class="container">
		<div class="ramka">
			<h1 class="-mt-05">{{ __('levelscheme.rating_history_title') }}</h1>
			<p><a href="{{ route('users.show', $user) }}" class="blink">← {{ trim(($user->last_name ?? '') . ' ' . ($user->first_name ?? '')) ?: $user->name }}</a></p>
			@php $__isAdm = auth()->user()->isAdmin(); $__fmt = fn($v) => $v === null ? '—' : number_format((float) $v, 2, '.', ''); @endphp
			@forelse($rows as $__a)
				<p class="f-14">
					{{ \Carbon\Carbon::parse($__a->created_at)->timezone(auth()->user()->timezone ?? 'Europe/Moscow')->format('d.m.Y H:i') }} ·
					{{ __('levelscheme.dir_' . $__a->direction) }}:
					@if($__a->action === 'confirm') {{ __('levelscheme.confirm_btn') }} ({{ $__fmt($__a->rating_after) }})
					@else {{ $__fmt($__a->rating_before) }} → {{ $__fmt($__a->rating_after) }} @endif
					· {{ $__a->set_by_name ?: __('levelscheme.rating_system') }}
					<span class="text-muted">({{ __('levelscheme.rating_src_' . $__a->source) }}@if($__a->action === 'revert'), {{ __('levelscheme.rating_revert_btn') }}@endif@if($__a->reverted_at), {{ __('levelscheme.rating_reverted_mark') }}@endif)</span>
					@if($__isAdm && \App\Services\PlayerRatingService::canRevert($__a))
						<form method="POST" action="{{ route('rating-adjustments.revert', $__a->id) }}" style="display:inline">@csrf<button type="submit" class="btn btn-small">{{ __('levelscheme.rating_revert_btn') }}</button></form>
					@endif
				</p>
			@empty
				<p class="f-14 text-muted">{{ __('levelscheme.rating_journal_none') }}</p>
			@endforelse
		</div>
	</div>
</x-voll-layout>
