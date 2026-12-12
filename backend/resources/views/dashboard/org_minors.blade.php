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

            @foreach ($levels as $row)
                @php $u = $row->user; $age = $u->birth_date ? \Carbon\Carbon::parse($u->birth_date)->age : null; @endphp
                <div class="card mb-1">
                    <div class="b-600" style="overflow-wrap:anywhere">
                        <a href="{{ route('users.show', $u->id) }}">{{ trim($u->last_name.' '.$u->first_name) }}</a>
                        @if($age !== null)<span class="f-13" style="opacity:.7">, {{ $age }} {{ __('levelscheme.minors_years') }}</span>@endif
                    </div>
                    <div class="f-14 mt-1">
                        {{ __('levelscheme.minors_row_level') }}:
                        <x-ico name="{{ $row->direction === 'beach' ? 'beach' : 'ball' }}" /> <x-level-pill :user="$u" :dir="$row->direction" :full="true" />
                    </div>
                    <div class="mt-2 ra-actions" style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
                        @can('edit-player-levels', $u)
                        <form method="POST" action="{{ route('org.minors.confirm_level') }}">@csrf
                            <input type="hidden" name="user_id" value="{{ $u->id }}">
                            <input type="hidden" name="direction" value="{{ $row->direction }}">
                            <button class="btn btn-primary btn-sm">{{ __('levelscheme.minors_btn_confirm') }}</button></form>
                        @endcan
                    </div>
                </div>
            @endforeach

            <style>.ra-actions .btn{font-family:inherit;font-weight:600;font-size:13px;line-height:1;padding:1rem;margin:0;text-transform:none}.ra-actions .btn-secondary{padding:calc(1rem - 2px)}.ra-actions form{margin:0}</style>
            @foreach ($adults as $row)
                @php
                    $u = $row->user;
                    $__lv = (int) ($u->{$row->direction . '_level'} ?? 0);
                    $__declared = number_format((float) $row->rating, 2, '.', '');
                @endphp
                <div class="card mb-1">
                    <div class="b-600" style="overflow-wrap:anywhere">
                        <a href="{{ route('users.show', $u->id) }}">{{ trim($u->last_name.' '.$u->first_name) }}</a>
                    </div>
                    <div class="f-14 mt-1" style="overflow-wrap:anywhere">
                        {{ __('levelscheme.dir_' . $row->direction) }} · {{ __('levelscheme.adults_row_declared', ['value' => $__declared, 'level' => $__lv ? level_name($__lv) : '—']) }}
                    </div>
                    <div class="f-12 mt-1" style="opacity:.65">{{ __('levelscheme.adults_row_counted', ['value' => number_format($row->effective, 2, '.', '')]) }}</div>
                    <div class="mt-2" style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
                        @can('edit-player-levels', $u)
                        <form method="POST" action="{{ route('org.minors.confirm_level') }}">@csrf
                            <input type="hidden" name="user_id" value="{{ $u->id }}">
                            <input type="hidden" name="direction" value="{{ $row->direction }}">
                            <button type="submit" class="btn btn-small">{{ __('levelscheme.adults_btn_confirm', ['value' => $__declared]) }}</button></form>
                        <a href="{{ url('/profile/complete?user_id=' . $u->id) }}" class="btn btn-secondary btn-small">{{ __('levelscheme.adults_btn_edit') }}</a>
                        @endcan
                    </div>
                </div>
            @endforeach

            @if ($requests->isEmpty() && $levels->isEmpty() && $adults->isEmpty())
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
