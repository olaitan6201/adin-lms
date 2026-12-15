<?php

namespace App\Contracts\Integrity;

use App\Enums\Assessment\OriginalityCoverage;

/**
 * The engine's own fingerprint of one script, in a shape only that engine understands.
 *
 * The point of wrapping the payload is that the payload is persistable. The local engine stores its
 * MinHash slots here; a vendor would store the document identifier it handed back after an upload.
 * Either way the cohort does not have to be read again to compare one new submission against it.
 */
final readonly class OriginalityIndex
{
    /** @param array<string, mixed> $payload engine-private, stored inside the report's findings column */
    public function __construct(
        public string $versionId,
        public string $basis,
        public array $payload,
        public OriginalityCoverage $coverage,
    ) {}

    /** Whether this stored fingerprint still describes the script it claims to. */
    public function describes(string $basis): bool
    {
        return $this->basis === $basis;
    }

    public static function fromStored(string $versionId, array $stored): self
    {
        return new self(
            $versionId,
            (string) ($stored['basis'] ?? ''),
            (array) ($stored['payload'] ?? []),
            OriginalityCoverage::tryFrom((string) ($stored['coverage'] ?? '')) ?? OriginalityCoverage::Absent,
        );
    }

    /** @return array{basis: string, coverage: string, payload: array<string, mixed>} */
    public function stored(): array
    {
        return [
            'basis' => $this->basis,
            'coverage' => $this->coverage->value,
            'payload' => $this->payload,
        ];
    }
}
