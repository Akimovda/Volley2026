{{-- Кнопки подключения: MAX, затем Telegram. $source: card | after_signup --}}
<div class="vpn-btns">
	<button type="button" class="btn vpn-btn" data-vpn-connect="max" data-vpn-source="{{ $source }}"><span class="vpn-ico"><x-ico name="max" size="1.6rem" /></span>MAX</button>
	<button type="button" class="btn vpn-btn" data-vpn-connect="telegram" data-vpn-source="{{ $source }}"><span class="vpn-ico"><x-ico name="telegram" size="1.6rem" /></span>Telegram</button>
</div>
