<?php

namespace App\Http\Controllers\Assessment;

use App\Enums\EnrolmentStatus;
use App\Http\Requests\Assessment\SubmissionMarkRequest;
use App\Http\Requests\Assessment\SubmissionRequest;
use App\Models\Assignment;
use App\Models\AssignmentReference;
use App\Models\Enrolment;
use App\Models\File;
use App\Models\GroupMember;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionVersion;
use App\Policies\AssessmentItemPolicy;
use App\Services\Assessment\AssignmentScriptRows;
use App\Services\Assessment\PrivateScripts;
use App\Services\Assessment\RecordSubmissionMark;
use App\Services\Assessment\SubmissionIntake;
use App\Services\Assessment\SubmissionVisibility;
use App\Services\Integrity\OriginalityNotice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssignmentController
{
    public function __construct(
        private SubmissionVisibility $visibility,
        private OriginalityNotice $originality,
        private AssignmentScriptRows $rows,
    ) {}

    public function show(Request $request, Assignment $assignment, AssessmentItemPolicy $access): Response
    {
        $item = $assignment->item;
        $learner = $access->learner($request->user(), $item->gradebook->offering_id)->first();
        $marker = Gate::allows('mark', $item);
        abort_unless($marker || ($learner && now()->gte($assignment->opens_at)), 404);
        $versions = $this->visibility->versions($assignment, $marker, $learner?->id);
        $received = SubmissionRecipient::whereIn('version_id', (clone $versions)->select('id'))->select('enrolment_id');
        $pending = $marker ? $this->pending($item->gradebook->offering_id, $received) : [];
        $rows = $this->rows->read($assignment, $marker, $learner?->id);

        return Inertia::render('Assessments/Assignment', [
            'assignment' => $assignment->only('id', 'instructions', 'group_work', 'opens_at', 'due_at', 'closes_at',
                'accepted_formats', 'max_bytes', 'editable', 'late_policy', 'return_marked_script'),
            'title' => $item->title,
            'rubric' => $marker || $assignment->show_rubric_before_submission || $rows->isNotEmpty() ? $item->rubric : null,
            'marker' => $marker,
            'originality' => $this->originality->forLearner(),
            'pending' => $pending,
            'rows' => $rows,
            'references' => AssignmentReference::where('assignment_id', $assignment->id)->pluck('file_id'),
            'groups' => $learner ? GroupMember::where('enrolment_id', $learner->id)
                ->with('group:id,name')
                ->get()
                ->pluck('group') : [],
        ]);
    }

    /** The registered learners who have no script in this assignment yet. */
    private function pending(string $offeringId, object $received): array
    {
        return Enrolment::where('offering_id', $offeringId)
            ->where('status', EnrolmentStatus::Registered)
            ->whereNotIn('id', $received)
            ->with('student:id,matric_number')
            ->get()
            ->pluck('student.matric_number')
            ->all();
    }

    public function submit(
        SubmissionRequest $request,
        Assignment $assignment,
        SubmissionIntake $intake,
    ): RedirectResponse {
        $intake->accept(
            $assignment,
            $request->user(),
            $request->validated('body'),
            $request->validated('note'),
            $request->file('script'),
            $request->validated('group_id'),
        );

        return back();
    }

    public function mark(
        SubmissionMarkRequest $request,
        SubmissionVersion $version,
        RecordSubmissionMark $action,
    ): RedirectResponse {
        $item = $version->submission->assignment->item;
        Gate::authorize('mark', $item);
        $action->run($version, $request->user(), $request->validated(), $request->file('script'));

        return back();
    }

    public function download(
        Request $request,
        Assignment $assignment,
        File $file,
        AssessmentItemPolicy $access,
        PrivateScripts $files,
    ): StreamedResponse {
        $marker = $access->administers($request->user(), $assignment->item);
        $id = $access->learner($request->user(), $assignment->item->gradebook->offering_id)->value('id');
        abort_unless($marker || ($id && now()->gte($assignment->opens_at)), 404);
        abort_unless($this->visibility->canDownload($assignment, $file, $marker, $id), 404);

        return $files->download($file);
    }
}
