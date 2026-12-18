<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assessment\SubmissionMarkRequest;
use App\Http\Requests\Lecturer\StoreCourseAssignmentItemRequest;
use App\Http\Requests\Lecturer\StoreCourseAssignmentRequest;
use App\Http\Requests\Lecturer\UpdateCourseAssignmentRequest;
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
use App\Services\Insights\InsightScope;
use App\Services\Insights\ReportAudience;
use App\Services\Lookups\AssessmentOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The assignment desk scoped to one allocated course: the same reads and writes as the admin desk, with
 * every URL and write checked against the offering named in the route.
 */
final class CourseAssignmentsController extends Controller
{
    public function __construct(
        private readonly InsightScope $scope,
        private readonly AssignmentDeskPage $page,
        private readonly AssessmentOptions $options,
    ) {}

    public function index(Request $request, Offering $offering): Response
    {
        $this->authorise($request, $offering);

        return Inertia::render('Lecturer/CourseAssignments', [
            ...$this->page->read($request->user(), $offering),
            'workspace' => route('lecturer.courses.show', $offering, false),
        ]);
    }

    public function items(Request $request, Offering $offering): JsonResponse
    {
        $this->authorise($request, $offering);
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json([
                'options' => mb_strlen($query) < 2 ? [] : $this->options->assignmentItems($query, $offering->id),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function options(Request $request, Offering $offering): JsonResponse
    {
        $this->authorise($request, $offering);
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json([
                'options' => mb_strlen($query) < 2 ? [] : $this->options->assignmentChoices($query, $offering->id),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Opens an assignment on this course by creating its unconfigured item. The offering is the routed one,
     * so the same authority the configured write acts under — the examination permission or the teaching
     * ownership of the item's course — is read here from the offering because the item does not exist yet.
     */
    public function storeItem(
        StoreCourseAssignmentItemRequest $request,
        Offering $offering,
        AssessmentItemPolicy $access,
        ConfigureAssignment $action,
    ): RedirectResponse {
        $actor = $request->user();
        abort_unless($access->examOfficer($actor) || $access->teaches($actor, $offering), 403);

        $book = Gradebook::where('offering_id', $offering->id)->first();
        if ($book === null) {
            throw ValidationException::withMessages([
                'title' => 'Set the gradebook for this course before adding an assignment.',
            ]);
        }

        $action->create($book, (string) $request->validated('title'), (string) $request->validated('maximum'));

        return to_route('lecturer.courses.assignments.index', $offering);
    }

    public function store(
        StoreCourseAssignmentRequest $request,
        Offering $offering,
        AssessmentItemPolicy $access,
        ConfigureAssignment $action,
    ): RedirectResponse {
        $item = AssessmentItem::findOrFail($request->validated('item'));
        abort_unless($item->gradebook->offering_id === $offering->id, 404);
        abort_unless($access->administers($request->user(), $item), 403);
        $action->run($item, $request->safe()->except('item'), $request->file('reference'), $request->user());

        return to_route('lecturer.courses.assignments.index', $offering);
    }

    public function update(
        UpdateCourseAssignmentRequest $request,
        Offering $offering,
        Assignment $assignment,
        AssessmentItemPolicy $access,
        ReviseAssignment $action,
    ): RedirectResponse {
        abort_unless($assignment->item->gradebook->offering_id === $offering->id, 404);
        abort_unless($access->administers($request->user(), $assignment->item), 403);
        $action->run($assignment, $request->validated(), $request->user());

        return to_route('lecturer.courses.assignments.index', $offering);
    }

    public function mark(
        SubmissionMarkRequest $request,
        Offering $offering,
        SubmissionVersion $version,
        AssessmentItemPolicy $access,
        RecordSubmissionMark $action,
    ): RedirectResponse {
        abort_unless($version->submission->assignment()->exists(), 404);
        $assignment = $version->submission->assignment;
        abort_unless($assignment->item->gradebook->offering_id === $offering->id, 404);
        abort_unless($access->administers($request->user(), $assignment->item), 403);
        $action->run($version, $request->user(), $request->validated(), $request->file('script'));

        return to_route('lecturer.courses.assignments.index', $offering);
    }

    private function authorise(Request $request, Offering $offering): void
    {
        abort_unless(
            $this->scope->offerings($request->user(), ReportAudience::Lecturer)
                ->where('o.id', $offering->id)
                ->exists(),
            403,
        );
    }
}
