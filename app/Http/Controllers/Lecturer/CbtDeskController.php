<?php

namespace App\Http\Controllers\Lecturer;

use App\Enums\QuestionBankAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lecturer\StoreLecturerExaminationRequest;
use App\Http\Requests\Lecturer\StoreLecturerQuestionRequest;
use App\Http\Requests\Lecturer\UpdateLecturerQuestionRequest;
use App\Models\AssessmentItem;
use App\Models\Examination;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\User;
use App\Policies\AssessmentItemPolicy;
use App\Services\Admin\CbtBankRows;
use App\Services\Admin\CbtDeskPage;
use App\Services\Admin\CbtExaminationView;
use App\Services\Assessment\QuestionAuthoring;
use App\Services\Assessment\ScheduleExamination;
use App\Services\Lecturer\LecturerCbtDesk;
use App\Services\Lecturer\LecturerCbtScope;
use App\Services\Lookups\AssessmentOptions;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The lecturer CBT desk: the admin desk's reads and writes narrowed to the courses and offerings this
 * lecturer is allocated to. A record outside that scope is refused, and an officer-restricted bank stays
 * closed to a lecturer without the examination permission.
 */
final class CbtDeskController extends Controller
{
    public function __construct(
        private readonly LecturerCbtScope $scope,
        private readonly AssessmentItemPolicy $access,
    ) {}

    public function index(Request $request, LecturerCbtDesk $desk, ReferenceOptions $options): Response
    {
        return Inertia::render('Lecturer/Cbt', [
            ...$desk->read($request->user()),
            'courses' => $options->courses('', $this->scope->courseIds($request->user())),
        ]);
    }

    public function courses(Request $request, ReferenceOptions $options): JsonResponse
    {
        return $this->options(
            $request,
            fn (string $query): array => $options->courses($query, $this->scope->courseIds($request->user())),
        );
    }

    public function items(Request $request, AssessmentOptions $options): JsonResponse
    {
        return $this->options(
            $request,
            fn (string $query): array => $options->examItems($query, $this->scope->offeringIds($request->user())),
        );
    }

    public function blueprint(Request $request, CbtDeskPage $page): JsonResponse
    {
        $request->validate(['item' => ['required', 'uuid', 'exists:assessment_items,id']]);
        $item = AssessmentItem::findOrFail((string) $request->input('item'));
        abort_unless($this->teaches($request->user(), $item), 404);
        abort_if(Examination::where('item_id', $item->id)->exists(), 404);

        return response()->json($page->blueprint($item))->header('Cache-Control', 'private, no-store');
    }

    /**
     * A bank on a taught course, with its marking key: the reader is the author of those questions, so
     * the desk has to show what it will save back. Officer-restricted banks stay closed without the
     * examination permission.
     */
    public function bank(Request $request, QuestionBank $bank, CbtBankRows $rows): JsonResponse
    {
        abort_unless($this->scope->teachesBank($request->user(), $bank), 404);
        $restricted = $bank->access === QuestionBankAccess::Restricted;
        abort_if($restricted && ! $this->access->examOfficer($request->user()), 403);

        return response()
            ->json($rows->detail($bank, 'lecturer.cbt.questions.update'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function examination(
        Request $request,
        Examination $examination,
        CbtExaminationView $view,
    ): JsonResponse {
        abort_unless($this->scope->teachesSitting($request->user(), $examination), 404);

        return response()
            ->json($view->read($examination))
            ->header('Cache-Control', 'private, no-store');
    }

    public function storeQuestion(
        StoreLecturerQuestionRequest $request,
        QuestionAuthoring $authoring,
    ): RedirectResponse {
        $course = (string) $request->validated('course');
        abort_unless($this->scope->teachesCourse($request->user(), $course), 404);
        $authoring->create($course, $request->safe()->except('course'));

        return to_route('lecturer.cbt');
    }

    public function updateQuestion(
        UpdateLecturerQuestionRequest $request,
        Question $question,
        QuestionAuthoring $authoring,
    ): RedirectResponse {
        abort_unless($this->scope->teachesBank($request->user(), $question->bank ?? abort(404)), 404);
        $authoring->update($question, (string) $question->bank->course_id, $request->validated());

        return to_route('lecturer.cbt');
    }

    public function storeExamination(
        StoreLecturerExaminationRequest $request,
        ScheduleExamination $action,
    ): RedirectResponse {
        $item = AssessmentItem::findOrFail((string) $request->validated('item'));
        abort_unless($this->teaches($request->user(), $item), 404);
        abort_unless($this->access->administers($request->user(), $item), 403);
        $action->run($item, $request->validated(), $request->user());

        return to_route('lecturer.cbt');
    }

    private function teaches(User $user, AssessmentItem $item): bool
    {
        $offeringId = $item->gradebook?->offering_id;

        return $offeringId !== null && $this->scope->teaches($user, (string) $offeringId);
    }

    /** @param  callable(string): array<int, array<string, mixed>>  $lookup
     */
    private function options(Request $request, callable $lookup): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $lookup($query)])
            ->header('Cache-Control', 'private, no-store');
    }
}
