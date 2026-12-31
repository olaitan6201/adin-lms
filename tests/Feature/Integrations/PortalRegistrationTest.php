<?php

namespace Tests\Feature\Integrations;

use App\Services\Integrations\PortalDiscovery;
use App\Services\Integrations\PortalRegistration;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class PortalRegistrationTest extends TestCase
{
    private const ISSUER = 'http://localhost:8001';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'app.url' => 'http://localhost:8000',
            'student-sso.enabled' => true,
            'student-sso.issuer' => self::ISSUER,
            'student-sso.client_id' => 'lms-test',
            'student-sso.secret' => 'fixture-only',
        ]);
    }

    public static function invalidSettings(): array
    {
        return [
            ['student-sso.enabled', false, 404],
            ['student-sso.secret', '', 503],
            ['student-sso.client_id', null, 503],
            ['student-sso.issuer', 'http://portal.example.test', 503],
            ['student-sso.issuer', 'https://example.test/other', 503],
            ['student-sso.issuer', 'https://name@example.test', 503],
            ['app.url', self::ISSUER, 503],
            ['app.env', 'production', 503],
            ['session.driver', 'cookie', 503],
        ];
    }

    #[DataProvider('invalidSettings')]
    public function test_invalid_registration_never_contacts_a_provider(string $key, mixed $value, int $status): void
    {
        config([$key => $value]);
        try {
            app(PortalRegistration::class)->settings();
            $this->fail('Expected the registration to be rejected.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
        Http::assertNothingSent();
    }

    public function test_rotated_public_keys_are_read_only_from_the_pinned_provider(): void
    {
        $registration = app(PortalRegistration::class)->settings();
        $this->assertSame('http://localhost:8000/integrations/oidc/callback', $registration['callback']);
        $this->assertNotContains('fixture-only', $registration);
        $old = (new PartnerKey)->jwks();
        $new = (new PartnerKey)->jwks();
        Http::fake([
            self::ISSUER.'/.well-known/openid-configuration' => Http::response($this->metadata()),
            self::ISSUER.'/.well-known/jwks.json' => Http::sequence()->push($old)->push($new),
        ]);

        $discovery = app(PortalDiscovery::class);
        $this->assertSame($old, $discovery->keys($registration));
        $this->assertSame($new, $discovery->keys($registration));
        Http::assertSentCount(4);
    }

    public function test_discovery_cannot_redirect_key_lookup_to_another_origin(): void
    {
        $registration = app(PortalRegistration::class)->settings();
        $metadata = $this->metadata();
        $metadata['jwks_uri'] = 'https://other.example.test/keys';
        Http::fake([self::ISSUER.'/.well-known/openid-configuration' => Http::response($metadata)]);

        try {
            app(PortalDiscovery::class)->keys($registration);
            $this->fail('Expected a metadata mismatch.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(503, $e->getStatusCode());
        }
        Http::assertSentCount(1);
    }

    private function metadata(): array
    {
        return [
            'issuer' => self::ISSUER,
            'authorization_endpoint' => self::ISSUER.'/oauth/authorize',
            'token_endpoint' => self::ISSUER.'/oauth/token',
            'userinfo_endpoint' => self::ISSUER.'/oauth/userinfo',
            'jwks_uri' => self::ISSUER.'/.well-known/jwks.json',
        ];
    }
}
