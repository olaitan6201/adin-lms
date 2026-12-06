<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\StoreExaminationDeskRequest;
use App\Http\Requests\Admin\StoreFigureDeskRequest;
use App\Http\Requests\Admin\StoreQuestionDeskRequest;
use App\Http\Requests\Admin\UpdateQuestionDeskRequest;
use App\Models\AssessmentItem;
use App\Models\Examination;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Policies\AssessmentItemPolicy;
use App\Services\Admin\CbtBankRows;
use App\Services\Admin\CbtDeskPage;
use App\Services\Admin\CbtExaminationView;
use App\Services\Assessment\PrivateFigures;
use App\Services\Assessment\QuestionAuthoring;
use App\Services\Assessment\ScheduleExamination;
use App\Services\Lookups\AssessmentOptions;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CbtDeskController
{
    public function index(CbtDeskPage $page): Response
    {
        return Inertia::render('Admin/Cbt', $page->read());
    }

    public function courses(Request $request, ReferenceOptions $options): JsonResponse
    {
        return $this->options($request, fn (string $query): array => $options->courses($query));
    }

    public function items(Request $request, AssessmentOptions $options): JsonResponse
    {
        return $this->options($request, fn (string $query): array => $options->examItems($query));
    }

    public function blueprint(Request $request, CbtDeskPage $page): JsonResponse
    {
        $request->validate(['item' => ['required', 'uuid', 'exists:assessment_items,id']]);
        $item = AssessmentItem::findOrFail((string) $request->input('item'));
        abort_if(Examination::where('item_id', $item->id)->exists(), 404);

        return response()->json($page->blueprint($request->user(), $item))->header('Cache-Control', 'private, no-store');
    }

    public function bank(QuestionBank $bank, CbtBankRows $rows): JsonResponse
    {
        return response()->json($rows->detail($bank, 'admin.cbt.questions.update'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function examination(Examination $examination, CbtExaminationView $view): JsonResponse
    {
        return response()->json($view->read($examination))->header('Cache-Control', 'private, no-store');
    }

    public function storeQuestion(
        StoreQuestionDeskRequest $request,
        AssessmentItemPolicy $access,
        QuestionAuthoring $authoring,
    ): RedirectResponse {
        abort_unless($access->examOfficer($request->user()), 403);
        $authoring->create($request->validated('course'), $request->safe()->except('course'));

        return to_route('admin.cbt');
    }

    /** The picture an editor attaches to a question text. */
    public function storeFigure(StoreFigureDeskRequest $request, PrivateFigures $figures): JsonResponse
    {
        return $figures->upload($request->file('figure'));
    }

    public function updateQuestion(
        UpdateQuestionDeskRequest $request,
        Question $question,
        AssessmentItemPolicy $access,
        QuestionAuthoring $authoring,
    ): RedirectResponse {
        abort_unless($access->examOfficer($request->user()), 403);
        $course = $question->bank?->course_id ?? abort(422, 'Question has no curriculum course.');
        $authoring->update($question, $course, $request->validated());

        return to_route('admin.cbt');
    }

    public function storeExamination(
        StoreExaminationDeskRequest $request,
        AssessmentItemPolicy $access,
        ScheduleExamination $action,
    ): RedirectResponse {
        $item = AssessmentItem::findOrFail($request->validated('item'));
        abort_unless($access->administers($request->user(), $item), 403);
        $action->run($item, $request->validated(), $request->user());

        return to_route('admin.cbt');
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
