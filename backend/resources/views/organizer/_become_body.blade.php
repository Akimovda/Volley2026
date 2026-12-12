{{-- Содержимое окна «Хотите стать организатором?» — общее для всплывающего окна (layout) и страницы /organizer/become.
     $state: ok | minor | need_birth_date; $idp: префикс id (окно и страница не должны дублировать id); $modal: true — «Не сейчас» закрывает окно. --}}
@php $modal = $modal ?? false; @endphp
<h3 class="obc-title">{{ __('organizer.become_title') }}</h3>
<p class="obc-lead">{{ __('organizer.become_lead') }}</p>

@php
    $notNow = $modal
        ? '<button type="button" class="btn btn-secondary" data-fancybox-close>'.e(__('organizer.not_now')).'</button>'
        : '<a href="'.e(route('events.index')).'" class="btn btn-secondary">'.e(__('organizer.not_now')).'</a>';
@endphp

@if ($state === 'ok')
    <form method="POST" action="{{ route('organizer.become.store') }}" class="form" id="{{ $idp }}-form">
        @csrf
        <label class="checkbox-item mt-1 mb-2">
            <input type="checkbox" name="accept_rules" value="1" id="{{ $idp }}-accept">
            <div class="custom-checkbox"></div>
            <span>{{ __('organizer.accept_prefix') }} <a href="{{ route('rules') }}#organizer-rules" target="_blank" rel="noopener" class="cd b-600">{{ __('organizer.accept_link') }}</a></span>
        </label>
        <div class="obc-actions">
            <button type="submit" class="btn" id="{{ $idp }}-yes" disabled>{{ __('organizer.yes') }}</button>
            {!! $notNow !!}
        </div>
    </form>
    <script>
    (function () {
        var c = document.getElementById(@json($idp . '-accept')), b = document.getElementById(@json($idp . '-yes'));
        if (!c || !b) return;
        function sync() { b.disabled = !c.checked; }
        c.addEventListener('change', sync); sync();
    })();
    </script>
@elseif ($state === 'minor')
    <div class="alert alert-info">
        {{ __('organizer.minor_text') }}
        <a href="{{ route('help') }}" class="cd b-600">{{ __('organizer.minor_link') }}</a>
    </div>
    <div class="obc-actions">{!! $notNow !!}</div>
@else
    <div class="alert alert-info">{{ __('organizer.need_birth_date') }}</div>
    <div class="obc-actions">
        <a href="{{ url('/profile/complete') }}" class="btn">{{ __('organizer.fill_birth_date') }}</a>
        {!! $notNow !!}
    </div>
@endif
