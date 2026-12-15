<?php

namespace App\Enums\Assessment;

/**
 * What an originality run concluded about one submission version.
 *
 * `pending` and `partial` exist so a marker is never shown a scoreless row that reads like a clean
 * result: a script whose queue worker has not run yet, and a script whose PDF could only be matched
 * byte-for-byte, are different situations and are named differently.
 */
enum OriginalityState: string
{
    /** Recorded by the run; the cohort comparison has not produced a result yet. */
    case Pending = 'pending';

    /** Every comparable script in the cohort was read as text. */
    case Checked = 'checked';

    /** A result exists, but at least one script could only be matched on checksum or not at all. */
    case Partial = 'partial';

    /** The configured engine cannot run here, for the reason recorded on the report. */
    case Unsupported = 'unsupported';

    /** The run threw. Handing in still succeeded. */
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Not checked yet',
            self::Checked => 'Checked',
            self::Partial => 'Partly checked',
            self::Unsupported => 'Checking unavailable',
            self::Failed => 'Check failed',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Checked => 'slate',
            self::Partial => 'amber',
            self::Unsupported => 'sky',
            self::Failed => 'rose',
            self::Pending => 'slate',
        };
    }

    /** Whether the row carries a similarity score a marker can act on. */
    public function scored(): bool
    {
        return $this === self::Checked || $this === self::Partial;
    }
}
