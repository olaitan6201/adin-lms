<?php

namespace App\Services\Integrations;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class PortalEligibility
{
    public function __construct(private PortalRegistration $registration, private PortalStudent $students) {}

    public function account(#[\SensitiveParameter] VerifiedLogin $identity): User
    {
        $settings = $this->registration->settings();
        abort_unless($identity->issuer === $settings['issuer'] && $identity->accessToken !== null
            && $identity->expiresAt > now()->timestamp, 403);

        try {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(2)->timeout(5)
                ->withToken($identity->accessToken)->get($settings['userinfo']);
        } catch (ConnectionException) {
            abort(503);
        }

        abort_if($response->unauthorized() || $response->forbidden(), 403);
        abort_unless($response->ok() && is_string($response->json('sub')), 503);
        abort_unless($response->json('sub') === $identity->subject && $identity->expiresAt > now()->timestamp, 403);

        return $this->students->resolve($identity->issuer, $identity->subject);
    }
}
