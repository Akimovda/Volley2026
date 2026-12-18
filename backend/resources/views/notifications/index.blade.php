<x-voll-layout>
	
	@php
	$user = auth()->user();
	@endphp	
	
    <x-slot name="title">{{ __('notifications.page_title') }}</x-slot>
    <x-slot name="h1">{{ __('notifications.page_title') }}</x-slot>

	<x-slot name="breadcrumbs">
        <li itemprop="itemListElement" itemscope="" itemtype="http://schema.org/ListItem">
            <a href="{{ route('profile.dashboard') }}" itemprop="item">
                <span itemprop="name">{{ __('notifications.breadcrumb_profile') }}</span>
			</a>
            <meta itemprop="position" content="2">
		</li>
		<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
			<a href="{{ route('notifications.index') }}" itemprop="item">
				<span itemprop="name">{{ __('notifications.breadcrumb_self') }}</span>
			</a>
			<meta itemprop="position" content="3">
		</li>
	</x-slot>
	<x-slot name="t_description">{{ __('notifications.unread_count') }} <strong class="cd">{{ $unreadCount }}</strong></x-slot>
	
	
	
	<x-slot name="d_description">

		@if($unreadCount > 0)
		<div data-aos-delay="250" data-aos="fade-up" id="notif-read-all-wrap">
			<button type="button" data-notif-read-all class="mt-2 btn btn-outline-secondary">
				{{ __('notifications.mark_all_read') }}
			</button>
		</div>
		@endif

	</x-slot>	
	
    <div class="container">
        @if (session('status'))
		<div class="ramka">
			<div class="alert alert-success">
				{{ session('status') }}
			</div>
		</div>
        @endif
		
        @if (session('error'))
		<div class="ramka">
			<div class="alert alert-error">
				{{ session('error') }}
			</div>
		</div>
        @endif
		
		
        <div class="row">
			<div class="col-lg-4 col-xl-3 order-2 d-none d-lg-block">
				<div class="sticky">
					<div class="card-ramka">
						@include('profile._menu', [
						'menuUser'   => auth()->user(),
						'activeMenu' => 'notifications',
						])
					</div>
				</div>
			</div>
			<div class="col-lg-8 col-xl-9 order-1">		
				
				
				<div class="ramka">
					<h2 class="-mt-05">{{ __('notifications.inbox_h2') }}</h2>
					@forelse($notifications as $notification)
					@php
					$payload = is_array($notification->payload) ? $notification->payload : [];
					$isUnread = empty($notification->read_at);
					$type = (string) ($notification->type ?? '');
					$eventId = (int) ($payload['event_id'] ?? 0);
					$occurrenceId = (int) ($payload['occurrence_id'] ?? 0);
					$inviteId = (int) ($payload['invite_id'] ?? 0);
					$autoJoin = (bool) ($payload['auto_join_after_registration'] ?? false);
					$buttonUrl = (string) ($payload['button_url'] ?? '');
					$buttonText = (string) ($payload['button_text'] ?? '');
					@endphp
					
					
					<div id="notification-{{ $notification->id }}" class="card {{ !$loop->last ? 'mb-2' : '' }}">
						<div class="d-flex between fvc mb-1">
							<div>
								<div class="b-600">							
									@if($isUnread)
									<span class="emo">🔴</span>
									@endif
									{{ $notification->title }}
								</div>
							</div>
							<div>
								<div class="text-right f-16">
									@php
										$notifDt = \App\Support\DateTime::utcToLocal($notification->created_at, $userTz);
									@endphp
									{{ $notifDt?->format('d.m.Y H:i') }}
									<span class="text-muted f-12">{{ $notifDt?->format('T') }}</span>
								</div>
								
							</div>						
						</div>
						<div class="row">
							<div class="col-sm-10">		
								@php
								$notifImg = (string) ($payload['image_url'] ?? '');
								$notifImg = preg_match('~^https://~i', $notifImg) ? $notifImg : '';
								@endphp
								<div class="notif-row-text">
									@if(!empty($notification->body))
									@php
									$bodyText = (string) $notification->body;
									$playerName = trim((string) ($payload['player_name'] ?? ''));
									$playerUrl = trim((string) ($payload['player_profile_url'] ?? ''));
									if ($type === 'organizer_player_registered' && $playerName !== '' && \App\Support\NotifLinks::isOurUrl($playerUrl)) {
									    $bodyText = str_replace($playerName, \App\Support\NotifLinks::link($playerName, $playerUrl), $bodyText);
									}
									$message = \App\Support\NotifLinks::toHtml($bodyText, __('notifications.follow_link'));
									@endphp
									{!! $message !!}
									@endif
								</div>
								{{-- Список всегда «раскрыт»: картинка под текстом на всю ширину, пропорции сохраняются; до загрузки — плейсхолдер 16:9, чтобы текст не прыгал --}}
								@if($notifImg !== '')
								<div class="notif-img-wrap">
									<img src="{{ $notifImg }}" alt="" class="notif-img-full" loading="lazy" data-notif-full="{{ $notifImg }}" role="button" tabindex="0"
										onload="if(this.naturalWidth&&this.naturalHeight){this.parentNode.style.aspectRatio=Math.min(Math.max(this.naturalWidth/this.naturalHeight,0.625),2.4)}">
								</div>
								@endif


								@if($type === 'group_invite' && $eventId > 0 && $inviteId > 0)
								<div class="mt-2 d-flex gap-2 flex-wrap">
									<a href="/events/{{ $eventId }}{{ $occurrenceId ? '?occurrence=' . $occurrenceId : '' }}" class="btn btn-outline-primary">
										{{ __('notifications.btn_open_event') }}
									</a>

									@if(!$autoJoin)
									<form method="POST" action="{{ route('events.group.accept', ['event' => $eventId, 'invite' => $inviteId]) }}">
										@csrf
										<button type="submit" class="btn">
											{{ __('notifications.btn_accept') }}
										</button>
									</form>
									@endif

									<form method="POST" action="{{ route('events.group.decline', ['event' => $eventId, 'invite' => $inviteId]) }}">
										@csrf
										<button type="submit" class="btn btn-outline-secondary">
											{{ __('notifications.btn_decline') }}
										</button>
									</form>
								</div>

								@if($autoJoin)
								<div class="alert alert-info mt-2 mb-0">
									{{ __('notifications.auto_join_hint') }}
								</div>
								@endif

								@elseif($eventId > 0)
								<div class="mt-2">
									<a href="/events/{{ $eventId }}{{ $occurrenceId ? '?occurrence=' . $occurrenceId : '' }}" class="btn btn-outline-primary">
										{{ $buttonText ?: __('notifications.btn_open_event') }}
									</a>
								</div>

								@elseif($buttonUrl !== '')
								<div class="mt-2">
									<a href="{{ $buttonUrl }}" class="btn btn-outline-primary">
										{{ $buttonText ?: __('notifications.btn_open_event') }}
									</a>
								</div>
								@endif						
								
								
							</div>	
							
							<div class="col-sm-2 text-right f-0">

								@if($isUnread)
								<button type="button"
									data-notif-read="{{ $notification->id }}"
									class="mr-1 icon-eye btn btn-svg"></button>
								@endif

								<button type="button"
									data-notif-delete="{{ $notification->id }}"
									data-title="{{ __('notifications.delete_title') }}"
									data-confirm="{{ __('notifications.btn_delete_yes') }}"
									data-cancel="{{ __('notifications.btn_delete_no') }}"
									class="icon-delete btn btn-danger btn-svg"></button>

							</div>						
						</div>		
						
						
					</div>
					
					@empty
					
					<div class="alert alert-info">
						{{ __('notifications.empty_list') }}
					</div>
					
					@endforelse
					
				</div>
			</div> 	
		</div> 		
		{{ $notifications->links() }}
	</div>

