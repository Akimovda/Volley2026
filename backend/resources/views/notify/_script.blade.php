<script>
window.vpnTexts = {
	hintIos: @json(__('notify_prompt.hint_ios')),
	hintAndroid: @json(__('notify_prompt.hint_android')),
	error: @json(__('notify_prompt.error'))
};
window.vpnUrls = {
	max: @json(route('profile.max.generate_link')),
	telegram: @json(route('profile.telegram.generate_link')),
	dismiss: @json(route('profile.notify_prompt.dismiss'))
};
</script>
<script src="/assets/notify-prompt.js?v=3" defer></script>
