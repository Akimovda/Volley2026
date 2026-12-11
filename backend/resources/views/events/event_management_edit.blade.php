{{-- resources/views/events/event_management_edit.blade.php --}}
@php
    $isAdmin = (auth()->user()?->role ?? null) === 'admin';
    $remMin = (int) old('remind_registration_minutes_before', $event->remind_registration_minutes_before ?? 600);
    if ($remMin < 0) $remMin = 600;

    // Вычисляем реальные значения окна регистрации из сохранённых UTC-меток
    $evStartsAt = $event->starts_at ? \Carbon\Carbon::parse($event->starts_at, 'UTC') : null;
    $regStartsDaysSaved  = 3;
    $regStartsHoursSaved = 0;
    $regEndsMinSaved     = 15;
    $cancelMinSaved      = 60;

    if ($evStartsAt && $event->registration_starts_at) {
        $regStartsTs = \Carbon\Carbon::parse($event->registration_starts_at, 'UTC');
        $diffSec = $evStartsAt->timestamp - $regStartsTs->timestamp;
        if ($diffSec > 0) {
            $regStartsDaysSaved  = (int) floor($diffSec / 86400);
            $regStartsHoursSaved = (int) floor(($diffSec % 86400) / 3600);
        }
    }
    $subRegDaysSaved  = $regStartsDaysSaved;
    $subRegHoursSaved = $regStartsHoursSaved;
    if ($evStartsAt && $event->subscription_registration_starts_at) {
        $subDiffSec = $evStartsAt->timestamp - \Carbon\Carbon::parse($event->subscription_registration_starts_at, 'UTC')->timestamp;
        if ($subDiffSec > 0) {
            $subRegDaysSaved  = (int) floor($subDiffSec / 86400);
            $subRegHoursSaved = (int) floor(($subDiffSec % 86400) / 3600);
        }
    }
    if ($evStartsAt && $event->registration_ends_at) {
        $regEndsMinSaved = (int) abs($evStartsAt->diffInMinutes(\Carbon\Carbon::parse($event->registration_ends_at, 'UTC')));
    }
    if ($evStartsAt && $event->cancel_self_until) {
        $cancelMinSaved = (int) abs($evStartsAt->diffInMinutes(\Carbon\Carbon::parse($event->cancel_self_until, 'UTC')));
    }

    $cancelWaitlistMinSaved = 0;
    if ($evStartsAt && $event->cancel_self_until_waitlist) {
        $cancelWaitlistMinSaved = (int) abs($evStartsAt->diffInMinutes(\Carbon\Carbon::parse($event->cancel_self_until_waitlist, 'UTC')));
    }

    $regEndsMinCurrent = (int) old('reg_ends_minutes_before', $regEndsMinSaved);
    $regEndsHours      = (int) floor($regEndsMinCurrent / 60);
    $regEndsMins       = $regEndsMinCurrent % 60;

    $cancelMinCurrent = (int) old('cancel_lock_minutes_before', $cancelMinSaved);
    $cancelHours      = (int) floor($cancelMinCurrent / 60);
    $cancelMins       = $cancelMinCurrent % 60;

    $cancelWaitlistMinCurrent = (int) old('cancel_lock_waitlist_minutes_before', $cancelWaitlistMinSaved);
    $cancelWaitlistHours      = (int) floor($cancelWaitlistMinCurrent / 60);
    $cancelWaitlistMins       = $cancelWaitlistMinCurrent % 60;

    // Дни+часы вариант (Турниры/Кемпы) — те же минуты, разложенные на дни+часы
    $regEndsDaysAlt             = intdiv($regEndsMinCurrent, 1440);
    $regEndsHoursAlt            = intdiv($regEndsMinCurrent % 1440, 60);
    $cancelLockDaysAlt          = intdiv($cancelMinCurrent, 1440);
    $cancelLockHoursAlt         = intdiv($cancelMinCurrent % 1440, 60);
    $cancelLockWaitlistDaysAlt  = intdiv($cancelWaitlistMinCurrent, 1440);
    $cancelLockWaitlistHoursAlt = intdiv($cancelWaitlistMinCurrent % 1440, 60);

    // Парсинг recurrence_rule → значения для формы
    $recIsRecurring   = (bool) old('is_recurring', $event->is_recurring ?? false);
    $recType          = old('recurrence_type', '');
    $recInterval      = (int) old('recurrence_interval', 1);
    $recEndType       = old('recurrence_end_type', 'none');
    $recEndUntil      = old('recurrence_end_until', '');
    $recEndCount      = (int) old('recurrence_end_count', 0);
    $recWeekdays      = (array) old('recurrence_weekdays', []);

    if (!old('_token') && trim((string) ($event->recurrence_rule ?? '')) !== '') {
        $rrParts = [];
        foreach (explode(';', $event->recurrence_rule) as $part) {
            [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
            $rrParts[strtoupper(trim($k))] = trim($v);
        }
        $freqRevMap = ['DAILY' => 'daily', 'WEEKLY' => 'weekly', 'MONTHLY' => 'monthly'];
        $recType     = $freqRevMap[$rrParts['FREQ'] ?? ''] ?? '';
        $recInterval = max(1, (int) ($rrParts['INTERVAL'] ?? 1));
        if (isset($rrParts['UNTIL'])) {
            $recEndType  = 'until';
            try {
                $recEndUntil = \Carbon\Carbon::createFromFormat('Ymd\THis\Z', $rrParts['UNTIL'], 'UTC')
                    ->setTimezone($event->timezone ?? 'UTC')
                    ->format('Y-m-d');
            } catch (\Throwable) {
                $recEndUntil = '';
            }
        } elseif (isset($rrParts['COUNT'])) {
            $recEndType  = 'count';
            $recEndCount = (int) $rrParts['COUNT'];
        }
        if (isset($rrParts['BYDAY'])) {
            $dayMap = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];
            foreach (explode(',', $rrParts['BYDAY']) as $d) {
                if (isset($dayMap[strtoupper(trim($d))])) {
                    $recWeekdays[] = $dayMap[strtoupper(trim($d))];
                }
            }
        }
    }
@endphp

<x-voll-layout>

    <x-slot name="title">{{ __('events.edit_title', ['id' => (int)$event->id]) }}</x-slot>
    <x-slot name="h1">{{ __('events.edit_title_h1') }}</x-slot>
    <x-slot name="h2">{{ $event->title }}</x-slot>

    <x-slot name="breadcrumbs">
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <a href="{{ route('events.create.event_management') }}" itemprop="item">
                <span itemprop="name">{{ __('events.mgmt_breadcrumb') }}</span>
            </a>
            <meta itemprop="position" content="2">
        </li>
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <a href="{{ url('/events/' . (int)$event->id) }}" itemprop="item">
                <span itemprop="name">#{{ (int)$event->id }} {{ $event->title }}</span>
            </a>
            <meta itemprop="position" content="3">
        </li>
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <span itemprop="name">{{ __('events.edit_breadcrumb') }}</span>
            <meta itemprop="position" content="4">
        </li>
    </x-slot>

    <x-slot name="t_description">
        {{ __('events.edit_active_regs') }} <strong>{{ (int)$activeRegs }}</strong>.
        {{ __('events.edit_active_note') }}
    </x-slot>

    <x-slot name="style">
        <link href="/assets/org.css" rel="stylesheet">
    </x-slot>

    <div class="container">

        {{-- FLASH / ERRORS --}}
        @if (session('status'))
            <div class="ramka">

@if(($event->format ?? '') === 'tournament')
<div class="alert alert-info mb-4 d-flex justify-content-between align-items-center">
    <div>
        <strong>{{ __('events.tournament_redirect_title') }}</strong> {{ __('events.tournament_redirect_text') }}
    </div>
    <a href="{{ route('tournament.setup', $event) }}" class="btn btn-primary btn-sm">
        {{ __('events.tournament_redirect_btn') }}
    </a>
