<?php

return [
    'institution' => env('INSTITUTION_NAME', 'Adin Open University'),
    'portal' => env('INSTITUTION_PORTAL_NAME', 'Adin-OU LMS'),
    'logo' => env('INSTITUTION_LOGO', 'brand/adin/portal-min.svg'),
    'logo_full' => env('INSTITUTION_LOGO_FULL', 'brand/adin/portal-full.svg'),
    'logo_white' => env('INSTITUTION_LOGO_WHITE', 'brand/adin/crest.svg'),
    'logo_full_white' => env('INSTITUTION_LOGO_FULL_WHITE', 'brand/adin/portal-full-white.svg'),
    'palette' => env('INSTITUTION_PALETTE', 'forest'),
    'email_logo' => env('INSTITUTION_EMAIL_LOGO', 'brand/adin/portal-full.png'),
    'email_palettes' => [
        'forest' => [
            'primary' => '#005D22',
            'strong' => '#00451A',
            'tint' => '#F1F6F0',
        ],
        'navy' => [
            'primary' => '#19385B',
            'strong' => '#10263F',
            'tint' => '#EFF3F8',
        ],
        'teal' => [
            'primary' => '#134E4A',
            'strong' => '#0B3735',
            'tint' => '#EDF6F4',
        ],
    ],
    'email_tokens' => [
        'accent' => '#D6B469',
        'ink' => '#1A1A18',
        'body' => '#33382F',
        'muted' => '#526056',
        'surface' => '#FFFFFF',
        'border' => '#DDD6C7',
        'paper' => '#F6F3EC',
    ],
];
