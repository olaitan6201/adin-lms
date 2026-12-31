<?php

return [
    // The dedicated student profile takes precedence over generic institutional OIDC only when opted in.
    'enabled' => env('EPORTAL_SSO_ENABLED', false),
    'issuer' => env('EPORTAL_SSO_ISSUER'),
    'client_id' => env('EPORTAL_SSO_CLIENT_ID'),
    'secret' => env('EPORTAL_SSO_CLIENT_SECRET'),

    // Operator-confirmed list of {issuer, subject, student_code, user_id}. Never match on email or matric number.
    'mappings' => json_decode((string) env('EPORTAL_SSO_MAPPINGS_JSON', '[]'), true, 8, JSON_THROW_ON_ERROR),
];
