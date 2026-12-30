<?php

namespace Tests\Feature;

use App\Enums\MfaMethod;
use App\Models\User;
use App\Support\Contracts\MfaContract;
use App\Support\Data\Mfa\MfaChallengeData;
use App\Support\Data\Mfa\MfaEmailChallengeData;
use App\Support\Data\Mfa\MfaSetupData;
use App\Support\Drivers\Mfa\AuthenticatorMfaDriver;
use App\Support\Drivers\Mfa\EmailMfaDriver;
use App\Support\Facades\Mfa;
use App\Support\Managers\MfaManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Tests\TestCase;

final class MfaFacadeManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_provider_binds_manager_singleton_and_contract(): void
    {
        $manager = $this->app->make('mfa');

        $this->assertInstanceOf(MfaManager::class, $manager);
        $this->assertSame($manager, $this->app->make('mfa'));
        $this->assertSame($manager, $this->app->make(MfaContract::class));
    }

    public function test_manager_and_facade_resolve_the_configured_drivers(): void
    {
        $manager = $this->app->make('mfa');

        $this->assertInstanceOf(AuthenticatorMfaDriver::class, $manager->driver('authenticator'));
        $this->assertInstanceOf(EmailMfaDriver::class, $manager->driver('email'));
        $this->assertInstanceOf(AuthenticatorMfaDriver::class, Mfa::driver('authenticator'));
        $this->assertInstanceOf(EmailMfaDriver::class, Mfa::driver('email'));
    }

    public function test_manager_proxies_contract_methods_to_the_default_driver(): void
    {
        config()->set('integrations.mfa.default', 'email');
        $manager = new MfaManager($this->app);

        $this->assertTrue($manager->supportsCodeDelivery());
    }

    public function test_manager_fails_fast_when_driver_config_is_missing(): void
    {
        config()->set('integrations.mfa.drivers.authenticator', []);
        $manager = new MfaManager($this->app);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('MFA [authenticator] driver is not configured.');
        $manager->driver('authenticator');
    }

    public function test_drivers_return_typed_challenge_data(): void
    {
        $this->freezeSecond();
        Mail::fake();
        $manager = $this->app->make('mfa');

        $authenticatorUser = User::factory()->create();
        $authenticatorChallenge = $manager->driver('authenticator')->prepare($authenticatorUser);
        $this->assertInstanceOf(MfaChallengeData::class, $authenticatorChallenge);
        $this->assertSame(MfaMethod::Authenticator, $authenticatorChallenge->method);
        $this->assertInstanceOf(MfaSetupData::class, $authenticatorChallenge->setup);
        $this->assertNull($authenticatorChallenge->email);

        $emailUser = User::factory()->create();
        $emailChallenge = $manager->driver('email')->prepare($emailUser);
        $this->assertInstanceOf(MfaChallengeData::class, $emailChallenge);
        $this->assertSame(MfaMethod::Email, $emailChallenge->method);
        $this->assertNull($emailChallenge->setup);
        $this->assertInstanceOf(MfaEmailChallengeData::class, $emailChallenge->email);
        $this->assertSame($emailUser->email, $emailChallenge->email->address);
    }
}
