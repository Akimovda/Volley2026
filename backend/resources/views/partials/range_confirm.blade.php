@php($__rc = session('range_confirm'))
@if(is_array($__rc) && !empty($__rc['action']))
<div class="container range-confirm" style="margin-top:1rem">
	<div class="alert alert-warning" style="display:block">
		@if(!empty($__rc['items']))
			<div class="b-600">{{ __('levelscheme.manual_warn_team_head') }}</div>
		@else
			<div class="b-600">{{ $__rc['message'] ?? '' }}</div>
		@endif
		<form method="POST" action="{{ $__rc['action'] }}" class="mt-2" style="margin:0">
			@csrf
			@foreach(($__rc['fields'] ?? []) as $__k => $__v)
				<input type="hidden" name="{{ $__k }}" value="{{ $__v }}">
			@endforeach
			<input type="hidden" name="range_ok" value="1">
			@foreach(($__rc['items'] ?? []) as $__it)
				<div class="f-14" style="margin:.5rem 0">
					<div>{{ $__it['message'] }}</div>
					@if(!empty($__it['confirm_value']))
						<label class="f-14" style="display:flex;gap:.5rem;align-items:center;margin-top:.25rem">
							<input type="checkbox" name="confirm_rating_users[]" value="{{ $__it['user_id'] }}">
							<span>{{ __('levelscheme.manual_confirm_rating', ['value' => number_format((float) $__it['confirm_value'], 2, '.', '')]) }}</span>
						</label>
					@endif
				</div>
			@endforeach
			@if(!empty($__rc['confirm_value']))
				<label class="f-14" style="display:flex;gap:.5rem;align-items:center;margin:.5rem 0">
					<input type="checkbox" name="confirm_rating" value="1">
					<span>{{ __('levelscheme.manual_confirm_rating', ['value' => number_format((float) $__rc['confirm_value'], 2, '.', '')]) }}</span>
				</label>
			@endif
			<div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
				<button type="submit" class="btn btn-small">{{ __('levelscheme.manual_add_anyway') }}</button>
				<button type="button" class="btn btn-secondary btn-small" onclick="this.closest('.range-confirm').remove()">{{ __('levelscheme.manual_add_cancel') }}</button>
			</div>
		</form>
	</div>
</div>
@endif
