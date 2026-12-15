<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assessment\PeerReviewSettingsRequest;
use App\Models\Assignment;
use App\Services\Assessment\AssignPeerReviews;
use App\Services\Assessment\ConfigurePeerReview;
use App\Services\Assessment\PeerReviewDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The staff side of one assignment's peer review: the plan, the pairing, and how much of it has been written.
 * Everything here runs behind the same authority that marks the assignment, because decoding a pseudonym into a
 * named learner is exactly the disclosure a marking entitlement already carries.
 */
final class PeerReviewDeskController extends Controller
{
    public function index(Request $request, Assignment $assignment, PeerReviewDesk $desk): Response
    {
        Gate::forUser($request->user())->authorize('mark', $assignment->item);

        return Inertia::render('Assessments/PeerReviews', [
            'assignment' => [
                'id' => $assignment->id,
                'title' => $assignment->item->title,
                'course' => (string) $assignment->item->gradebook->offering->curriculumCourse?->course?->code,
                'groupWork' => $assignment->group_work,
                'dueAt' => $assignment->due_at->toIso8601String(),
                'closesAt' => $assignment->closes_at->toIso8601String(),
                'settings' => route('assignments.peer-reviews.configure', $assignment, false),
            ],
            'desk' => $desk->read($assignment),
            'flash' => $request->session()->get('status'),
        ]);
    }

    public function configure(
        PeerReviewSettingsRequest $request,
        Assignment $assignment,
        ConfigurePeerReview $action,
    ): RedirectResponse {
        $action->run($assignment, $request->validated(), $request->user());

        return back();
    }

    public function assign(Request $request, Assignment $assignment, AssignPeerReviews $action): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('mark', $assignment->item);
        $result = $action->run($assignment, $request->user());

        return back()->with('status', $this->notice($result));
    }

    /**
     * @param  array{booked: int, short: list<string>}  $result
     */
    private function notice(array $result): string
    {
        if ($result['booked'] === 0) {
            return 'No new reviewer could be booked. Check that learners have submitted and that the roster has enough separate parties.';
        }

        $booked = Str::plural('review', $result['booked']).' booked';

        if ($result['short'] === []) {
            return $result['booked'].' '.$booked.'.';
        }

        return $result['booked'].' '.$booked.'. '
            .'Scripts left short: '.count($result['short']).'. Pair again after more work is handed in.';
    }
}
