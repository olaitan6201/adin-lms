<?php

namespace App\Support\Contracts;

use App\Models\User;
use App\Support\Data\Mfa\MfaChallengeData;
use App\Support\Data\Mfa\MfaVerificationData;

interface MfaContract
{
    public function prepare(User $user): MfaChallengeData;

    public function verify(User $user, #[\SensitiveParameter] string $code): ?MfaVerificationData;

    public function supportsCodeDelivery(): bool;

    public function send(User $user): bool;

    public function resendAvailableIn(User $user): int;

    public function forgetLimits(User $user): void;
}
