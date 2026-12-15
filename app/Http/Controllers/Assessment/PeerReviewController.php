<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assessment\PeerReviewSubmitRequest;
use App\Models\File;
use App\Models\SubmissionFile;
use App\Models\SubmissionReview;
use App\Services\Assessment\PeerReviewReader;
use App\Services\Assessment\PrivateScripts;
use App\Services\Assessment\SubmitPeerReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The learner's side of peer review: read the work a reviewer was paired with, write the review, or stand down
 * from it. Route gates do the authorising here — `can:reads` and `can:reviews` on the booked review — because the
 * party entitled to act is the enrolment the pairing named, not a role the person holds.
 */
final class PeerReviewController extends Controller
{
    public function show(Request $request, SubmissionReview $review, PeerReviewReader $reader): Response
    {
        return Inertia::render('Assessments/PeerReviewDesk', [
            'review' => $reader->desk($review, $request->user()),
        ]);
    }

    public function submit(
        PeerReviewSubmitRequest $request,
        SubmissionReview $review,
        SubmitPeerReview $action,
    ): RedirectResponse {
        $action->run($review, $request->user(), $request->validated());

        return redirect()->route('student.assignments');
    }

    public function decline(Request $request, SubmissionReview $review, SubmitPeerReview $action): RedirectResponse
    {
        $action->decline($review, $request->user());

        return redirect()->route('student.assignments');
    }

    /**
     * A script attached to the work under review. Served through the review rather than the assignment because a
     * reviewer is not one of its recipients, which is exactly the download gate the assignment page applies.
     */
    public function file(
        Request $request,
        SubmissionReview $review,
        File $file,
        PrivateScripts $files,
    ): StreamedResponse {
        abort_unless(
            SubmissionFile::where('version_id', $review->submission_version_id)
                ->where('file_id', $file->id)
                ->exists(),
            404,
        );

        return $files->download($file);
    }
}
