<?php

namespace App\Support\Drivers\Mfa;

use App\Enums\AuthenticationOutcome;
use App\Enums\MfaMethod;
use App\Models\User;
use App\Services\Security\TotpEnrollment;
use App\Support\Contracts\MfaContract;
use App\Support\Data\Mfa\MfaChallengeData;
use App\Support\Data\Mfa\MfaSetupData;
use App\Support\Data\Mfa\MfaVerificationData;
use LogicException;

final class AuthenticatorMfaDriver implements MfaContract
{
    public function __construct(
        private readonly array $config,
        private readonly TotpEnrollment $enrollment,
    ) {}

    public function prepare(User $user): MfaChallengeData
    {
        $prepared = $this->enrollment->prepare($user, $this->configuredIssuer());
        $setup = $prepared['setup'];

        return new MfaChallengeData(
            method: MfaMethod::Authenticator,
            stage: $prepared['stage'],
            setup: $setup === null ? null : new MfaSetupData(
                secret: $setup['secret'],
                key: $setup['key'],
                uri: $setup['uri'],
                qrDataUri: $setup['qr_data_uri'],
                account: $setup['account'],
                issuer: $setup['issuer'],
            ),
        );
    }

    public function verify(User $user, #[\SensitiveParameter] string $code): ?MfaVerificationData
    {
        $outcome = $this->enrollment->verifyOutcome($user, $code);
        if ($outcome === null) {
            return null;
        }

        return new MfaVerificationData(
            outcome: $outcome,
            newlyEnrolled: $outcome === AuthenticationOutcome::AuthenticatorEnrolled,
        );
    }

    public function supportsCodeDelivery(): bool
    {
        return false;
    }

    public function send(User $user): bool
    {
        throw new LogicException('The authenticator app does not deliver sign-in codes.');
    }

    public function resendAvailableIn(User $user): int
    {
        return 0;
    }

    public function forgetLimits(User $user): void
    {
        //
    }

    private function configuredIssuer(): ?string
    {
        $issuer = $this->config['issuer'] ?? null;

        return is_string($issuer) && trim($issuer) !== '' ? $issuer : null;
    }
}
