<?php

namespace App\Services\Integrations;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class OidcExchange
{
    public function __construct(private BrowserTransactions $transactions, private PortalDiscovery $discovery) {}

    public function begin(Request $request, array $registration): string
    {
        $verifier = Str::random(64);
        $nonce = Str::random(48);
        $state = $this->transactions->issue($request, 'oidc', [
            'registration' => hash('sha256', serialize($registration)),
            'verifier' => $verifier,
            'nonce' => $nonce,
            'destination' => $this->studentDestination($request),
        ]);

        return $registration['authorization'].'?'.http_build_query([
            'client_id' => $registration['client'],
            'redirect_uri' => $registration['callback'],
            'response_type' => 'code',
            'scope' => 'openid',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge_method' => 'S256',
            'code_challenge' => JWT::urlsafeB64Encode(hash('sha256', $verifier, true)),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function verify(Request $request, array $reg, bool $portal): VerifiedLogin
    {
        $ticket = $this->transactions->consume($request, 'oidc', $request->query('state'));
        abort_unless($ticket['registration'] === hash('sha256', serialize($reg))
            && $request->query('iss', $reg['issuer']) === $reg['issuer'], 403);
        if ($request->has('error')) {
            abort($request->query('error') === 'temporarily_unavailable' ? 503 : 403);
        }

        $code = $request->query('code');
        abort_unless(is_string($code) && $code !== '' && strlen($code) <= 8192, 403);
        $jwks = $portal ? $this->discovery->keys($reg) : $reg['jwks'];
        $secret = config($portal ? 'student-sso.secret' : 'integrations.oidc_secret');
        try {
            $response = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(2)->timeout(5)
                ->withBasicAuth(urlencode($reg['client']), urlencode($secret))
                ->post($reg['token'], [
                    'grant_type' => 'authorization_code',
                    'code' => $code,
                    'redirect_uri' => $reg['callback'],
                    'code_verifier' => $ticket['verifier'],
                ]);
        } catch (ConnectionException) {
            abort(503);
        }

        abort_if($response->serverError() || $response->tooManyRequests(), 503);
        $jwt = $response->json('id_token');
        abort_unless($response->ok() && is_string($jwt) && strlen($jwt) <= 16384, 403);
        $keys = array_filter($jwks['keys'], fn ($key) => ($key['kty'] ?? null) === 'RSA'
            && ($key['alg'] ?? 'RS256') === 'RS256' && ($key['use'] ?? 'sig') === 'sig' && isset($key['kid']));
        try {
            $claims = JWT::decode($jwt, JWK::parseKeySet(['keys' => array_values($keys)], 'RS256'));
        } catch (\Exception|\TypeError) {
            abort(403);
        }

        $now = time();
        abort_unless(($claims->iss ?? null) === $reg['issuer'] && ($claims->aud ?? null) === $reg['client']
            && ($claims->azp ?? $reg['client']) === $reg['client'] && ($claims->nonce ?? null) === $ticket['nonce']
            && is_int($claims->iat ?? null) && $claims->iat >= $now - 300 && $claims->iat <= $now
            && is_int($claims->exp ?? null) && $claims->exp > $now && $claims->exp > $claims->iat
            && is_string($claims->sub ?? null) && trim($claims->sub) !== '', 403);

        $access = $response->json('access_token');
        if (isset($claims->at_hash)) {
            abort_unless(is_string($access) && $claims->at_hash === JWT::urlsafeB64Encode(substr(hash('sha256', $access, true), 0, 16)), 403);
        }
        if (! $portal) {
            return new VerifiedLogin($claims->iss, $claims->sub, $claims->exp);
        }

        $lifetime = $response->json('expires_in');
        abort_unless(is_int($claims->auth_time ?? null) && $claims->auth_time <= $claims->iat
            && $claims->auth_time >= $now - 900 && $response->json('token_type') === 'Bearer'
            && is_int($lifetime) && $lifetime > 0 && $response->json('refresh_token') === null
            && is_string($access) && preg_match('/\A[!-~]{1,16384}\z/', $access), 403);

        return new VerifiedLogin(
            $claims->iss, $claims->sub, min($now + $lifetime, $claims->exp, $now + 900), $access, $ticket['destination'] ?? null,
        );
    }

    private function studentDestination(Request $request): ?string
    {
        $intended = $request->session()->get('url.intended');
        $origin = config('app.url');
        if (! is_string($intended) || ! is_string($origin) || ! str_starts_with($intended, $origin.'/student/')) {
            return null;
        }

        $path = substr($intended, strlen($origin));

        return preg_match('~^/student/(?:overview|courses(?:/[a-f0-9-]{36})?|assignments|exams|results|downloads|communication)$~D', $path)
            ? $path : null;
    }
}
