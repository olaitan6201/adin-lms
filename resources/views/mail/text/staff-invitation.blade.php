Hello {{ $fullName }},

You have been invited to join {{ $emailBrand['portal'] }} as {{ $role }}. Accept this invitation to set your password and activate your account:

{!! $acceptUrl !!}

This link expires on {{ $expires }}.

If you were not expecting this invitation, ignore this email; the link becomes unusable after that time.

{{ $emailBrand['institution'] }} · Learning portal
Automated message; do not reply.
