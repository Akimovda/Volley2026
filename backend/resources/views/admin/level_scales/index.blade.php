<x-voll-layout body_class="admin-level-scales">
    <x-slot name="title">{{ __('levelscales.title') }}</x-slot>
    <x-slot name="h1">{{ __('levelscales.title') }}</x-slot>
    <x-slot name="t_description">{{ __('levelscales.lead') }}</x-slot>
    <x-slot name="breadcrumbs">@include('admin.level_scales._crumbs')</x-slot>

    <div class="container">
        @if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif

        <div class="ramka">
            <h2>{{ __('levelscales.platform') }}</h2>
            <div class="ls-row">
                <div class="ls-row-main">
                    <b>{{ __('levelscales.platform') }}</b> <span class="ls-tag">{{ __('levelscales.by_default') }}</span>
                    <div class="f-12 ls-note">{{ __('levelscales.levels_n', ['n' => count($platform['items'])]) }} · {{ __('levelscales.platform_hint') }}</div>
                    @include('admin.level_scales._pills', ['items' => $platform['items']])
                </div>
                <a class="btn btn-secondary btn-small" href="{{ route('admin.level_scales.edit', ['type' => 'platform', 'ref' => 'platform']) }}">{{ __('levelscales.view') }}</a>
            </div>
        </div>

        <div class="ramka">
            <h2>{{ __('levelscales.regions') }}</h2>
            @foreach($regions as $r)
                <div class="ls-row">
                    <div class="ls-row-main">
                        <b>{{ $r['title'] }}</b> <span class="ls-tag">{{ $r['key'] }}</span>
                        <div class="f-12 ls-note">
                            {{ __('levelscales.levels_n', ['n' => count($r['scale']['items'])]) }} ·
                            @forelse($r['bindings'] as $b){{ trim(($b['country_code'] ?: '*') . ($b['region_name'] ? ' · ' . $b['region_name'] : '')) }}@if(!$loop->last); @endif @empty{{ $r['key'] === 'intl' ? 'все страны, кроме RU / KZ / UZ' : __('levelscales.bindings_none') }}@endforelse
                        </div>
                        @include('admin.level_scales._pills', ['items' => $r['scale']['items']])
                    </div>
                    <a class="btn btn-secondary btn-small" href="{{ route('admin.level_scales.edit', ['type' => 'region', 'ref' => $r['key']]) }}">{{ __('levelscales.edit') }}</a>
                </div>
            @endforeach
            <p class="mt-2"><a class="btn btn-small" href="{{ route('admin.level_scales.new_region') }}">{{ __('levelscales.add_region') }}</a></p>
        </div>

        <div class="ramka">
            <h2>{{ __('levelscales.brands') }}</h2>
            <div class="f-12 ls-note mb-1">{{ __('levelscales.brand_over_region') }}</div>
            @foreach($brands as $b)
                <div class="ls-row">
                    <div class="ls-row-main">
                        <b>{{ $b['brand']->display_name }}</b> <span class="ls-tag">{{ $b['scale'] ? __('levelscales.own') : __('levelscales.by_default') }}</span>
                        @if($b['scale'])
                            <div class="f-12 ls-note">{{ __('levelscales.levels_n', ['n' => count($b['scale']['items'])]) }}</div>
                            @include('admin.level_scales._pills', ['items' => $b['scale']['items']])
                        @endif
                    </div>
                    <a class="btn btn-secondary btn-small" href="{{ route('admin.level_scales.edit', ['type' => 'brand', 'ref' => $b['brand']->id]) }}">{{ __('levelscales.edit') }}</a>
                </div>
            @endforeach
        </div>
    </div>
    @include('admin.level_scales._css')
</x-voll-layout>
