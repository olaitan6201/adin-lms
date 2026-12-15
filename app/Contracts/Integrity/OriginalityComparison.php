<?php

namespace App\Contracts\Integrity;

/**
 * The result of comparing one script with its cohort.
 *
 * A score of null is not a low score: it means nothing could be compared. The two lists keep that
 * distinction after the row is read back, so a marker can see which cohort members were matched on
 * wording, which on file fingerprint only, and which had nothing readable at all.
 */
final readonly class OriginalityComparison
{
    /**
     * @param  list<OriginalityPair>  $pairs  matched scripts, highest score first
     * @param  list<string>  $unmeasured  cohort versions whose wording was never read
     * @param  list<string>  $skipped  cohort versions whose wording was too thin to compare
     */
    public function __construct(
        public ?int $score,
        public array $pairs = [],
        public array $unmeasured = [],
        public array $skipped = [],
        public ?string $note = null,
    ) {}

    public static function inconclusive(?string $note): self
    {
        return new self(score: null, note: $note);
    }

    /** Whether the stated result rests on less than the whole cohort being readable. */
    public function partial(): bool
    {
        return $this->unmeasured !== [] || $this->skipped !== [];
    }

    /** @return list<array<string, mixed>> */
    public function pairsStored(): array
    {
        return array_map(fn (OriginalityPair $pair): array => $pair->stored(), $this->pairs);
    }
}
