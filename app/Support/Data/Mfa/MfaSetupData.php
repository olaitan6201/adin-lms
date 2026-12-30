<?php

namespace App\Support\Data\Mfa;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;

final class MfaSetupData extends Data
{
    public function __construct(
        public string $secret,
        public string $key,
        public string $uri,
        #[MapOutputName('qr_data_uri')]
        public string $qrDataUri,
        public string $account,
        public string $issuer,
    ) {}
}
