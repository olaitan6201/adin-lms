<?php

namespace App\Contracts\Integrity;

/**
 * The seam between the assignment desk and whatever answers "has this wording been handed in before?".
 *
 * Implementations are expected to fail politely: `available()` is asked before any work, and a checker
 * that cannot run says so through `capabilities()` instead of throwing at hand-in or returning a score
 * it did not measure. Nothing in the contract grades, penalises or decides; the score is evidence a
 * marker reads.
 *
 * Two implementations exist: LocalShingleChecker, which needs no credential, and
 * VendorOriginalityChecker, which is inert until config/services.php carries a base URL and a key.
 */
interface OriginalityChecker
{
    /** The identifier written to originality_reports.engine, so a stored score can be attributed later. */
    public function engine(): string;

    /** Whether this checker can run under the current configuration. */
    public function available(): bool;

    /** What the checker can honestly measure, including whether it claims anything about AI authorship. */
    public function capabilities(): OriginalityCapabilities;

    /**
     * Build the persistable fingerprint of one script.
     *
     * The result is stored inside the subject's report findings so the next hand-in in the same cohort
     * compares against it without reading that file again.
     */
    public function index(OriginalityScript $script): OriginalityIndex;

    /**
     * The key a stored index must carry to still be valid for content with this identity.
     *
     * Folded from the engine's own shape — n-gram length and signature width for the local engine — so a
     * stored signature is rebuilt rather than compared against an incompatible one after a reconfiguration.
     */
    public function basisFor(string $identity): string;

    /**
     * Compare the subject against already-indexed cohort members.
     *
     * The subject is handed over as a script as well as an index so an engine can quote shared wording
     * back to the marker; comparators arrive as stored fingerprints only, which is what makes a
     * one-submission re-check cheap.
     *
     * @param  list<OriginalityIndex>  $comparators
     */
    public function compare(OriginalityScript $subject, OriginalityIndex $index, array $comparators): OriginalityComparison;
}
