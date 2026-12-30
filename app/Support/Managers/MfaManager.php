<?php

namespace App\Support\Managers;

use App\Models\User;
use App\Services\Security\BackupCodes;
use App\Services\Security\EmailOtpEnrollment;
use App\Services\Security\TotpEnrollment;
use App\Support\Contracts\MfaContract;
use App\Support\Data\Mfa\MfaChallengeData;
use App\Support\Data\Mfa\MfaVerificationData;
use App\Support\Drivers\Mfa\AuthenticatorMfaDriver;
use App\Support\Drivers\Mfa\EmailMfaDriver;
use Illuminate\Support\Manager;
use InvalidArgumentException;

final class MfaManager extends Manager implements MfaContract
{
    public function getDefaultDriver(): string
    {
        return (string) config('integrations.mfa.default', 'authenticator');
    }

    protected function createAuthenticatorDriver(): MfaContract
    {
        $config = (array) config('integrations.mfa.drivers.authenticator', []);

        if ($config === []) {
            throw new InvalidArgumentException('MFA [authenticator] driver is not configured.');
        }

        return new AuthenticatorMfaDriver($config, $this->container->make(TotpEnrollment::class));
    }

    protected function createEmailDriver(): MfaContract
    {
        $config = (array) config('integrations.mfa.drivers.email', []);

        if ($config === []) {
            throw new InvalidArgumentException('MFA [email] driver is not configured.');
        }

        return new EmailMfaDriver(
            $config,
            $this->container->make(EmailOtpEnrollment::class),
            $this->container->make(BackupCodes::class),
        );
    }

    public function prepare(User $user): MfaChallengeData
    {
        return $this->driver()->prepare($user);
    }

    public function verify(User $user, #[\SensitiveParameter] string $code): ?MfaVerificationData
    {
        return $this->driver()->verify($user, $code);
    }

    public function supportsCodeDelivery(): bool
    {
        return $this->driver()->supportsCodeDelivery();
    }

    public function send(User $user): bool
    {
        return $this->driver()->send($user);
    }

    public function resendAvailableIn(User $user): int
    {
        return $this->driver()->resendAvailableIn($user);
    }

    public function forgetLimits(User $user): void
    {
        $this->driver()->forgetLimits($user);
    }
}
