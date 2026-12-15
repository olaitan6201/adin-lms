<?php

namespace App\Contracts\Integrity;

/**
 * One matched pair: this script against another script in the same cohort.
 *
 * The quoted phrases always come from the subject's own wording, never from the other script, so a
 * reported match cannot leak content one reader is not entitled to. The other side is carried as a
 * submission version identifier only; no name, matric number or file title travels in here.
 */
final readonly class OriginalityPair
{
    public const TEXT = 'text';

    public const DUPLICATE = 'duplicate';

    /** The kinds a report may carry; anything a provider answers outside these is read as a wording match. */
    public const KINDS = [self::TEXT, self::DUPLICATE];

    /** @param list<string> $phrases verbatim runs of shared wording taken from the subject script */
    public function __construct(
        public string $againstVersionId,
        public int $score,
        public string $kind,
        public array $phrases = [],
        public ?int $sharedWords = null,
    ) {}

    public function isDuplicate(): bool
    {
        return $this->kind === self::DUPLICATE;
    }

    /** @return array{against: string, score: int, kind: string, phrases: list<string>, shared_words: int|null} */
    public function stored(): array
    {
        return [
            'against' => $this->againstVersionId,
            'score' => $this->score,
            'kind' => $this->kind,
            'phrases' => $this->phrases,
            'shared_words' => $this->sharedWords,
        ];
    }
}
