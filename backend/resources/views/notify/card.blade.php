@auth
@if(app(\App\Services\NotifyPromptService::class)->shouldShowCard(auth()->user()))
@include('notify._styles')
<div class="vpn-card ramka" id="vpn-card">
	<p class="vpn-title">{{ __('notify_prompt.card_title') }}</p>
	<p class="vpn-text">{{ __('notify_prompt.text') }}</p>
	<p class="vpn-text">{{ __('notify_prompt.click_hint') }}</p>
	@include('notify._buttons', ['source' => 'card'])
	<div class="vpn-actions">
		<button type="button" class="btn btn-outline vpn-settings" data-vpn-settings hidden>{{ __('notify_prompt.open_settings') }}</button>
		<button type="button" class="vpn-later" data-vpn-dismiss>{{ __('notify_prompt.later') }}</button>
	</div>
	<p class="vpn-hint" data-vpn-settings-hint hidden></p>
</div>
@include('notify._script')
@endif
@endauth
