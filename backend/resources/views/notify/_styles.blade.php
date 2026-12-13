<style>
	.vpn-card, .vpn-line { border: 1px solid var(--border, #e2e8f0); border-radius: 1.2rem; padding: 1.2rem 1.4rem; margin: 0 0 1.2rem; background: var(--bg-card, rgba(37,99,235,.06)); }
	.vpn-title { font-weight: 600; margin: 0 0 .4rem; }
	.vpn-text { margin: 0 0 .8rem; opacity: .85; }
	.vpn-btns { display: flex; flex-wrap: wrap; gap: .8rem; }
	.vpn-btn { display: inline-flex; align-items: center; gap: .6rem; min-height: 4.4rem; }
	.vpn-ico { display: inline-block; width: 1.6rem; height: 1.6rem; flex: none; }
	.vpn-actions { display: flex; flex-wrap: wrap; gap: .8rem; margin-top: .8rem; align-items: center; }
	.vpn-later { min-height: 4.4rem; background: none; border: 0; text-decoration: underline; cursor: pointer; color: inherit; opacity: .7; padding: 0 .4rem; }
	.vpn-hint { margin: .6rem 0 0; font-size: 1.3rem; opacity: .8; }
	html.is-app .vpn-card { display: none; }
	html.is-app .vpn-card.vpn-app-show { display: block; }
	.vpn-only-ios, .vpn-only-android { display: none; }
</style>
