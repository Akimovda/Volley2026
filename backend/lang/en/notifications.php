<?php

return [
    // Notifications page
    'page_title'      => 'Notifications',
    'breadcrumb_profile' => 'My profile',
    'breadcrumb_self' => 'Notifications',
    'unread_count'    => 'Unread:',
    'mark_all_read'   => 'Mark all read',
    'inbox_h2'        => 'Inbox',
    'empty_list'      => 'No notifications yet.',

    // Notification actions
    'btn_open_event'  => 'Open event',
    'btn_accept'      => 'Accept',
    'btn_decline'     => 'Decline',
    'auto_join_hint'  => 'First sign in and register for the event, then come back and accept the invite.',

    // Delete
    'delete_title'    => 'Delete message?',
    'btn_delete_yes'  => 'Yes, delete',
    'btn_delete_no'   => 'Cancel',

    // Link replacement
    'follow_link'     => 'follow the link',

    // New event in your city (residents, opt-out defaults to ON)
    'new_event_in_city_title'       => 'New event in your city',
    'new_event_in_city_body'        => 'Hi! We have a new event: :title — :address, starting :datetime! You might be interested!',
    'new_event_in_city_unsubscribe' => 'Turn off: :url',
    // Camps and master classes go to ALL users who have the "new events in my city" setting on (any city)
    'new_event_broadcast_title_camp'         => 'New camp',
    'new_event_broadcast_title_master_class' => 'New master class',
    'new_event_broadcast_kind_camp'          => 'camp',
    'new_event_broadcast_kind_master_class'  => 'master class',
    'new_event_broadcast_body'               => 'Hi! A new :kind has been announced: :title — :address, starting :datetime. Details and sign-up via the button!',

    'player_profile_btn' => '👤 Player profile',
    'seats_word'         => ':count seat|:count seats|:count seats',
    'reg_status' => [
        'player'   => 'Main roster',
        'reserve'  => 'Reserve',
        'setter'   => 'Setter',
        'outside'  => 'Outside hitter',
        'opposite' => 'Opposite',
        'middle'   => 'Middle blocker',
        'libero'   => 'Libero',
        'blocker'  => 'Blocker',
        'defender' => 'Defender',
    ],
];
