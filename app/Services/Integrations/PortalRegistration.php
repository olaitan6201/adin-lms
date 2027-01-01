<?php

namespace App\Services\Integrations;

use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PortalRegistration
{
    private const SERVER_SESSIONS = ['database', 'file', 'native', 'redis', 'memcached', 'dynamodb', 'apc', 'array'];

    public function configured(): bool
    {
        try {
            $this->settings();

            return true;
        } catch (HttpExceptionInterface) {
            return false;
        }
    }

    /**
     * @return array{issuer: string, client: string, authorization: string, token: string, userinfo: string, jwks_uri: string, callback: string}
     */
    public function settings(): array
    {
        abort_unless(config('student-sso.enabled') === true, 404);

        $issuer = config('student-sso.issuer');
        $lms = config('app.url');
        $client = config('student-sso.client_id');
        $secret = config('student-sso.secret');

        abort_unless(is_string($client) && preg_match('/\A[!-~]+\z/', $client), 503);
        abort_unless(is_string($secret) && preg_match('/\A[!-~]+\z/', $secret), 503);
        abort_unless(in_array(config('session.driver'), self::SERVER_SESSIONS, true), 503);
        abort_if($this->originIdentity($issuer) === $this->originIdentity($lms), 503);
        abort_unless(blank(config('session.domain')) && config('session.http_only') === true, 503);
        abort_if(! app()->environment('local', 'testing') && config('session.secure') !== true, 503);

        return [
            'issuer' => $issuer,
            'client' => $client,
            'authorization' => $issuer.'/oauth/authorize',
            'token' => $issuer.'/oauth/token',
            'userinfo' => $issuer.'/oauth/userinfo',
            'jwks_uri' => $issuer.'/.well-known/jwks.json',
            'callback' => $lms.route('integrations.oidc.callback', absolute: false),
        ];
    }

    /**
     * Compare effective origins without rewriting the registered wire values.
     *
     * @return array{string, string, int}
     */
    private function originIdentity(mixed $origin): array
    {
        abort_unless(is_string($origin) && filter_var($origin, FILTER_VALIDATE_URL), 503);

        $parts = parse_url($origin);
        $scheme = $parts['scheme'] ?? '';
        $host = $parts['host'] ?? '';
        $port = $parts['port'] ?? null;
        abort_unless($host !== '' && $origin === $scheme.'://'.$host.($port === null ? '' : ':'.$port), 503);
        abort_if($port === 0, 503);

        $host = strtolower($host);
        $local = $scheme === 'http' && app()->environment('local', 'testing')
            && in_array(config('app.env'), ['local', 'testing'], true)
            && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
        abort_unless($scheme === 'https' || $local, 503);

        if (str_starts_with($host, '[')) {
            $host = inet_ntop(inet_pton(trim($host, '[]')));
        }

        return [$scheme, $host, $port ?? ($scheme === 'https' ? 443 : 80)];
    }
}
