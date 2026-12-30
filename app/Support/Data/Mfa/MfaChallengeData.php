<?php

namespace App\Support\Data\Mfa;

use App\Enums\MfaChallengeStage;
use App\Enums\MfaMethod;
use Spatie\LaravelData\Data;

final class MfaChallengeData extends Data
{
    public function __construct(
        public ?MfaMethod $method,
        public MfaChallengeStage $stage,
        public ?MfaSetupData $setup = null,
        public ?MfaEmailChallengeData $email = null,
    ) {}
}
