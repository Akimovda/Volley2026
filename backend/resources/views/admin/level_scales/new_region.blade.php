<x-voll-layout body_class="admin-level-scales">
    <x-slot name="title">{{ __('levelscales.region_new') }}</x-slot>
    <x-slot name="h1">{{ __('levelscales.region_new') }}</x-slot>
    <x-slot name="breadcrumbs">@include('admin.level_scales._crumbs', ['crumb' => __('levelscales.region_new')])</x-slot>
    <div class="container">
        <div class="ramka">
            <p class="ls-note">{{ __('levelscales.region_new_hint') }}</p>
            <form method="POST" action="{{ route('admin.level_scales.create_region') }}" class="form">
                @csrf
                <div class="card">
                    <label>{{ __('levelscales.region_title') }}</label>
                    <input type="text" name="title" value="{{ old('title') }}" maxlength="80" required>
                    @error('title')<div class="text-danger f-13">{{ $message }}</div>@enderror
                </div>
                <div class="card">
                    <label>{{ __('levelscales.region_key') }}</label>
                    <input type="text" name="key" value="{{ old('key') }}" maxlength="31" required pattern="[a-z][a-z0-9_]{1,30}">
                    @error('key')<div class="text-danger f-13">{{ $message }}</div>@enderror
                </div>
                <button type="submit" class="btn">{{ __('levelscales.create') }}</button>
                <a href="{{ route('admin.level_scales.index') }}" class="btn btn-secondary">{{ __('levelscales.back') }}</a>
            </form>
        </div>
    </div>
    @include('admin.level_scales._css')
</x-voll-layout>
