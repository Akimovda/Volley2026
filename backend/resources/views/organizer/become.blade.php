{{-- resources/views/organizer/become.blade.php — запасная страница окна «Хотите стать организатором?» (прямые ссылки, вход гостя, /organizer/request) --}}
<x-voll-layout body_class="organizer-become-page">
    <x-slot name="title">{{ __('organizer.become_title') }}</x-slot>
    <x-slot name="h1">{{ __('organizer.become_title') }}</x-slot>

    <div class="container">
        <div class="ramka obc-card" id="organizer-become">
            @if ($errors->any())
                <div class="alert alert-error">{{ $errors->first() }}</div>
            @endif
            @include('organizer._become_body', ['state' => $state, 'idp' => 'obc-page', 'modal' => false])
        </div>
    </div>
</x-voll-layout>
