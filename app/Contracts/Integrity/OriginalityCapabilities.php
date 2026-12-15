<?php

namespace App\Contracts\Integrity;

/**
 * What an engine can honestly claim about a script, stated before any score is shown.
 *
 * `screensAiText` is the seam for AI-authorship detection. Judging whether a model wrote a text is a
 * different question from judging whether two scripts match, and no engine in this repository answers
 * it: both implementations report false, and the desk prints that rather than leaving the marker to
 * assume a similarity score carries an AI judgement with it.
 */
final readonly class OriginalityCapabilities
{
    public function __construct(
        public bool $comparesWording,
        public bool $comparesChecksum,
        public bool $screensAiText,
        public ?string $limitation = null,
    ) {}

    /** The bundled engine: word matching, byte matching, no authorship claim. */
    public static function local(): self
    {
        return new self(
            comparesWording: true,
            comparesChecksum: true,
            screensAiText: false,
            limitation: 'Portable documents and scanned files are matched by checksum only, so wording '
                .'copied into a PDF is not measured. No engine here claims to detect AI-written text.',
        );
    }

    /** A configured provider; the wording it reads is whatever its own contract supports. */
    public static function vendor(): self
    {
        return new self(
            comparesWording: true,
            comparesChecksum: true,
            screensAiText: false,
            limitation: 'Scores come from the configured provider and are only as good as its model. '
                .'No claim is made about AI-written text.',
        );
    }

    /** The engine an installation asked for but has not supplied credentials for. */
    public static function unavailable(string $reason): self
    {
        return new self(
            comparesWording: false,
            comparesChecksum: false,
            screensAiText: false,
            limitation: $reason,
        );
    }
}
