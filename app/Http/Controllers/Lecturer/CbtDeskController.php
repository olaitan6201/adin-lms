<?php

namespace App\Http\Controllers\Lecturer;

use App\Enums\QuestionBankAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lecturer\StoreLecturerExaminationRequest;
use App\Http\Requests\Lecturer\StoreLecturerFigureRequest;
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
use App\Services\Assessment\PrivateFigures;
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

        return response()->json($page->blueprint($request->user(), $item))->header('Cache-Control', 'private, no-store');
    }

    /**
     * File a question into a bank this lecturer teaches, or into a new bank on a course they teach. The
     * bank the payload names is the one that answers for scope; a new bank answers through its course.
     */
    public function storeQuestion(
        StoreLecturerQuestionRequest $request,
        QuestionAuthoring $authoring,
    ): RedirectResponse {
        $course = (string) $request->validated('course');
        $bank = $this->targetBank($request->validated('bank')) ?? $this->namedBank($course, (string) $request->validated('topic'));
        $payload = $request->safe()->except('course');

        if ($bank !== null) {
            $payload['bank'] = $bank->id;
            $this->authorBank($request->user(), $bank);
        } else {
            abort_unless($this->scope->teachesCourse($request->user(), $course), 404);
        }

        $authoring->create($course, $payload);

        return to_route('lecturer.cbt');
    }

    /** The picture an editor attaches to a question text. */
    public function storeFigure(StoreLecturerFigureRequest $request, PrivateFigures $figures): JsonResponse
    {
        return $figures->upload($request->file('figure'));
    }

    /**
     * A bank on a taught course, with its marking key: the reader is the author of those questions, so
     * the desk has to show what it will save back. Officer-restricted banks stay closed without the
     * examination permission.
     */
    public function bank(Request $request, QuestionBank $bank, CbtBankRows $rows): JsonResponse
    {
        $this->authorBank($request->user(), $bank);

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

    /** The bank a payload files into, or null when it names a topic for a new one. */
    private function targetBank(mixed $bankId): ?QuestionBank
    {
        return is_string($bankId) && $bankId !== '' ? QuestionBank::find($bankId) : null;
    }

    /**
     * The bank that already carries this topic on this course.
     *
     * A bank is filed by (course, topic), so a topic typed into the new-bank drawer that matches a bank
     * the course already holds belongs to that bank — including one its access keeps to officers. It has
     * to be authorised as the bank it is, not as a bank being created.
     */
    private function namedBank(string $course, string $topic): ?QuestionBank
    {
        return QuestionBank::where('course_id', $course)->where('topic', trim($topic))->first();
    }

    /**
     * A bank the lecturer may read and write: on a course they teach, and not officer-restricted unless
     * they hold the examination permission. Same 404/403 desk semantics as the bank drawer.
     */
    private function authorBank(User $user, QuestionBank $bank): void
    {
        abort_unless($this->scope->teachesBank($user, $bank), 404);
        $restricted = $bank->access === QuestionBankAccess::Restricted;
        abort_if($restricted && ! $this->access->examOfficer($user), 403);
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
