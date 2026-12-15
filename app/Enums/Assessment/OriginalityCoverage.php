<?php

namespace App\Enums\Assessment;

/**
 * How much of one submission the engine could actually read.
 *
 * The distinction is the honest part of the feature: a script compared as text and a script compared
 * only by file checksum can produce the same-looking row while meaning very different things.
 */
enum OriginalityCoverage: string
{
    /** Wording was recovered, so n-grams take part in the comparison. */
    case Text = 'text';

    /** No wording was recovered; only the file checksum, size and name are compared. */
    case Checksum = 'checksum';

    /** Nothing readable was attached and no typed answer was given. */
    case Absent = 'absent';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Wording read',
            self::Checksum => 'Checksum only',
            self::Absent => 'Nothing to read',
        };
    }
}
