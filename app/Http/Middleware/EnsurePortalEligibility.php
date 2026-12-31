<?php

namespace App\Http\Middleware;

use App\Enums\AuthenticationOutcome;
use App\Services\Identity\StudentCutover;
use App\Services\Integrations\PortalSession;
use App\Services\Security\AuthEvents;
use App\Services\Security\WebSessions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class EnsurePortalEligibility
{
    public function __construct(
        private PortalSession $portal,
        private WebSessions $sessions,
        private StudentCutover $cutover,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $request->routeIs('logout')) {
            return $next($request);
        }

        $portal = str_starts_with((string) $request->session()->get('security.token'), 'portal:');
        if (! $portal && ! $request->session()->exists(PortalSession::KEY) && ! $this->cutover->requiresPortal($user)) {
            return $next($request);
        }

        // No network call inside the session lock. EnsureSessionSecurity rechecks and renews only after success.
        try {
            abort_unless($portal && $this->sessions->current($request, $user), 403);
            $this->portal->check($request, $user);
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() === 503) {
                AuthEvents::record($user, AuthenticationOutcome::PortalUnavailable);

                return response('Student eligibility is temporarily unavailable. Please retry.', 503, [
                    'Cache-Control' => 'private, no-store',
                ]);
            }

            AuthEvents::record($user, AuthenticationOutcome::PortalRevoked);
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Sign in again.'], 401)
                : to_route('login');
        }

        return $next($request);
    }
}
