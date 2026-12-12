{{-- resources/views/organizer/become.blade.php — окно «Хотите стать организатором?» (вместо заявки) --}}
<x-voll-layout body_class="organizer-become-page">
    <x-slot name="title">{{ __('organizer.become_title') }}</x-slot>
    <x-slot name="h1">{{ __('organizer.become_title') }}</x-slot>

    <div class="container">
        <div class="ramka obc-card" id="organizer-become">
            @if ($errors->any())
                <div class="alert alert-error">{{ $errors->first() }}</div>
            @endif

            <p class="obc-lead">{{ __('organizer.become_lead') }}</p>

            @if ($state === 'ok')
                <form method="POST" action="{{ route('organizer.become.store') }}" id="obc-form" class="form">
                    @csrf
                    <label class="checkbox-item mt-1 mb-2">
                        <input type="checkbox" name="accept_rules" value="1" id="obc-accept">
                        <div class="custom-checkbox"></div>
                        <span>{{ __('organizer.accept_prefix') }} <a href="{{ route('rules') }}#organizer-rules" target="_blank" rel="noopener" class="cd b-600">{{ __('organizer.accept_link') }}</a></span>
                    </label>
                    <div class="obc-actions">
                        <button type="submit" class="btn" id="obc-yes" disabled>{{ __('organizer.yes') }}</button>
                        <a href="{{ route('events.index') }}" class="btn btn-secondary">{{ __('organizer.not_now') }}</a>
                    </div>
                </form>
                <script>
                (function () {
                    var c = document.getElementById('obc-accept'), b = document.getElementById('obc-yes');
                    function sync() { b.disabled = !c.checked; }
                    c.addEventListener('change', sync); sync();
                })();
                </script>
            @elseif ($state === 'minor')
                <div class="alert alert-info">
                    {{ __('organizer.minor_text') }}
                    <a href="{{ route('help') }}" class="cd b-600">{{ __('organizer.minor_link') }}</a>
                </div>
                <div class="obc-actions"><a href="{{ route('events.index') }}" class="btn btn-secondary">{{ __('organizer.not_now') }}</a></div>
            @else
                <div class="alert alert-info">{{ __('organizer.need_birth_date') }}</div>
                <div class="obc-actions">
                    <a href="{{ url('/profile/complete') }}" class="btn">{{ __('organizer.fill_birth_date') }}</a>
                    <a href="{{ route('events.index') }}" class="btn btn-secondary">{{ __('organizer.not_now') }}</a>
                </div>
            @endif
        </div>
    </div>

    <x-slot name="style">
        <style>
            .organizer-become-page .obc-card { max-width: 60rem; margin: 0 auto; }
            .organizer-become-page .obc-lead { font-size: 1.7rem; line-height: 1.45; margin-bottom: 1.6rem; }
            .organizer-become-page .obc-actions { display: flex; flex-wrap: wrap; gap: 1rem; margin-top: 1.4rem; }
            .organizer-become-page .obc-actions .btn { min-height: 4.4rem; }
            .organizer-become-page #obc-yes[disabled] { opacity: .5; cursor: not-allowed; }
        </style>
    </x-slot>
</x-voll-layout>
