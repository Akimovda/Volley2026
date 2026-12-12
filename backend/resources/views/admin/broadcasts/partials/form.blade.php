<div class="ramka">
	<h2 class="-mt-05">Содержимое уведомления</h2>
	<div class="row">
		<div class="col-md-6">
			<div class="card">
				<label>Название</label>
				<input type="text" name="name" value="{{ old('name', $broadcast->name ?? '') }}">
				<div class="mb-05"></div>
			</div>
		</div>
		
		<div class="col-md-6">
			<div class="card">
				<label>Заголовок</label>
				<input type="text" name="title" value="{{ old('title', $broadcast->title ?? '') }}">
				<div class="mb-05"></div>
			</div>
		</div>
		<div class="col-md-12">
			<div class="card">
				<label>Текст</label>
				<textarea name="body" rows="10">{{ old('body', $broadcast->body ?? '') }}</textarea>
			</div>	
		</div>		
		<div class="col-md-12">
			<div class="card">				
				<label>{{ __('admin.bc_img_label') }}</label>
				<div class="bc-img-row">
					<button type="button" class="btn btn-secondary" id="bc-image-pick">{{ __('admin.bc_img_upload') }}</button>
					<button type="button" class="btn btn-secondary" id="bc-image-remove" hidden>{{ __('admin.bc_img_remove') }}</button>
					<input type="file" id="bc-image-file" accept="image/*" hidden>
					<img id="bc-image-thumb" class="bc-img-thumb" alt="" hidden>
				</div>
				<div class="f-13 mt-05" id="bc-image-status" style="opacity:.75" aria-live="polite">{{ __('admin.bc_img_hint') }}</div>
				<label class="mt-1">{{ __('admin.bc_img_or_url') }}</label>
				<input type="text" name="image_url" id="bc-image-url" value="{{ old('image_url', $broadcast->image_url ?? '') }}">
				<div class="mb-05"></div>
			</div>
		</div>
		<div class="col-md-6">
			<div class="card">
				<label>Текст кнопки</label>
				<input type="text" name="button_text" value="{{ old('button_text', $broadcast->button_text ?? '') }}">
				<div class="mb-05"></div>
			</div>
		</div>
		<div class="col-md-6">
			<div class="card">
				<label>Ссылка кнопки</label>
				<input type="text" name="button_url" value="{{ old('button_url', $broadcast->button_url ?? '') }}">
				<div class="mb-05"></div>
			</div>
		</div>
	</div>	
</div>	
<div class="ramka" style="z-index: 10">	
	<h2 class="-mt-05">Параметры уведомления</h2>
	<div class="row">
		<div class="col-md-4">
			<div class="card">
				<label>Каналы</label>
				<div class="row row2">
					@foreach($channelOptions as $value => $label)
					<div class="col-6">
					<label class="checkbox-item">
						<input type="checkbox" name="channels[]" value="{{ $value }}" {{ in_array($value, old('channels', $channels ?? ['in_app']), true) ? 'checked' : '' }}>
						<div class="custom-checkbox"></div>
						<span>{{ $label }}</span>
					</label>
					</div>
					@endforeach
				</div>
			</div>
		</div>		
		<div class="col-md-4">
			<div class="card">
				<label>Статус</label>
				<select name="status" class="form-select">
					@foreach($statusOptions as $value => $label)
					<option value="{{ $value }}" {{ old('status', $broadcast->status ?? 'draft') === $value ? 'selected' : '' }}>
						{{ $label }}
					</option>
					@endforeach
				</select>
				<div class="mb-05"></div>
			</div>	
		</div>	
		<div class="col-md-4">
			<div class="card">
				<label>Запланировать на</label>
				<input type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at', !empty($broadcast?->scheduled_at) ? \Illuminate\Support\Carbon::parse($broadcast->scheduled_at)->format('Y-m-d\TH:i') : '') }}">
				<div class="mb-05"></div>
			</div>	
		</div>	
	</div>
</div>	


