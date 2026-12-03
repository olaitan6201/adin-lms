<?php

return [
    'attendance_bridge_key' => env('LEARNING_ATTENDANCE_BRIDGE_KEY'),
    'attendance_bridge_standby_key' => env('LEARNING_ATTENDANCE_BRIDGE_STANDBY_KEY'),

    'conferencing' => [
        'jitsi' => [
            'domain' => env('LEARNING_JITSI_DOMAIN', 'meet.jit.si'),
        ],
        'daily' => [
            'domain' => env('LEARNING_DAILY_DOMAIN'),
            'api_key' => env('LEARNING_DAILY_API_KEY'),
            'api_base' => env('LEARNING_DAILY_API_BASE', 'https://api.daily.co/v1'),
        ],
    ],
];
