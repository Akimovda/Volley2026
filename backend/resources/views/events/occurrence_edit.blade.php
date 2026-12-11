@php
    // ========== ДЛИТЕЛЬНОСТЬ ==========
    $durationSec = $occurrence->duration_sec ?: ($event->duration_sec ?: 7200);
    $durH = (int) floor($durationSec / 3600);
    $durM = (int) floor(($durationSec % 3600) / 60);

    // ========== РЕГИСТРАЦИЯ ==========
    $allowReg = !is_null($occurrence->allow_registration) ? (bool) $occurrence->allow_registration : (bool) ($event->allow_registration ?? false);
    $maxPlayers = $occurrence->max_players ?? $event->gameSettings?->max_players ?? 0;

    $regStartsDays = 3;
    $regStartsHours = 0;
    $regEndsMin = 15;
    $cancelMin = 60;

    $occStarts = $occurrence->starts_at ? \Carbon\Carbon::parse($occurrence->starts_at) : null;

    if ($occStarts && $occurrence->registration_starts_at) {
        $regStartsDiffSec = $occStarts->timestamp - \Carbon\Carbon::parse($occurrence->registration_starts_at)->timestamp;
        $regStartsDays = (int) floor($regStartsDiffSec / 86400);
        $regStartsHours = (int) floor(($regStartsDiffSec % 86400) / 3600);
    } elseif ($event->starts_at && $event->registration_starts_at) {
        $regStartsDiffSec = \Carbon\Carbon::parse($event->starts_at)->timestamp - \Carbon\Carbon::parse($event->registration_starts_at)->timestamp;
        $regStartsDays = (int) floor($regStartsDiffSec / 86400);
        $regStartsHours = (int) floor(($regStartsDiffSec % 86400) / 3600);
    }

    $subRegDays  = $regStartsDays;
    $subRegHours = $regStartsHours;
    $subRegAt = $occurrence->subscription_registration_starts_at ?? $event->subscription_registration_starts_at;
    $subRegBase = $occStarts ?: ($event->starts_at ? \Carbon\Carbon::parse($event->starts_at) : null);
    if ($subRegAt && $subRegBase) {
        $subDiffSec = $subRegBase->timestamp - \Carbon\Carbon::parse($subRegAt)->timestamp;
        if ($subDiffSec > 0) {
            $subRegDays  = (int) floor($subDiffSec / 86400);
            $subRegHours = (int) floor(($subDiffSec % 86400) / 3600);
        }
    }

    if ($occStarts && $occurrence->registration_ends_at) {
        $regEndsMin = (int) \Carbon\Carbon::parse($occurrence->registration_ends_at)->diffInMinutes($occStarts);
    } elseif ($event->starts_at && $event->registration_ends_at) {
        $regEndsMin = (int) \Carbon\Carbon::parse($event->registration_ends_at)->diffInMinutes(\Carbon\Carbon::parse($event->starts_at));
    }

    if ($occStarts && $occurrence->cancel_self_until) {
        $cancelMin = (int) \Carbon\Carbon::parse($occurrence->cancel_self_until)->diffInMinutes($occStarts);
    } elseif ($event->starts_at && $event->cancel_self_until) {
        $cancelMin = (int) \Carbon\Carbon::parse($event->cancel_self_until)->diffInMinutes(\Carbon\Carbon::parse($event->starts_at));
    }

    $regEndsHours = (int) floor($regEndsMin / 60);
    $regEndsMins = $regEndsMin % 60;
    $cancelHours = (int) floor($cancelMin / 60);
    $cancelMins = $cancelMin % 60;

    $cancelWaitlistMin = 0;
    if ($occStarts && $occurrence->cancel_self_until_waitlist) {
        $cancelWaitlistMin = (int) \Carbon\Carbon::parse($occurrence->cancel_self_until_waitlist)->diffInMinutes($occStarts);
    } elseif ($event->starts_at && $event->cancel_self_until_waitlist) {
        $cancelWaitlistMin = (int) \Carbon\Carbon::parse($event->cancel_self_until_waitlist)->diffInMinutes(\Carbon\Carbon::parse($event->starts_at));
    }
    $cancelWaitlistHours = (int) floor($cancelWaitlistMin / 60);
    $cancelWaitlistMins = $cancelWaitlistMin % 60;

    $remEnabled = !is_null($occurrence->remind_registration_enabled) ? (bool) $occurrence->remind_registration_enabled : (bool) ($event->remind_registration_enabled ?? false);
    $remMin = (int) ($occurrence->remind_registration_minutes_before ?? $event->remind_registration_minutes_before ?? 600);
    $remH = (int) floor($remMin / 60);
    $remM = $remMin % 60;

    $showParts = !is_null($occurrence->show_participants) ? (bool) $occurrence->show_participants : (bool) ($event->show_participants ?? true);

    // ========== НАЗВАНИЕ И ОПИСАНИЕ ==========
    $titleVal = $occurrence->title ?? $event->title;
    $descVal  = $occurrence->description_html ?? $event->description_html ?? '';

    // ========== ОПЛАТА ==========
    $isPaid = !is_null($occurrence->is_paid) ? (bool) $occurrence->is_paid : (bool) ($event->is_paid ?? false);
    $priceMinor    = $occurrence->price_minor    ?? $event->price_minor    ?? null;
    $priceCurrency = $occurrence->price_currency ?? $event->price_currency ?? 'RUB';
    $priceText     = $occurrence->price_text     ?? $event->price_text     ?? '';
    $paymentMethod = $occurrence->payment_method ?? $event->payment_method ?? '';
    $paymentLink   = $occurrence->payment_link   ?? $event->payment_link   ?? '';

    $priceRub = $priceMinor ? ($priceMinor / 100) : '';

    // ========== ВОЗВРАТ ==========
    $refundFull    = $occurrence->refund_hours_full    ?? $event->refund_hours_full    ?? null;
    $refundPartial = $occurrence->refund_hours_partial ?? $event->refund_hours_partial ?? null;
    $refundPct     = $occurrence->refund_partial_pct   ?? $event->refund_partial_pct   ?? null;

    // ========== ТРЕНЕР ==========
    $trainerId = $occurrence->trainer_user_id ?? $event->trainer_user_id ?? null;
    $trainerName = '';
    if ($trainerId) {
        $trainerUser = \App\Models\User::find($trainerId);
        if ($trainerUser) {
            $trainerName = trim(($trainerUser->first_name ?? '') . ' ' . ($trainerUser->last_name ?? '')) ?: ($trainerUser->name ?? '');
        }
    }

    // ========== ПЕРСОНАЛЬНЫЕ ДАННЫЕ ==========
    $reqPersonal = !is_null($occurrence->requires_personal_data) ? (bool) $occurrence->requires_personal_data : (bool) ($event->requires_personal_data ?? false);

    // ========== ВОЗРАСТ ДЕТЕЙ ==========
    $agePolicy = $occurrence->age_policy ?? $event->age_policy ?? 'adult';
    $childMin  = $occurrence->child_age_min ?? $event->child_age_min ?? null;
    $childMax  = $occurrence->child_age_max ?? $event->child_age_max ?? null;

    // ========== ИГРОВАЯ СХЕМА (из effectiveGameSettings) ==========
    $subtypeVal = $gs->subtype ?? null;
    $teamsCountVal = $gs->teams_count ?? 2;
    $minPlayersVal = $gs->min_players ?? null;
    $genderPolicyVal = $gs->gender_policy ?? 'mixed_open';
    $genderLimitedSideVal = $gs->gender_limited_side ?? null;
    $genderLimitedMaxVal = $gs->gender_limited_max ?? null;
    $girlsMaxVal = $gs->girls_max ?? null;
    $allowGirlsVal = (bool) ($gs->allow_girls ?? false);
