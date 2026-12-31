<?php

namespace Tests\Feature\Integrations;

use App\Models\Student;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

trait SimulatesPortalLogin
{
    private const ISSUER = 'http://localhost:8001';

    private const SUBJECT = 'opaque-student';

    private int $infoStatus = 200;

    private string $infoSubject = self::SUBJECT;

    private function configurePortal(?Student $student = null): void
    {
        Http::preventStrayRequests();
        config([
            'app.url' => 'http://localhost:8000',
            'student-sso.enabled' => true,
            'student-sso.issuer' => self::ISSUER,
            'student-sso.client_id' => 'synthetic-lms',
            'student-sso.secret' => 'fixture-only',
            'student-sso.mappings' => $student ? [[
                'issuer' => self::ISSUER,
                'subject' => self::SUBJECT,
                'student_code' => $student->external_student_id,
                'user_id' => $student->user_id,
            ]] : [],
        ]);
    }

    private function callbackUrl(array $claims = []): string
    {
        $location = $this->get(route('integrations.oidc.login'))->assertRedirect()->headers->get('Location');
        $state = $this->fakeProvider($location, $claims);

        return route('integrations.oidc.callback', ['state' => $state, 'code' => 'fixture-code']);
    }

    private function fakeProvider(string $location, array $claims = []): string
    {
        $partner = new PartnerKey;
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame(self::ISSUER.'/oauth/authorize', explode('?', $location)[0]);
        $this->assertSame('synthetic-lms', $query['client_id']);
        $this->assertSame('http://localhost:8000/integrations/oidc/callback', $query['redirect_uri']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame('openid', $query['scope']);
        Http::fake([
            self::ISSUER.'/.well-known/openid-configuration' => Http::response([
                'issuer' => self::ISSUER,
                'authorization_endpoint' => self::ISSUER.'/oauth/authorize',
                'token_endpoint' => self::ISSUER.'/oauth/token',
                'userinfo_endpoint' => self::ISSUER.'/oauth/userinfo',
                'jwks_uri' => self::ISSUER.'/.well-known/jwks.json',
            ]),
            self::ISSUER.'/.well-known/jwks.json' => Http::response($partner->jwks()),
            self::ISSUER.'/oauth/token' => function (Request $request) use ($partner, $query, $claims) {
                $this->assertTrue($request->hasHeader('Authorization', 'Basic '.base64_encode('synthetic-lms:fixture-only')));
                $this->assertSame('fixture-code', $request['code']);
                $this->assertSame($query['redirect_uri'], $request['redirect_uri']);
                $this->assertSame($query['code_challenge'], JWT::urlsafeB64Encode(hash('sha256', $request['code_verifier'], true)));
                $token = JWT::encode($claims + [
                    'iss' => self::ISSUER, 'sub' => self::SUBJECT, 'aud' => 'synthetic-lms',
                    'iat' => time(), 'exp' => time() + 900, 'auth_time' => time() - 5, 'nonce' => $query['nonce'],
                ], $partner->key, 'RS256', 'fixture');

                return Http::response([
                    'id_token' => $token, 'token_type' => 'Bearer', 'access_token' => 'synthetic-bearer', 'expires_in' => 900,
                ]);
            },
            self::ISSUER.'/oauth/userinfo' => function (Request $request) {
                $this->assertTrue($request->hasHeader('Authorization', 'Bearer synthetic-bearer'));

                return Http::response(['sub' => $this->infoSubject], $this->infoStatus);
            },
        ]);

        return $query['state'];
    }
}
