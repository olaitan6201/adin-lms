<?php

namespace App\Services\Integrations;

final readonly class VerifiedLogin
{
    public function __construct(
        public string $issuer,
        public string $subject,
        public int $expiresAt,
        #[\SensitiveParameter] public ?string $accessToken = null,
        public ?string $destination = null,
    ) {}
}
