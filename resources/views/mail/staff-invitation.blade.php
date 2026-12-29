Hello {{ $fullName }},

You have been invited to join {{ config('app.name') }} as {{ $role }}.

Accept this invitation to set your password and activate your account:

{!! $acceptUrl !!}

The link expires on {{ $expires }}. If you were not expecting this invitation, you can ignore this email and the link becomes unusable after that time.
