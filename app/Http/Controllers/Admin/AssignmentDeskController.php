<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\StoreAssignmentDeskRequest;
use App\Http\Requests\Admin\StoreAssignmentItemRequest;
use App\Http\Requests\Admin\UpdateAssignmentDeskRequest;
use App\Http\Requests\Assessment\SubmissionMarkRequest;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\Gradebook;
use App\Models\Offering;
use App\Models\SubmissionVersion;
use App\Policies\AssessmentItemPolicy;
use App\Services\Admin\AssignmentDeskPage;
use App\Services\Assessment\ConfigureAssignment;
use App\Services\Assessment\RecordSubmissionMark;
use App\Services\Assessment\ReviseAssignment;
use App\Services\Lookups\AssessmentOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AssignmentDeskController
{
    public function index(Request $request, AssignmentDeskPage $page): Response
    {
        return Inertia::render('Admin/Assignments', $page->read($request->user()));
    }

    public function items(Request $request, AssessmentOptions $options): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $options->assignmentItems($query)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function options(Request $request, AssessmentOptions $options): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $options->assignmentChoices($query)])
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Opens an assignment on a course by creating its unconfigured item. The authority is the one an
     * existing item would be written under — the institutional examination permission or the teaching
     * ownership of the course — read off the offering here because the item does not exist yet.
     */
    public function storeItem(
        StoreAssignmentItemRequest $request,
        AssessmentItemPolicy $access,
        ConfigureAssignment $action,
    ): RedirectResponse {
        $offering = Offering::findOrFail($request->validated('offering'));
        $actor = $request->user();
        abort_unless($access->examOfficer($actor) || $access->teaches($actor, $offering), 403);

        $book = Gradebook::where('offering_id', $offering->id)->first();
        if ($book === null) {
            throw ValidationException::withMessages(['offering' => 'That course has no gradebook yet.']);
        }

        $action->create($book, (string) $request->validated('title'), (string) $request->validated('maximum'));

        return to_route('admin.assignments');
    }

    public function store(
        StoreAssignmentDeskRequest $request,
        AssessmentItemPolicy $access,
        ConfigureAssignment $action,
    ): RedirectResponse {
        $item = AssessmentItem::findOrFail($request->validated('item'));
        abort_unless($access->administers($request->user(), $item), 403);
        $action->run(
            $item,
            $request->safe()->except('item'),
            $request->file('reference'),
            $request->user(),
        );

        return to_route('admin.assignments');
    }

    public function update(
        UpdateAssignmentDeskRequest $request,
        Assignment $assignment,
        AssessmentItemPolicy $access,
        ReviseAssignment $action,
    ): RedirectResponse {
        abort_unless($access->administers($request->user(), $assignment->item), 403);
        $action->run($assignment, $request->validated(), $request->user());

        return to_route('admin.assignments');
    }

    public function mark(
        SubmissionMarkRequest $request,
        SubmissionVersion $version,
        AssessmentItemPolicy $access,
        RecordSubmissionMark $action,
    ): RedirectResponse {
        abort_unless($version->submission->assignment()->exists(), 404);
        $item = $version->submission->assignment->item;
        abort_unless($access->administers($request->user(), $item), 403);
        $action->run($version, $request->user(), $request->validated(), $request->file('script'));

        return to_route('admin.assignments');
    }
}
