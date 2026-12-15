<?php

namespace App\Services\Integrity;

use App\Contracts\Integrity\OriginalityChecker;

/**
 * Which engine an installation is running, read from config on every call rather than bound once.
 *
 * `local` is the default and always works, so a demo install checks similarity with no credential.
 * `vendor` states the operator's choice, and an unconfigured vendor is reported as unavailable instead of
 * quietly becoming the local engine: a marker who asked for a paid model should see that it did not run.
 * `auto` is the honest middle for an installation that wants the provider when its key is present.
 * Anything else, including `off`, means do not check and do not write a report at all.
 */
final class OriginalityEngines
{
    public function __construct(
        private LocalShingleChecker $local,
        private VendorOriginalityChecker $vendor,
    ) {}

    public function select(): ?OriginalityChecker
    {
        $engine = strtolower(trim((string) config('integrity.engine', 'local')));

        return match ($engine) {
            'off', 'none', '' => null,
            'vendor' => $this->vendor,
            'auto' => $this->vendor->available() ? $this->vendor : $this->local,
            default => $this->local,
        };
    }
}
