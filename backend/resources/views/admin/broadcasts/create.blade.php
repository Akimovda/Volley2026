{{-- body_class - класс для body --}}
<x-voll-layout body_class="broadcasts-create-page">
    
    <x-slot name="title">
        {{ __('admin.bc_btn_create') }}
    </x-slot>
    
    <x-slot name="description">
        {{ __('admin.bc_create_t_description') }}
    </x-slot>
    
    <x-slot name="canonical">
        {{ route('admin.broadcasts.create') }}
    </x-slot>
    
    <x-slot name="style">
        <style>
            /* Стили полей — общие (.form); тут только раскладка */
            .broadcasts-create-page .checkbox-item { display: flex; align-items: center; gap: 8px; cursor: pointer; }
            .broadcasts-create-page .text-center .btn { padding: 10px 30px; font-weight: 600; font-size: 15px; }
        </style>
    </x-slot>
    
    <x-slot name="h1">
        {{ __('admin.bc_btn_create') }}
    </x-slot>
    
    
    <x-slot name="t_description">
        {{ __('admin.bc_create_form_hint') }}
    </x-slot>
    
    <x-slot name="breadcrumbs">
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <a href="{{ route('admin.dashboard') }}" itemprop="item"><span itemprop="name">Админ-панель</span></a>
            <meta itemprop="position" content="2">
		</li>	
        <li itemprop="itemListElement" itemscope="" itemtype="http://schema.org/ListItem">
            <a href="{{ route('admin.broadcasts.index') }}" itemprop="item">
                <span itemprop="name">Рассылки</span>
            </a>
            <meta itemprop="position" content="3">
        </li>
        <li itemprop="itemListElement" itemscope="" itemtype="http://schema.org/ListItem">
            <span itemprop="name">Новая рассылка</span>
            <meta itemprop="position" content="4">
        </li>
    </x-slot>
    
    
    <x-slot name="script">
        <script>
            // Дополнительные скрипты при необходимости
        </script>
    </x-slot>
    
    <div class="container">
                <form id="broadcast-form" method="POST" action="{{ route('admin.broadcasts.store') }}" class="form">
                    @csrf

                    @include('admin.broadcasts.partials.form', [
                        'broadcast' => $broadcast,
                        'channelOptions' => $channelOptions,
                        'statusOptions' => $statusOptions,
                        'channels' => [],
                        'filters' => [],
                    ])

                    <div class="ramka bc-actions">
                        <button type="submit" name="action" value="save" class="btn">
                            Сохранить
                        </button>

                        <button type="submit" name="action" value="save_and_launch" class="btn">
                            Сохранить и запустить
                        </button>
                    </div>
                </form>
        </div>

</x-voll-layout>