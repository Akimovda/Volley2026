{{-- «+ Пригласить игроков» — открывает окно приглашения (#invite-modal, fancybox inline, открывает скрипт окна). Скрыта, пока игрок не записан (после записи показывает скрипт страницы). --}}
<style>
	.pl-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .4rem 1.6rem; }
	.pl-head h2 { margin-bottom: 0; }
	.invite-link { display: inline-flex; align-items: center; gap: .6rem; min-height: 4.4rem; color: inherit; font: inherit; text-decoration: none; cursor: pointer; }
	.invite-link svg { flex: none; color: #247f1c; }
	body.dark .invite-link svg { color: #8bde9b; }
</style>
<a href="javascript:;" id="invite-open-link" class="invite-link" role="button" @if(!$visible) style="display:none" @endif>
	<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
	<span>{{ __('invite_window.link') }}</span>
</a>