<div class="ramka">
	<div class="card-body">
		<h2 class="-mt-05">{{ __('admin.bcf_title') }}</h2>
		@php
			$__f = fn ($k, $d = '') => old('filter_' . $k, $filters[$k] ?? $d);
			$__lv = \App\Services\LevelScaleService::levelNumbers();
		@endphp
		<div class="row">
			<div class="col-md-4"><div class="card">
				<label>{{ __('admin.bcf_city') }}</label>
				<input type="text" name="filter_city" value="{{ $__f('city') }}">
			</div></div>
			<div class="col-md-4"><div class="card">
				<label>{{ __('admin.bcf_role') }}</label>
				<select name="filter_role" class="form-select">
					<option value="">{{ __('admin.bcf_any') }}</option>
					@foreach(['player' => 'bcf_role_player', 'organizer' => 'bcf_role_organizer', 'staff' => 'bcf_role_staff', 'trainer' => 'bcf_role_trainer'] as $__v => $__k)
						<option value="{{ $__v }}" {{ $__f('role') === $__v ? 'selected' : '' }}>{{ __('admin.' . $__k) }}</option>
					@endforeach
				</select>
			</div></div>
			<div class="col-md-4"><div class="card">
				<label>{{ __('admin.bcf_gender') }}</label>
				<select name="filter_gender" class="form-select">
					<option value="">{{ __('admin.bcf_any') }}</option>
					<option value="m" {{ $__f('gender') === 'm' ? 'selected' : '' }}>{{ __('admin.bcf_gender_m') }}</option>
					<option value="f" {{ $__f('gender') === 'f' ? 'selected' : '' }}>{{ __('admin.bcf_gender_f') }}</option>
				</select>
			</div></div>

			<div class="col-md-4"><div class="card">
				<label>{{ __('admin.bcf_age') }}</label>
				<div class="bc-range">
					<input type="number" name="filter_age_min" min="0" max="120" placeholder="{{ __('admin.bcf_from') }}" value="{{ $__f('age_min') }}">
					<input type="number" name="filter_age_max" min="0" max="120" placeholder="{{ __('admin.bcf_to') }}" value="{{ $__f('age_max') }}">
				</div>
			</div></div>
			@foreach(['classic' => 'bcf_classic', 'beach' => 'bcf_beach'] as $__d => $__lk)
			<div class="col-md-4"><div class="card">
				<label>{{ __('admin.' . $__lk) }}</label>
				<div class="bc-range">
					@foreach(['min' => 'bcf_from', 'max' => 'bcf_to'] as $__m => $__mk)
					<select name="filter_{{ $__d }}_{{ $__m }}" class="form-select">
						<option value="">{{ __('admin.' . $__mk) }}</option>
						@foreach($__lv as $__n)
							<option value="{{ $__n }}" {{ (string) $__f($__d . '_' . $__m) === (string) $__n ? 'selected' : '' }}>{{ $__n }} — {{ level_name($__n) }}</option>
						@endforeach
					</select>
					@endforeach
				</div>
			</div></div>
			@endforeach

			<div class="col-md-4"><div class="card">
				<label>{{ __('admin.bcf_premium') }}</label>
				<select name="filter_premium" class="form-select">
					<option value="">{{ __('admin.bcf_any') }}</option>
					<option value="yes" {{ $__f('premium') === 'yes' ? 'selected' : '' }}>{{ __('admin.bcf_premium_yes') }}</option>
					<option value="no" {{ $__f('premium') === 'no' ? 'selected' : '' }}>{{ __('admin.bcf_premium_no') }}</option>
				</select>
			</div></div>
			<div class="col-md-4"><div class="card">
				<label>{{ __('admin.bcf_reg_within') }}</label>
				<input type="number" name="filter_reg_within" min="1" max="3650" placeholder="{{ __('admin.bcf_days') }}" value="{{ $__f('reg_within') }}">
			</div></div>
			<div class="col-md-4"><div class="card">
				<label>{{ __('admin.bcf_no_reg') }}</label>
				<input type="number" name="filter_no_reg_days" min="1" max="3650" placeholder="{{ __('admin.bcf_days') }}" value="{{ $__f('no_reg_days') }}">
			</div></div>

			<div class="col-md-8"><div class="card">
				<label>{{ __('admin.bcf_joined') }}</label>
				<div class="bc-range">
					<input type="date" name="filter_joined_from" value="{{ $__f('joined_from') }}">
					<input type="date" name="filter_joined_to" value="{{ $__f('joined_to') }}">
				</div>
			</div></div>
		</div>

		<div class="card">
			<label>{{ __('admin.bcf_channels') }}</label>
			<div class="bc-checks">
				@foreach(['has_telegram' => 'bcf_tg', 'has_vk' => 'bcf_vk', 'has_max' => 'bcf_max', 'has_push' => 'bcf_push', 'exclude_minors' => 'bcf_no_minors'] as $__k => $__lbl)
				<label class="checkbox-item">
					<input type="checkbox" name="filter_{{ $__k }}" value="1" {{ $__f($__k, false) ? 'checked' : '' }}>
					<div class="custom-checkbox"></div>
					<span>{{ __('admin.' . $__lbl) }}</span>
				</label>
				@endforeach
			</div>
		</div>
	</div>
