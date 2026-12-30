<?php

namespace App\Support\Data\Mfa;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;

final class MfaEmailChallengeData extends Data
{
    public function __construct(
        public string $address,
        public bool $sent,
        #[MapOutputName('expires_at')]
        public ?string $expiresAt,
        #[MapOutputName('resend_available_in')]
        public int $resendAvailableIn,
    ) {}
}
