{{-- Всплывающее окно «Хотите стать организатором?» для обычного игрока: открывается по тапу на «Создать мероприятие»
     (триггер — класс js-open-level-info + data-target, тот же fancybox-механизм, что у окна «Как считается рейтинг»). --}}
@php $__obcUser = auth()->user(); @endphp
@if($__obcUser && ($__obcUser->role ?? 'user') === 'user' && !request()->routeIs('organizer.become'))
    <div id="organizer-become-modal" class="obc-modal" style="display:none">
        @include('organizer._become_body', ['state' => \App\Http\Controllers\OrganizerBecomeController::stateFor($__obcUser), 'idp' => 'obc-modal', 'modal' => true])
    </div>
@endif