@endphp

<x-voll-layout body_class="occurrence-edit-page">
    <x-slot name="title">Редактирование даты #{{ $occurrence->id }}</x-slot>
    <x-slot name="h1">Редактирование даты</x-slot>

    <x-slot name="breadcrumbs">
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <a href="{{ route('events.create.event_management') }}" itemprop="item">
                <span itemprop="name">Управление</span>
            </a>
            <meta itemprop="position" content="2">
        </li>
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <a href="{{ route('events.event_management.occurrences', $event) }}" itemprop="item">
                <span itemprop="name">{{ $event->title }}</span>
            </a>
            <meta itemprop="position" content="3">
        </li>
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <span itemprop="name">#{{ $occurrence->id }}</span>
            <meta itemprop="position" content="4">
        </li>
    </x-slot>

    <x-slot name="h2">#{{ $occurrence->id }} · {{ $event->title }}</x-slot>
    <x-slot name="t_description">Изменения применяются только к этой дате. Поля предзаполнены значениями из серии — при сохранении они становятся override.</x-slot>

    <x-slot name="style">
    <link rel="stylesheet" type="text/css" href="@asset_v('assets/trix.css')">
    </x-slot>

    <div class="container form">
        @if(session('status'))
        <div class="ramka"><div class="alert alert-success">{{ session('status') }}</div></div>
        @endif
        @if(session('error'))
        <div class="ramka"><div class="alert alert-danger">{{ session('error') }}</div></div>
        @endif

        <form action="{{ route('events.occurrences.update', [$event, $occurrence]) }}" method="POST" class="form">
            @csrf @method('PUT')

            {{-- ============ ПЛАШКА: УНАСЛЕДОВАНО ОТ СЕРИИ ============ --}}
            <div style="position:relative;z-index:20">
                @include('events._partials.series_badge')
            </div>

            {{-- ============ НАЗВАНИЕ И ОПИСАНИЕ ============ --}}
            <div style="position:relative;z-index:19">
                @include('events._partials.title_desc')
            </div>

            {{-- ============ ДАТА И ВРЕМЯ ============ --}}
            <div style="position:relative;z-index:18">
                @include('events._partials.datetime')
            </div>

            {{-- ============ ЛОКАЦИЯ И УЧАСТНИКИ ============ --}}
            <div style="position:relative;z-index:17">
                @include('events._partials.location_players')
            </div>

            {{-- ============ РЕГИСТРАЦИЯ ============ --}}
            <div style="position:relative;z-index:16">
                @include('events._partials.registration')
            </div>

            {{-- ============ КОМАНДЫ И ИГРОВАЯ СХЕМА ============ --}}
            <div style="position:relative;z-index:15">
                @include('events._partials.team_config')
            </div>

            {{-- ============ УРОВЕНЬ И ВОЗРАСТ ============ --}}
            <div style="position:relative;z-index:14">
                @include('events._partials.level_age')
            </div>

            {{-- ============ ГЕНДЕРНЫЕ ОГРАНИЧЕНИЯ ============ --}}
            <div style="position:relative;z-index:13">
                @include('events._partials.gender')
            </div>

            {{-- ============ ОПЛАТА ============ --}}
            <div style="position:relative;z-index:12">
                @include('events._partials.payment')
            </div>

            {{-- ============ ТРЕНЕР ============ --}}
            <div style="position:relative;z-index:11">
                @include('events._partials.trainer')
            </div>

            {{-- ============ КНОПКИ ============ --}}
            <div class="ramka">
                <div class="d-flex" style="gap:1rem;justify-content:center;flex-wrap:wrap">
                    <button type="submit" class="btn">Сохранить</button>
                    <a href="{{ route('events.event_management.occurrences', $event) }}" class="btn btn-secondary">Отмена</a>
                    <a href="{{ route('events.event_management.edit', $event) }}" class="btn btn-secondary">Остальные настройки (серия)</a>
                </div>
            </div>
        </form>

        @if($occurrence->is_individually_edited)
        <div class="ramka" style="border-color:var(--color-warning,#f59e0b);margin-top:1rem">
            <div class="f-13" style="margin-bottom:.75rem;opacity:.8">
                Этот повтор был индивидуально отредактирован и защищён от автоматической перезаписи серией.
                Сброс вернёт все поля к значениям серии и снимет защиту.
            </div>
            <form action="{{ route('events.occurrences.reset', [$event, $occurrence]) }}" method="POST"
                  onsubmit="return confirm('Сбросить все настройки этого повтора до значений серии?')">
                @csrf
                <button type="submit" class="btn btn-secondary">Сбросить до значений серии</button>
            </form>
        </div>
        @endif
    </div>

    <x-slot name="script">
    <script src="@asset_v('js/occurrence-edit.js')"></script>
		@include('partials.city-add')
    <script src="@asset_v('assets/trix.js')"></script>
    <script>
    // Терминология уровней (питерская/стандартная) — тот же паттерн, что в
    // create/step1.blade.php. Здесь локация выбирается плоским select'ом без
    // city-autocomplete (см. location_players.blade.php, data-level-scope на
    // каждой option) — переключение ниже, в change-обработчике #occ_location_id.
    window.__levelTerminologyNames = {
        standard: @json(collect(level_numbers())->mapWithKeys(fn ($l) => [$l => level_name($l, 'standard')])),
        spb: @json(collect(level_numbers())->mapWithKeys(fn ($l) => [$l => level_name($l, 'spb')])),
        intl: @json(collect(level_numbers())->mapWithKeys(fn ($l) => [$l => level_name($l, 'intl')])),
    };
    </script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // ===== Часы/минуты → скрытое поле минут =====
        function syncHM(hSel, mSel, hidden) {
            hidden.value = parseInt(hSel.value||0)*60 + parseInt(mSel.value||0);
        }
        [
            ['occ_reg_ends_h','occ_reg_ends_m','occ_reg_ends_min'],
            ['occ_cancel_h','occ_cancel_m','occ_cancel_min'],
            ['occ_cancel_wl_h','occ_cancel_wl_m','occ_cancel_wl_min'],
            ['occ_rem_h','occ_rem_m','occ_rem_min'],
        ].forEach(function(ids) {
            var h = document.getElementById(ids[0]);
            var m = document.getElementById(ids[1]);
            var hid = document.getElementById(ids[2]);
            if (h && m && hid) {
                h.addEventListener('change', function() { syncHM(h,m,hid); });
                m.addEventListener('change', function() { syncHM(h,m,hid); });
            }
        });

        // ===== Подсказка: фактическое время отправки напоминания =====
        (function() {
            var occTz = @json($tz ?? '');
            var remH  = document.getElementById('occ_rem_h');
            var remM  = document.getElementById('occ_rem_m');
            var hint  = document.getElementById('occ_rem_fire_hint');
            var startsInput = document.querySelector('input[name="starts_at_local"]');
            if (!remH || !remM || !hint || !startsInput || !occTz) return;

            function localEventTimeToUTC(val, tz) {
                try {
                    var naiveUTC = new Date(val + ':00Z');
                    var parts = new Intl.DateTimeFormat('en-CA', {
                        timeZone: tz, hour12: false,
                        year: 'numeric', month: '2-digit', day: '2-digit',
                        hour: '2-digit', minute: '2-digit'
                    }).formatToParts(naiveUTC);
                    var get = function(t) { return parts.find(function(p){return p.type===t;}).value; };
                    var tzMs = new Date(get('year')+'-'+get('month')+'-'+get('day')+'T'+get('hour')+':'+get('minute')+':00Z').getTime();
                    return new Date(naiveUTC.getTime() - (tzMs - naiveUTC.getTime()));
                } catch(e) { return null; }
            }

            function updateHint() {
                var h = Math.max(0, parseInt(remH.value || 0, 10));
                var m = Math.max(0, parseInt(remM.value || 0, 10));
                var startsVal = startsInput.value;
                if (!startsVal) { hint.textContent = ''; return; }
                var startsUTC = localEventTimeToUTC(startsVal, occTz);
                if (!startsUTC) { hint.textContent = ''; return; }
                var fireUTC = new Date(startsUTC.getTime() - (h * 60 + m) * 60000);
                try {
                    var fmt = new Intl.DateTimeFormat('ru-RU', {
                        timeZone: occTz, day: '2-digit', month: '2-digit',
                        hour: '2-digit', minute: '2-digit', hour12: false
                    });
                    hint.textContent = '→ Напоминание придёт ~' + fmt.format(fireUTC) + ' (' + occTz + ')';
                } catch(e) { hint.textContent = ''; }
            }

            remH.addEventListener('change', updateHint);
            remM.addEventListener('change', updateHint);
            startsInput.addEventListener('change', updateHint);
            updateHint();
        })();

        // ===== Платное/бесплатное — показ блока оплаты =====
        var isPaid = document.getElementById('occ_is_paid');
        var priceWrap = document.getElementById('occ_price_wrap');
        if (isPaid && priceWrap) {
            isPaid.addEventListener('change', function() {
                priceWrap.style.display = this.checked ? '' : 'none';
            });
        }

        // ===== Возрастная политика — показ полей возраста детей =====
        // В level_age partial используются radio[name="age_policy"] и id="occ_child_age_wrap".
        var childWrap = document.getElementById('occ_child_age_wrap');
        document.querySelectorAll('input[name="age_policy"]').forEach(function(r) {
            r.addEventListener('change', function() {
                if (childWrap) {
                    if (this.value === 'child') childWrap.classList.remove('hidden');
                    else childWrap.classList.add('hidden');
                }
            });
        });

        // ===== Уровень: переключение терминологии (стандарт/питер) при смене локации =====
        // Локация здесь — плоский select без city-autocomplete (в отличие от
        // event_management_edit.blade.php), поэтому scope берём прямо из
        // data-level-scope выбранной option (посчитан на сервере, см.
        // location_players.blade.php), без похода на сервер за городом.
        (function() {
            var locSelect = document.getElementById('occ_location_id');
            if (!locSelect) return;

            function relabelLevelSelects(scope) {
                var names = (window.__levelTerminologyNames || {})[scope] || (window.__levelTerminologyNames || {}).standard;
                if (!names) return;
                ['classic_level_min', 'classic_level_max', 'beach_level_min', 'beach_level_max'].forEach(function(id) {
                    var select = document.getElementById(id);
                    if (!select) return;
                    Array.prototype.forEach.call(select.options, function(opt) {
                        var n = parseInt(opt.value, 10);
                        if (!n || !names[n]) return;
                        opt.textContent = n + ' - ' + names[n];
                    });
                    // select обёрнут createCustomSelect() (script.js) — перезаполнение
                    // текста опций не подхватывается кастомной обёрткой само по себе,
                    // нужно пересоздать её (см. CLAUDE.md про createCustomSelect).
                    if (window.customSelect && typeof window.customSelect.destroy === 'function'
                        && typeof window.createCustomSelect === 'function' && window.jQuery) {
                        window.customSelect.destroy(id);
                        window.createCustomSelect(window.jQuery(select));
                    }
                });
            }

            locSelect.addEventListener('change', function() {
                var opt = locSelect.options[locSelect.selectedIndex];
                relabelLevelSelects(opt ? (opt.getAttribute('data-level-scope') || 'standard') : 'standard');
            });
        })();

        // ===== Гендерная политика — показ блока лимитов =====
        var genderLimitedWrap = document.getElementById('gender_limited_wrap');
        document.querySelectorAll('input[name="gender_policy"]').forEach(function(r) {
            r.addEventListener('change', function() {
                if (genderLimitedWrap) {
                    genderLimitedWrap.style.display = this.value === 'women_limited' ? '' : 'none';
                }
            });
        });

        // ===== Trix — очистка стилей при вставке =====
        document.addEventListener('trix-paste', function(e) {
            var editor = e.target.editor;
            if (!editor) return;
            setTimeout(function() {
                var html = editor.getDocument().toString();
                // можно добавить стриппинг тут если нужно
            }, 10);
        });

        // ===== Поиск тренера (reuse /ajax/users/search) =====
        var trainerInput = document.getElementById('occ_trainer_search');
        var trainerId = document.getElementById('occ_trainer_id');
        var trainerResults = document.getElementById('occ_trainer_results');
        var searchTimer = null;

        if (trainerInput && trainerId && trainerResults) {
            trainerInput.addEventListener('input', function() {
                var q = this.value.trim();
                clearTimeout(searchTimer);

                if (q === '') {
                    trainerId.value = '';
                    trainerResults.innerHTML = '';
                    return;
                }
                if (q.length < 2) return;

                searchTimer = setTimeout(function() {
                    fetch('/ajax/users/search?q=' + encodeURIComponent(q), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    })
                    .then(function(r) { return r.status === 401 ? { items: [] } : r.json(); })
                    .then(function(data) {
                        var list = Array.isArray(data) ? data : (data.items || data.data || []);
                        if (!list.length) {
                            trainerResults.innerHTML = '<div class="card f-13" style="margin-top:.5rem">Ничего не найдено</div>';
                            return;
                        }
                        var html = '<div class="card" style="margin-top:.5rem;max-height:250px;overflow:auto">';
                        list.slice(0,10).forEach(function(u) {
                            var nm = (u.first_name||'') + ' ' + (u.last_name||'');
                            nm = nm.trim() || u.name || ('#'+u.id);
                            var botBadge = u.is_bot ? '<span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:11px;font-weight:600;background:#fef3c7;color:#92400e;margin-left:.5rem">🤖 бот</span>' : '';
                            html += '<div class="occ-trainer-opt" data-id="'+u.id+'" data-name="'+nm.replace(/"/g,'&quot;')+'" style="padding:.5rem;cursor:pointer;border-bottom:1px solid rgba(0,0,0,.05)">'+nm+botBadge+'</div>';
                        });
                        html += '</div>';
                        trainerResults.innerHTML = html;

                        trainerResults.querySelectorAll('.occ-trainer-opt').forEach(function(el) {
                            el.addEventListener('click', function() {
                                trainerId.value = this.dataset.id;
                                trainerInput.value = this.dataset.name;
                                trainerResults.innerHTML = '';
                            });
                        });
                    })
                    .catch(function() {});
                }, 300);
            });
        }
    });
    </script>
    </x-slot>
</x-voll-layout>