</div>

<div class="ramka">
	<div class="card-body">
		<h2 class="-mt-05">Предпросмотр rich-уведомления</h2>
		
		<div class="border rounded bg-light">
			<div id="preview-image-wrap" class="d-none">
				<img id="preview-image" src="" alt="Preview" class="w-100" style="max-height: 320px; object-fit: cover;">
			</div>
			
			<div class="p-4">
				<div id="preview-title" class="h5 fw-bold text-dark">
					Заголовок уведомления
				</div>
				
				<div id="preview-body" class="mt-2 text-secondary" style="white-space: pre-line;">
					Здесь будет текст уведомления
				</div>
				
				<div id="preview-button-wrap" class="mt-3 d-none">
					<a id="preview-button" href="#" target="_blank" rel="noopener noreferrer" class="btn btn-primary">
						Открыть
					</a>
				</div>
			</div>
		</div>
		
		<div class="text-muted small mt-2">
			Это визуальный предпросмотр. Реальный вид может немного отличаться в Telegram / VK / MAX.
		</div>
	</div>
</div>

<div class="ramka">
	<div class="card-body">
		<h2 class="-mt-05">Быстрые действия</h2>
		
		<div class="d-flex flex-wrap gap-2 mb-3">
			<button type="button" id="btn-audience" class="btn btn-secondary">
				Посчитать аудиторию
			</button>
			
			<button type="button" id="btn-test" class="btn btn-warning">
				Тест мне
			</button>
			
			<button type="button" id="btn-dry-run" class="btn btn-purple" style="background-color: #7c3aed; border-color: #7c3aed;">
				Dry run
			</button>
		</div>
		
		<div id="action-result" class="text-muted">
			Готово к проверке
		</div>
	</div>
</div>

<div class="ramka">
	<div class="card-body">
		<div class="d-flex justify-content-between align-items-center mb-3">
			<h3 class="mb-0">Dry run</h2>
			<div class="text-muted small">Первые 10 пользователей</div>
		</div>
		
		<div id="dry-run-summary" class="text-muted mb-3">
			Ещё не запускали
		</div>
		
		<div id="dry-run-stats" class="d-flex flex-wrap gap-2 mb-3"></div>
		
		<div id="dry-run-list" class="space-y-3"></div>
	</div>
</div>