</div>
@endif

                <div class="alert alert-success">{{ session('status') }}</div>
            </div>
        @endif
        @if (session('error'))
            <div class="ramka">
                <div class="alert alert-error">{{ session('error') }}</div>
            </div>
        @endif
        @if ($errors->any())
            <div class="ramka">
                <div class="alert alert-error">
                    <div class="alert-title">{{ __('events.edit_check_fields') }}</div>
                    <ul class="list">
                        @foreach ($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        @if(($event->format ?? '') === 'tournament')
        {{-- ===== БЛОК 0: Привязка к лиге / сезону / дивизиону (отдельная форма, вне главной) ===== --}}
        @include('events._upcoming_stats', ['event' => $event])

        <div class="ramka" style="z-index:12">
            <h2 class="-mt-05 h2-ico"><x-ico name="trophy" size="1.2em" /> {{ __('events.season_title') }}</h2>

            @if($detectedSeason)
            <div class="row mb-2">
                <div class="col-md-6">
                    <div class="card">
                        <label>Лига</label>
                        <div class="b-600 f-15">{{ $detectedLeague->name }}</div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card">
                        <label>Сезон <span class="cd f-13">(по дате мероприятия)</span></label>
                        <div class="b-600 f-15">{{ $detectedSeason->name }}</div>
                    </div>
                </div>
            </div>
            @else
            <div class="alert alert-warning mb-2" style="padding-top:6px;padding-bottom:6px">
                Не найден активный сезон для даты этого мероприятия. Дивизион можно выбрать вручную из любого сезона ниже.
            </div>
            @endif

            @if($allSeasons->flatMap(fn($s) => $s->leagues)->isNotEmpty())
            <form method="POST" action="{{ route('events.event_management.update-season', $event) }}" class="form">
                @csrf
                <div class="card mb-2" style="overflow:visible">
                    <label>Дивизион <span class="cd f-13">(лига — сезон)</span></label>
                    <select name="division_id">
                        <option value="">— не выбран —</option>
                        @foreach($allSeasons as $s)
                            @if($s->leagues->isNotEmpty())
                            <optgroup label="{{ $s->league->name ?? '—' }} — {{ $s->name }}">
                                @foreach($s->leagues as $d)
                                <option value="{{ $d->id }}"
                                    {{ (int)$currentDivisionId === (int)$d->id ? 'selected' : '' }}>
                                    {{ $d->name }}
                                </option>
                                @endforeach
                            </optgroup>
                            @endif
                        @endforeach
                    </select>
                    <div class="f-13 cd mt-1">Можно перенести турнир в дивизион любого своего сезона — не только совпадающего по дате. Пригодится, если исходный сезон нужно удалить.</div>
                </div>
                <button type="submit" class="btn btn-primary" style="padding:8px 24px">Сохранить привязку</button>
            </form>
            @else
            <div class="alert alert-warning" style="padding-top:6px;padding-bottom:6px">
                У вас пока нет ни одной лиги с дивизионами. Создайте лигу и сезон в разделе «Мои лиги и сезоны».
            </div>
            @endif
        </div>
        @endif

        <div class="form">
            <form method="POST"
                  action="{{ route('events.event_management.update', ['event' => (int)$event->id]) }}"
                  enctype="multipart/form-data">
                @csrf
                @method('PUT')

                {{-- ===== БЛОК 1: Основные настройки ===== --}}
                <div class="ramka"  style="z-index: 6">
                    <h2 class="-mt-05 h2-ico"><x-ico name="sliders" size="1.2em" /> {{ __('events.main_settings') }}</h2>
                    <div class="row">

                        <div class="col-md-6">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.event_title') }}</label>
                                <input
                                    name="title"
                                    value="{{ old('title', (string)$event->title) }}"
                                    placeholder="{{ __('events.event_title') }}"
                                    required
                                >
                                @error('title')
                                    <div class="text-xs text-red-600 mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.direction') }}</label>
                                <select name="direction" id="direction_edit">
                                    <option value="classic" @selected(old('direction', $event->direction) === 'classic')>{{ __('events.card_dir_classic') }}</option>
                                    <option value="beach" @selected(old('direction', $event->direction) === 'beach')>{{ __('events.card_dir_beach') }}</option>
                                </select>
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.event_type') }}</label>
                                @if(($event->format ?? '') === 'master_class')
                                {{-- Мастер-класс: тип не меняется (другая модель вместимости) --}}
                                <select id="mgmt_format" disabled>
                                    <option value="master_class" selected>{{ __('events.fmt_master_class') }}</option>
                                </select>
                                <input type="hidden" name="format" value="master_class">
                                @else
                                <select name="format" id="mgmt_format">
                                    @foreach([
                                        'game' => __('events.fmt_game'),
                                        'training' => __('events.fmt_training'),
                                        'training_game' => __('events.fmt_training_game'),
                                        'coach_student' => __('events.fmt_coach_student'),
                                        'tournament' => __('events.fmt_tournament'),
                                        'camp' => __('events.fmt_camp_caps'),
                                    ] as $k => $label)
                                        <option value="{{ $k }}" @selected(old('format', $event->format) === $k)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @endif
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.occ_starts_at_tz', ['tz' => $event->timezone ?? 'UTC']) }}</label>
                                <input
                                    name="starts_at"
                                    type="datetime-local"
                                    value="{{ old('starts_at', $event->starts_at ? $event->starts_at->copy()->setTimezone($event->timezone ?? 'UTC')->format('Y-m-d\TH:i') : '') }}"
                                    required
                                >
                                @error('starts_at')
                                    <div class="text-xs text-red-600 mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.duration_label_short') }}</label>
                                @php
                                    $__dsec = (int) ($event->duration_sec ?? 0);
                                    $__dd = old('duration_days', intdiv($__dsec, 86400));
                                    $__dh = old('duration_hours', intdiv($__dsec % 86400, 3600));
                                    $__dm = old('duration_minutes', intdiv($__dsec % 3600, 60));
                                @endphp
                                <div class="row row2">
                                    <div class="col-4">
                                        <label>{{ __('events.duration_days') }}</label>
                                        <select name="duration_days">
                                            @for($d = 0; $d <= 30; $d++)
                                                <option value="{{ $d }}" @selected((int) $__dd === $d)>{{ $d }}</option>
                                            @endfor
                                        </select>
                                    </div>
                                    <div class="col-4">
                                        <label>{{ __('events.duration_h') }}</label>
                                        <select name="duration_hours">
                                            @for($h = 0; $h <= 23; $h++)
                                                <option value="{{ $h }}" @selected((int) $__dh === $h)>{{ $h }}</option>
                                            @endfor
                                        </select>
                                    </div>
                                    <div class="col-4">
                                        <label>{{ __('events.duration_m') }}</label>
                                        <select name="duration_minutes">
                                            @foreach([0,15,30,45] as $m)
                                                <option value="{{ $m }}" @selected((int) $__dm === $m)>{{ $m }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <input type="hidden" name="duration_sec" id="duration_sec_edit"
                                    value="{{ old('duration_sec', $event->duration_sec ?? 0) }}">
                            </div>
                        </div>

                        <input type="hidden" name="timezone" id="mgmt_timezone_hidden"
                            value="{{ old('timezone', (string)$event->timezone) }}">

                    </div>
                </div>

                {{-- ===== БЛОК 1.1: Тренеры (только training/training_game/camp/coach_student) ===== --}}
                @php
                    $mgmtTrainerFormats = ['training', 'training_game', 'camp', 'coach_student'];
                    $mgmtShowTrainers = in_array(old('format', $event->format), $mgmtTrainerFormats, true);

                    $mgmtTrainerOldIds = old('trainer_user_ids');
                    if (is_string($mgmtTrainerOldIds)) $mgmtTrainerOldIds = [$mgmtTrainerOldIds];
                    if (!is_array($mgmtTrainerOldIds)) {
                        $mgmtTrainerOldIds = ($trainers ?? collect())->pluck('id')->map(fn ($v) => (int) $v)->all();
                    } else {
                        $mgmtTrainerOldIds = array_values(array_filter(array_map('intval', $mgmtTrainerOldIds), fn ($v) => $v > 0));
                    }

                    $mgmtTrainerNamesById = ($trainers ?? collect())->keyBy('id')->map(fn ($u) => $u->name)->all();
                    $mgmtTrainerMissing = array_diff($mgmtTrainerOldIds, array_keys($mgmtTrainerNamesById));
                    if (!empty($mgmtTrainerMissing)) {
                        foreach (\App\Models\User::whereIn('id', $mgmtTrainerMissing)->get() as $u) {
                            $mgmtTrainerNamesById[$u->id] = $u->name;
                        }
                    }
                @endphp
                <div class="ramka" id="mgmt_trainers_block" @if(!$mgmtShowTrainers) style="display:none" @endif>
                    <h2 class="-mt-05 h2-ico"><x-ico name="user-check" size="1.2em" /> {{ __('events.mgmt_trainers_title') }}</h2>
                    <div class="row">
                        <div class="col-md-12">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.trainers_label') }}</label>
                                <div class="f-13">{{ __('events.mgmt_trainers_hint') }}</div>
                                @include('events._partials.trainer_self', ['mode' => 'edit', 'defaultOn' => false])

                                <div class="ac-box" data-users-search-url="{{ route('ajax.users.search') }}">
                                    <div id="mgmt_trainer_chips" class="mb-1">
                                        @foreach($mgmtTrainerOldIds as $tid)
                                            <span class="chip custom-chip" data-chip-id="{{ $tid }}">
                                                {{ $mgmtTrainerNamesById[$tid] ?? ('User #' . $tid) }}
                                                <span class="mgmt-trainer-chip-remove chip-remove" data-id="{{ $tid }}">×</span>
                                            </span>
                                            <input type="hidden" name="trainer_user_ids[]" value="{{ $tid }}" data-mgmt-trainer-hidden="{{ $tid }}">
                                        @endforeach
                                    </div>

                                    <input type="text"
                                           id="mgmt_trainer_search"
                                           placeholder="{{ __('events.trainers_search_ph') }}"
                                           value=""
                                           autocomplete="off">

                                    <div id="mgmt_trainer_dd" class="form-select-dropdown trainer_dd"></div>
                                </div>

                                <ul class="list f-16 mt-1">
                                    <li>{{ __('events.trainers_multi_hint') }}</li>
                                    <li><a onclick="return false;" href="#" type="button" id="mgmt_trainer_clear" class="f-16 blink">{{ __('events.trainers_clear') }}</a></li>
                                </ul>

                                @error('trainer_user_ids')
                                    <div class="text-xs text-red-600 mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>
                </div>

                <script>
                (function(){
                    // Тренеры серии — chips + autocomplete, по образцу events._partials.trainer,
                    // но без семантики "override/наследование" (тут редактируется сама серия).
                    function boot(){
                        var el    = document.getElementById('mgmt_trainer_search');
                        var dd    = document.getElementById('mgmt_trainer_dd');
                        var chips = document.getElementById('mgmt_trainer_chips');
                        var clr   = document.getElementById('mgmt_trainer_clear');
                        if (!el || !dd || !chips || typeof jQuery === 'undefined') {
                            return setTimeout(boot, 150);
                        }
                        if (window.__mgmtTrainerBooted) return;
                        window.__mgmtTrainerBooted = true;

                        var acBox = el.closest('.ac-box');
                        var url = acBox && acBox.getAttribute('data-users-search-url');
                        if (!url) return;

                        if (dd.parentNode !== document.body) document.body.appendChild(dd);

                        function pos(){
                            var r = el.getBoundingClientRect();
                            dd.style.cssText = 'position:fixed;left:'+r.left+'px;top:'+(r.bottom+2)+'px;width:'+r.width+'px;z-index:99999;background:#fff;border:1px solid #ccc;max-height:30rem;overflow:auto;box-shadow:0 .4rem 1.2rem rgba(0,0,0,.15);display:block';
                        }
                        function hide(){ dd.style.display='none'; dd.innerHTML=''; }

                        function currentIds(){
                            var a=[];
                            chips.querySelectorAll('input[data-mgmt-trainer-hidden]').forEach(function(h){
                                var v=parseInt(h.value,10); if(v>0)a.push(v);
                            });
                            return a;
                        }

                        function addChip(id,label){
                            id=parseInt(id,10);
                            if(!(id>0)||currentIds().indexOf(id)>-1)return;
                            var s=document.createElement('span');
                            s.className='chip custom-chip';
                            s.setAttribute('data-chip-id',String(id));
                            s.textContent=label||('#'+id);
                            var b=document.createElement('span');
                            b.className='chip-remove';
                            b.setAttribute('data-id',String(id));
                            b.textContent='×';
                            b.style.cssText='margin-left:.5rem;cursor:pointer';
                            b.addEventListener('click',function(){rmChip(id);});
                            s.appendChild(b);
                            var h=document.createElement('input');
                            h.type='hidden'; h.name='trainer_user_ids[]';
                            h.value=String(id); h.setAttribute('data-mgmt-trainer-hidden',String(id));
                            chips.appendChild(s); chips.appendChild(h);
                        }
                        function rmChip(id){
                            id=parseInt(id,10);
                            chips.querySelectorAll('[data-mgmt-trainer-hidden="'+id+'"]').forEach(function(x){x.remove();});
                            chips.querySelectorAll('[data-chip-id="'+id+'"]').forEach(function(x){x.remove();});
                        }

                        window.__mgmtTrainerApi = { add: addChip, rm: rmChip };

                        chips.addEventListener('click',function(e){
                            var t=e.target;
                            if(t&&t.classList&&t.classList.contains('chip-remove')){
                                var id=t.getAttribute('data-id'); if(id)rmChip(id);
                            }
                        });
                        if(clr) clr.addEventListener('click',function(e){e.preventDefault();chips.innerHTML='';});

                        function render(items){
                            if(!items.length){hide();return;}
                            var ex={}; currentIds().forEach(function(i){ex[i]=true;});
                            dd.innerHTML=items.map(function(u){
                                var dis=ex[u.id]?';opacity:.4;pointer-events:none':'';
                                var lbl=String(u.label).replace(/</g,'&lt;').replace(/"/g,'&quot;');
                                var meta=u.meta?'<div style="font-size:1.3rem;color:#888">'+String(u.meta).replace(/</g,'&lt;')+'</div>':'';
                                var botBadge=u.is_bot?'<span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:11px;font-weight:600;background:#fef3c7;color:#92400e;margin-left:.5rem"><svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="#0d9488" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px"><rect x="4" y="8" width="16" height="12" rx="3"/><path d="M12 8V4M9 14h.01M15 14h.01"/></svg> бот</span>':'';
                                return '<div class="trainer-item" data-id="'+u.id+'" data-label="'+lbl+'" style="padding:.6rem 1rem;cursor:pointer;border-bottom:1px solid #eee;color:#222'+dis+'">'+lbl+botBadge+meta+'</div>';
                            }).join('');
                            pos();
                            dd.querySelectorAll('.trainer-item').forEach(function(it){
                                it.addEventListener('click',function(){
                                    addChip(it.getAttribute('data-id'),it.getAttribute('data-label'));
                                    el.value=''; hide();
                                });
                            });
                        }

                        var timer=null, last=el.value.trim();
                        setInterval(function(){
                            var v=(el.value||'').trim();
                            if(v===last)return;
                            last=v;
                            clearTimeout(timer);
                            if(v.length<2){hide();return;}
                            timer=setTimeout(function(){
                                jQuery.ajax({
                                    url:url, data:{q:v,limit:10}, dataType:'json',
                                    success:function(d){ render((d&&d.items)||[]); },
                                    error:function(){ hide(); }
                                });
                            },200);
                        },200);

                        el.addEventListener('keydown',function(e){
                            if(e.key==='Enter'){e.preventDefault();}
                        });

                        document.addEventListener('click',function(e){
                            if(e.target===el)return;
                            if(dd.contains(e.target))return;
                            hide();
                        });

                        window.addEventListener('scroll',function(){ if(dd.style.display==='block')pos(); },true);
                        window.addEventListener('resize',function(){ if(dd.style.display==='block')pos(); });
                        hide();
                    }
                    boot();

                    // Показ/скрытие блока в зависимости от типа мероприятия
                    var mgmtTrainerFormats = ['training', 'training_game', 'camp', 'coach_student'];
                    var mgmtTrainerFormatEl = document.getElementById('mgmt_format');
                    var mgmtTrainerBlockEl = document.getElementById('mgmt_trainers_block');
                    function applyMgmtTrainerVisibility(){
                        if (!mgmtTrainerFormatEl || !mgmtTrainerBlockEl) return;
                        mgmtTrainerBlockEl.style.display = mgmtTrainerFormats.indexOf(mgmtTrainerFormatEl.value) > -1 ? '' : 'none';
                    }
                    mgmtTrainerFormatEl?.addEventListener('change', applyMgmtTrainerVisibility);
                })();
                </script>

                {{-- ===== БЛОК 2: Локация ===== --}}
                <div class="ramka" style="z-index: 5">
                    <h2 class="-mt-05 h2-ico"><x-ico name="pin" size="1.2em" /> {{ __('events.location_section') }}</h2>
                    <div class="row">

                        {{-- Город --}}
                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.city_label') }}</label>
                                <div id="edit-city-ac-wrap" style="position:relative"
                                    data-search-url="{{ route('cities.search') }}"
                                    data-locations-url="{{ route('ajax.locations.byCity') }}"
                                    data-city-meta-url="{{ route('ajax.cities.meta') }}"
                                    data-current-user-id="{{ auth()->id() }}"
                                    data-is-club-manager="{{ auth()->user() && auth()->user()->is_club_manager ? '1' : '0' }}"
                                >
                                    @php
                                        $cityLabel = '';
                                        if ($currentCity) {
                                            $parts = array_filter([$currentCity->country_code ?? null, $currentCity->region_display ?? null]);
                                            $cityLabel = $currentCity->name . ($parts ? ' (' . implode(', ', $parts) . ')' : '');
                                        }
                                    @endphp
                                    <input type="text" id="edit_city_q" autocomplete="off"
                                        class="form-control"
                                        value="{{ $cityLabel }}"
                                        placeholder="{{ __('events.city_search_ph') }}">
                                    <div id="edit_city_dd" class="form-select-dropdown trainer_dd"></div>
                                </div>
                                <input type="hidden" id="edit_city_id" value="{{ $currentCity?->id ?? '' }}">
                                <div id="edit_tz_label" class="f-16 mt-1" style="opacity:.65">
                                    @if($event->timezone){{ $event->timezone }}@endif
                                </div>
                            </div>
                        </div>

                        {{-- Локация --}}
                        <div class="col-md-8">
                            <div class="card" style="overflow:visible">
                                <div class="d-flex between">
                                    <label>{{ __('events.location_label') }}</label>
                                    @if($isAdmin)
                                        <a href="{{ route('admin.locations.create') }}"
                                           class="f-16 cd b-600">{{ __('events.location_create_btn') }}</a>
                                    @else
                                        {{-- Организатор: форма с картой во всплывающем окне (как на шаге 2 создания) --}}
                                        <a href="javascript:void(0)" id="org_location_create_btn_edit"
                                           data-url="{{ route('organizer.locations.create') }}"
                                           data-need-city="{{ __('locations.org_choose_city') }}"
                                           class="f-16 cd b-600">{{ __('events.location_create_btn') }}</a>
                                    @endif
                                </div>

                                <select name="location_id" id="location_id_edit" class="w-full rounded-lg border-gray-200" required>
                                    <option value="">{{ __('events.tournament_choose') }}</option>
                                    @foreach(($locations ?? []) as $loc)
                                        @php
                                            $thumb = $loc->getFirstMediaUrl('photos', 'thumb');
                                            if (empty($thumb)) $thumb = $loc->getFirstMediaUrl('photos');
                                        @endphp
                                        <option
                                            value="{{ (int)$loc->id }}"
                                            @selected((int)old('location_id', (int)$event->location_id) === (int)$loc->id)
                                            data-name="{{ e((string)$loc->name) }}"
                                            data-city="{{ e((string)($loc->city?->name ?? '')) }}"
                                            data-address="{{ e((string)($loc->address ?? '')) }}"
                                            data-lat="{{ $loc->lat ?? '' }}"
                                            data-lng="{{ $loc->lng ?? '' }}"
                                            data-thumb="{{ e((string)$thumb) }}"
                                            data-owner="{{ (int) ($loc->owner_id ?? 0) }}"
                                        >
                                            {{ $loc->name }}@if(!empty($loc->address)) — {{ $loc->address }}@endif
                                        </option>
                                    @endforeach
                                </select>
                                @error('location_id')
                                    <div class="text-xs text-red-600 mt-1">{{ $message }}</div>
                                @enderror
                                @if(!$isAdmin)
                                <ul class="list f-16 mt-1">
                                    <li>{{ __('events.location_admin_only_hint') }}</li>
                                </ul>
                                @endif

                                {{-- Цвет в таймлайне (только владелец локации, is_club_manager) --}}
                                <div id="timeline_color_block_edit" class="mt-2" style="display:none">
                                    <label>{{ __('club.timeline_color') }}</label>
                                    <div class="d-flex gap-1" style="flex-wrap:wrap">
                                        @foreach(['#4A9EFF','#34C759','#FFD60A','#E7612F','#AF52DE','#FF3B30','#5AC8FA','#8E8E93'] as $swatch)
                                        <label class="color-swatch" style="background:{{ $swatch }}">
                                            <input type="radio" name="timeline_color" value="{{ $swatch }}" @checked(old('timeline_color', $event->timeline_color) === $swatch)>
                                        </label>
                                        @endforeach
                                    </div>
                                </div>

                                {{-- preview --}}
                                <div id="location_preview_edit" class="mt-2 hidden">
                                    <div class="row fvc">
                                        <div class="col-3 location_preview">
                                            <img id="lpe_img" src="" alt="" class="border hidden">
                                            <div id="lpe_noimg" class="icon-nophoto"></div>
                                        </div>
                                        <div class="col-5">
                                            <p class="cd b-600" id="lpe_name"></p>
                                            <p class="mt-1 f-16" id="lpe_meta"></p>
                                        </div>
                                        <div class="col-4">
                                            <div class="border" id="lpe_map_wrap" style="display:none;">
                                                <iframe id="lpe_map" src="" class="w-100" style="height:120px;" loading="lazy"></iframe>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                {{-- ===== БЛОК 3: Игровые настройки ===== --}}
                <div class="ramka">
                    <h2 class="-mt-05 h2-ico"><x-ico name="ball" size="1.2em" /> {{ __('events.game_settings_section') }}</h2>
                    <div class="row">

                    @if(($event->format ?? 'game') === 'tournament')
                        @php
                            $ts = $event->tournamentSetting;
                            $isBeach = ($event->direction ?? 'classic') === 'beach';
                            $isKingBeachEdit = ($event->registration_mode ?? '') === 'king_beach';
                            $tournamentSchemes = $isBeach
                                ? ['2x2' => '2×2', '3x3' => '3×3', '4x4' => '4×4']
                                : ['4x4' => '4×4', '4x2' => '4-2', '5x1' => '5-1 ' . __('events.libero_without'), '5x1_libero' => '5-1 ' . __('events.libero_word')];
                        @endphp

                        <div class="col-md-3">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.game_subtype') }}</label>
                                <select name="tournament_game_scheme" id="mgmt_tournament_game_scheme">
                                    @foreach($tournamentSchemes as $k => $l)
                                        <option value="{{ $k }}" @selected(old('tournament_game_scheme', $ts?->game_scheme) === $k)>{{ $l }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        @unless($isKingBeachEdit)
                        <div class="col-md-3">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.team_n') }}</label>
                                <input type="number" name="teams_count" min="2" max="200"
                                    value="{{ old('teams_count', $event->tournament_teams_count ?? $ts?->teams_count ?? 4) }}">
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.tournament_team_size_label') ?? 'Состав команды' }}</label>
                                <input type="number" name="tournament_team_size_min" id="mgmt_tournament_team_size_min" min="1" max="20"
                                    value="{{ old('tournament_team_size_min', $ts?->team_size_min ?? ($isBeach ? 2 : 6)) }}">
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.tournament_reserve_label') ?? 'Запасных' }}</label>
                                <input type="number" name="tournament_reserve_players_max" id="mgmt_tournament_reserve_players_max" min="0" max="20"
                                    value="{{ old('tournament_reserve_players_max', $ts?->reserve_players_max ?? 0) }}">
                            </div>
                        </div>

                        <div class="col-md-3" id="mgmt_min_teams_wrap" style="{{ old('tournament_individual_reg', $event->registration_mode === 'tournament_individual') ? 'display:none' : '' }}">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.tournament_min_teams_label') }}</label>
                                <input type="number" name="tournament_min_teams" id="mgmt_tournament_min_teams" min="2" max="100"
                                    value="{{ old('tournament_min_teams', $ts?->min_teams) }}" placeholder="{{ __('events.tournament_min_teams_ph') }}">
                                <div class="f-13 mt-05" style="opacity:.7">{{ __('events.tournament_min_teams_hint') }}</div>
                            </div>
                        </div>
                        <div class="col-md-3" id="mgmt_min_players_wrap" style="{{ old('tournament_individual_reg', $event->registration_mode === 'tournament_individual') ? '' : 'display:none' }}">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.tournament_min_players_label') }}</label>
                                <input type="number" name="tournament_min_players" id="mgmt_tournament_min_players" min="2" max="1000"
                                    value="{{ old('tournament_min_players', $ts?->min_players) }}" placeholder="{{ __('events.tournament_min_teams_ph') }}">
                                <div class="f-13 mt-05" style="opacity:.7">{{ __('events.tournament_min_players_hint') }}</div>
                                @error('tournament_min_players')
                                <div class="text-xs text-red-600 mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <script>
                        document.addEventListener('DOMContentLoaded', function () {
                            var cb = document.querySelector('input[type=checkbox][name="tournament_individual_reg"]');
                            var t = document.getElementById('mgmt_min_teams_wrap'), p = document.getElementById('mgmt_min_players_wrap');
                            if (!cb || !t || !p) return;
                            cb.addEventListener('change', function () { t.style.display = cb.checked ? 'none' : ''; p.style.display = cb.checked ? '' : 'none'; });
                        });
                        </script>
                        @else
                        <div class="col-md-3">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.king_beach_min_players_label') }}</label>
                                <input type="number" name="king_beach_min_players" id="mgmt_king_beach_min_players" min="4" max="200"
                                    value="{{ old('king_beach_min_players', $event->gameSettings?->min_players ?? 8) }}">
                                @error('king_beach_min_players')
                                <div class="text-xs text-red-600 mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.king_beach_max_players_label') }}</label>
                                <input type="number" name="king_beach_max_players" id="mgmt_king_beach_max_players" min="4" max="200"
                                    value="{{ old('king_beach_max_players', $event->gameSettings?->max_players ?? 8) }}">
                                @error('king_beach_max_players')
                                <div class="text-xs text-red-600 mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="text-muted small">{{ __('events.king_beach_edit_players_hint') }}</div>
                        </div>
                        @endunless

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.gender_label') }}</label>
                                <select name="game_gender_policy">
                                    @foreach([
                                        'mixed_open' => __('events.gender_mixed_open'),
                                        'mixed_5050' => __('events.gender_5050'),
                                        'only_male' => __('events.gender_only_male'),
                                        'only_female' => __('events.gender_only_female'),
                                        'mixed_limited' => __('events.gender_mixed_limited'),
                                    ] as $k => $l)
                                        <option value="{{ $k }}"
                                            @selected(old('game_gender_policy', $event->gameSettings?->gender_policy) === $k)>
                                            {{ $l }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.tournament_application_mode_label') ?? 'Режим заявок' }}</label>
                                <select name="tournament_application_mode">
                                    <option value="manual" @selected(old('tournament_application_mode', $ts?->application_mode ?? 'manual') === 'manual')>{{ __('events.tournament_app_mode_manual') ?? 'Ручное одобрение' }}</option>
                                    <option value="auto" @selected(old('tournament_application_mode', $ts?->application_mode) === 'auto')>{{ __('events.tournament_app_mode_auto') ?? 'Автоматическое' }}</option>
                                </select>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.tournament_notifs') }}</label>
                                <label class="checkbox-item">
                                    <input type="hidden" name="tournament_captain_confirms_members" value="0">
                                    <input type="checkbox" name="tournament_captain_confirms_members" value="1"
                                        @checked(old('tournament_captain_confirms_members', $ts?->captain_confirms_members ?? true))>
                                    <div class="custom-checkbox"></div>
                                    <span>{{ __('events.tournament_captain_confirms') }}</span>
                                </label>
                                <label class="checkbox-item">
                                    <input type="hidden" name="tournament_auto_submit_when_ready" value="0">
                                    <input type="checkbox" name="tournament_auto_submit_when_ready" value="1"
                                        @checked(old('tournament_auto_submit_when_ready', $ts?->auto_submit_when_ready ?? false))>
                                    <div class="custom-checkbox"></div>
                                    <span>{{ __('events.tournament_auto_submit') }}</span>
                                </label>
                                <label class="checkbox-item">
                                    <input type="hidden" name="tournament_allow_incomplete_application" value="0">
                                    <input type="checkbox" name="tournament_allow_incomplete_application" value="1"
                                        @checked(old('tournament_allow_incomplete_application', $ts?->allow_incomplete_application ?? false))>
                                    <div class="custom-checkbox"></div>
                                    <span>{{ __('events.tournament_allow_incomplete') }}</span>
                                </label>
                            </div>
                        </div>

                        {{-- Индивидуальная запись игроков --}}
                        <div class="col-md-12">
                            <div class="card">
                                <input type="hidden" name="tournament_individual_reg" value="0">
                                <label class="checkbox-item">
                                    <input type="checkbox" name="tournament_individual_reg" value="1"
                                        @checked(old('tournament_individual_reg', $event->registration_mode === 'tournament_individual'))>
                                    <div class="custom-checkbox"></div>
                                    <span class="b-500">{{ __('events.tournament_individual_reg_label') }}</span>
                                </label>
                                <ul class="list f-16 mt-1">
                                    <li>{{ __('events.tournament_individual_reg_hint') }}</li>
                                </ul>
                                @error('tournament_individual_reg')
                                <div class="text-xs text-red-600 mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    @elseif(($event->format ?? '') === 'master_class')
                        {{-- Мастер-класс: только мин/макс участников; запись одиночная, без команд/амплуа/гендерных ограничений --}}
                        <div class="col-md-3">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.master_min_label') }}</label>
                                <input type="number" name="master_min_players" min="1" max="1000"
                                    value="{{ old('master_min_players', $event->gameSettings?->min_players ?? 1) }}">
                                @error('master_min_players')
                                <div class="text-xs text-red-600 mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.master_max_label') }}</label>
                                <input type="number" name="master_max_players" min="1" max="1000"
                                    value="{{ old('master_max_players', $event->gameSettings?->max_players ?? 20) }}">
                                @error('master_max_players')
                                <div class="text-xs text-red-600 mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="f-13" style="opacity:.7">{{ __('events.master_edit_hint') }}</div>
                        </div>
                    @else
                        @php
                            $isBeachGame = ($event->direction ?? 'classic') === 'beach';
                            $gameSubtypes = $isBeachGame
                                ? ['2x2' => '2×2', '3x3' => '3×3', '4x4' => '4×4']
                                : ['4x4' => '4×4', '4x2' => '4-2', '5x1' => '5-1'];
                        @endphp
                        <div class="col-md-3">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.game_subtype') }}</label>
                                <select name="game_subtype" id="mgmt_game_subtype">
                                    @foreach($gameSubtypes as $k => $l)
                                        <option value="{{ $k }}"
                                            @selected(old('game_subtype', $event->gameSettings?->subtype) === $k)>
                                            {{ $l }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.team_n') }}</label>
                                <input type="number" name="teams_count" id="mgmt_teams_count" min="2" max="200"
                                    value="{{ old('teams_count', $event->gameSettings?->teams_count ?? 2) }}">
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.min_players') }}</label>
                                <input type="number" name="game_min_players" min="0" max="99"
                                    value="{{ old('game_min_players', $event->gameSettings?->min_players ?? 0) }}">
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.max_players') }}</label>
                                <input type="number" name="game_max_players" id="mgmt_game_max_players" min="0" max="999"
                                    readonly style="background:#f3f4f6;cursor:default"
                                    value="{{ old('game_max_players', $event->gameSettings?->max_players ?? 0) }}">
                                <small style="display:block;margin-top:.4rem;color:#6b7280;font-size:1.3rem">Рассчитывается автоматически</small>
                            </div>
                        </div>

                        {{-- Авто увеличение кворума (docs/auto-quorum.md): только игры/тренировочные игры с одиночной записью --}}
                        @if(in_array((string) $event->format, \App\Services\AutoQuorumService::FORMATS, true) && in_array((string) ($event->registration_mode ?? 'single'), ['single', ''], true))
                        <div class="col-md-12">
                            <div class="card" style="overflow:visible">
                                @include('events._partials.auto_quorum', [
                                    'aqEnabled'   => (bool) ($event->gameSettings?->auto_quorum_enabled ?? false),
                                    'aqPer'       => $event->gameSettings?->auto_quorum_players_per_team,
                                    'aqMax'       => $event->gameSettings?->auto_quorum_max_teams,
                                    'aqDirection' => (string) ($event->direction ?? 'classic'),
                                    'aqIds'       => ['subtype' => 'mgmt_game_subtype', 'teams' => 'mgmt_teams_count', 'stats' => 'collect_stats_edit'],
                                ])
                            </div>
                        </div>
                        @endif

                        @if(!$isBeachGame)
                        {{-- Запись по амплуа (классика, игра, подтип 4-2). Снять галочку = запись общим списком, как в пляжке --}}
                        <div class="col-md-6" id="mgmt_reg_by_positions_block" style="{{ old('game_subtype', $event->gameSettings?->subtype) === '4x2' ? '' : 'display:none' }}">
                            <div class="card">
                                <label class="checkbox-item">
                                    <input type="hidden" name="game_registration_by_positions" value="0">
                                    <input type="checkbox" name="game_registration_by_positions" value="1"
                                        @checked(old('game_registration_by_positions', !$event->registersWithoutPositions()))>
                                    <div class="custom-checkbox"></div>
                                    <span>{{ __('events.reg_by_positions_label') }}</span>
                                </label>
                                <div class="f-13 mt-05" style="opacity:.7">{{ __('events.reg_by_positions_hint') }}</div>
                                <div class="f-13 mt-05" style="opacity:.7">{{ __('events.reg_by_positions_edit_hint') }}</div>
                                @error('game_registration_by_positions')
                                <div class="text-xs text-red-600 mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <script>
                        document.addEventListener('DOMContentLoaded', function () {
                            var st = document.getElementById('mgmt_game_subtype'), box = document.getElementById('mgmt_reg_by_positions_block');
                            if (!st || !box) return;
                            st.addEventListener('change', function () { box.style.display = st.value === '4x2' ? '' : 'none'; });
                        });
                        </script>
                        @endif

                        @php
                            // «По амплуа» (пляжка 2×2): game / training_game / командный турнир team_beach; не для training, king_beach, mixed_group
                            $rolesApplicableEdit = $isBeachGame && (
                                (in_array($event->format, ['game', 'training_game'], true) && in_array($event->registration_mode ?? 'single', ['single', ''], true))
                                || ($event->format === 'tournament' && $event->registration_mode === 'team_beach')
                            );
                        @endphp
                        @if($rolesApplicableEdit)
                        <div class="col-md-6" id="mgmt_reg_by_roles_block" style="{{ old('game_subtype', $event->gameSettings?->subtype) === '2x2' ? '' : 'display:none' }}">
                            <div class="card">
                                <label>{{ __('events.reg_mode_label') }}</label>
                                <label class="checkbox-item">
                                    <input type="hidden" name="game_registration_by_roles" value="0">
                                    <input type="checkbox" name="game_registration_by_roles" value="1"
                                        @checked(old('game_registration_by_roles', $event->registersByBeachRoles()))>
                                    <div class="custom-checkbox"></div>
                                    <span>{{ __('events.reg_by_roles_label') }}</span>
                                </label>
                                <div class="f-13 mt-05" style="opacity:.7">{{ __('events.reg_by_roles_hint') }}</div>
                                <div class="f-13 mt-05" style="opacity:.7">{{ __('events.reg_by_positions_edit_hint') }}</div>
                                @error('game_registration_by_roles')
                                <div class="text-xs text-red-600 mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <script>
                        document.addEventListener('DOMContentLoaded', function () {
                            var st = document.getElementById('mgmt_game_subtype'), box = document.getElementById('mgmt_reg_by_roles_block');
                            if (!st || !box) return;
                            st.addEventListener('change', function () { box.style.display = st.value === '2x2' ? '' : 'none'; });
                        });
                        </script>
                        @endif

                        <div class="col-md-6">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.gender_label') }}</label>
                                <select name="game_gender_policy">
                                    @foreach([
                                        'mixed_open' => __('events.gender_mixed_open'),
                                        'mixed_5050' => __('events.gender_5050'),
                                        'only_male' => __('events.gender_only_male'),
                                        'only_female' => __('events.gender_only_female'),
                                        'mixed_limited' => __('events.gender_mixed_limited'),
                                    ] as $k => $l)
                                        <option value="{{ $k }}"
                                            @selected(old('game_gender_policy', $event->gameSettings?->gender_policy) === $k)>
                                            {{ $l }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    @endif

                        <div class="col-md-6">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.gender_limited_reg_label') }}</label>
                                <input type="number"
                                    name="game_gender_limited_reg_starts_days_before"
                                    min="0" max="365"
                                    value="{{ old('game_gender_limited_reg_starts_days_before', $event->gameSettings?->gender_limited_reg_starts_days_before) }}"
                                    placeholder="{{ __('events.gender_limited_reg_ph') }}">
                                <ul class="list f-14 mt-1">
                                    <li>{{ __('events.gender_limited_reg_hint') }}</li>
                                </ul>
                            </div>
                        </div>

@if(($event->direction ?? 'classic') === 'classic')
                        <div class="col-md-6">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.level_classic_short') }}</label>
                                <div class="row row2">
                                    <div class="col-6">
                                        <label>{{ __('events.level_from') }}</label>
                                        <select name="classic_level_min" id="classic_level_min">
                                            <option value="">—</option>
                                            @foreach (level_numbers() as $i)
                                            <option value="{{ $i }}" @selected(old('classic_level_min', $event->classic_level_min) == $i)>{{ $i }} - {{ level_name($i, $levelScope ?? 'standard') }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label>{{ __('events.level_to') }}</label>
                                        <select name="classic_level_max" id="classic_level_max">
                                            <option value="">—</option>
                                            @foreach (level_numbers() as $i)
                                            <option value="{{ $i }}" @selected(old('classic_level_max', $event->classic_level_max) == $i)>{{ $i }} - {{ level_name($i, $levelScope ?? 'standard') }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @endif

                        @if(($event->direction ?? 'classic') === 'beach')
                        <div class="col-md-6">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.level_beach_short') }}</label>
                                <div class="row row2">
                                    <div class="col-6">
                                        <label>{{ __('events.level_from') }}</label>
                                        <select name="beach_level_min" id="beach_level_min">
                                            <option value="">—</option>
                                            @foreach (level_numbers() as $i)
                                            <option value="{{ $i }}" @selected(old('beach_level_min', $event->beach_level_min) == $i)>{{ $i }} - {{ level_name($i, $levelScope ?? 'standard') }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label>{{ __('events.level_to') }}</label>
                                        <select name="beach_level_max" id="beach_level_max">
                                            <option value="">—</option>
                                            @foreach (level_numbers() as $i)
                                            <option value="{{ $i }}" @selected(old('beach_level_max', $event->beach_level_max) == $i)>{{ $i }} - {{ level_name($i, $levelScope ?? 'standard') }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @endif

                        <div class="col-md-6">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.age_policy_label') }}</label>
                                @php $agePolicy = old('age_policy', $event->age_policy ?? 'adult'); @endphp
                                <label class="radio-item">
                                    <input type="radio" name="age_policy" value="adult" @checked($agePolicy === 'adult')>
                                    <div class="custom-radio"></div>
                                    <span>{{ __('events.age_policy_adult') }}</span>
                                </label>
                                <label class="radio-item">
                                    <input type="radio" name="age_policy" value="child" @checked($agePolicy === 'child')>
                                    <div class="custom-radio"></div>
                                    <span>{{ __('events.age_policy_child') }}</span>
                                </label>
                                <div id="child_age_wrap" class="{{ $agePolicy === 'child' ? '' : 'hidden' }}">
                                    <div class="row mt-1">
                                        <div class="col-md-6">
                                            <label class="form-label">{{ __('events.child_age_from') }}</label>
                                            <input type="number" name="child_age_min" class="form-input" min="6" max="17" step="1"
                                                value="{{ old('child_age_min', $event->child_age_min ?? 6) }}"
                                                placeholder="{{ __('events.child_age_min_ph') }}">
                                            @error('child_age_min')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">{{ __('events.child_age_to') }}</label>
                                            <input type="number" name="child_age_max" class="form-input" min="6" max="17" step="1"
                                                value="{{ old('child_age_max', $event->child_age_max ?? 17) }}"
                                                placeholder="{{ __('events.child_age_max_ph') }}">
                                            @error('child_age_max')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <ul class="list f-16 mt-1 mb-2">
                                        <li>{{ __('events.child_age_range_hint') }}</li>
                                    </ul>
                                </div>
                                <label class="radio-item">
                                    <input type="radio" name="age_policy" value="any" @checked($agePolicy === 'any')>
                                    <div class="custom-radio"></div>
                                    <span>{{ __('events.age_policy_any') }}</span>
                                </label>
                            </div>
                            <script>
                            (function () {
                                var wrap = document.getElementById('child_age_wrap');
                                if (!wrap) return;
                                function sync() {
                                    var c = document.querySelector('input[name="age_policy"]:checked');
                                    wrap.classList.toggle('hidden', !(c && c.value === 'child'));
                                }
                                document.querySelectorAll('input[name="age_policy"]').forEach(function (r) {
                                    r.addEventListener('change', sync);
                                });
                                sync();
                            })();
                            </script>
                        </div>

                    </div>
                </div>

                {{-- ===== БЛОК 4: Регистрация ===== --}}
                <div class="ramka"  style="z-index: 4">
                    <h2 class="-mt-05 h2-ico"><x-ico name="clipboard-check" size="1.2em" /> {{ __('events.reg_section') }}</h2>
                    <div class="row">

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.reg_via_service') }}</label>
                                @php $allowRegVal = old('allow_registration', (int)((bool)$event->allow_registration)); @endphp
                                <label class="radio-item">
                                    <input type="radio" name="allow_registration" value="1" @checked((string)$allowRegVal === '1')>
                                    <div class="custom-radio"></div>
                                    <span>{{ __('events.yes') }}</span>
                                </label>
                                <label class="radio-item">
                                    <input type="radio" name="allow_registration" value="0" @checked((string)$allowRegVal === '0')>
                                    <div class="custom-radio"></div>
                                    <span>{{ __('events.no') }}</span>
                                </label>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.reg_starts_days') }}</label>
                                <div class="d-flex" style="gap:.5rem;align-items:center">
                                    <select name="reg_starts_days_before" id="mgmt_reg_starts_d" style="width:auto">
                                        @for($d = 0; $d <= 90; $d++)
                                            <option value="{{ $d }}" @selected((old('reg_starts_days_before', $regStartsDaysSaved)) == $d)>{{ $d }} {{ __('events.dur_d_short') }}</option>
                                        @endfor
                                    </select>
                                    <select name="reg_starts_hours_before" id="mgmt_reg_starts_h" style="width:auto">
                                        @for($h = 0; $h <= 23; $h++)
                                            <option value="{{ $h }}" @selected((old('reg_starts_hours_before', $regStartsHoursSaved)) == $h)>{{ $h }} {{ __('events.dur_h_short') }}</option>
                                        @endfor
                                    </select>
                                </div>
                                <small id="mgmt_reg_starts_hint" style="display:block;margin-top:.4rem;color:#6b7280;font-size:1.3rem"></small>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.sub_reg_starts_days') }}</label>
                                <div class="d-flex" style="gap:.5rem;align-items:center">
                                    <select name="sub_reg_starts_days_before" id="mgmt_sub_reg_starts_d" style="width:auto">
                                        @for($d = 0; $d <= 90; $d++)
                                            <option value="{{ $d }}" @selected((old('sub_reg_starts_days_before', $subRegDaysSaved)) == $d)>{{ $d }} {{ __('events.dur_d_short') }}</option>
                                        @endfor
                                    </select>
                                    <select name="sub_reg_starts_hours_before" id="mgmt_sub_reg_starts_h" style="width:auto">
                                        @for($h = 0; $h <= 23; $h++)
                                            <option value="{{ $h }}" @selected((old('sub_reg_starts_hours_before', $subRegHoursSaved)) == $h)>{{ $h }} {{ __('events.dur_h_short') }}</option>
                                        @endfor
                                    </select>
                                </div>
                                <small id="mgmt_sub_reg_starts_hint" style="display:block;margin-top:.4rem;color:#6b7280;font-size:1.3rem">{{ __('events.sub_reg_starts_default') }}</small>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.reg_ends_until_start') }}</label>
                                <input type="hidden" name="reg_ends_minutes_before" id="mgmt_reg_ends_min" value="{{ $regEndsMinCurrent }}">
                                <div id="mgmt_reg_ends_hm_wrap" style="display:flex;gap:.5rem;align-items:center">
                                    <select id="mgmt_reg_ends_h" style="width:auto">
                                        @for ($h = 0; $h <= 24; $h++)
                                            <option value="{{ $h }}" @selected($regEndsHours == $h)>{{ $h }} {{ __('events.dur_h_short') }}</option>
                                        @endfor
                                    </select>
                                    <select id="mgmt_reg_ends_m" style="width:auto">
                                        @foreach([0,10,15,20,30,40,50] as $m)
                                            <option value="{{ $m }}" @selected($regEndsMins == $m)>{{ $m }} {{ __('events.dur_m_short') }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div id="mgmt_reg_ends_dh_wrap" style="display:none;gap:.5rem;align-items:center">
                                    <select id="mgmt_reg_ends_d_alt" style="width:auto">
                                        @for ($d = 0; $d <= 60; $d++)
                                            <option value="{{ $d }}" @selected($regEndsDaysAlt == $d)>{{ $d }} {{ __('events.dur_d_short') }}</option>
                                        @endfor
                                    </select>
                                    <select id="mgmt_reg_ends_h_alt" style="width:auto">
                                        @for ($h = 0; $h <= 23; $h++)
                                            <option value="{{ $h }}" @selected($regEndsHoursAlt == $h)>{{ $h }} {{ __('events.dur_h_short') }}</option>
                                        @endfor
                                    </select>
                                </div>
                                <ul class="list f-16 mt-1">
                                    <li id="mgmt_reg_ends_hint_hm">{{ __('events.reg_ends_default') }}</li>
                                    <li id="mgmt_reg_ends_hint_dh" style="display:none">{{ __('events.reg_ends_default_days') }}</li>
                                </ul>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.cancel_lock_until_start') }}</label>
                                <input type="hidden" name="cancel_lock_minutes_before" id="mgmt_cancel_min" value="{{ $cancelMinCurrent }}">
                                <div id="mgmt_cancel_hm_wrap" style="display:flex;gap:.5rem;align-items:center">
                                    <select id="mgmt_cancel_h" style="width:auto">
                                        @for ($h = 0; $h <= 24; $h++)
                                            <option value="{{ $h }}" @selected($cancelHours == $h)>{{ $h }} {{ __('events.dur_h_short') }}</option>
                                        @endfor
                                    </select>
                                    <select id="mgmt_cancel_m" style="width:auto">
                                        @foreach([0,10,15,20,30,40,50] as $m)
                                            <option value="{{ $m }}" @selected($cancelMins == $m)>{{ $m }} {{ __('events.dur_m_short') }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div id="mgmt_cancel_dh_wrap" style="display:none;gap:.5rem;align-items:center">
                                    <select id="mgmt_cancel_d_alt" style="width:auto">
                                        @for ($d = 0; $d <= 60; $d++)
                                            <option value="{{ $d }}" @selected($cancelLockDaysAlt == $d)>{{ $d }} {{ __('events.dur_d_short') }}</option>
                                        @endfor
                                    </select>
                                    <select id="mgmt_cancel_h_alt" style="width:auto">
                                        @for ($h = 0; $h <= 23; $h++)
                                            <option value="{{ $h }}" @selected($cancelLockHoursAlt == $h)>{{ $h }} {{ __('events.dur_h_short') }}</option>
                                        @endfor
                                    </select>
                                </div>
                                <ul class="list f-16 mt-1">
                                    <li id="mgmt_cancel_hint_hm">{{ __('events.cancel_lock_default') }}</li>
                                    <li id="mgmt_cancel_hint_dh" style="display:none">{{ __('events.cancel_lock_default_days') }}</li>
                                </ul>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.cancel_lock_waitlist_label') }}</label>
                                <input type="hidden" name="cancel_lock_waitlist_minutes_before" id="mgmt_cancel_waitlist_min" value="{{ $cancelWaitlistMinCurrent }}">
                                <div id="mgmt_cancel_waitlist_hm_wrap" style="display:flex;gap:.5rem;align-items:center">
                                    <select id="mgmt_cancel_waitlist_h" style="width:auto">
                                        <option value="0" @selected($cancelWaitlistHours == 0)>0 {{ __('events.dur_h_short') }}</option>
                                        @for ($h = 1; $h <= 24; $h++)
                                            <option value="{{ $h }}" @selected($cancelWaitlistHours == $h)>{{ $h }} {{ __('events.dur_h_short') }}</option>
                                        @endfor
                                    </select>
                                    <select id="mgmt_cancel_waitlist_m" style="width:auto">
                                        @foreach([0,10,15,20,30,40,50] as $m)
                                            <option value="{{ $m }}" @selected($cancelWaitlistMins == $m)>{{ $m }} {{ __('events.dur_m_short') }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div id="mgmt_cancel_waitlist_dh_wrap" style="display:none;gap:.5rem;align-items:center">
                                    <select id="mgmt_cancel_waitlist_d_alt" style="width:auto">
                                        @for ($d = 0; $d <= 60; $d++)
                                            <option value="{{ $d }}" @selected($cancelLockWaitlistDaysAlt == $d)>{{ $d }} {{ __('events.dur_d_short') }}</option>
                                        @endfor
                                    </select>
                                    <select id="mgmt_cancel_waitlist_h_alt" style="width:auto">
                                        @for ($h = 0; $h <= 23; $h++)
                                            <option value="{{ $h }}" @selected($cancelLockWaitlistHoursAlt == $h)>{{ $h }} {{ __('events.dur_h_short') }}</option>
                                        @endfor
                                    </select>
                                </div>
                                <ul class="list f-16 mt-1">
                                    <li>{{ __('events.cancel_lock_waitlist_hint') }}</li>
                                    <li id="mgmt_cancel_waitlist_hint_hm">{{ __('events.cancel_lock_waitlist_zero_hint') }}</li>
                                    <li id="mgmt_cancel_waitlist_hint_dh" style="display:none">{{ __('events.cancel_lock_waitlist_zero_hint_days') }}</li>
                                </ul>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.personal_data_section') }}</label>
                                <label class="checkbox-item">
                                    <input type="hidden" name="requires_personal_data" value="0">
                                    <input type="checkbox" name="requires_personal_data" value="1"
                                        @checked(old('requires_personal_data', $event->requires_personal_data ?? false))>
                                    <div class="custom-checkbox"></div>
                                    <span>{{ __('events.personal_data_request') }}</span>
                                </label>
                                <ul class="list f-16 mt-1">
                                    <li>{{ __('events.personal_data_hint_2') }}</li>
                                </ul>
                            </div>
                        </div>

                    </div>
                </div>

                {{-- ===== БЛОК 5: Доступность ===== --}}
                <div class="ramka">
                    <h2 class="-mt-05 h2-ico"><x-ico name="wallet" size="1.2em" /> {{ __('events.access_pay_section') }}</h2>
                    <div class="row">

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label class="checkbox-item">
                                    <input type="hidden" name="is_private" value="0">
                                    <input type="checkbox" name="is_private" value="1"
                                        @checked(old('is_private', $event->is_private ?? false))>
                                    <div class="custom-checkbox"></div>
                                    <span>{{ __('events.private_short') }}</span>
                                </label>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label class="checkbox-item">
                                    <input type="hidden" name="is_paid" value="0">
                                    <input type="checkbox" name="is_paid" value="1" id="is_paid_edit"
                                        @checked(old('is_paid', $event->is_paid ?? false))>
                                    <div class="custom-checkbox"></div>
                                    <span>{{ __('events.paid_label') }}</span>
                                </label>

                                <div class="row row2 mt-1" id="price_wrap_edit">
                                    <div class="col-7">
                                        <label>{{ __('events.price_label') }}</label>
                                        <input type="number" name="price_amount" min="10" max="500000" step="0.01"
                                            value="{{ old('price_amount', $event->price_minor ? $event->price_minor / 100 : '') }}"
                                            placeholder="{{ __('events.price_ph_500') }}">
                                        @error('price_amount')
                                            <div class="text-xs text-red-600 mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="col-5">
                                        <label>{{ __('events.currency_label') }}</label>
                                        <select name="price_currency">
                                            @foreach(['RUB' => '₽ RUB', 'USD' => '$ USD', 'EUR' => '€ EUR', 'KZT' => '₸ KZT'] as $code => $label)
                                                <option value="{{ $code }}"
                                                    @selected(old('price_currency', $event->price_currency ?? 'RUB') === $code)>
                                                    {{ $label }}
                                                </option>
                                            @endforeach
                                        </select>

                                    </div>
                                </div>{{-- /price_wrap_edit --}}

                                <div class="mt-2">
                                    <label>{{ __('events.pay_method_label') }}</label>
                                    @php
                                        $availMethodsEdit = $orgPaySettings?->availableMethods() ?? ['cash'];
                                        // Сохранённый метод всегда доступен для выбора (даже если реквизиты удалены)
                                        $savedMethodEdit = $event->payment_method ?? 'cash';
                                        if (!in_array($savedMethodEdit, $availMethodsEdit)) {
                                            $availMethodsEdit[] = $savedMethodEdit;
                                        }
                                        $pmEdit = old('payment_method', $savedMethodEdit);
                                        $allMethodLabelsEdit = [
                                            'cash'       => preg_replace('/^[^\p{L}\p{N}]+/u', '', __('events.pay_method_cash')),
                                            'tbank_link' => preg_replace('/^[^\p{L}\p{N}]+/u', '', __('events.pay_method_tbank')),
                                            'sber_link'  => preg_replace('/^[^\p{L}\p{N}]+/u', '', __('events.pay_method_sber')),
                                            'yoomoney'   => preg_replace('/^[^\p{L}\p{N}]+/u', '', __('events.pay_method_yookassa')),
                                        ];
                                    @endphp
                                    <select name="payment_method">
                                        @foreach($availMethodsEdit as $method)
                                            <option value="{{ $method }}"
                                                @selected($pmEdit === $method)>
                                                {{ $allMethodLabelsEdit[$method] ?? $method }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="mt-2" id="payment-link-block" style="display:none">
                                    <label>{{ __('events.pay_link_label2') }}</label>
                                    <input type="text" name="payment_link" class="form-control"
                                        placeholder="https://..."
                                        value="{{ old('payment_link', $event->payment_link ?? '') }}">
                                </div>

                                <div class="mt-2" id="cash_tracking_wrap_edit" style="display:none">
                                    <label class="checkbox-item">
                                        <input type="hidden" name="cash_payment_tracking_enabled" value="0">
                                        <input type="checkbox" name="cash_payment_tracking_enabled" value="1" id="cash_payment_tracking_enabled_edit"
                                            @checked(old('cash_payment_tracking_enabled', $event->cash_payment_tracking_enabled ?? false))>
                                        <div class="custom-checkbox"></div>
                                        <span>{{ __('events.cash_tracking_label') }}</span>
                                    </label>
                                    <ul class="list f-14 mt-1">
                                        <li>{{ __('events.cash_tracking_hint') }}</li>
                                    </ul>
                                </div>

                                {{-- Режим оплаты турнира --}}
                                @if($event->format === 'tournament')
                                <div class="mt-2" id="tournament_payment_mode_edit_wrap">
                                    <label>{{ __('events.tournament_pay_mode') }}</label>
                                    @php
                                        $tpmEdit = old('tournament_payment_mode', $event->tournament_settings->payment_mode ?? 'team');
                                    @endphp
                                    <select name="tournament_payment_mode" id="tournament_payment_mode_edit">
                                        <option value="team" @selected($tpmEdit === 'team')>{{ preg_replace('/^[^\p{L}\p{N}]+/u', '', __('events.tournament_pay_team')) }}</option>
                                        <option value="per_player" @selected($tpmEdit === 'per_player')>{{ preg_replace('/^[^\p{L}\p{N}]+/u', '', __('events.tournament_pay_per')) }}</option>
                                    </select>
                                    <ul class="list f-14 mt-1">
                                        <li id="hint_team_edit" style="{{ $tpmEdit === 'team' ? '' : 'display:none' }}">{{ __('events.tournament_pay_team_short') }}</li>
                                        <li id="hint_pp_edit" style="{{ $tpmEdit === 'per_player' ? '' : 'display:none' }}">{{ __('events.tournament_pay_per_short') }}</li>
                                    </ul>
                                </div>
                                @endif
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.climate_label') }}</label>
                                <label class="checkbox-item">
                                    <input type="hidden" name="is_outdoor" value="0">
                                    <input type="checkbox" name="is_outdoor" value="1" @checked(old('is_outdoor', $event->is_outdoor ?? false))>
                                    <div class="custom-checkbox"></div>
                                    <span>{{ __('events.climate_outdoor') }}</span>
                                </label>
                                <div class="f-13 mt-05" style="opacity:.7">{{ __('events.climate_outdoor_hint') }}</div>
                            </div>
                        </div>

                        @if(($event->format ?? null) === 'game')
                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.stats_label') }}</label>
                                <label class="checkbox-item">
                                    <input type="hidden" name="collect_stats" value="0">
                                    <input type="checkbox" name="collect_stats" value="1" id="collect_stats_edit" @checked(old('collect_stats', $event->collect_stats ?? false))>
                                    <div class="custom-checkbox"></div>
                                    <span>{{ __('events.stats_collect') }}</span>
                                </label>
                                <div class="f-13 mt-05" style="opacity:.7">{{ __('events.stats_collect_hint') }}</div>
                                <div id="stats_rated_wrap_edit" style="{{ old('collect_stats', $event->collect_stats ?? false) ? '' : 'display:none' }}">
                                    <label class="checkbox-item">
                                        <input type="hidden" name="stats_rated" value="0">
                                        <input type="checkbox" name="stats_rated" value="1" id="stats_rated_edit" @checked(old('stats_rated', $event->stats_rated ?? false))>
                                        <div class="custom-checkbox"></div>
                                        <span>{{ __('events.stats_rated') }}</span>
                                    </label>
                                    <div class="f-13 mt-05" style="opacity:.7">{{ __('events.stats_rated_hint') }}</div>
                                </div>
                                <script>
                                document.addEventListener('DOMContentLoaded', function () {
                                    var cs = document.getElementById('collect_stats_edit'), wrap = document.getElementById('stats_rated_wrap_edit'), rated = document.getElementById('stats_rated_edit');
                                    if (!cs || !wrap) return;
                                    var teamsInp = document.getElementById('mgmt_teams_count');
                                    var limitMsg = @json(__('events.stats_teams_limit'));
                                    function warnLimit() {
                                        if (typeof swal === 'function') swal({ text: limitMsg, icon: 'warning' }); else alert(limitMsg);
                                    }
                                    cs.addEventListener('change', function () {
                                        if (cs.checked && teamsInp && parseInt(teamsInp.value, 10) > 2) {
                                            cs.checked = false;
                                            warnLimit();
                                            return;
                                        }
                                        wrap.style.display = cs.checked ? '' : 'none';
                                        if (!cs.checked && rated) rated.checked = false;
                                    });
                                    if (teamsInp) teamsInp.addEventListener('change', function () {
                                        if (cs.checked && parseInt(teamsInp.value, 10) > 2) {
                                            teamsInp.value = 2;
                                            warnLimit();
                                        }
                                    });
                                });
                                </script>
                            </div>
                        </div>
                        @endif

                        @if(($event->direction ?? 'classic') !== 'beach' && in_array($event->format ?? null, ['game', 'tournament'], true))
                        @php $trackLineupVal = ($event->format === 'tournament') ? ($event->tournamentSetting?->track_lineup ?? false) : ($event->gameSettings?->track_lineup ?? false); @endphp
                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label class="checkbox-item">
                                    <input type="hidden" name="track_lineup" value="0">
                                    <input type="checkbox" name="track_lineup" value="1" @checked(old('track_lineup', $trackLineupVal))>
                                    <div class="custom-checkbox"></div>
                                    <span>{{ __('events.track_lineup_label') }}</span>
                                </label>
                                <div class="f-13 mt-05" style="opacity:.7">{{ __('events.track_lineup_hint') }}</div>
                            </div>
                        </div>
                        @endif

                        <div class="col-md-4">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.show_participants_label') }}</label>
                                @php $showParts = old('show_participants', $event->show_participants ?? true); @endphp
                                <label class="radio-item">
                                    <input type="radio" name="show_participants" value="1" @checked($showParts)>
                                    <div class="custom-radio"></div>
                                    <span>{{ __('events.yes') }}</span>
                                </label>
                                <label class="radio-item">
                                    <input type="radio" name="show_participants" value="0" @checked(!$showParts)>
                                    <div class="custom-radio"></div>
                                    <span>{{ __('events.no') }}</span>
                                </label>
                            </div>
                        </div>

                    </div>
                </div>

                {{-- ===== БЛОК 6: Уведомления ===== --}}
                <div class="ramka">
                    <h2 class="-mt-05 h2-ico"><x-ico name="bell" size="1.2em" /> {{ __('events.notify_section') }}</h2>
                    <div class="row">

                        <div class="col-md-6">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.remind_label') }}</label>
                                <label class="checkbox-item">
                                    <input type="hidden" name="remind_registration_enabled" value="0">
                                    <input type="checkbox" name="remind_registration_enabled" value="1"
                                        @checked(old('remind_registration_enabled', $event->remind_registration_enabled ?? true))>
                                    <div class="custom-checkbox"></div>
                                    <span>{{ __('events.remind_enabled') }}</span>
                                </label>
                                <div class="mt-2">
                                    <label>{{ __('events.remind_when') }}</label>
                                    <div class="row row2">
                                        <div class="col-6">
                                            <label>{{ __('events.duration_h') }}</label>
                                            <select id="remind_hours_edit">
                                                @for($h = 0; $h <= 12; $h++)
                                                    <option value="{{ $h }}" @selected((int) floor($remMin / 60) == $h)>{{ $h }}</option>
                                                @endfor
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label>{{ __('events.remind_minutes') }}</label>
                                            <select id="remind_minutes_edit">
                                                @foreach([0,5,10,15,20,25,30,35,40,45,50,55,60] as $m)
                                                    <option value="{{ $m }}" @selected(($remMin % 60) == $m)>{{ $m }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <input type="hidden" name="remind_registration_minutes_before"
                                        id="remind_hidden_edit" value="{{ $remMin }}">
                                    <ul class="list f-16 mt-1">
                                        <li id="remind_fire_at_hint_edit" class="cd b-600"></li>
                                        <li>{{ __('events.remind_example') }}</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        {{-- ===== Каналы анонсов ===== --}}
                        @php
                        $selChannels = old('channels', $selectedChannelIds ?? []);
                        if (!is_array($selChannels)) { $selChannels = []; }
                        $cs = $channelSettings ?? ['silent' => false, 'update_message' => true, 'include_image' => true, 'include_registered_list' => true];
                        $chSilent     = (bool) old('channel_silent', $cs['silent']);
                        $chUpdateMsg  = (bool) old('channel_update_message', $cs['update_message']);
                        $chIncImg     = (bool) old('channel_include_image', $cs['include_image']);
                        $chIncReg     = (bool) old('channel_include_registered', $cs['include_registered_list']);
                        $chRepeatDays = (int) old('channel_repeat_days', $cs['repeat_interval_days'] ?? 0);
                        $chIncDesc    = (bool) old('channel_include_description', $cs['include_description'] ?? ((string) ($event->format ?? '') === 'camp'));
                        $chRepeatOk   = in_array((string) ($event->format ?? ''), \App\Models\EventNotificationChannel::REPEAT_FORMATS, true);
                        $savedThreadIds = $savedThreadIds ?? [];
                        @endphp
                        <div class="col-md-6">
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.channels_label') }}</label>

                                <ul class="list f-16 mb-2">
                                    <li>{{ __('events.channels_hint_1') }}</li>
                                    <li>{{ __('events.channels_hint_2') }}</li>
                                </ul>

                                @if(($userChannels ?? collect())->isEmpty())
                                <div class="f-16">
                                    {{ __('events.channels_none_pre') }}
                                    <a href="{{ route('profile.notification_channels') }}" class="link">
                                        {{ __('events.channels_none_link') }}
                                    </a>
                                </div>
                                @else
                                <div class="mt-2">
                                    @foreach($userChannels as $channel)
                                    @php
                                        $chIsChecked = in_array((string) $channel->id, array_map('strval', $selChannels), true);
                                        $chThreadVal = old('channel_thread_ids.' . $channel->id, $savedThreadIds[$channel->id] ?? '');
                                    @endphp
                                    <label class="checkbox-item" style="margin-bottom:2px">
                                        <input type="checkbox"
                                            name="channels[]"
                                            value="{{ $channel->id }}"
                                            class="channel-cb"
                                            data-channel-id="{{ $channel->id }}"
                                            @checked($chIsChecked)>
                                        <div class="custom-checkbox"></div>
                                        <span>
                                            {{ strtoupper($channel->platform) }}
                                            @if($channel->title)
                                                — {{ $channel->title }}
                                            @endif
                                            <span class="text-muted f-13">({{ $channel->chat_id }})</span>
                                        </span>
                                    </label>
                                    @if($channel->platform === 'telegram')
                                    <div id="channel-thread-wrap-{{ $channel->id }}"
                                         style="{{ $chIsChecked ? '' : 'display:none' }}; margin-left:26px; margin-bottom:6px">
                                        <input type="number"
                                               name="channel_thread_ids[{{ $channel->id }}]"
                                               value="{{ $chThreadVal }}"
                                               placeholder="{{ __('events.channel_thread_placeholder') }}"
                                               min="1"
                                               style="width:180px; font-size:13px; padding:3px 6px">
                                        <div class="text-muted f-12" style="max-width:420px">{{ __('events.channel_thread_hint') }}</div>
                                        <div class="text-muted f-12" style="max-width:420px;opacity:.8">{{ __('events.channel_thread_hint_howto') }}</div>
                                        @include('partials.channel-check', ['channel' => $channel, 'threadInput' => 'input[name="channel_thread_ids[' . $channel->id . ']"]'])
                                    </div>
                                    @endif
                                    @endforeach
                                </div>
                                <script>
                                (function(){
                                    document.querySelectorAll('.channel-cb').forEach(function(cb){
                                        cb.addEventListener('change', function(){
                                            var wrap = document.getElementById('channel-thread-wrap-' + this.dataset.channelId);
                                            if (wrap) wrap.style.display = this.checked ? '' : 'none';
                                        });
                                    });
                                })();
                                </script>

                                <div class="mt-2">
                                    <label class="checkbox-item">
                                        <input type="hidden" name="channel_silent" value="0">
                                        <input type="checkbox" name="channel_silent" value="1" @checked($chSilent)>
                                        <div class="custom-checkbox"></div>
                                        <span>{{ __('events.channels_silent') }}</span>
                                    </label>

                                    <label class="checkbox-item">
                                        <input type="hidden" name="channel_update_message" value="0">
                                        <input type="checkbox" name="channel_update_message" value="1" @checked($chUpdateMsg)>
                                        <div class="custom-checkbox"></div>
                                        <span>{{ __('events.channels_update_msg') }}</span>
                                    </label>

                                    <label class="checkbox-item">
                                        <input type="hidden" name="channel_include_image" value="0">
                                        <input type="checkbox" name="channel_include_image" value="1" @checked($chIncImg)>
                                        <div class="custom-checkbox"></div>
                                        <span>{{ __('events.channels_with_image') }}</span>
                                    </label>

                                    <label class="checkbox-item">
                                        <input type="hidden" name="channel_include_registered" value="0">
                                        <input type="checkbox" name="channel_include_registered" value="1" @checked($chIncReg)>
                                        <div class="custom-checkbox"></div>
                                        <span>{{ __('events.channels_with_players') }}</span>
                                    </label>

                                    {{-- Повтор анонса — только кемпы, мастер-классы, турниры --}}
                                    @if($chRepeatOk)
                                    <div class="mt-2">
                                        <label class="checkbox-item">
                                            <input type="hidden" name="channel_include_description" value="0">
                                            <input type="checkbox" name="channel_include_description" value="1" @checked($chIncDesc)>
                                            <div class="custom-checkbox"></div>
                                            <span>{{ __('events.channels_with_description') }}</span>
                                        </label>
                                        <div class="text-muted f-12 mb-1" style="max-width:420px">{{ __('events.channels_with_description_hint') }}</div>
                                        <label>{{ __('events.channels_repeat_label') }}</label>
                                        @foreach([0 => 'channels_repeat_none', 7 => 'channels_repeat_7', 14 => 'channels_repeat_14', 30 => 'channels_repeat_30'] as $__rd => $__rk)
                                        <label class="radio-item">
                                            <input type="radio" name="channel_repeat_days" value="{{ $__rd }}" @checked($chRepeatDays === $__rd)>
                                            <div class="custom-radio"></div>
                                            <span>{{ __('events.' . $__rk) }}</span>
                                        </label>
                                        @endforeach
                                        <div class="text-muted f-12" style="max-width:420px">{{ __('events.channels_repeat_hint') }}</div>
                                    </div>
                                    @endif
                                </div>
                                @endif
                            </div>
                        </div>

                    </div>
                </div>

                @if(!in_array($event->registration_mode ?? 'single', ['team', 'team_classic', 'team_beach'], true) && ($event->format ?? 'game') !== 'tournament')
                {{-- ===== БЛОК 7: Помощник записи ===== --}}
                <div class="ramka">
                    <h2 class="-mt-05 h2-ico"><span id="bot_icon_edit" style="display:inline-flex;width:1.2em;height:1.2em;color:{{ ($event->bot_assistant_enabled ?? false) ? '#10b981' : '#9ca3af' }}"><svg viewBox="0 0 24 24" width="100%" height="100%" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="8" width="16" height="12" rx="3"/><path d="M12 8V4M9 14h.01M15 14h.01"/><path d="M2 14h2M20 14h2"/></svg></span> {{ __('events.bot_title_short') }}</h2>
                    <div class="row">
                        <div class="col-md-12">
                            <div class="card" style="overflow:visible">
                                <label class="checkbox-item">
                                    <input type="hidden" name="bot_assistant_enabled" value="0">
                                    <input type="checkbox" name="bot_assistant_enabled" value="1"
                                        id="bot_assistant_enabled_edit"
                                        @checked(old('bot_assistant_enabled', $event->bot_assistant_enabled ?? false))>
                                    <div class="custom-checkbox"></div>
                                    <span>{{ __('events.bot_enable') }}</span>
                                </label>
                                <ul class="list f-16 mt-1">
                                    <li>{{ __('events.bot_squeeze_hint') }}</li>
                                    <li>{{ __('events.bot_visibility_hint') }}</li>
                                </ul>
                            </div>
                        </div>

                        <div class="col-md-6" id="bot_settings_edit"
                             @if(!old('bot_assistant_enabled', $event->bot_assistant_enabled ?? false)) style="display:none" @endif>
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.bot_threshold_short') }}
                                    <strong id="bot_threshold_val_edit" class="cd">
                                        {{ old('bot_assistant_threshold', $event->bot_assistant_threshold ?? 10) }}%
                                    </strong>
                                </label>
                                <input type="range" name="bot_assistant_threshold"
                                    min="5" max="30" step="5"
                                    value="{{ old('bot_assistant_threshold', $event->bot_assistant_threshold ?? 10) }}"
                                    oninput="document.getElementById('bot_threshold_val_edit').textContent = this.value + '%'">
                                <ul class="list f-16 mt-1"><li>{{ __('events.bot_threshold_range_short') }}</li></ul>
                            </div>
                        </div>

                        <div class="col-md-6" id="bot_fill_edit"
                             @if(!old('bot_assistant_enabled', $event->bot_assistant_enabled ?? false)) style="display:none" @endif>
                            <div class="card" style="overflow:visible">
                                <label>{{ __('events.bot_fill_short') }}
                                    <strong id="bot_fill_val_edit" class="cd">
                                        {{ old('bot_assistant_max_fill_pct', $event->bot_assistant_max_fill_pct ?? 40) }}%
                                    </strong>
                                </label>
                                <input type="range" name="bot_assistant_max_fill_pct"
                                    min="10" max="60" step="10"
                                    value="{{ old('bot_assistant_max_fill_pct', $event->bot_assistant_max_fill_pct ?? 40) }}"
                                    oninput="document.getElementById('bot_fill_val_edit').textContent = this.value + '%'">
                                <ul class="list f-16 mt-1"><li>{{ __('events.bot_fill_range_short') }}</li></ul>
                            </div>
                        </div>
                    </div>
                </div>

                @endif

                {{-- ===== БЛОК 8: Описание ===== --}}
                <div class="ramka">
                    <h2 class="-mt-05 h2-ico"><x-ico name="image" size="1.2em" /> {{ __('events.photo_only_title') }}</h2>
                    <div class="row">
                        <div class="col-md-12">
                            @php
                                $userEventPhotos = auth()->user()->getMedia('event_photos')->sortByDesc('created_at');
                                $currentEventPhotos = $event->event_photos ?? [];
                            @endphp
                            <div class="alert alert-info" id="no-event-photos-msg-edit" @if($userEventPhotos->count() > 0) style="display:none" @endif>
                                <p>{{ __('events.photo_empty_p1') }}</p>
                                <p>{{ __('events.photo_select_hint_2_pre') }} <a target="_blank" href="{{ route('user.photos') }}">{{ __('events.photo_select_hint_2_link') }}</a></p>
                            </div>
                            <div class="card" id="event-photos-card-edit" style="overflow:visible{{ $userEventPhotos->count() === 0 ? ';display:none' : '' }}">
                                <label>{{ __('events.photos_label') }}</label>
                                <div class="event-photos-selector-edit"
                                     data-selected='{{ json_encode(old('event_photos_edit') ? json_decode(old('event_photos_edit'), true) : $currentEventPhotos) }}'>
                                    <div class="swiper eventPhotosSwiperEdit">
                                        <div class="swiper-wrapper">
                                            @foreach($userEventPhotos as $photo)
                                            <div class="swiper-slide">
                                                <div class="hover-image mb-1">
                                                    <img src="{{ $photo->getUrl('event_thumb') }}" alt="event photo" loading="lazy"/>
                                                </div>
                                                <div class="mt-1 d-flex between fvc">
                                                    <label class="checkbox-item mb-0">
                                                        <input type="checkbox" class="photo-select-edit" value="{{ $photo->id }}">
                                                        <div class="custom-checkbox"></div>
                                                        <span>{{ __('events.photo_select') }}</span>
                                                    </label>
                                                    <div class="photo-order-badge-edit f-16 b-600 cd"></div>
                                                </div>
                                            </div>
                                            @endforeach
                                        </div>
                                        <div class="swiper-pagination"></div>
                                    </div>
                                    <ul class="list f-16 mt-1">
                                        <li>{{ __('events.photo_select_hint_1') }}</li>
                                        <li>{{ __('events.photo_select_hint_2_pre') }} <a target="_blank" href="{{ route('user.photos') }}">{{ __('events.photo_select_hint_2_link') }}</a></li>
                                    </ul>
                                    <input type="hidden" name="event_photos" id="event_photos_input_edit" value="">
                                </div>
                            </div>
                            @php $photoMainTextEdit = preg_replace('/^[^\p{L}\p{N}]+/u', '', __('events.photo_main')); @endphp
                            <script>
                            document.addEventListener('DOMContentLoaded', function() {
                                var eventSwiper = new Swiper('.eventPhotosSwiperEdit', {
                                    slidesPerView: 1,
                                    spaceBetween: 15,
                                    pagination: { el: '.swiper-pagination', clickable: true },
                                    breakpoints: { 640: { slidesPerView: 1 }, 768: { slidesPerView: 1 }, 1024: { slidesPerView: 1 } }
                                });

                                var container = document.querySelector('.event-photos-selector-edit');
                                var savedPhotos = JSON.parse(container.dataset.selected || '[]');
                                var selectedPhotos = savedPhotos.slice();
                                var MAX_EVENT_PHOTOS = 10;
                                var photoMaxText = @json(__('events.photo_max_reached', ['max' => 10]));
                                var photoSelectLabel = @json(__('events.photo_select'));
                                var photoMainText = @json($photoMainTextEdit);
                                var photoPosPrefix = @json(__('events.photo_pos_n', ['n' => '']));

                                function updateUI() {
                                    document.querySelectorAll('.photo-select-edit').forEach(function(checkbox) {
                                        var id = parseInt(checkbox.value);
                                        var isSelected = selectedPhotos.includes(id);
                                        checkbox.checked = isSelected;
                                        var badge = checkbox.closest('.swiper-slide').querySelector('.photo-order-badge-edit');
                                        if (isSelected) {
                                            var order = selectedPhotos.indexOf(id) + 1;
                                            badge.textContent = order === 1 ? photoMainText : photoPosPrefix + order;
                                        } else {
                                            badge.textContent = '';
                                        }
                                    });
                                    document.getElementById('event_photos_input_edit').value = JSON.stringify(selectedPhotos);
                                }

                                function bindCheckbox(checkbox) {
                                    checkbox.addEventListener('change', function() {
                                        var id = parseInt(this.value);
                                        if (this.checked) {
                                            if (selectedPhotos.length >= MAX_EVENT_PHOTOS) {
                                                this.checked = false;
                                                swal({ text: photoMaxText, icon: 'warning', button: 'OK' });
                                                return;
                                            }
                                            selectedPhotos.push(id);
                                        } else {
                                            var index = selectedPhotos.indexOf(id);
                                            if (index !== -1) selectedPhotos.splice(index, 1);
                                        }
                                        updateUI();
                                    });
                                }

                                document.querySelectorAll('.photo-select-edit').forEach(bindCheckbox);
                                updateUI();

                                // Добавить в список фото, которого ещё нет (загружено в шторке «Ваши фотографии» в приложении)
                                function addPhoto(p) {
                                    if (document.querySelector('.photo-select-edit[value="' + p.id + '"]')) return;
                                    document.getElementById('no-event-photos-msg-edit').style.display = 'none';
                                    document.getElementById('event-photos-card-edit').style.display = '';
                                    var tmp = document.createElement('div');
                                    tmp.innerHTML = '<div class="swiper-slide"><div class="hover-image mb-1"><img alt="event photo" loading="lazy"/></div>'
                                        + '<div class="mt-1 d-flex between fvc"><label class="checkbox-item mb-0"><input type="checkbox" class="photo-select-edit">'
                                        + '<div class="custom-checkbox"></div><span></span></label><div class="photo-order-badge-edit f-16 b-600 cd"></div></div></div>';
                                    var slide = tmp.firstElementChild;
                                    slide.querySelector('img').src = p.thumb;
                                    slide.querySelector('input').value = p.id;
                                    slide.querySelector('span').textContent = photoSelectLabel;
                                    eventSwiper.prependSlide(slide);
                                    eventSwiper.update();
                                    eventSwiper.slideTo(0);
                                    var cb = slide.querySelector('input');
                                    bindCheckbox(cb);
                                    if (selectedPhotos.length < MAX_EVENT_PHOTOS) selectedPhotos.push(parseInt(p.id));
                                    updateUI();
                                }

                                window.addEventListener('vp-overlay-closed', function () {
                                    fetch(@json(route('user.photos.eventList')), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                                        .then(function (r) { return r.json(); })
                                        .then(function (d) { (d.photos || []).slice().reverse().forEach(addPhoto); })
                                        .catch(function () {});
                                });
                            });
                            </script>
                        </div>
                    </div>
                </div>

                <div class="ramka">
                    <h2 class="-mt-05 h2-ico"><x-ico name="file-text" size="1.2em" /> {{ __('events.desc_only_title') }}</h2>
                    <div class="row">
                        <div class="col-md-12">
                            <div class="card" style="overflow:visible">
                                <input id="description_html_edit" type="hidden" name="description_html"
                                    value="{{ old('description_html', $event->description_html ?? '') }}">
                                <trix-editor input="description_html_edit" class="trix-content"></trix-editor>
                                @error('description_html')
                                    <div class="text-red-600 text-sm mt-2">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ===== БЛОК: Повторение мероприятия ===== --}}
                <div class="ramka">
                    <h2 class="-mt-05 h2-ico"><x-ico name="repeat" size="1.2em" /> {{ __('events.recurrence_title') }}</h2>
                    <div id="recurrence_box">
                        <div class="mb-1">
                            <label class="checkbox-item">
                                <input type="hidden" name="is_recurring" value="0">
                                <input type="checkbox" name="is_recurring" value="1" id="is_recurring_edit"
                                    @checked($recIsRecurring)>
                                <div class="custom-checkbox"></div>
                                <span>{{ __('events.recurrence_toggle') }}</span>
                            </label>
                        </div>

                        <div class="row mt-2" id="recurrence_fields_edit" style="{{ $recIsRecurring ? '' : 'display:none;' }}">

                            {{-- Тип повторения --}}
                            <div class="col-md-4">
                                <div class="card">
                                    <label>{{ __('events.recurrence_type') }}</label>
                                    <select name="recurrence_type" id="recurrence_type_edit">
                                        <option value="">{{ __('events.tournament_choose') }}</option>
                                        <option value="daily"   @selected($recType === 'daily')>{{ __('events.recurrence_daily') }}</option>
                                        <option value="weekly"  @selected($recType === 'weekly')>{{ __('events.recurrence_weekly') }}</option>
                                        <option value="monthly" @selected($recType === 'monthly')>{{ __('events.recurrence_monthly') }}</option>
                                    </select>

                                    {{-- Дни недели (только для weekly) --}}
                                    <div class="mt-2" id="weekdays_wrap_edit" style="{{ $recType === 'weekly' ? '' : 'display:none;' }}">
                                        <label>{{ __('events.recurrence_weekdays') }}</label>
                                        <div class="row row2">
                                            @foreach([1 => __('events.weekdays.1'), 2 => __('events.weekdays.2'), 3 => __('events.weekdays.3'), 4 => __('events.weekdays.4'), 5 => __('events.weekdays.5'), 6 => __('events.weekdays.6'), 7 => __('events.weekdays.7')] as $num => $label)
                                                <div class="col-6">
                                                    <label class="checkbox-item">
                                                        <input type="checkbox" name="recurrence_weekdays[]"
                                                            value="{{ $num }}" @checked(in_array($num, array_map('intval', $recWeekdays)))>
                                                        <div class="custom-checkbox"></div>
                                                        <span>{{ $label }}</span>
                                                    </label>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- Окончание --}}
                            <div class="col-md-4">
                                <div class="card">
                                    <label>{{ __('events.recurrence_end') }}</label>
                                    <div class="flex flex-col gap-2">
                                        <label class="radio-item">
                                            <input type="radio" name="recurrence_end_type" value="none" @checked($recEndType === 'none')>
                                            <div class="custom-radio"></div>
                                            <span>{{ __('events.recurrence_end_none') }}</span>
                                        </label>
                                        <label class="radio-item">
                                            <input type="radio" name="recurrence_end_type" value="until" @checked($recEndType === 'until')>
                                            <div class="custom-radio"></div>
                                            <span>{{ __('events.recurrence_end_until') }}</span>
                                        </label>
                                        <div class="mb-1">
                                            <input type="date" name="recurrence_end_until"
                                                value="{{ $recEndUntil }}">
                                        </div>
                                        <label class="radio-item">
                                            <input type="radio" name="recurrence_end_type" value="count" @checked($recEndType === 'count')>
                                            <div class="custom-radio"></div>
                                            <span>{{ __('events.recurrence_end_count') }}</span>
                                        </label>
                                        <input type="number" min="1" name="recurrence_end_count"
                                            value="{{ $recEndCount ?: '' }}"
                                            placeholder="{{ __('events.recurrence_count_ph') }}">
                                        <div class="pb-05"></div>
                                    </div>
                                </div>
                            </div>

                            {{-- Интервал --}}
                            <div class="col-md-4">
                                <div class="card">
                                    <label>{{ __('events.recurrence_interval') }}</label>
                                    <input type="number" min="1" max="365"
                                        id="recurrence_interval_edit"
                                        name="recurrence_interval"
                                        value="{{ $recInterval }}">
                                    <ul class="list f-16 mt-1">
                                        <li>{{ __('events.recurrence_int_1') }}</li>
                                        <li>{{ __('events.recurrence_int_2') }}</li>
                                    </ul>
                                </div>
                            </div>

                        </div>

                        <script>
                            document.addEventListener('DOMContentLoaded', () => {
                                const cb       = document.getElementById('is_recurring_edit');
                                const fields   = document.getElementById('recurrence_fields_edit');
                                const typesel  = document.getElementById('recurrence_type_edit');
                                const wdWrap   = document.getElementById('weekdays_wrap_edit');

                                function sync() {
                                    fields.style.display = cb.checked ? '' : 'none';
                                    wdWrap.style.display  = (typesel.value === 'weekly') ? '' : 'none';
                                }
                                cb.addEventListener('change', sync);
                                typesel.addEventListener('change', sync);
                                sync();
                            });
                        </script>
                    </div>
                </div>

                {{-- КНОПКИ --}}
                <div class="ramka">
                    <input type="hidden" name="future_occurrences_action" id="future_occurrences_action" value="keep">
                    <div class="form-actions-row">
                        <a href="{{ route('events.create.event_management') }}" class="btn btn-secondary">{{ __('events.edit_btn_cancel') }}</a>
                        <button type="submit" class="btn" id="edit_save_btn">{{ __('events.edit_btn_save') }}</button>
                    </div>
                </div>

            </form>
        </div>
    </div>

    <x-slot name="script">
        <script src="/assets/fas.js"></script>
        <script src="/assets/org.js"></script>

        <script>
        // Терминология уровней (питерская/стандартная) — тот же паттерн, что в
        // create/step1.blade.php. Город здесь можно менять динамически (city-
        // autocomplete ниже) — переключение вызывается из loadCityMeta().
        window.__levelTerminologyNames = {
            standard: @json(collect(level_numbers())->mapWithKeys(fn ($l) => [$l => level_name($l, 'standard')])),
            spb: @json(collect(level_numbers())->mapWithKeys(fn ($l) => [$l => level_name($l, 'spb')])),
            intl: @json(collect(level_numbers())->mapWithKeys(fn ($l) => [$l => level_name($l, 'intl')])),
        };
        </script>

        <script>
        function initMgmtForm() {

            // --- Длительность ---
            const dDays    = document.querySelector('[name="duration_days"]');
            const dHours   = document.querySelector('[name="duration_hours"]');
            const dMinutes = document.querySelector('[name="duration_minutes"]');
            const dSec     = document.getElementById('duration_sec_edit');
            function syncDuration() {
                const d = Math.max(0, parseInt(dDays?.value || 0, 10));
                const h = Math.max(0, parseInt(dHours?.value || 0, 10));
                const m = Math.max(0, Math.min(59, parseInt(dMinutes?.value || 0, 10)));
                if (dSec) dSec.value = d * 86400 + h * 3600 + m * 60;
            }
            dDays?.addEventListener('input', syncDuration);
            dDays?.addEventListener('change', syncDuration);
            dHours?.addEventListener('change', syncDuration);
            dMinutes?.addEventListener('change', syncDuration);
            dHours?.addEventListener('input', syncDuration);
            dMinutes?.addEventListener('input', syncDuration);
            syncDuration();

            // --- Напоминание ---
            const rH = document.getElementById('remind_hours_edit');
            const rM = document.getElementById('remind_minutes_edit');
            const rHid = document.getElementById('remind_hidden_edit');
            const rHint = document.getElementById('remind_fire_at_hint_edit');

            // Конвертирует datetime-local строку + timezone в UTC Date.
            // startsVal = "2026-05-13T19:30" (локальное время мероприятия), tzName = "Asia/Novosibirsk"
            function localEventTimeToUTC(startsVal, tzName) {
                if (!startsVal || !tzName) return null;
                try {
                    // Временно трактуем как UTC, чтобы узнать смещение timezone
                    const naiveUTC = new Date(startsVal + ':00Z');
                    const parts = new Intl.DateTimeFormat('en-CA', {
                        timeZone: tzName, hour12: false,
                        year: 'numeric', month: '2-digit', day: '2-digit',
                        hour: '2-digit', minute: '2-digit'
                    }).formatToParts(naiveUTC);
                    const get = t => parts.find(p => p.type === t).value;
                    const tzMs = new Date(get('year')+'-'+get('month')+'-'+get('day')+'T'+get('hour')+':'+get('minute')+':00Z').getTime();
                    const offsetMs = tzMs - naiveUTC.getTime(); // смещение tz в мс
                    return new Date(naiveUTC.getTime() - offsetMs); // корректный UTC
                } catch(e) { return null; }
            }

            function syncRemind() {
                const h = Math.max(0, parseInt(rH?.value || 0, 10));
                const m = Math.max(0, Math.min(59, parseInt(rM?.value || 0, 10)));
                if (rHid) rHid.value = h * 60 + m;

                if (rHint) {
                    const startsVal = document.querySelector('input[name="starts_at"]')?.value || '';
                    const tz = document.querySelector('input[name="timezone"]')?.value || '';
                    if (startsVal && tz) {
                        const startsUTC = localEventTimeToUTC(startsVal, tz);
                        if (startsUTC) {
                            const fireUTC = new Date(startsUTC.getTime() - (h * 60 + m) * 60000);
                            try {
                                const fmt = new Intl.DateTimeFormat('ru-RU', {
                                    timeZone: tz, day: '2-digit', month: '2-digit',
                                    hour: '2-digit', minute: '2-digit', hour12: false
                                });
                                rHint.textContent = '→ Напоминание придёт ~' + fmt.format(fireUTC) + ' (' + tz + ')';
                            } catch(e) { rHint.textContent = ''; }
                        } else { rHint.textContent = ''; }
                    } else { rHint.textContent = ''; }
                }
            }
            rH?.addEventListener('input', syncRemind);
            rM?.addEventListener('input', syncRemind);
            document.querySelector('input[name="starts_at"]')?.addEventListener('input', syncRemind);
            syncRemind();

            // --- Окно регистрации (часы+минуты → hidden total минут) ---
            function syncRegHM(hSel, mSel, hidden) {
                if (!hSel || !mSel || !hidden) return;
                var total = parseInt(hSel.value) * 60 + parseInt(mSel.value);
                if (total < 1) total = 1;
                hidden.value = total;
            }
            function syncRegHMAllowZero(hSel, mSel, hidden) {
                if (!hSel || !mSel || !hidden) return;
                hidden.value = parseInt(hSel.value) * 60 + parseInt(mSel.value);
            }
            var regEndsH   = document.getElementById('mgmt_reg_ends_h');
            var regEndsM   = document.getElementById('mgmt_reg_ends_m');
            var regEndsHid = document.getElementById('mgmt_reg_ends_min');
            var cancelH    = document.getElementById('mgmt_cancel_h');
            var cancelM    = document.getElementById('mgmt_cancel_m');
            var cancelHid  = document.getElementById('mgmt_cancel_min');
            var cancelWH   = document.getElementById('mgmt_cancel_waitlist_h');
            var cancelWM   = document.getElementById('mgmt_cancel_waitlist_m');
            var cancelWHid = document.getElementById('mgmt_cancel_waitlist_min');
            regEndsH?.addEventListener('change', function() { syncRegHM(regEndsH, regEndsM, regEndsHid); });
            regEndsM?.addEventListener('change', function() { syncRegHM(regEndsH, regEndsM, regEndsHid); });
            cancelH?.addEventListener('change',  function() { syncRegHM(cancelH,  cancelM,  cancelHid); });
            cancelM?.addEventListener('change',  function() { syncRegHM(cancelH,  cancelM,  cancelHid); });
            cancelWH?.addEventListener('change', function() { syncRegHMAllowZero(cancelWH, cancelWM, cancelWHid); });
            cancelWM?.addEventListener('change', function() { syncRegHMAllowZero(cancelWH, cancelWM, cancelWHid); });
            syncRegHM(regEndsH, regEndsM, regEndsHid);
            syncRegHM(cancelH,  cancelM,  cancelHid);
            syncRegHMAllowZero(cancelWH, cancelWM, cancelWHid);

            // --- Турниры и Кемпы — окно регистрации/запрет отмены в днях+часах ---
            function syncRegDH(dSel, hSel, hidden) {
                if (!dSel || !hSel || !hidden) return;
                var total = parseInt(dSel.value || 0, 10) * 1440 + parseInt(hSel.value || 0, 10) * 60;
                if (total < 1) total = 1;
                hidden.value = total;
            }
            function syncRegDHAllowZero(dSel, hSel, hidden) {
                if (!dSel || !hSel || !hidden) return;
                hidden.value = parseInt(dSel.value || 0, 10) * 1440 + parseInt(hSel.value || 0, 10) * 60;
            }

            var mgmtFormatEl = document.getElementById('mgmt_format');
            var regEndsD    = document.getElementById('mgmt_reg_ends_d_alt');
            var regEndsHAlt = document.getElementById('mgmt_reg_ends_h_alt');
            var cancelD     = document.getElementById('mgmt_cancel_d_alt');
            var cancelHAlt  = document.getElementById('mgmt_cancel_h_alt');
            var cancelWD    = document.getElementById('mgmt_cancel_waitlist_d_alt');
            var cancelWHAlt = document.getElementById('mgmt_cancel_waitlist_h_alt');

            function mgmtIsDaysMode() {
                var v = mgmtFormatEl ? mgmtFormatEl.value : 'game';
                return v === 'tournament' || v === 'camp';
            }

            function applyMgmtRegWindowGranularity() {
                var daysMode = mgmtIsDaysMode();
                var pairs = [
                    { hmWrap: 'mgmt_reg_ends_hm_wrap', dhWrap: 'mgmt_reg_ends_dh_wrap', hintHm: 'mgmt_reg_ends_hint_hm', hintDh: 'mgmt_reg_ends_hint_dh', hSel: regEndsH, mSel: regEndsM },
                    { hmWrap: 'mgmt_cancel_hm_wrap', dhWrap: 'mgmt_cancel_dh_wrap', hintHm: 'mgmt_cancel_hint_hm', hintDh: 'mgmt_cancel_hint_dh', hSel: cancelH, mSel: cancelM },
                    { hmWrap: 'mgmt_cancel_waitlist_hm_wrap', dhWrap: 'mgmt_cancel_waitlist_dh_wrap', hintHm: 'mgmt_cancel_waitlist_hint_hm', hintDh: 'mgmt_cancel_waitlist_hint_dh', hSel: cancelWH, mSel: cancelWM }
                ];
                pairs.forEach(function(p) {
                    var hmWrap = document.getElementById(p.hmWrap);
                    var dhWrap = document.getElementById(p.dhWrap);
                    var hintHm = document.getElementById(p.hintHm);
                    var hintDh = document.getElementById(p.hintDh);
                    if (hmWrap) hmWrap.style.display = daysMode ? 'none' : 'flex';
                    if (dhWrap) dhWrap.style.display = daysMode ? 'flex' : 'none';
                    if (hintHm) hintHm.style.display = daysMode ? 'none' : '';
                    if (hintDh) hintDh.style.display = daysMode ? '' : 'none';
                    // Старые селекты (часы+минуты) без name — в POST и так не попадают,
                    // но отключаем их и визуально, чтобы не оставлять псевдо-интерактивные
                    // поля видимыми при скрытом состоянии (устойчивость к .d-flex !important).
                    if (p.hSel) p.hSel.disabled = daysMode;
                    if (p.mSel) p.mSel.disabled = daysMode;
                });
                if (daysMode) {
                    syncRegDH(regEndsD, regEndsHAlt, regEndsHid);
                    syncRegDH(cancelD, cancelHAlt, cancelHid);
                    syncRegDHAllowZero(cancelWD, cancelWHAlt, cancelWHid);
                } else {
                    syncRegHM(regEndsH, regEndsM, regEndsHid);
                    syncRegHM(cancelH, cancelM, cancelHid);
                    syncRegHMAllowZero(cancelWH, cancelWM, cancelWHid);
                }
            }
            regEndsD?.addEventListener('change', function() { if (mgmtIsDaysMode()) syncRegDH(regEndsD, regEndsHAlt, regEndsHid); });
            regEndsHAlt?.addEventListener('change', function() { if (mgmtIsDaysMode()) syncRegDH(regEndsD, regEndsHAlt, regEndsHid); });
            cancelD?.addEventListener('change', function() { if (mgmtIsDaysMode()) syncRegDH(cancelD, cancelHAlt, cancelHid); });
            cancelHAlt?.addEventListener('change', function() { if (mgmtIsDaysMode()) syncRegDH(cancelD, cancelHAlt, cancelHid); });
            cancelWD?.addEventListener('change', function() { if (mgmtIsDaysMode()) syncRegDHAllowZero(cancelWD, cancelWHAlt, cancelWHid); });
            cancelWHAlt?.addEventListener('change', function() { if (mgmtIsDaysMode()) syncRegDHAllowZero(cancelWD, cancelWHAlt, cancelWHid); });
            mgmtFormatEl?.addEventListener('change', applyMgmtRegWindowGranularity);
            applyMgmtRegWindowGranularity();

            // --- Бот-ассистент toggle ---
            const botChk = document.getElementById('bot_assistant_enabled_edit');
            const botSettings = document.getElementById('bot_settings_edit');
            const botFill     = document.getElementById('bot_fill_edit');
            const botIcon     = document.getElementById('bot_icon_edit');
            function syncBot() {
                const show = botChk?.checked;
                if (botSettings) botSettings.style.display = show ? '' : 'none';
                if (botFill) botFill.style.display = show ? '' : 'none';
                if (botIcon) botIcon.style.color = show ? '#10b981' : '#9ca3af';
            }
            botChk?.addEventListener('change', syncBot);

            // --- Location preview ---
            const sel = document.getElementById('location_id_edit');
            const wrap = document.getElementById('location_preview_edit');
            const img = document.getElementById('lpe_img');
            const noimg = document.getElementById('lpe_noimg');
            const nameEl = document.getElementById('lpe_name');
            const metaEl = document.getElementById('lpe_meta');
            const mapWrap = document.getElementById('lpe_map_wrap');
            const mapEl = document.getElementById('lpe_map');

            function updateTimelineColorVisibilityEdit(opt) {
                const block = document.getElementById('timeline_color_block_edit');
                if (!block) return;
                const acWrap = document.getElementById('edit-city-ac-wrap');
                const ownerId = opt ? Number(opt.getAttribute('data-owner') || 0) : 0;
                const currentUserId = acWrap ? Number(acWrap.getAttribute('data-current-user-id') || 0) : 0;
                const isClubManager = acWrap ? acWrap.getAttribute('data-is-club-manager') === '1' : false;
                const show = isClubManager && ownerId > 0 && currentUserId > 0 && ownerId === currentUserId;
                block.style.display = show ? '' : 'none';
            }

            function updatePreview() {
                const opt = sel?.options[sel.selectedIndex];
                updateTimelineColorVisibilityEdit(opt);
                if (!opt?.value) { wrap?.classList.add('hidden'); return; }
                wrap?.classList.remove('hidden');
                if (nameEl) nameEl.textContent = opt.getAttribute('data-name') || '';
                const city = opt.getAttribute('data-city') || '';
                const addr = opt.getAttribute('data-address') || '';
                if (metaEl) metaEl.textContent = [city, addr].filter(Boolean).join(' · ');
                const thumb = opt.getAttribute('data-thumb') || '';
                if (thumb && img && noimg) {
                    img.src = thumb; img.classList.remove('hidden'); noimg.classList.add('hidden');
                } else if (img && noimg) {
                    img.src = ''; img.classList.add('hidden'); noimg.classList.remove('hidden');
                }
                const lat = (opt.getAttribute('data-lat') || '').trim();
                const lng = (opt.getAttribute('data-lng') || '').trim();
                if (mapWrap && mapEl && lat && lng && !isNaN(lat) && !isNaN(lng)) {
                    mapWrap.style.display = '';
                    mapEl.src = `https://yandex.ru/map-widget/v1/?ll=${lng},${lat}&z=15&l=map&pt=${lng},${lat},pm2rdm`;
                } else if (mapWrap) {
                    mapWrap.style.display = 'none';
                }
            }
            sel?.addEventListener('change', updatePreview);
            updatePreview();

            // --- City autocomplete + dynamic locations ---
            (function() {
                var cityWrap   = document.getElementById('edit-city-ac-wrap');
                var cityInput  = document.getElementById('edit_city_q');
                var cityIdEl   = document.getElementById('edit_city_id');
                var tzHidden   = document.getElementById('mgmt_timezone_hidden');
                var tzLabel    = document.getElementById('edit_tz_label');
                var locSel     = document.getElementById('location_id_edit');
                var timer      = null;

                if (!cityWrap || !cityInput) return;

                var dd      = document.getElementById('edit_city_dd');
                var locUrl  = cityWrap.getAttribute('data-locations-url') || '';
                var metaUrl = cityWrap.getAttribute('data-city-meta-url') || '';
                var srchUrl = cityWrap.getAttribute('data-search-url') || '';
                var savedLocationId = {{ (int)old('location_id', (int)$event->location_id) }};

                function esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
                function showDd() { dd && dd.classList.add('form-select-dropdown--active'); }
                function hideDd() { dd && dd.classList.remove('form-select-dropdown--active'); }

                // Терминология уровней при смене города — см. app/helpers.php
                // level_terminology_scope_for_region() на сервере (единая точка
                // правды продублирована здесь намеренно: город меняется без
                // перезагрузки страницы). НЕ используем item.region_display из
                // ответа поиска городов — тот схлопывает регион в null, если
                // совпадает с именем города (ровно случай Санкт-Петербурга), лучше
                // сырое region из ajax.cities.meta (см. CityMetaController).
                function levelScopeForRegion(region, country) {
                    country = String(country || '').toUpperCase();
                    if (country && ['RU', 'KZ', 'UZ'].indexOf(country) === -1) return 'intl';
                    return (region === 'Санкт-Петербург' || region === 'Ленинградская область') ? 'spb' : 'standard';
                }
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
                        // грабля createCustomSelect: перезаполнение опций не подхватывается
                        // кастомной обёрткой само по себе, нужно пересоздать её.
                        if (window.customSelect && typeof window.customSelect.destroy === 'function'
                            && typeof window.createCustomSelect === 'function' && window.jQuery) {
                            window.customSelect.destroy(id);
                            window.createCustomSelect(window.jQuery(select));
                        }
                    });
                }

                function fetchJson(url, cb) {
                    var xhr = new XMLHttpRequest();
                    xhr.open('GET', url);
                    xhr.setRequestHeader('Accept', 'application/json');
                    xhr.onload = function() { try { cb(JSON.parse(xhr.responseText)); } catch(e) { cb(null); } };
                    xhr.onerror = function() { cb(null); };
                    xhr.send();
                }

                function fillLocations(items, preselect) {
                    if (!locSel) return;
                    var current = preselect != null ? preselect : parseInt(locSel.value || 0);
                    locSel.innerHTML = '<option value="">' + @json(__("events.tournament_choose")) + '</option>';
                    (items || []).forEach(function(loc) {
                        var opt = document.createElement('option');
                        opt.value = loc.id;
                        opt.textContent = loc.name + (loc.address ? ' — ' + loc.address : '');
                        opt.setAttribute('data-name', loc.name || '');
                        opt.setAttribute('data-city', '');
                        opt.setAttribute('data-address', loc.address || '');
                        opt.setAttribute('data-lat', loc.lat || '');
                        opt.setAttribute('data-lng', loc.lng || '');
                        opt.setAttribute('data-thumb', loc.thumb || '');
                        opt.setAttribute('data-owner', loc.owner_id || '0');
                        if (loc.id === current) opt.selected = true;
                        locSel.appendChild(opt);
                    });
                    if (window.jQuery && typeof window.initCustomSelects === 'function') {
                        try {
                            var $sel = window.jQuery(locSel);
                            while ($sel.prev('.form-select-wrapper').length) $sel.prev('.form-select-wrapper').remove();
                            $sel.removeData('custom-initialized');
                            window.initCustomSelects();
                        } catch(e) {}
                    }
                    if (typeof updatePreview === 'function') updatePreview();
                }

                function loadLocations(cityId, preselect) {
                    if (!locUrl || !cityId) return;
                    fetchJson(locUrl + '?city_id=' + encodeURIComponent(cityId), function(data) {
                        fillLocations(data && data.ok ? (data.items || []) : [], preselect);
                    });
                }

                // ===== Создание локации организатором: модалка с картой, затем выбор новой локации =====
                var orgLocBtn = document.getElementById('org_location_create_btn_edit');
                if (orgLocBtn) {
                    orgLocBtn.addEventListener('click', function() {
                        var cid = cityIdEl ? cityIdEl.value : '';
                        if (!cid) {
                            var needCity = orgLocBtn.getAttribute('data-need-city') || '';
                            if (typeof swal === 'function') swal({ text: needCity, icon: 'warning' }); else alert(needCity);
                            return;
                        }
                        var url = (orgLocBtn.getAttribute('data-url') || '') + '?embed=1&city_id=' + encodeURIComponent(cid);
                        if (window.jQuery && window.jQuery.fancybox) {
                            window.jQuery.fancybox.open({
                                src: url, type: 'iframe',
                                opts: { smallBtn: true, iframe: { preload: false, css: { width: '760px', maxWidth: '96vw', height: '92vh' } } }
                            });
                        } else {
                            window.open(url, '_blank');
                        }
                    });
                    window.addEventListener('message', function(e) {
                        if (e.origin !== window.location.origin) return;
                        var d = e.data;
                        if (!d || d.type !== 'location-created') return;
                        loadLocations(d.cityId, parseInt(d.id, 10));
                        if (window.jQuery && window.jQuery.fancybox) window.jQuery.fancybox.close(true);
                    });
                }

                function loadCityMeta(cityId) {
                    if (!metaUrl || !cityId) return;
                    fetchJson(metaUrl + '?city_id=' + encodeURIComponent(cityId), function(data) {
                        if (!data || !data.ok) return;
                        if (tzHidden && data.timezone) tzHidden.value = data.timezone;
                        if (tzLabel) tzLabel.textContent = data.timezone || '';
                        relabelLevelSelects(levelScopeForRegion(data.region, data.country));
                        // syncRemind находится в DOMContentLoaded, не глобальна — hint обновится при следующем изменении remind полей
                    });
                }

                function applyCity(id, label) {
                    if (cityIdEl) cityIdEl.value = id ? String(id) : '';
                    if (cityInput) cityInput.value = label || '';
                    hideDd();
                    if (id) {
                        loadLocations(id, null);
                        loadCityMeta(id);
                    }
                }

                function renderResults(items) {
                    if (!dd) return;
                    dd.innerHTML = '';
                    if (!items.length) {
                        dd.innerHTML = '<div class="city-message">Ничего не найдено</div>';
                        showDd(); return;
                    }
                    items.forEach(function(item) {
                        var div = document.createElement('div');
                        div.className = 'trainer-item form-select-option';
                        var sub = [];
                        if (item.country_code) sub.push(item.country_code);
                        if (item.region_display) sub.push(item.region_display);
                        if (item.timezone) sub.push(item.timezone);
                        div.innerHTML = '<div class="text-sm" style="font-weight:600">' + esc(item.name) + '</div>'
                            + (sub.length ? '<div class="f-14" style="opacity:.6">' + esc(sub.join(' · ')) + '</div>' : '');
                        div.addEventListener('click', function() {
                            var label = item.name + (sub.length ? ' (' + [item.country_code, item.region_display].filter(Boolean).join(', ') + ')' : '');
                            applyCity(item.id, label);
                        });
                        dd.appendChild(div);
                    });
                    showDd();
                }

                cityInput.addEventListener('input', function() {
                    clearTimeout(timer);
                    if (cityIdEl) cityIdEl.value = '';
                    var q = cityInput.value.trim();
                    if (q.length < 2) { hideDd(); return; }
                    if (dd) { dd.innerHTML = '<div class="city-message">Поиск…</div>'; showDd(); }
                    timer = setTimeout(function() {
                        if (!srchUrl) return;
                        var url = srchUrl + '?q=' + encodeURIComponent(q) + '&limit=20';
                        fetchJson(url, function(data) {
                            var items = Array.isArray(data) ? data : (data && data.items ? data.items : []);
                            renderResults(items);
                        });
                    }, 250);
                });

                document.addEventListener('click', function(e) {
                    var wrap = document.getElementById('edit-city-ac-wrap');
                    if (wrap && !wrap.contains(e.target)) hideDd();
                });

                cityInput.addEventListener('keydown', function(e) { if (e.key === 'Escape') hideDd(); });

                // При загрузке — если есть текущий город, локации уже отрендерены сервером (статика).
                // Ничего дополнительно не нужно.
            })();

            // --- Пересчёт Макс. игроков (teams_count × team_size из субтайпа) ---
            // team_size берётся из sizes[subtypeEl.value]: 2x2→2, 3x3→3, 4x4→4, 4x2→6, 5x1→6, 5x1_libero→7
            var _mgmtSizes = { '2x2':2, '3x3':3, '4x4':4, '4x2':6, '5x1':6, '5x1_libero':7 };
            function mgmtRecalcMax() {
                var maxEl     = document.getElementById('mgmt_game_max_players');
                var subtypeEl = document.getElementById('mgmt_game_subtype');
                var teamsEl   = document.getElementById('mgmt_teams_count');
                if (!maxEl || !subtypeEl || !teamsEl) return;
                var tc = parseInt(teamsEl.value, 10) || 0;
                var ts = _mgmtSizes[subtypeEl.value] || 0;
                if (tc > 0 && ts > 0) maxEl.value = tc * ts;
            }
            $(document).on('input change', '#mgmt_teams_count', mgmtRecalcMax);
            $(document).on('change', '#mgmt_game_subtype', mgmtRecalcMax);
            mgmtRecalcMax();

            // --- Подсказка: дата открытия регистрации ---
            (function() {
                var evStartTs = {!! $evStartsAt ? $evStartsAt->timestamp : 0 !!};
                var evTz = {!! json_encode($event->timezone ?? 'UTC') !!};
                function mgmtUpdateRegHint() {
                    var hint = document.getElementById('mgmt_reg_starts_hint');
                    var dSel = document.getElementById('mgmt_reg_starts_d');
                    var hSel = document.getElementById('mgmt_reg_starts_h');
                    if (!hint || !dSel || !hSel || !evStartTs) return;
                    var d = parseInt(dSel.value, 10) || 0;
                    var h = parseInt(hSel.value, 10) || 0;
                    var regDate = new Date((evStartTs - d * 86400 - h * 3600) * 1000);
                    try {
                        hint.textContent = '→ Открытие регистрации: ' + new Intl.DateTimeFormat('ru-RU', {
                            timeZone: evTz, day:'2-digit', month:'2-digit', year:'numeric',
                            hour:'2-digit', minute:'2-digit', hour12: false
                        }).format(regDate) + ' (' + evTz + ')';
                    } catch(e) { hint.textContent = ''; }
                }
                $(document).on('change', '#mgmt_reg_starts_d, #mgmt_reg_starts_h', mgmtUpdateRegHint);

                // «Начало рег. абонементов» нельзя поставить позже общего старта регистрации
                function mgmtClampSubReg() {
                    var gD = document.getElementById('mgmt_reg_starts_d'), gH = document.getElementById('mgmt_reg_starts_h');
                    var sD = document.getElementById('mgmt_sub_reg_starts_d'), sH = document.getElementById('mgmt_sub_reg_starts_h');
                    if (!gD || !gH || !sD || !sH) return;
                    var g = (parseInt(gD.value,10)||0) * 24 + (parseInt(gH.value,10)||0);
                    var s = (parseInt(sD.value,10)||0) * 24 + (parseInt(sH.value,10)||0);
                    if (s < g) {
                        sD.value = gD.value; sH.value = gH.value;
                        if (window.customSelect) { window.customSelect.update('mgmt_sub_reg_starts_d'); window.customSelect.update('mgmt_sub_reg_starts_h'); }
                    }
                }
                $(document).on('change', '#mgmt_reg_starts_d, #mgmt_reg_starts_h, #mgmt_sub_reg_starts_d, #mgmt_sub_reg_starts_h', mgmtClampSubReg);
                $(document).on('input', 'input[name="starts_at"]', mgmtUpdateRegHint);
                mgmtUpdateRegHint();
            })();

            // --- Синхронизация "Состав команды" со схемой турнира ---
            // Без этого при смене схемы (напр. 5x1_libero → 5x1) поле "Состав команды"
            // оставалось от старой схемы — как и require_libero (см. фикс в EventManagementController).
            (function() {
                var schemeSel = document.getElementById('mgmt_tournament_game_scheme');
                var minInput  = document.getElementById('mgmt_tournament_team_size_min');
                if (!schemeSel || !minInput) return;
                var schemeDefaults = { '4x4': 4, '4x2': 6, '5x1': 6, '5x1_libero': 7, '2x2': 2, '3x3': 3 };
                $(document).on('change', '#mgmt_tournament_game_scheme', function() {
                    var def = schemeDefaults[this.value];
                    if (def !== undefined) minInput.value = String(def);
                });
            })();

        } // end initMgmtForm

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initMgmtForm);
        } else {
            setTimeout(initMgmtForm, 0);
        }

            // === Payment link toggle ===
            const payMethodSel = document.querySelector('select[name="payment_method"]');
            const payLinkBlock = document.getElementById('payment-link-block');
            const cashTrackingWrapEdit = document.getElementById('cash_tracking_wrap_edit');
            function syncPayLink() {
                if (!payMethodSel) return;
                const needsLink = ['tbank_link','sber_link'].includes(payMethodSel.value);
                if (payLinkBlock) payLinkBlock.style.display = needsLink ? '' : 'none';
                if (cashTrackingWrapEdit) cashTrackingWrapEdit.style.display = payMethodSel.value === 'cash' ? '' : 'none';
            }
            syncPayLink();
            payMethodSel?.addEventListener('change', syncPayLink);

        
    // Переключение хинтов режима оплаты турнира
    (function() {
        var sel = document.getElementById('tournament_payment_mode_edit');
        var hTeam = document.getElementById('hint_team_edit');
        var hPp = document.getElementById('hint_pp_edit');
        var isPaid = document.getElementById('is_paid_edit');
        var wrap = document.getElementById('tournament_payment_mode_edit_wrap');

        function syncTpmEdit() {
            if (!sel) return;
            if (hTeam) hTeam.style.display = sel.value === 'team' ? '' : 'none';
            if (hPp) hPp.style.display = sel.value === 'per_player' ? '' : 'none';
            if (wrap && isPaid) wrap.style.display = isPaid.checked ? '' : 'none';
        }

        if (sel) sel.addEventListener('change', syncTpmEdit);
        if (isPaid) isPaid.addEventListener('change', syncTpmEdit);
        syncTpmEdit();
    })();

    // Перехват submit: диалог только если изменилось расписание серии
    (function() {
        var isRecurringNow = {{ $event->is_recurring ? 'true' : 'false' }};
        var btn = document.getElementById('edit_save_btn');
        if (!btn) return;
        var form = btn.closest('form');
        if (!form || !isRecurringNow) return;

        // Снимок исходных значений расписания (из PHP на момент загрузки страницы)
        var origSchedule = {
            starts_at:  @json(\Carbon\Carbon::parse($event->starts_at, 'UTC')->setTimezone($event->timezone ?? 'UTC')->format('Y-m-d')),
            type:       @json($recType),
            interval:   @json((string)$recInterval),
            end_type:   @json($recEndType),
            end_until:  @json($recEndUntil),
            end_count:  @json((string)$recEndCount),
            weekdays:   @json(array_map('strval', $recWeekdays)),
        };

        function scheduleChanged() {
            var cb = document.getElementById('is_recurring_edit');
            if (!cb || !cb.checked) return false; // снимают повторение — не наш случай

            // starts_at
            var startsField = form.querySelector('[name="starts_at"]');
            if (startsField && startsField.value.slice(0, 10) !== origSchedule.starts_at) return true;

            // recurrence_type
            var typeField = form.querySelector('[name="recurrence_type"]');
            if (typeField && typeField.value !== origSchedule.type) return true;

            // recurrence_interval
            var intField = form.querySelector('[name="recurrence_interval"]');
            if (intField && String(intField.value || '1') !== origSchedule.interval) return true;

            // recurrence_end_type
            var endRadio = form.querySelector('[name="recurrence_end_type"]:checked');
            if (endRadio && endRadio.value !== origSchedule.end_type) return true;

            // recurrence_end_until
            var untilField = form.querySelector('[name="recurrence_end_until"]');
            if (untilField && untilField.value !== origSchedule.end_until) return true;

            // recurrence_end_count
            var countField = form.querySelector('[name="recurrence_end_count"]');
            if (countField && String(countField.value || '0') !== origSchedule.end_count) return true;

            // recurrence_weekdays (порядок не важен)
            var checked = Array.from(form.querySelectorAll('[name="recurrence_weekdays[]"]:checked'))
                .map(function(el) { return el.value; }).sort();
            var orig = origSchedule.weekdays.slice().sort();
            if (JSON.stringify(checked) !== JSON.stringify(orig)) return true;

            return false;
        }

        form.addEventListener('submit', function(e) {
            if (!scheduleChanged()) return; // расписание не менялось — отправляем без диалога

            e.preventDefault();

            swal({
                title: 'Изменить расписание серии',
                text: 'Что сделать с уже созданными будущими повторениями?',
                icon: 'warning',
                buttons: {
                    keep: {
                        text: 'Оставить',
                        value: 'keep',
                    },
                    cancel_future: {
                        text: 'Отменить повторения',
                        value: 'cancel',
                        className: 'swal-button--danger',
                    },
                },
            }).then(function(val) {
                if (!val) return;
                document.getElementById('future_occurrences_action').value = val;
                form.submit();
            });
        });
    })();

</script>
    </x-slot>

</x-voll-layout>