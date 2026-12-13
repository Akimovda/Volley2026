<x-voll-layout body_class="org-ratings-page">

    <x-slot name="title">{{ __('orgratings.title') }}</x-slot>
    <x-slot name="h1">{{ __('orgratings.title') }}</x-slot>
    <x-slot name="t_description">{{ __('orgratings.intro') }}</x-slot>
    <x-slot name="image">
        <div class="top-section-img" data-aos="fade" data-aos-duration="1000">
            <div class="top-section-light-img"><img src="/img/top/dashboard-2.webp" alt="img"></div>
            <div class="top-section-dark-img"><img src="/img/top/dashboard-2-dark.webp" alt="img"></div>
        </div>
    </x-slot>
    <x-slot name="d_description">
        <div class="d-flex gap-1 mt-2 flex-wrap">
            <a href="{{ route('org.dashboard') }}" class="btn btn-secondary">← {{ __('ui.org_dashboard') }}</a>
        </div>
    </x-slot>

    <x-slot name="style">
        <style>
            .orr-filter { display:flex; gap:.8rem; flex-wrap:wrap; align-items:center; margin-bottom:1.2rem; }
            .orr-filter form { display:flex; gap:.8rem; flex:1 1 24rem; min-width:0; }
            .orr-filter input[type=search] { flex:1 1 auto; min-width:0; }
            .orr-row { display:flex; align-items:center; gap:1.2rem; padding:1rem 0; border-top:1px solid rgba(128,128,128,.2); }
            .orr-row:first-child { border-top:0; }
            .orr-ava { width:4.4rem; height:4.4rem; border-radius:50%; object-fit:cover; flex:0 0 4.4rem; }
            .orr-main { flex:1 1 auto; min-width:0; }
            .orr-name { font-weight:600; overflow-wrap:anywhere; }
            .orr-sub { font-size:1.3rem; opacity:.7; overflow-wrap:anywhere; }
            .orr-pill { margin-top:.4rem; display:flex; align-items:center; gap:.6rem; flex-wrap:wrap; }
            .orr-act { display:flex; flex-direction:column; gap:.6rem; align-items:stretch; flex:0 0 auto; }
            .orr-act .btn { margin:0; white-space:nowrap; }
            .orr-toast { position:fixed; left:50%; bottom:2.4rem; transform:translateX(-50%); z-index:10050; max-width:calc(100vw - 3.2rem); background:#222333; color:#fff; border-radius:1.2rem; padding:1.2rem 1.6rem; display:flex; gap:1.2rem; align-items:center; box-shadow:0 .6rem 2rem rgba(0,0,0,.3); }
            .orr-toast button { background:none; border:0; color:#ffb171; font-weight:600; text-decoration:underline; cursor:pointer; font:inherit; }
            @media (max-width: 520px) { .orr-row { flex-wrap:wrap; } .orr-act { flex-direction:row; width:100%; padding-left:5.6rem; } .orr-act .btn { flex:1 1 0; } }
        </style>
    </x-slot>

    <div class="container">
        <div class="ramka">
            <div class="orr-filter">
                @foreach(['' => __('orgratings.all'), 'classic' => __('orgratings.classic'), 'beach' => __('orgratings.beach')] as $k => $label)
                    <a class="btn btn-small {{ $dir === $k ? '' : 'btn-outline' }}" href="{{ route('org.ratings', array_filter(['dir' => $k, 'q' => $q])) }}">{{ $label }}</a>
                @endforeach
                <form method="GET" action="{{ route('org.ratings') }}">
                    @if($dir)<input type="hidden" name="dir" value="{{ $dir }}">@endif
                    <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('orgratings.search') }}" aria-label="{{ __('orgratings.search') }}">
                    <button type="submit" class="btn btn-small btn-secondary"><x-ico name="search" /></button>
                </form>
            </div>

            <div id="orrList">
            @forelse($rows as $row)
                @php $u = $row->user; @endphp
                <div class="orr-row" data-uid="{{ $u->id }}" data-dir="{{ $row->direction }}">
                    <img class="orr-ava" src="{{ $u->profile_photo_url }}" alt="">
                    <div class="orr-main">
                        <div class="orr-name"><a href="{{ route('users.show', $u->id) }}">{{ trim($u->last_name . ' ' . $u->first_name) }}</a></div>
                        <div class="orr-sub">{{ $u->city?->name }}@if($u->city?->name) · @endif{{ __('orgratings.attended', ['n' => $row->attended]) }}</div>
                        <div class="orr-pill"><x-ico :name="$row->direction === 'beach' ? 'beach' : 'ball'" /> <x-level-pill :user="$u" :dir="$row->direction" :full="true" /></div>
                    </div>
                    <div class="orr-act">
                        <button type="button" class="btn btn-small orr-confirm">{{ __('orgratings.btn_confirm') }}</button>
                        <a class="btn btn-small btn-secondary" href="{{ url('/profile/complete?user_id=' . $u->id) }}#rating-{{ $row->direction }}">{{ __('orgratings.btn_adjust') }}</a>
                    </div>
                </div>
            @empty
                <div class="f-14" style="opacity:.7">{{ __('orgratings.empty') }}</div>
            @endforelse
            </div>

            @if($rows->hasPages())<div class="mt-2">{{ $rows->links() }}</div>@endif
        </div>
    </div>

    <x-slot name="script">
        <script>
        (function () {
            var csrf = document.querySelector('meta[name="csrf-token"]');
            csrf = csrf ? csrf.getAttribute('content') : '';
            var T = @json(['toast' => __('orgratings.toast'), 'undo' => __('orgratings.btn_undo'), 'error' => __('orgratings.error')]);
            var urlConfirm = @json(route('org.ratings.confirm')), urlUndo = @json(route('org.ratings.undo'));
            function post(url, data) {
                var b = new URLSearchParams(); Object.keys(data).forEach(function (k) { b.set(k, data[k]); });
                return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' }, body: b.toString() })
                    .then(function (r) { if (!r.ok) throw new Error('http'); return r.json(); });
            }
            var toastEl = null, toastTimer = null;
            function toast(text, undoFn) {
                if (toastEl) toastEl.remove();
                toastEl = document.createElement('div'); toastEl.className = 'orr-toast';
                var s = document.createElement('span'); s.textContent = text; toastEl.appendChild(s);
                if (undoFn) { var b = document.createElement('button'); b.type = 'button'; b.textContent = T.undo; b.onclick = undoFn; toastEl.appendChild(b); }
                document.body.appendChild(toastEl);
                clearTimeout(toastTimer); toastTimer = setTimeout(function () { if (toastEl) toastEl.remove(); }, 8000);
            }
            document.addEventListener('click', function (e) {
                var btn = e.target.closest('.orr-confirm'); if (!btn) return;
                var row = btn.closest('.orr-row'); if (!row || btn.disabled) return;
                btn.disabled = true;
                post(urlConfirm, { user_id: row.dataset.uid, direction: row.dataset.dir }).then(function (j) {
                    if (!j.ok) throw new Error('no');
                    row.style.transition = 'opacity .25s'; row.style.opacity = '0';
                    setTimeout(function () { row.remove(); }, 260);
                    toast(T.toast.replace(':name', j.name), function () {
                        post(urlUndo, { adjustment_id: j.adjustment_id }).then(function () { location.reload(); }).catch(function () { toast(T.error); });
                    });
                }).catch(function () { btn.disabled = false; toast(T.error); });
            });
        })();
        </script>
    </x-slot>
</x-voll-layout>
