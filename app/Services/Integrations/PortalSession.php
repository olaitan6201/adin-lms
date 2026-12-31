<?php

namespace App\Services\Integrations;

use App\Http\Middleware\EnsureActiveAccount;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use JsonException;

final class PortalSession
{
    public const KEY = 'security.portal';

    public const DEADLINE = 'security.portal_deadline';

    public function __construct(
        private PortalRegistration $registration,
        private OidcExchange $exchange,
        private PortalEligibility $eligibility,
    ) {}

    public function start(Request $request): string
    {
        $settings = $this->registration->settings();
        $identity = $this->exchange->verify($request, $settings, portal: true);
        $user = $this->eligibility->account($identity);
        $sealed = Crypt::encryptString(json_encode([
            'client' => $settings['client'],
            'issuer' => $identity->issuer,
            'subject' => $identity->subject,
            'token' => $identity->accessToken,
            'expires' => $identity->expiresAt,
            'user' => $user->id,
        ], JSON_THROW_ON_ERROR));

        $request->session()->forget(['url.intended', 'integrations.browser']);
        $request->attributes->set(self::DEADLINE, $identity->expiresAt);
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(EnsureActiveAccount::VERSION, $user->auth_version);
        $request->session()->put(self::KEY, $sealed);

        return $identity->destination ?? route('student.overview', absolute: false);
    }

    public function check(Request $request, User $user): void
    {
        $sealed = $request->session()->get(self::KEY);
        abort_unless(config('student-sso.enabled') === true && is_string($sealed), 403);
        try {
            $data = json_decode(Crypt::decryptString($sealed), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            abort(403);
        }
        abort_unless(($data['client'] ?? null) === config('student-sso.client_id')
            && ($data['user'] ?? null) === $user->id && ($data['issuer'] ?? null) === config('student-sso.issuer')
            && is_string($data['token'] ?? null) && is_string($data['subject'] ?? null)
            && is_int($data['expires'] ?? null), 403);

        $identity = new VerifiedLogin($data['issuer'], $data['subject'], $data['expires'], $data['token']);
        abort_unless($this->eligibility->account($identity)->is($user), 403);
        $request->attributes->set(self::DEADLINE, $identity->expiresAt);
    }
}
