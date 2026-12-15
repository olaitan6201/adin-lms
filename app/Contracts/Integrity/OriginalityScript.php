<?php

namespace App\Contracts\Integrity;

use App\Enums\Assessment\OriginalityCoverage;

/**
 * One submission version as the checker sees it: the wording that could be recovered from the typed
 * answer and the attached files, plus the fingerprints that stand in when wording cannot be read.
 */
final readonly class OriginalityScript
{
    /**
     * @param  list<array{name: string, bytes: int, mode: string}>  $files  attached files and how each was read
     *                                                                      $identity content fingerprint assembled from stored columns alone — the typed answer plus each
     *                                                                      attached file's SHA-256. No file is opened to produce it. An engine widens it into an
     *                                                                      index basis through OriginalityChecker::basisFor(), so changing the engine's own shape
     *                                                                      invalidates a stored signature instead of comparing against an incompatible one.
     */
    public function __construct(
        public string $versionId,
        public string $text,
        public OriginalityCoverage $coverage,
        public string $identity,
        public array $files = [],
        public bool $truncated = false,
    ) {}

    /**
     * A script with no wording and no fingerprint cannot take part in a comparison at all.
     */
    public function comparable(): bool
    {
        return $this->coverage !== OriginalityCoverage::Absent;
    }
}
