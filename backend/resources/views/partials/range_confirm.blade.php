@php($__rc = session('range_confirm'))
@if(is_array($__rc) && !empty($__rc['action']))
<div class="container range-confirm" style="margin-top:1rem">
	<div class="alert alert-warning" style="display:block">
		<div class="b-600">{{ $__rc['message'] }}</div>
		<form method="POST" action="{{ $__rc['action'] }}" class="mt-2" style="margin:0">
			@csrf
			@foreach(($__rc['fields'] ?? []) as $__k => $__v)
				<input type="hidden" name="{{ $__k }}" value="{{ $__v }}">
			@endforeach
			<input type="hidden" name="range_ok" value="1">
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
