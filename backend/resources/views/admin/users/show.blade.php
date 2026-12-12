{{-- resources/views/admin/users/show.blade.php --}}
<x-voll-layout body_class="admin-users-show">
    
    {{-- =========================
	ЗАГОЛОВКИ И МЕТАДАННЫЕ
    ========================== --}}
    <x-slot name="title">
        {{ __('admin.show_title') }} #{{ $user->id }} — {{ $user->name }}
	</x-slot>
    
    <x-slot name="h1">
		{{ $user->name }}
	</x-slot>  
    <x-slot name="h2">
		#{{ $user->id }}
	</x-slot>
	<x-slot name="t_description">
        {{ __('admin.show_breadcrumb') }}
	</x-slot>   
    {{-- Крошки --}}
    <x-slot name="breadcrumbs">
		<li itemprop="itemListElement" itemscope="" itemtype="http://schema.org/ListItem">
			<a href="{{ route('admin.dashboard') }}" itemprop="item"><span itemprop="name">{{ __('admin.breadcrumb_dashboard') }}</span></a>
			<meta itemprop="position" content="2">
		</li>	
        <li itemprop="itemListElement" itemscope="" itemtype="http://schema.org/ListItem">
            <a href="{{ route('admin.users.index') }}" itemprop="item">
                <span itemprop="name">{{ __('admin.users_breadcrumb_users') }}</span>
			</a>
            <meta itemprop="position" content="3">
		</li>
        <li itemprop="itemListElement" itemscope="" itemtype="http://schema.org/ListItem">
            <a href="#" itemprop="item">
                <span itemprop="name">{{ $user->name }}</span>
			</a>
            <meta itemprop="position" content="4">
		</li>		
	</x-slot>
    
    {{-- =========================
	ОСНОВНОЙ КОНТЕНТ
    ========================== --}}
    <div class="container">
        
        {{-- =========================
		FLASH / ERRORS
        ========================== --}}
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
                <strong>{{ __('admin.show_error_label') }}</strong> {{ session('error') }}
			</div>
		</div>	
        @endif
		
        @if ($errors->any())
		<div class="ramka">	
            <div class="alert alert-error">
                <strong>{{ __('admin.errors_title') }}</strong>
                <ul class="mt-2 mb-0">
                    @foreach ($errors->all() as $e)
					<li>{{ $e }}</li>
                    @endforeach
				</ul>
			</div>
		</div>	
        @endif
        
        {{-- Основная сетка --}}
        <div class="row">
            {{-- =========================
			ЛЕВАЯ КОЛОНКА (основная информация)
            ========================== --}}
            <div class="col-lg-8">
                
                {{-- Карточка профиля --}}
                <div class="ramka">
                    <h2 class="-mt-05">Профиль</h2>
                    <div class="card-body">
                        <div class="d-flex gap-1 fvc">
							<div class="avatar-small">
								<img src="{{ $user->profile_photo_url }}" 
								alt="avatar">
							</div>
                            <div>
                                <div class="fw-bold fs-5">{{ $user->name }}</div>
                                <div class="text-muted">
                                    {{ $user->email }}
								</div>
                                <div class="small text-muted mt-1">
                                    Регистрация: {{ $user->created_at?->format('Y-m-d H:i') ?? '—' }}
								</div>
                                @php
								$isAnonymizedEmail = is_string($user->email) && preg_match('/^deleted_\d+@deleted\.volleyplay\.club$/', $user->email);
								$isDeleted = $user->deleted_at || $isAnonymizedEmail;
                                @endphp
                                @if($isDeleted)
                                <div class="small text-danger fw-bold mt-1">
                                    🗑 DELETED:
                                    @if($user->deleted_at)
									{{ \Carbon\Carbon::parse($user->deleted_at)->format('Y-m-d H:i') }}
                                    @else
									анонимизирован (дата не сохранена), последнее обновление {{ $user->updated_at?->format('Y-m-d H:i') ?? '—' }}
                                    @endif
								</div>
                                @endif
                                @if($user->merged_into_user_id)
                                <div class="small text-warning mt-1">
                                    🔀 Объединён с пользователем
                                    <a class="blink" href="{{ route('admin.users.show', $user->merged_into_user_id) }}">#{{ $user->merged_into_user_id }}</a>
								</div>
                                @endif
							</div>
						</div>
						
                        <div class="mt-1">
                            <div><strong>Имя/Фамилия:</strong> {{ $user->last_name }} {{ $user->first_name }}</div>
                            <div>
                                <strong>Телефон:</strong> {{ $user->phone ?? '—' }}
                                @if($user->phone && $user->phone_verified_at)
                                <span class="text-success ms-1" title="Телефон подтверждён {{ $user->phone_verified_at?->format('Y-m-d H:i') }}">✓</span>
                                @endif
							</div>
                            <div><strong>Пароль:</strong> {{ !empty($user->password) ? 'установлен' : '—' }}</div>
						</div>
                        <ul class="list mt-1">
							<li><a class="blink" href="/user/{{ $user->id }}">Публичный профиль пользователя</a></li>						
							<li><a class="blink" href="/profile/complete?user_id={{ $user->id }}">Редактировать данные пользователя</a></li>
							<li><a class="blink" href="/user/photos?user_id={{ $user->id }}">Редактировать фото пользователя</a></li>                           
						</ul>						
					</div>
				</div>
				
				{{-- Карточка провайдеров OAuth --}}
				<div class="ramka">
					<h2 class="-mt-05">Провайдеры OAuth</h2>
					<div class="card-body">
						<div class="small">
							{{-- Telegram --}}
							<div class="mb-2">
								<span class="text-muted" style="min-width:80px; display:inline-block;">Telegram:</span>
								<strong>{{ $user->telegram_id ? '✅' : '—' }}</strong>
								@if($user->telegram_username)
								<span class="text-muted">(@{{ $user->telegram_username }})</span>
								@endif
								@if($user->telegram_id)
								<span class="text-muted ms-2">id: {{ $user->telegram_id }}</span>
								@endif
							</div>
							
							{{-- VK --}}
							<div class="mb-2">
								<span class="text-muted" style="min-width:80px; display:inline-block;">VK:</span>
								<strong>{{ $user->vk_id ? '✅' : '—' }}</strong>
								@if($user->vk_id)
								<span class="text-muted ms-2">id: {{ $user->vk_id }}</span>
								@endif
								@if($user->vk_email)
								<span class="text-muted ms-2">email: {{ $user->vk_email }}</span>
								@endif
							</div>
							
							{{-- Yandex --}}
							<div class="mb-2">
								<span class="text-muted" style="min-width:80px; display:inline-block;">Yandex:</span>
								<strong>{{ $user->yandex_id ? '✅' : '—' }}</strong>
								@if($user->yandex_id)
								<span class="text-muted ms-2">id: {{ $user->yandex_id }}</span>
								@endif
								@if($user->yandex_email)
								<span class="text-muted ms-2">email: {{ $user->yandex_email }}</span>
								@endif
							</div>
							
							{{-- MAX (вход) --}}
							<div class="mb-2">
								<span class="text-muted" style="min-width:80px; display:inline-block;">MAX:</span>
								<strong>{{ $user->max_user_id ? '✅' : '—' }}</strong>
								@if($user->max_user_id)
								<span class="text-muted ms-2">id: {{ $user->max_user_id }}</span>
								@endif
							</div>

							{{-- Google --}}
							<div class="mb-2">
								<span class="text-muted" style="min-width:80px; display:inline-block;">Google:</span>
								<strong>{{ !empty($user->google_id) ? '✅' : '—' }}</strong>
								@if(!empty($user->google_id))
								<span class="text-muted ms-2">id: {{ $user->google_id }}</span>
								@endif
							</div>
							
							{{-- Apple --}}
							<div>
								<span class="text-muted" style="min-width:80px; display:inline-block;">Apple:</span>
								<strong>{{ !empty($user->apple_id) ? '✅' : '—' }}</strong>
								@if(!empty($user->apple_id))
								<span class="text-muted ms-2">id: {{ $user->apple_id }}</span>
								@endif
							</div>
						</div>
					</div>
				</div>
				
				{{-- Каналы уведомлений (привязки для рассылок ботов) --}}
				<div class="ramka">
					<h2 class="-mt-05">Каналы уведомлений</h2>
					<div class="small">
						{{-- Telegram bot --}}
						<div class="mb-2">
							<span class="text-muted" style="min-width:120px; display:inline-block;">Telegram бот:</span>
							<strong>{{ !empty($user->telegram_notify_chat_id) ? '✅' : '—' }}</strong>
							@if(!empty($user->telegram_notify_chat_id))
							<span class="text-muted ms-2">chat_id: {{ $user->telegram_notify_chat_id }}</span>
							@endif
						</div>
						
						{{-- VK bot --}}
						<div class="mb-2">
							<span class="text-muted" style="min-width:120px; display:inline-block;">VK бот:</span>
							<strong>{{ !empty($user->vk_notify_user_id) ? '✅' : '—' }}</strong>
							@if(!empty($user->vk_notify_user_id))
							<span class="text-muted ms-2">user_id: {{ $user->vk_notify_user_id }}</span>
							@endif
						</div>
						
						{{-- MAX bot --}}
						<div>
							<span class="text-muted" style="min-width:120px; display:inline-block;">MAX:</span>
							<strong>{{ !empty($user->max_chat_id) ? '✅' : '—' }}</strong>
							@if(!empty($user->max_chat_id))
							<span class="text-muted ms-2">chat_id: {{ $user->max_chat_id }}</span>
							@endif
						</div>
					</div>
				</div>
				
				
				{{-- Admin audits --}}
				<div class="ramka">
					<h2 class="-mt-05">Admin audits (последние 50)</h2>
					
					<div class="card-body p-0">
						@if(empty($adminAudits) || count($adminAudits) === 0)
						<div class="p-3 text-muted">Пока нет.</div>
						@else
						<div class="table-scrollable mb-0">
							<div class="table-drag-indicator"></div>		
							<table class="table">
								<thead class="table-light">
									<tr>
										<th>At</th>
										<th>Action</th>
										<th>Admin</th>
										<th>Meta</th>
									</tr>
								</thead>
								<tbody>
									@foreach($adminAudits as $a)
									<tr>
										<td class="text-nowrap">{{ \Carbon\Carbon::parse($a->created_at)->format('Y-m-d H:i') }}</td>
										<td class="text-nowrap">{{ $a->action }}</td>
										<td>{{ $a->admin_id ?? '—' }}</td>
										<td>
											<div class="small text-muted" style="max-width:250px; word-break:break-all;">
												{{ is_string($a->meta ?? null) ? $a->meta : json_encode($a->meta, JSON_UNESCAPED_UNICODE) }}
											</div>
											@if(!empty($a->note))
											<div class="small text-muted mt-1">note: {{ $a->note }}</div>
											@endif
										</td>
									</tr>
									@endforeach
								</tbody>
							</table>
						</div>
						@endif
					</div>
				</div>
				
				{{-- Account link audits --}}
				<div class="ramka">
					<h2 class="-mt-05">Account link audits (последние 50)</h2>
					
					<div class="card-body p-0">
						@if(empty($linkAudits) || count($linkAudits) === 0)
						<div class="p-3 text-muted">Пока нет.</div>
						@else
						<div class="table-scrollable mb-0">
							<div class="table-drag-indicator"></div>		
							<table class="table">
								<thead class="table-light">
									<tr>
										<th>At</th>
										<th>Action</th>
										<th>Provider</th>
										<th>Meta</th>
									</tr>
								</thead>
								<tbody>
									@foreach($linkAudits as $a)
									<tr>
										<td class="text-nowrap">{{ \Carbon\Carbon::parse($a->created_at)->format('Y-m-d H:i') }}</td>
										<td class="text-nowrap">{{ $a->action ?? '—' }}</td>
										<td class="text-nowrap">{{ $a->provider ?? '—' }}</td>
										<td>
											<div class="small text-muted" style="max-width:250px; word-break:break-all;">
												{{ is_string($a->meta ?? null) ? $a->meta : json_encode($a->meta, JSON_UNESCAPED_UNICODE) }}
											</div>
										</td>
									</tr>
									@endforeach
								</tbody>
							</table>
						</div>
						@endif
					</div>
				</div>
			</div>
			
			{{-- =========================
			ПРАВАЯ КОЛОНКА (действия)
			========================== --}}
			<div class="col-lg-4">
				
				{{-- Карточка роли --}}
				<div class="ramka">
					<h2 class="-mt-05">Роль пользователя</h2>
					<div class="card-body">
						<form method="POST" action="{{ route('admin.users.role.update', $user) }}" class="form">
							@csrf
							<select name="role" class="form-control mb-2">
								@foreach($roles as $r)
								<option value="{{ $r }}" @selected(($user->role ?? 'user') === $r)>{{ $r }}</option>
								@endforeach
							</select>
							<button class="btn btn-primary w-100 mt-2" type="submit">
								Сохранить роль
							</button>
							<div class="small text-muted mt-2">
								Все изменения логируются в admin_audits
							</div>
						</form>
						@if(($user->role ?? 'user') === 'organizer')
						<form method="POST" action="{{ route('admin.users.role.update', $user) }}" class="form mt-2" id="revoke-organizer-form" onsubmit="return confirm('Отозвать роль организатора?');">
							@csrf
							<input type="hidden" name="role" value="user">
							<input type="hidden" name="note" value="отзыв роли организатора">
							<button class="btn btn-danger w-100" type="submit">Отозвать роль организатора</button>
							@if($user->organizer_rules_accepted_at)
							<div class="small text-muted mt-2">Самоназначение: согласие с правилами {{ \Illuminate\Support\Carbon::parse($user->organizer_rules_accepted_at)->format('d.m.Y H:i') }} UTC</div>
							@endif
						</form>
						<form method="POST" action="{{ route('admin.users.rating-adjust.update', $user) }}" class="form mt-2">
							@csrf
							<input type="hidden" name="can_adjust_rating" value="{{ $user->can_adjust_rating ? 0 : 1 }}">
							<button class="btn {{ $user->can_adjust_rating ? 'btn-outline' : 'btn-secondary' }} w-100" type="submit">{{ $user->can_adjust_rating ? 'Снять право «Корректировать рейтинг»' : 'Выдать право «Корректировать рейтинг»' }}</button>
							<div class="small text-muted mt-2">{{ $user->can_adjust_rating ? 'Право есть: организатор и его помощники правят рейтинг игроков со своих мероприятий (последние 6 месяцев).' : 'Права нет: правка и подтверждение рейтинга недоступны.' }}</div>
						</form>
						@endif
					</div>
				</div>

				{{-- Управляет приложением (бренд white-label) --}}
				<div class="ramka">
					<h2 class="-mt-05">Управляет приложением</h2>
					<div class="card-body">
						<form method="POST" action="{{ route('admin.users.brand.update', $user) }}" class="form">
							@csrf
							<select name="brand_id" class="form-control mb-2">
								<option value="" @selected(!$user->brand_id)>— по умолчанию (Volley Club) —</option>
								@foreach($brands as $b)
								<option value="{{ $b->id }}" @selected($user->brand_id === $b->id)>{{ $b->display_name }}</option>
								@endforeach
							</select>
							<button class="btn btn-primary w-100 mt-2" type="submit">
								Сохранить
							</button>
						</form>
					</div>
				</div>

				{{-- Организатор Pro: ручная выдача / отключение --}}
				@php
				$proActiveSub = \App\Models\OrganizerSubscription::where('user_id', $user->id)
					->where('status', 'active')->where('expires_at', '>', now())->latest('expires_at')->first();
				@endphp
				<div class="ramka">
					<h2 class="-mt-05">Организатор Pro</h2>
					<div class="card-body">
						@if($proActiveSub)
						<div class="mb-2">Активен: <strong>{{ \App\Models\OrganizerSubscription::planLabel($proActiveSub->plan) }}</strong>, до <strong>{{ $proActiveSub->expires_at->format('d.m.Y') }}</strong></div>
						@else
						<div class="mb-2" style="opacity:.7">Подписка не активна.</div>
						@endif
						<form method="POST" action="{{ route('admin.users.pro.grant', $user) }}" class="form">
							@csrf
							<select name="plan" class="form-control mb-2">
								<option value="month">1 месяц</option>
								<option value="quarter">3 месяца</option>
								<option value="half">6 месяцев</option>
								<option value="year">1 год</option>
							</select>
							<input type="text" name="note" class="form-control mb-2" maxlength="255" placeholder="Причина (необязательно, для журнала)">
							<button class="btn btn-primary w-100" type="submit">Выдать{{ $proActiveSub ? ' (прибавить к остатку)' : '' }}</button>
							<div class="small text-muted mt-2">Без оплаты, срок прибавляется к остатку. Действие логируется в admin_audits.</div>
						</form>
						@if($proActiveSub)
						<form method="POST" action="{{ route('admin.subscriptions.pro_deactivate', $proActiveSub) }}" class="form mt-2">
							@csrf
							<button class="btn btn-secondary w-100" type="submit">Отключить Pro</button>
						</form>
						@endif
					</div>
				</div>

				{{-- Управляющий клубом --}}
				<div class="ramka">
					<h2 class="-mt-05">{{ __('club.club_manager_role') }}</h2>
					<div class="card-body">
						<form method="POST" action="{{ route('admin.users.club-manager.update', $user) }}" class="form">
							@csrf
							<label class="checkbox-item">
								<input type="checkbox" name="is_club_manager" value="1" @checked($user->is_club_manager)>
								<div class="custom-checkbox"></div>
								<span>{{ __('club.club_manager_role') }}</span>
							</label>
							<button class="btn btn-primary w-100 mt-2" type="submit">
								Сохранить
							</button>
						</form>
					</div>
				</div>

				{{-- Помощники (Staff) этого организатора --}}
				@if(in_array($user->role, ['organizer', 'admin'], true))
				<div class="ramka">
					<h2 class="-mt-05">🧑‍💻 Помощники организатора</h2>
					<div class="card-body">
						@php
						$ownStaff = \App\Models\StaffAssignment::where('organizer_id', $user->id)->with('staff:id,first_name,last_name')->orderBy('id')->get();
						@endphp
						@forelse($ownStaff as $sa)
						<div class="d-flex fvc gap-2 mb-2">
							<div style="flex:1;min-width:0">
								<a href="{{ route('admin.users.show', $sa->staff_user_id) }}" class="b-600">{{ trim(($sa->staff->last_name ?? '') . ' ' . ($sa->staff->first_name ?? '')) ?: ('#' . $sa->staff_user_id) }}</a>
								<span class="f-13" style="opacity:.5;">#{{ $sa->staff_user_id }}</span>
							</div>
							<form method="POST" action="{{ route('staff.master', $sa->id) }}">
								@csrf
								<button type="submit" class="btn btn-secondary btn-small">{{ $sa->can_manage_subs ? '⭐ Мастер: снять' : '⭐ Сделать мастером' }}</button>
							</form>
							<form method="POST" action="{{ route('staff.destroy', $sa->id) }}">
								@csrf @method('DELETE')
								<button type="submit" class="btn btn-danger btn-small" onclick="return confirm('Снять помощника?')">Снять</button>
							</form>
						</div>
						@empty
						<div class="alert alert-info mb-2">Помощников пока нет.</div>
						@endforelse
						<form class="form" method="POST" action="{{ route('staff.store') }}">
							@csrf
							<input type="hidden" name="organizer_id_override" value="{{ $user->id }}">
							<input type="hidden" name="staff_user_id" id="own_staff_id_input">
							<label class="f-14 b-600">Добавить помощника</label>
							<input type="text" id="own_staff_search" placeholder="Имя, фамилия или #id пользователя..." autocomplete="off" class="w-100 mt-1">
							<div id="own_staff_results" style="display:none;border:0.1rem solid var(--border-color,#eee);border-radius:0.8rem;overflow:hidden;max-height:20rem;overflow-y:auto;"></div>
							<div id="own_staff_selected" class="f-14 mt-1" style="display:none;"></div>
							<button type="submit" class="btn w-100 mt-1" id="own_staff_submit" disabled>Назначить помощником</button>
						</form>
						<script>
						(function() {
							const search = document.getElementById('own_staff_search');
							const results = document.getElementById('own_staff_results');
							const hidden = document.getElementById('own_staff_id_input');
							const selected = document.getElementById('own_staff_selected');
							const submit = document.getElementById('own_staff_submit');
							let timer = null;
							function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
							function pick(id, name) {
								hidden.value = id; search.value = name; results.style.display = 'none';
								selected.style.display = '';
								selected.innerHTML = '✅ <strong>' + esc(name) + '</strong> <span style="opacity:.5;">#' + esc(id) + '</span>';
								submit.disabled = false;
							}
							search.addEventListener('input', function() {
								hidden.value = ''; submit.disabled = true; selected.style.display = 'none';
								clearTimeout(timer);
								const q = this.value.trim();
								if (q.length < 2) { results.style.display = 'none'; return; }
								timer = setTimeout(async function() {
									let data = { ok: false, items: [] };
									try {
										const res = await fetch('/ajax/users/search?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
										if (res.ok) data = await res.json();
									} catch (e) {}
									if (!data.ok || !data.items.length) {
										results.innerHTML = '<div class="p-2 f-14" style="opacity:.6;">Ничего не найдено</div>';
										results.style.display = ''; return;
									}
									results.innerHTML = data.items.slice(0, 8).map(u => {
										const name = u.full_name || u.label || u.name || ('#' + u.id);
										return '<div class="own-staff-item" data-id="' + esc(u.id) + '" data-name="' + esc(name) + '" style="padding:.8rem 1.2rem;cursor:pointer;border-bottom:.1rem solid var(--border-color,#eee);">'
											+ '<div class="b-600">' + esc(name) + (u.is_bot ? ' 🤖' : '') + '</div>'
											+ '<div class="f-13" style="opacity:.6;">#' + esc(u.id) + (u.role ? ' · ' + esc(u.role) : '') + '</div></div>';
									}).join('');
									results.style.display = '';
									results.querySelectorAll('.own-staff-item').forEach(el => el.addEventListener('click', () => pick(el.dataset.id, el.dataset.name)));
								}, 300);
							});
							document.addEventListener('click', e => { if (!results.contains(e.target) && e.target !== search) results.style.display = 'none'; });
						})();
						</script>
					</div>
				</div>
				@endif

				{{-- Привязка Staff к организатору --}}
				@if(true) {{-- всегда показываем для Админа --}}
				<div class="ramka">
					<h2 class="-mt-05">🧑‍💻 Привязка Staff</h2>
					<div class="card-body">
						@php
						$staffAssignment = \App\Models\StaffAssignment::where('staff_user_id', $user->id)->with('organizer')->first();
						@endphp
						@if($staffAssignment)
						<div class="alert alert-info mb-2">
							Привязан к: <strong>{{ trim($staffAssignment->organizer->first_name . ' ' . $staffAssignment->organizer->last_name) }}</strong>
							(#{{ $staffAssignment->organizer_id }})
						</div>
						<form method="POST" action="{{ route('staff.destroy', $staffAssignment->id) }}">
							@csrf @method('DELETE')
							<button type="submit" class="btn btn-danger btn-small w-100"
							onclick="return confirm('Снять с должности?')">Снять Staff</button>
						</form>
						@else
						<div class="alert alert-info mb-2">Не привязан ни к одному организатору.</div>
						<form class="form" method="POST" action="{{ route('staff.store') }}" id="adminStaffForm">
							@csrf
							<input type="hidden" name="staff_user_id" value="{{ $user->id }}">
							<input type="hidden" name="organizer_id_override" id="admin_org_id_input">
							<label class="f-14 b-600">Выбрать организатора</label>
							<input type="text" id="admin_org_search"
							placeholder="Введите имя или email организатора..."
							autocomplete="off" class="w-100 mt-1">
							<div id="admin_org_results" style="display:none;border:0.1rem solid var(--border-color,#eee);border-radius:0.8rem;overflow:hidden;max-height:20rem;overflow-y:auto;"></div>
							<div id="admin_org_selected" class="f-14 mt-1" style="display:none;"></div>
							<button type="submit" class="btn w-100 mt-1" id="admin_org_submit" disabled>Привязать</button>
						</form>
						<script>
							(function() {
								const search  = document.getElementById('admin_org_search');
								const results = document.getElementById('admin_org_results');
								const hidden  = document.getElementById('admin_org_id_input');
								const selected= document.getElementById('admin_org_selected');
								const submit  = document.getElementById('admin_org_submit');
								let timer = null;
								
								function pick(id, name) {
									hidden.value = id;
									search.value = name;
									results.style.display = 'none';
									selected.style.display = '';
									selected.innerHTML = '<span style="color:var(--cd)">✅</span> <strong>' + name + '</strong> <span style="opacity:.5;">#' + id + '</span>';
									submit.disabled = false;
								}
								
								search.addEventListener('input', function() {
									hidden.value = ''; submit.disabled = true; selected.style.display = 'none';
									clearTimeout(timer);
									const q = this.value.trim();
									if (q.length < 2) { results.style.display = 'none'; return; }
									timer = setTimeout(async function() {
										const res  = await fetch('/ajax/users/search?q=' + encodeURIComponent(q) + '&roles=organizer,admin', {
											headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
											credentials: 'same-origin'
										});
										const data = res.status === 401 ? { ok: false, items: [] } : await res.json();
										if (!data.ok || !data.items.length) {
											results.innerHTML = '<div class="p-2 f-14" style="opacity:.6;">Ничего не найдено</div>';
											results.style.display = ''; return;
										}
										results.innerHTML = data.items.slice(0, 8).map(u => {
											const name = u.full_name || u.label || u.name || ('#' + u.id);
											const botBadge = u.is_bot ? '<span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:11px;font-weight:600;background:#fef3c7;color:#92400e;margin-left:.5rem">🤖 бот</span>' : '';
											return '<div class="org-pick-item" data-id="' + u.id + '" data-name="' + name + '"'
											+ ' style="padding:.8rem 1.2rem;cursor:pointer;border-bottom:.1rem solid var(--border-color,#eee);">'
											+ '<div class="b-600">' + name + botBadge + '</div>'
											+ '<div class="f-13" style="opacity:.6;">#' + u.id + ' · ' + u.role + '</div>'
											+ '</div>';
										}).join('');
										results.style.display = '';
										results.querySelectorAll('.org-pick-item').forEach(el => {
											el.addEventListener('mouseenter', () => el.style.background = 'var(--bg2,#f5f5f5)');
											el.addEventListener('mouseleave', () => el.style.background = '');
											el.addEventListener('click', () => pick(el.dataset.id, el.dataset.name));
										});
									}, 300);
								});
								
								document.addEventListener('click', e => {
									if (!results.contains(e.target) && e.target !== search) results.style.display = 'none';
								});
							})();
						</script>
						@endif
					</div>
				</div>
				@endif
				
				{{-- Ограничения на мероприятия --}}
				<div class="ramka">
					<h2 class="-mt-05">Ограничения (events)</h2>
					<div class="card-body">
						@php
						$restrictions = $restrictions ?? [];
						$hasRestrictions = is_countable($restrictions) && count($restrictions) > 0;
						@endphp
						
						@if(!$hasRestrictions)
						<div class="alert alert-success">
							<strong>Активных ограничений нет</strong><br>
							<small>Пользователь может записываться на все мероприятия.</small>
						</div>
						@else
						<div class="alert alert-warning">
							<strong>Есть активные ограничения</strong>
						</div>
						
						@foreach($restrictions as $r)
						@php
						$until = $r->ends_at
						? \Carbon\Carbon::parse($r->ends_at)->format('d.m.Y H:i')
						: 'пожизненно';
						$ids = [];
						if (!empty($r->event_ids)) {
						$decoded = is_string($r->event_ids) ? json_decode($r->event_ids, true) : $r->event_ids;
						$ids = is_array($decoded) ? $decoded : [];
						}
						@endphp
						
						<div class="mt-2">
							<div class="small mb-2">
								<strong>Действует до:</strong> 
								<span>{{ $until }}</span>
							</div>
							@if($r->scope === 'organizer')
							<div class="small mb-2">
								<strong>Организатор:</strong>
								<span class="b-700 red">{{ $r->organizer_name ?: ('#'.$r->organizer_id) }} — все мероприятия (неоплата наличными)</span>
							</div>
							@else
							<div class="small mb-2">
								<strong>Events:</strong>
								@if(count($ids))
								@foreach($ids as $eid)
								<span>#{{ (int)$eid }}</span>
								@endforeach
								@else
								<span class="b-700 red">{{ __('admin.restriction_events_all_label') }}</span>
								@endif
							</div>
							@endif
							<div class="small mb-2">
								<strong>Причина:</strong> {{ $r->reason ?: '—' }}
							</div>
							<div class="small text-muted">
								Создано: {{ \Carbon\Carbon::parse($r->created_at)->format('Y-m-d H:i') }}
							</div>
						</div>
						@endforeach
						@endif
						
						
						<h4 class="h6 mb-2">Установить блокировку</h4>
						<form method="POST" action="{{ route('admin.users.restrictions.events', $user) }}" class="form">
							@csrf
							<div class="mb-2">
								<label class="small text-muted">{{ __('admin.restriction_event_ids_label') }}</label>
								<input class="form-control" type="text" name="event_ids" placeholder="12, 18, 25" />
							</div>
							
							<div class="mb-2">
								
								<label class="radio-item mb-2">
									<input type="radio" name="mode" value="forever" checked>
									<div class="custom-radio"></div>
									<span>Пожизненно</span>
								</label>
								
								<label class="radio-item">
									<input type="radio" name="mode" value="until">
									<div class="custom-radio"></div>
									<span>До даты</span>
								</label>
							</div>
							
							<div class="mb-2">
								<label class="small text-muted">Дата окончания (если выбрано "До даты")</label>
								<input class="form-control" type="datetime-local" name="until" />
							</div>
							
							<div class="mb-2">
								<label class="small text-muted">Причина (опционально)</label>
								<input class="form-control" type="text" name="reason" placeholder="Напр.: запрет на конкретные турниры" />
							</div>
							
							<button class="btn btn-primary w-100" type="submit">
								Установить ограничение
							</button>
						</form>
						
						{{-- Кнопка снятия ограничений --}}
						
						<form method="POST" action="{{ route('admin.users.restrictions.clear', $user) }}" 
						onsubmit="if (!confirm('Вы точно хотите снять ВСЕ активные ограничения?')) return false; const v = prompt('Для подтверждения введите: yes'); return (v || '').trim().toLowerCase() === 'yes';">
							@csrf
							<input type="hidden" name="confirm" value="yes">
							<button class="btn btn-danger w-100 mt-2" type="submit">
								Снять все ограничения
							</button>
						</form>
					</div>
				</div>
				
				{{-- Danger zone --}}
				<div class="ramka">
					<h2 class="-mt-05">Danger zone</h2>
					<div class="card-body form">
						<form method="POST" action="{{ route('admin.users.purge', $user) }}" id="purge-form">
							@csrf
							@method('DELETE')
							<input type="hidden" name="confirm" value="yes">
							
							<label class="small text-muted">Комментарий (почему удаляем)</label>
							<textarea name="note" class="form-control" rows="3" placeholder="Причина удаления"></textarea>
							
							<button type="button" class="btn btn-danger w-100 mt-2" onclick="sweetPurge()">
								Полное удаление пользователя!
							</button>
							<div class="small text-muted mt-2">
								Действие необратимо.
							</div>
						</form>
					</div>
				</div>
				
			</div>
		</div>
	</div>
	
	{{-- =========================
	СКРИПТЫ
	========================== --}}
	<x-slot name="script">
		<script>
			function sweetPurge() {
				swal({
					title: 'Точно удалить?',
					text: 'Это действие нельзя отменить! Все данные будут потеряны.',
					icon: 'warning',
					buttons: {
						cancel: 'Отмена',
						confirm: {
							text: 'Удалить',
							value: 'delete',
							className: 'btn-danger'
						}
					},
					dangerMode: true,
					}).then((value) => {
					if (value === 'delete') {
						// Второй шаг - подтверждение
						swal({
							title: 'Последний шаг',
							content: 'input',
							text: 'Введите "yes" для подтверждения',
							buttons: {
								cancel: 'Отмена',
								confirm: 'Подтвердить'
							},
							}).then((inputValue) => {
							if (inputValue && inputValue.trim().toLowerCase() === 'yes') {
								document.getElementById('purge-form').submit();
								} else {
								swal('Отмена', 'Удаление отменено', 'info');
							}
						});
					}
				});
			}
		</script>
	</x-slot>
	
</x-voll-layout>	