<x-voll-layout body_class="org-minors-page">

    <x-slot name="title">{{ __('levelscheme.minors_title') }}</x-slot>
    <x-slot name="h1">{{ __('levelscheme.minors_title') }}</x-slot>
    <x-slot name="t_description">{{ __('levelscheme.minors_intro') }}</x-slot>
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

    <div class="container">
        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif

        <div class="ramka">
            <h2 class="-mt-05">{{ __('levelscheme.minors_wait') }} @if($waitCount > 0)<span class="badge badge-sm">{{ $waitCount }}</span>@endif</h2>

            @forelse ($requests as $r)
                @php
                    $u = $r->user;
                    $age = $u?->birth_date ? \Carbon\Carbon::parse($u->birth_date)->age : null;
                    $dir = $r->requested_direction ?: 'classic';
                @endphp
                @if ($u)
                <div class="card mb-1">
                    <div class="b-600" style="overflow-wrap:anywhere">
                        <a href="{{ route('users.show', $u->id) }}">{{ trim($u->last_name.' '.$u->first_name) }}</a>
                        @if($age !== null)<span class="f-13" style="opacity:.7">, {{ $age }} {{ __('levelscheme.minors_years') }}</span>@endif
                    </div>
                    <div class="f-14 mt-1" style="overflow-wrap:anywhere">
                        {{ __('levelscheme.minors_row_request') }}@if($r->requestedEvent): «{{ $r->requestedEvent->title }}»@endif
                        · <x-ico name="{{ $dir === 'beach' ? 'beach' : 'ball' }}" /> <x-level-pill :user="$u" :dir="$dir" :full="true" />
                    </div>
                    <div class="d-flex gap-1 mt-2 flex-wrap">
                        <form method="POST" action="{{ route('org.minors.approve', $r) }}">@csrf
                            <button class="btn btn-primary btn-sm">{{ __('levelscheme.minors_btn_approve') }}</button></form>
                        <form method="POST" action="{{ route('org.minors.reject', $r) }}">@csrf
                            <button class="btn btn-secondary btn-sm">{{ __('levelscheme.minors_btn_reject') }}</button></form>
                    </div>
                </div>
                @endif
            @empty
            @endforelse

            @foreach ($holds as $h)
                @php
                    $u = $h->user; $age = $u?->birth_date ? \Carbon\Carbon::parse($u->birth_date)->age : null;
                    $hs = $h->starts_at ? \Carbon\Carbon::parse($h->getRawOriginal('starts_at'), 'UTC')->setTimezone($h->event?->timezone ?: 'UTC')->format('d.m H:i') : '';
                @endphp
                @if ($u)
                <div class="card mb-1" @if($loop->first) id="holds" @endif>
                    <div class="b-600" style="overflow-wrap:anywhere">
                        <a href="{{ route('users.show', $u->id) }}">{{ trim($u->last_name.' '.$u->first_name) }}</a>
                        @if($age !== null)<span class="f-13" style="opacity:.7">, {{ $age }} {{ __('levelscheme.minors_years') }}</span>@endif
                        <span class="badge badge-sm">{{ __('levelscheme.mh_mark_wait') }}</span>
                    </div>
                    <div class="f-14 mt-1" style="overflow-wrap:anywhere">
                        {{ __('levelscheme.mh_row', ['title' => (string) $h->event?->title, 'when' => $hs]) }}
                        · <x-ico name="{{ $h->direction === 'beach' ? 'beach' : 'ball' }}" /> <x-level-pill :user="$u" :dir="$h->direction" :full="true" />
                    </div>
                    <div class="d-flex gap-1 mt-2 flex-wrap">
                        <form method="POST" action="{{ route('org.minors.hold_allow', $h) }}">@csrf
                            <button class="btn btn-primary btn-sm">{{ __('levelscheme.mh_btn_allow') }}</button></form>
                        <form method="POST" action="{{ route('org.minors.hold_reject', $h) }}">@csrf
                            <button class="btn btn-secondary btn-sm">{{ __('levelscheme.mh_btn_reject') }}</button></form>
                    </div>
                </div>
                @endif
            @endforeach

            @foreach ($levels as $row)
                @php $u = $row->user; $age = $u->birth_date ? \Carbon\Carbon::parse($u->birth_date)->age : null; @endphp
                <div class="card mb-1" @if($loop->first) id="levels" @endif>
                    <div class="b-600" style="overflow-wrap:anywhere">
                        <a href="{{ route('users.show', $u->id) }}">{{ trim($u->last_name.' '.$u->first_name) }}</a>
                        @if($age !== null)<span class="f-13" style="opacity:.7">, {{ $age }} {{ __('levelscheme.minors_years') }}</span>@endif
                    </div>
                    <div class="f-14 mt-1">
                        {{ __('levelscheme.minors_row_level') }}:
                        <x-ico name="{{ $row->direction === 'beach' ? 'beach' : 'ball' }}" /> <x-level-pill :user="$u" :dir="$row->direction" :full="true" />
                    </div>
                    <div class="d-flex gap-1 mt-2 flex-wrap">
                        @can('edit-player-levels', $u)
                        <form method="POST" action="{{ route('org.minors.confirm_level') }}">@csrf
                            <input type="hidden" name="user_id" value="{{ $u->id }}">
                            <input type="hidden" name="direction" value="{{ $row->direction }}">
                            <button class="btn btn-primary btn-sm">{{ __('levelscheme.minors_btn_confirm') }}</button></form>
                        <a class="btn btn-secondary btn-sm" href="{{ url('/profile/complete?user_id='.$u->id) }}#rating-{{ $row->direction }}">{{ __('levelscheme.mh_btn_adjust') }}</a>
                        @endcan
                    </div>
                </div>
            @endforeach

            <div class="f-14 mt-2" style="opacity:.85">{{ __('orgratings.minors_link') }} <a href="{{ route('org.ratings') }}" class="btn btn-small btn-secondary">{{ __('orgratings.minors_link_btn') }}</a></div>

            @if ($requests->isEmpty() && $levels->isEmpty() && $holds->isEmpty())
                <div class="f-14" style="opacity:.7">{{ __('levelscheme.minors_wait_empty') }}</div>
            @endif
        </div>

        <div class="ramka">
            <h2 class="-mt-05">{{ __('levelscheme.minors_approved') }}</h2>
            @forelse ($approved as $a)
                @php $u = $a->user; $age = $u?->birth_date ? \Carbon\Carbon::parse($u->birth_date)->age : null; @endphp
                @if ($u)
                <div class="card mb-1">
                    <div class="b-600" style="overflow-wrap:anywhere">
                        <a href="{{ route('users.show', $u->id) }}">{{ trim($u->last_name.' '.$u->first_name) }}</a>
                        @if($age !== null)<span class="f-13" style="opacity:.7">, {{ $age }} {{ __('levelscheme.minors_years') }}</span>@endif
                    </div>
                    <div class="d-flex gap-1 mt-2 flex-wrap">
                        <form method="POST" action="{{ route('org.minors.revoke', $a) }}">@csrf
                            <button class="btn btn-secondary btn-sm">{{ __('levelscheme.minors_btn_revoke') }}</button></form>
                    </div>
                </div>
                @endif
            @empty
                <div class="f-14" style="opacity:.7">{{ __('levelscheme.minors_approved_empty') }}</div>
            @endforelse
        </div>
    </div>
</x-voll-layout>
