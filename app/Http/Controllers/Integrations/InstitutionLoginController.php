<?php

namespace App\Http\Controllers\Integrations;

use App\Enums\AuthenticationOutcome;
use App\Http\Middleware\EnsureActiveAccount;
use App\Services\Identity\WorkspaceLanding;
use App\Services\Integrations\InstitutionLogin;
use App\Services\Integrations\OidcExchange;
use App\Services\Integrations\PortalRegistration;
use App\Services\Integrations\PortalSession;
use App\Services\Security\AuthEvents;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class InstitutionLoginController
{
    private const HEADERS = ['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'private, no-store'];

    public function start(Request $request, InstitutionLogin $login, PortalRegistration $portal, OidcExchange $exchange): Response
    {
        if (config('student-sso.enabled') !== true) {
            return redirect()->away($login->begin($request), 302, self::HEADERS);
        }

        try {
            $location = $exchange->begin($request, $portal->settings());
        } catch (HttpExceptionInterface $error) {
            return $this->failure($error);
        }
        AuthEvents::record(null, AuthenticationOutcome::PortalRedirect);

        return redirect()->away($location, 302, self::HEADERS);
    }

    public function callback(Request $request, InstitutionLogin $login, WorkspaceLanding $landing, PortalSession $portal): Response
    {
        if (config('student-sso.enabled') === true) {
            try {
                $destination = $portal->start($request);
            } catch (HttpExceptionInterface $error) {
                return $this->failure($error);
            }

            return redirect()->to($destination, 302, self::HEADERS);
        }

        $user = $login->resolve($request);
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(EnsureActiveAccount::VERSION, $user->auth_version);

        return to_route($landing->routeName($user))->withHeaders(self::HEADERS);
    }

    private function failure(HttpExceptionInterface $error): Response
    {
        $unavailable = $error->getStatusCode() === 503;
        AuthEvents::record(null, $unavailable ? AuthenticationOutcome::PortalUnavailable : AuthenticationOutcome::PortalDenied);

        return response(
            $unavailable ? 'Institutional sign-in is temporarily unavailable. Try again later.' : 'Sign-in was not completed. Return to the LMS to sign in again.',
            $unavailable ? 503 : 403,
            self::HEADERS,
        );
    }
}
