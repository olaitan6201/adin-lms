<?php

namespace App\Support\Data\Mfa;

use App\Enums\AuthenticationOutcome;
use Spatie\LaravelData\Data;

final class MfaVerificationData extends Data
{
    public function __construct(
        public AuthenticationOutcome $outcome,
        public bool $newlyEnrolled,
    ) {}
}
