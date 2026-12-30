<?php

return [
    'default' => env('MFA_DRIVER', 'authenticator'),

    'drivers' => [
        'authenticator' => [
            'issuer' => env('MFA_AUTHENTICATOR_ISSUER'),
        ],
        'email' => [
            'code_ttl_minutes' => (int) env('MFA_EMAIL_CODE_TTL_MINUTES', 10),
        ],
    ],
];