<script>
	document.addEventListener('DOMContentLoaded', function () {
		const form = document.getElementById('broadcast-form');
		const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
		
		if (!form) {
			return;
		}
		
		function fd() {
			return new FormData(form);
		}
		
		function setActionResult(text, isError = false) {
			const node = document.getElementById('action-result');
			if (!node) {
				return;
			}
			
			node.textContent = text;
			node.className = isError ? 'text-danger' : 'text-muted';
		}
		
		function escapeHtml(value) {
			return String(value ?? '')
			.replaceAll('&', '&amp;')
			.replaceAll('<', '&lt;')
			.replaceAll('>', '&gt;')
			.replaceAll('"', '&quot;')
			.replaceAll("'", '&#039;');
		}
		
		async function postForm(url) {
			const resp = await fetch(url, {
				method: 'POST',
				headers: {
					'X-CSRF-TOKEN': csrf || '',
					'Accept': 'application/json',
				},
				body: fd(),
			});
			
			let json = {};
			try {
				json = await resp.json();
				} catch (e) {
				json = {};
			}
			
			return { resp, json };
		}
		
		function updatePreview() {
			const data = fd();
			
			const title = (data.get('title') || '').trim();
			const body = (data.get('body') || '').trim();
			const image = (data.get('image_url') || '').trim();
			const btnText = (data.get('button_text') || '').trim();
			const btnUrl = (data.get('button_url') || '').trim();
			
			const previewTitle = document.getElementById('preview-title');
			const previewBody = document.getElementById('preview-body');
			const imgWrap = document.getElementById('preview-image-wrap');
			const img = document.getElementById('preview-image');
			const btnWrap = document.getElementById('preview-button-wrap');
			const btn = document.getElementById('preview-button');
			
			if (previewTitle) {
				previewTitle.textContent = title || 'Заголовок уведомления';
			}
			
			if (previewBody) {
				previewBody.textContent = body || 'Здесь будет текст уведомления';
			}
			
			if (imgWrap && img) {
				if (image) {
					img.src = image;
					imgWrap.classList.remove('d-none');
					} else {
					img.src = '';
					imgWrap.classList.add('d-none');
				}
			}
			
			if (btnWrap && btn) {
				if (btnUrl) {
					btn.textContent = btnText || 'Открыть';
					btn.href = btnUrl;
					btnWrap.classList.remove('d-none');
					} else {
					btn.textContent = 'Открыть';
					btn.href = '#';
					btnWrap.classList.add('d-none');
				}
			}
		}
		
		form.addEventListener('input', updatePreview);
		form.addEventListener('change', updatePreview);
		updatePreview();
		
		const audienceBtn = document.getElementById('btn-audience');
		if (audienceBtn) {
			audienceBtn.addEventListener('click', async function () {
				setActionResult('Считаем аудиторию...');
				
				try {
					const { resp, json } = await postForm('{{ route('admin.broadcasts.preview_audience') }}');
					
					if (!resp.ok || !json.ok) {
						setActionResult('Ошибка при расчёте аудитории', true);
						return;
					}
					
					setActionResult('Под фильтр попадёт пользователей: ' + json.count);
					} catch (e) {
					setActionResult('Ошибка запроса', true);
				}
			});
		}
		
		const testBtn = document.getElementById('btn-test');
		if (testBtn) {
			testBtn.addEventListener('click', async function () {
				setActionResult('Отправляем тест...');
				
				try {
					const { resp, json } = await postForm('{{ route('admin.broadcasts.test_send') }}');
					
					if (!resp.ok || !json.ok) {
						setActionResult('Ошибка тестовой отправки', true);
						return;
					}
					
					setActionResult('Тест отправлен ✅ notification_id=' + json.notification_id);
					} catch (e) {
					setActionResult('Ошибка запроса', true);
				}
			});
		}
		
		const dryRunBtn = document.getElementById('btn-dry-run');
		if (dryRunBtn) {
			dryRunBtn.addEventListener('click', async function () {
				const summary = document.getElementById('dry-run-summary');
				const statsBox = document.getElementById('dry-run-stats');
				const list = document.getElementById('dry-run-list');
				
				if (summary) {
					summary.textContent = 'Считаем dry run...';
					summary.className = 'text-muted';
				}
				
				if (statsBox) {
					statsBox.innerHTML = '';
				}
				
				if (list) {
					list.innerHTML = '';
				}
				
				try {
					const { resp, json } = await postForm('{{ route('admin.broadcasts.dry_run') }}');
					
					if (!resp.ok || !json.ok) {
						if (summary) {
							summary.textContent = 'Ошибка dry run';
							summary.className = 'text-danger';
						}
						if (statsBox) {
							statsBox.innerHTML = '';
						}
						return;
					}
					
					if (summary) {
						summary.textContent = `Всего попадёт: ${json.total}. Показано первых: ${json.preview_count} из ${json.limit}.`;
						summary.className = 'text-muted';
					}
					
					if (statsBox && json.stats) {
						const statBadge = (label, value, cls) =>
						`<span class="badge bg-${cls}">${label}: ${value}</span>`;
						
						statsBox.innerHTML = [
						statBadge('In-App', json.stats.in_app ?? 0, 'secondary'),
						statBadge('Telegram', json.stats.telegram ?? 0, 'info'),
						statBadge('VK', json.stats.vk ?? 0, 'primary'),
						statBadge('MAX', json.stats.max ?? 0, 'success'),
						statBadge('Без внешних каналов', json.stats.no_external_channels ?? 0, 'danger'),
						].join('');
					}
					
					if (!list) {
						return;
					}
					
					if (!json.items || !json.items.length) {
						list.innerHTML = '<div class="text-muted">Никого не найдено</div>';
						return;
					}
					
					function channelBadge(channel) {
						const map = {
							in_app: 'bg-secondary',
							telegram: 'bg-info',
							vk: 'bg-primary',
							max: 'bg-success',
						};
						
						const cls = map[channel] || 'bg-secondary';
						
						return `<span class="badge ${cls}">${escapeHtml(channel)}</span>`;
					}
					
					function skippedBadge(text) {
						return `<span class="badge bg-danger">${escapeHtml(text)}</span>`;
					}
					
					list.innerHTML = json.items.map((item) => {
						const name = escapeHtml(item.name || 'Без имени');
						const userId = escapeHtml(item.user_id || '');
						const email = escapeHtml(item.email || '');
						
						const channelsHtml = Array.isArray(item.channels) && item.channels.length
						? item.channels.map(channelBadge).join(' ')
						: '<span class="text-muted">Нет доступных каналов</span>';
						
						const skippedHtml = Array.isArray(item.skipped) && item.skipped.length
						? item.skipped.map(skippedBadge).join(' ')
						: '<span class="text-muted small">Без пропусков</span>';
						
						return `
						<div class="card bg-light mb-3">
						<div class="card-body">
						<div class="d-flex justify-content-between align-items-start">
						<div>
						<div class="fw-bold">${name} <span class="text-muted">#${userId}</span></div>
						<div class="text-secondary">${email}</div>
						</div>
						</div>
						
						<div class="mt-2">
						<div class="small text-muted mb-1">Доступные каналы</div>
						<div class="d-flex flex-wrap gap-1">${channelsHtml}</div>
						</div>
						
						<div class="mt-2">
						<div class="small text-muted mb-1">Причины пропуска</div>
						<div class="d-flex flex-wrap gap-1">${skippedHtml}</div>
						</div>
						</div>
						</div>
						`;
					}).join('');
					} catch (e) {
					if (summary) {
						summary.textContent = 'Ошибка запроса';
						summary.className = 'text-danger';
					}
					if (statsBox) {
						statsBox.innerHTML = '';
					}
				}
			});
		}
	});
