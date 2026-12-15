<?php

namespace App\Jobs;

use App\Models\SubmissionVersion;
use App\Services\Integrity\OriginalityCheck;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Compares one hand-in with its cohort, away from the request that submitted it.
 *
 * The job runs after the hand-in has committed and it never carries a verdict: whatever happens here, the
 * submission stands and the report row records what could not be done. A deployment with no worker leaves
 * the row `pending`, which is the truth a desk should show rather than a score that was never produced.
 *
 * Nothing about the learner travels in the payload — one version identifier is enough to find the script,
 * and the queue driver stores that string in the same database the submission already lives in.
 */
class RunOriginalityCheck implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> seconds between attempts */
    public array $backoff = [30, 120];

    public function __construct(public readonly string $versionId) {}

    public function handle(OriginalityCheck $check): void
    {
        $version = SubmissionVersion::find($this->versionId);

        if ($version === null) {
            return;
        }

        try {
            $check->run($version);
        } catch (Throwable $exception) {
            $this->note($check, $exception->getMessage());
        }
    }

    /** The row stays readable even when the worker gave up before the service could write anything. */
    public function failed(Throwable $exception): void
    {
        $this->note(app(OriginalityCheck::class), $exception->getMessage());
    }

    private function note(OriginalityCheck $check, string $reason): void
    {
        $version = SubmissionVersion::find($this->versionId);

        if ($version === null) {
            return;
        }

        try {
            $check->abandon($version, $reason);
        } catch (Throwable) {
            // The ledger is unreachable too; the queue log is all that is left.
        }
    }
}
