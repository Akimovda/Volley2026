<?php

return [
    // Страница уведомлений
    'page_title'      => 'Уведомления',
    'breadcrumb_profile' => 'Мой профиль',
    'breadcrumb_self' => 'Уведомления',
    'unread_count'    => 'Непрочитанных:',
    'mark_all_read'   => 'Прочитать все',
    'inbox_h2'        => 'Входящие уведомления',
    'empty_list'      => 'Уведомлений пока нет.',

    // Действия по уведомлению
    'btn_open_event'  => 'Открыть мероприятие',
    'btn_accept'      => 'Принять',
    'btn_decline'     => 'Отклонить',
    'auto_join_hint'  => 'Сначала зарегистрируйтесь в системе и запишитесь на мероприятие, затем вернитесь и примите приглашение.',

    // Удаление
    'delete_title'    => 'Удалить сообщение?',
    'btn_delete_yes'  => 'Да, удалить',
    'btn_delete_no'   => 'Отмена',

    // Линк-замена
    'follow_link'     => 'перейти по ссылке',

    // Новое мероприятие в городе (жителям, opt-out по умолчанию ВКЛ)
    'new_event_in_city_title'       => 'Новое мероприятие в вашем городе',
    'new_event_in_city_body'        => 'Привет! У нас появилось новое мероприятие: :title — :address, начало в :datetime! Может, вам будет интересно!',
    'new_event_in_city_unsubscribe' => 'Отключить: :url',
    // Кэмпы и мастер-классы рассылаются ВСЕМ с включённой настройкой «о новых мероприятиях в моём городе» (в любом городе)
    'new_event_broadcast_title_camp'         => 'Новый кемп',
    'new_event_broadcast_title_master_class' => 'Новый мастер-класс',
    'new_event_broadcast_kind_camp'          => 'кемп',
    'new_event_broadcast_kind_master_class'  => 'мастер-класс',
    'new_event_broadcast_body'               => 'Привет! Появился новый :kind: :title — :address, начало :datetime. Подробности и запись — по кнопке!',

    // «Новая запись» организатору: статус регистрации и склонение мест. Не путать с events.positions (там «Игрок» / «Запасной»).
    'player_profile_btn' => '👤 Профиль игрока',
    'seats_word'         => ':count место|:count места|:count мест',
    'reg_status' => [
        'player'   => 'Основной состав',
        'reserve'  => 'Резерв',
        'setter'   => 'Связующий',
        'outside'  => 'Доигровщик',
        'opposite' => 'Диагональный',
        'middle'   => 'Центральный',
        'libero'   => 'Либеро',
        'blocker'  => 'Блокирующий',
        'defender' => 'Защитник',
    ],
];
