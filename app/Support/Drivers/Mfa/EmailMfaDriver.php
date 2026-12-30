<?php

namespace App\Support\Drivers\Mfa;

use App\Enums\AuthenticationOutcome;
use App\Enums\MfaChallengeStage;
use App\Enums\MfaMethod;
use App\Models\User;
use App\Services\Security\BackupCodes;
use App\Services\Security\EmailOtpEnrollment;
use App\Support\Contracts\MfaContract;
use App\Support\Data\Mfa\MfaChallengeData;
use App\Support\Data\Mfa\MfaEmailChallengeData;
use App\Support\Data\Mfa\MfaVerificationData;
use DateTimeInterface;

final class EmailMfaDriver implements MfaContract
{
    public function __construct(
        private readonly array $config,
        private readonly EmailOtpEnrollment $enrollment,
        private readonly BackupCodes $backups,
    ) {}

    public function prepare(User $user): MfaChallengeData
    {
        $email = $this->enrollment->ensureForDisplay($user);
        $locked = $user->mfa_method === MfaMethod::Email;

        return new MfaChallengeData(
            method: MfaMethod::Email,
            stage: $locked && $this->backups->hasActive($user) ? MfaChallengeStage::Challenge : MfaChallengeStage::Setup,
            email: new MfaEmailChallengeData(
                address: $email['address'],
                sent: $email['sent'],
                expiresAt: $email['expires_at'] instanceof DateTimeInterface
                    ? $email['expires_at']->format(DateTimeInterface::ATOM)
                    : null,
                resendAvailableIn: $email['resend_available_in'],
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
            newlyEnrolled: $outcome === AuthenticationOutcome::EmailCodeEnrolled,
        );
    }

    public function supportsCodeDelivery(): bool
    {
        return true;
    }

    public function send(User $user): bool
    {
        return $this->enrollment->dispatchCode($user);
    }

    public function resendAvailableIn(User $user): int
    {
        return $this->enrollment->resendAvailableIn($user);
    }

    public function forgetLimits(User $user): void
    {
        $this->enrollment->clearResendLimits($user);
    }
}