<script>
(function () {
    // Картинка уведомления: миниатюра справа, по тапу — крупно (закрытие: тап, крестик, Esc)
    function openFull(src) {
        var box = document.createElement('div');
        box.className = 'notif-lightbox';
        var img = document.createElement('img');
        img.src = src; img.alt = '';
        var x = document.createElement('button');
        x.type = 'button'; x.className = 'notif-lightbox-x'; x.setAttribute('aria-label', 'Close'); x.textContent = '\u00d7';
        function close() { box.remove(); document.removeEventListener('keydown', onKey); }
        function onKey(e) { if (e.key === 'Escape') close(); }
        box.addEventListener('click', close);
        document.addEventListener('keydown', onKey);
        box.appendChild(img); box.appendChild(x);
        document.body.appendChild(box);
    }
    document.addEventListener('click', function (e) {
        var t = e.target.closest('[data-notif-full]');
        if (!t) return;
        e.preventDefault();
        openFull(t.getAttribute('data-notif-full'));
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        var t = e.target.closest && e.target.closest('[data-notif-full]');
        if (t) openFull(t.getAttribute('data-notif-full'));
    });

    function getXsrfToken() {
        var m = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
        return m ? decodeURIComponent(m[1]) : '';
    }

    function apiFetch(method, url, onSuccess) {
        fetch(url, {
            method: method,
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-XSRF-TOKEN': getXsrfToken() }
        }).then(function (r) {
            if (r.ok) onSuccess();
        }).catch(function () {});
    }

    function refreshBadge() {
        fetch('/api/notifications/unread-count', {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        }).then(function (r) { return r.ok ? r.json() : null; })
          .then(function (d) {
            if (!d) return;
            var badge = document.querySelector('.notificationsUnread');
            if (badge) {
                if (d.count > 0) { badge.textContent = d.count > 99 ? '99+' : d.count; }
                else { badge.style.display = 'none'; }
            }
            var cdEl = document.querySelector('.cd');
            if (cdEl) cdEl.textContent = d.count;
        }).catch(function () {});
    }

    // Прочитать одно уведомление
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-notif-read]');
        if (!btn) return;
        e.preventDefault();
        var id = btn.getAttribute('data-notif-read');
        apiFetch('POST', '/api/notifications/' + id + '/read', function () {
            var card = document.getElementById('notification-' + id);
            if (card) { var emo = card.querySelector('.emo'); if (emo) emo.remove(); }
            btn.remove();
            refreshBadge();
        });
    });

    // Удалить уведомление
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-notif-delete]');
        if (!btn) return;
        e.preventDefault();
        var id    = btn.getAttribute('data-notif-delete');
        var title = btn.getAttribute('data-title')   || '';
        var yes   = btn.getAttribute('data-confirm') || '{{ __('notifications.btn_delete_yes') }}';
        var no    = btn.getAttribute('data-cancel')  || '{{ __('notifications.btn_delete_no') }}';
        swal({ title: title, icon: 'warning',
            buttons: { cancel: { text: no, value: null, visible: true },
                       confirm: { text: yes, value: true, className: 'btn btn-danger' } }
        }).then(function (ok) {
            if (!ok) return;
            apiFetch('DELETE', '/api/notifications/' + id, function () {
                var card = document.getElementById('notification-' + id);
                if (card) card.remove();
                refreshBadge();
            });
        });
    });

    // Прочитать все
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-notif-read-all]');
        if (!btn) return;
        e.preventDefault();
        apiFetch('POST', '/api/notifications/read-all', function () {
            document.querySelectorAll('.emo').forEach(function (el) { el.remove(); });
            document.querySelectorAll('[data-notif-read]').forEach(function (el) { el.remove(); });
            var wrap = document.getElementById('notif-read-all-wrap');
            if (wrap) wrap.remove();
            refreshBadge();
        });
    });
})();
</script>
</x-voll-layout>
