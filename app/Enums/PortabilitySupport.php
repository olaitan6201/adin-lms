<?php

namespace App\Enums;

/**
 * Wire states for the delivery import and export capability register. The register only
 * reports what this build does: Implemented means a server path exists, Planned means the
 * institutional requirement exists without a path, and Absent means neither.
 */
enum PortabilitySupport: string
{
    case Implemented = 'implemented';
    case Planned = 'planned';
    case Absent = 'absent';

    /** Panel wording: the register reports a server path as supported, not as a promise. */
    public function label(): string
    {
        return match ($this) {
            self::Implemented => 'Supported',
            self::Planned => 'Planned',
            self::Absent => 'Not available',
        };
    }
}