</script>							
@php
	$__bcImgT = [
		'uploading' => __('admin.bc_img_uploading'),
		'done'      => __('admin.bc_img_done'),
		'hint'      => __('admin.bc_img_hint'),
		'errFormat' => __('admin.bc_img_err_format'),
		'errSize'   => __('admin.bc_img_err_size'),
		'errNet'    => __('admin.bc_img_err_net'),
	];
@endphp
<script>
(function () {
	var pick = document.getElementById('bc-image-pick');
	if (!pick) return;
	var file = document.getElementById('bc-image-file');
	var rm = document.getElementById('bc-image-remove');
	var thumb = document.getElementById('bc-image-thumb');
	var status = document.getElementById('bc-image-status');
	var url = document.getElementById('bc-image-url');
	var csrf = document.querySelector('meta[name="csrf-token"]');
	var T = @json($__bcImgT);
	var MAX = @json(\App\Support\BroadcastImageService::MAX_KB) * 1024;

	function sync() {
		var v = (url.value || '').trim();
		if (v) { thumb.src = v; thumb.hidden = false; rm.hidden = false; } else { thumb.removeAttribute('src'); thumb.hidden = true; rm.hidden = true; }
	}
	function fire() { url.dispatchEvent(new Event('input', { bubbles: true })); }

	pick.addEventListener('click', function () { file.click(); });
	url.addEventListener('input', sync);
	rm.addEventListener('click', function () { url.value = ''; file.value = ''; sync(); fire(); status.textContent = T.hint; });

	file.addEventListener('change', function () {
		var f = file.files && file.files[0];
		if (!f) return;
		if (f.size > MAX) { status.textContent = T.errSize; file.value = ''; return; }
		var fd = new FormData();
		fd.append('image', f);
		pick.disabled = true; status.textContent = T.uploading;
		fetch(@json(route('admin.broadcasts.upload_image')), {
			method: 'POST', body: fd, credentials: 'same-origin',
			headers: { 'X-CSRF-TOKEN': csrf ? csrf.getAttribute('content') : '', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
		}).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); })
		.then(function (res) {
			pick.disabled = false; file.value = '';
			if (res.ok && res.j.ok) {
				url.value = res.j.url; sync(); fire();
				status.textContent = T.done.replace(':w', res.j.width).replace(':h', res.j.height).replace(':kb', res.j.kb);
			} else {
				var m = (res.j && res.j.errors && res.j.errors.image && res.j.errors.image[0]) || (res.j && res.j.error) || T.errFormat;
				status.textContent = m;
			}
		}).catch(function () { pick.disabled = false; file.value = ''; status.textContent = T.errNet; });
	});
	sync();
})();
</script>
