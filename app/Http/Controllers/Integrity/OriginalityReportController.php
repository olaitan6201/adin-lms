<?php

namespace App\Http\Controllers\Integrity;

use App\Models\SubmissionVersion;
use App\Services\Integrity\OriginalityDeskReads;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * The originality report for one hand-in, read on demand by the marking desk.
 *
 * A report states how alike two scripts are, which is as private as the scripts themselves, so the door is
 * the marking door: the same `AssessmentItemPolicy::mark` check the mark form applies, before a byte of the
 * report is shaped. A learner has no route here — the hand-in surface says that work is compared and why,
 * not what the comparison found against a classmate.
 *
 * The route says `private, no-store`: a report follows a re-hand-in, and a stale copy beside a new submission
 * is how a marker ends up reading the wrong script.
 */
class OriginalityReportController
{
    public function __invoke(SubmissionVersion $version, OriginalityDeskReads $reports): JsonResponse
    {
        $assignment = $version->submission?->assignment;
        abort_if($assignment === null, 404);
        Gate::authorize('mark', $assignment->item);

        return response()->json($reports->show($version));
    }
}
