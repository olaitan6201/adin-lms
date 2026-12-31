<?php

namespace App\Services\Integrations;

use Firebase\JWT\JWT;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Http;
use stdClass;

final class PortalDiscovery
{
    /**
     * @param  array{issuer: string, client: string, authorization: string, token: string, userinfo: string, jwks_uri: string, callback: string}  $registration
     * @return array{keys: list<array<string, mixed>>}
     */
    public function keys(array $registration): array
    {
        $metadata = $this->document($registration['issuer'].'/.well-known/openid-configuration');
        $expected = [
            'issuer' => $registration['issuer'],
            'authorization_endpoint' => $registration['authorization'],
            'token_endpoint' => $registration['token'],
            'userinfo_endpoint' => $registration['userinfo'],
            'jwks_uri' => $registration['jwks_uri'],
        ];

        foreach ($expected as $field => $value) {
            abort_unless(($metadata->{$field} ?? null) === $value, 503);
        }

        $keys = $this->document($registration['jwks_uri'])->keys ?? null;
        abort_unless(is_array($keys) && $keys !== [], 503);

        $result = [];
        $seen = [];
        foreach ($keys as $key) {
            abort_unless($key instanceof stdClass, 503);
            $jwk = (array) $key;
            $this->validateSigningKey($jwk);
            abort_if(isset($seen[$jwk['kid']]), 503);
            $seen[$jwk['kid']] = true;
            $result[] = $jwk;
        }

        return ['keys' => $result];
    }

    private function document(string $url): stdClass
    {
        try {
            $response = Http::acceptJson()
                ->connectTimeout(2)
                ->timeout(5)
                ->withoutRedirecting()
                ->withOptions(['cookies' => false])
                ->get($url);
        } catch (HttpClientException|TransferException) {
            abort(503);
        }

        abort_unless($response->ok(), 503);
        $body = $response->body();
        abort_if(strlen($body) > 65536, 503);

        // Preserve the distinction between a JSON list and a numeric-keyed object.
        $document = json_decode($body, depth: 16);
        abort_unless($document instanceof stdClass, 503);

        return $document;
    }

    /** @param  array<string, mixed>  $key */
    private function validateSigningKey(array $key): void
    {
        $kid = $key['kid'] ?? null;
        abort_unless(is_string($kid) && trim($kid) !== '', 503);
        abort_unless(($key['kty'] ?? null) === 'RSA', 503);
        abort_if(array_key_exists('alg', $key) && $key['alg'] !== 'RS256', 503);
        abort_if(array_key_exists('use', $key) && $key['use'] !== 'sig', 503);
        abort_if(array_key_exists('key_ops', $key) && $key['key_ops'] !== ['verify'], 503);
        abort_if(array_intersect(['d', 'p', 'q', 'dp', 'dq', 'qi', 'oth', 'k'], array_keys($key)) !== [], 503);

        $modulus = $this->unsignedInteger($key['n'] ?? null);
        $exponent = $this->unsignedInteger($key['e'] ?? null);
        abort_unless(strlen($modulus) > 256 || (strlen($modulus) === 256 && ord($modulus[0]) >= 128), 503);
        abort_if($exponent === "\x01" || ord($exponent[-1]) % 2 === 0 || ord($modulus[-1]) % 2 === 0, 503);
    }

    private function unsignedInteger(mixed $value): string
    {
        abort_unless(is_string($value) && $value !== '', 503);
        $bytes = JWT::urlsafeB64Decode($value);
        abort_unless($bytes !== '' && $bytes[0] !== "\0" && JWT::urlsafeB64Encode($bytes) === $value, 503);

        return $bytes;
    }
}
