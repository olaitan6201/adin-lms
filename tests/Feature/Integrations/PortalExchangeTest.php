<?php

namespace Tests\Feature\Integrations;

use App\Services\Integrations\OidcExchange;
use App\Services\Integrations\PortalRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class PortalExchangeTest extends TestCase
{
    use SimulatesPortalLogin;

    private array $settings;

    private OidcExchange $exchange;

    private Request $request;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePortal();
        $this->settings = app(PortalRegistration::class)->settings();
        $this->exchange = app(OidcExchange::class);
        $this->request = Request::create($this->settings['callback']);
        $this->request->setLaravelSession(app('session.store'));
    }

    public function test_single_use_exchange_returns_the_verified_identity_only_once(): void
    {
        $this->begin();
        $login = $this->exchange->verify($this->request, $this->settings, portal: true);
        $this->assertSame(self::SUBJECT, $login->subject);
        $this->assertSame(self::ISSUER, $login->issuer);
        $this->assertSame('synthetic-bearer', $login->accessToken);
        $this->assertRejected(403);
        Http::assertSentCount(3);
    }

    public static function rejectedClaims(): array
    {
        return [
            [['aud' => 'other']], [['iss' => 'https://other.example.test']], [['nonce' => 'incorrect']],
            [['auth_time' => null]], [['auth_time' => time() - 1800]], [['auth_time' => time() + 60]],
        ];
    }

    #[DataProvider('rejectedClaims')]
    public function test_rejects_inconsistent_provider_assertions(array $claims): void
    {
        $this->begin($claims);
        $this->assertRejected(403);
        Http::assertSentCount(3);
    }

    public function test_a_provider_outage_consumes_the_transaction_before_any_exchange(): void
    {
        $this->begin();
        $this->request->query->set('error', 'temporarily_unavailable');
        $this->assertRejected(503);
        $this->request->query->remove('error');
        $this->assertRejected(403);
        Http::assertNothingSent();
    }

    private function begin(array $claims = []): void
    {
        $location = $this->exchange->begin($this->request, $this->settings);
        $state = $this->fakeProvider($location, $claims);
        $this->request->query->replace(['state' => $state, 'code' => 'fixture-code']);
    }

    private function assertRejected(int $status): void
    {
        try {
            $this->exchange->verify($this->request, $this->settings, portal: true);
            $this->fail('Expected exchange rejection');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }
}
