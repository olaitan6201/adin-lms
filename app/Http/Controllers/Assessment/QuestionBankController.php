<?php

namespace App\Http\Controllers\Assessment;

use App\Enums\Assessment\QuestionKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assessment\QuestionBankFilterRequest;
use App\Http\Requests\Assessment\SaveQuestionRequest;
use App\Http\Requests\Assessment\StoreBankQuestionRequest;
use App\Http\Requests\Assessment\UploadFigureRequest;
use App\Models\Offering;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Policies\AssessmentItemPolicy;
use App\Services\Assessment\PrivateFigures;
use App\Services\Assessment\QuestionAuthoring;
use App\Services\Assessment\QuestionBankBrowser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class QuestionBankController extends Controller
{
    public function index(
        QuestionBankFilterRequest $request,
        Offering $offering,
        AssessmentItemPolicy $access,
        QuestionBankBrowser $browser,
    ): Response {
        abort_unless($access->teaches($request->user(), $offering), 404);
        $course = $offering->curriculumCourse?->course_id ?? abort(422, 'Offering needs a curriculum course.');
        $filters = $request->validated();
        $questions = $browser->latest($request->user(), $course, $filters);

        return Inertia::render('Assessments/QuestionBank', [
            'offering' => $offering->id,
            'course' => $course,
            'filters' => $filters,
            'topics' => $browser->topics($course),
            'questions' => $questions,
            'kinds' => array_map(fn (QuestionKind $kind): string => $kind->value, QuestionKind::cases()),
            'figures' => route('assessment.question-banks.figures', $offering),
        ]);
    }

    public function store(
        StoreBankQuestionRequest $request,
        Offering $offering,
        AssessmentItemPolicy $access,
        QuestionAuthoring $authoring,
    ): RedirectResponse {
        abort_unless($access->teaches($request->user(), $offering), 404);
        $course = $offering->curriculumCourse?->course_id ?? abort(422, 'Offering needs a curriculum course.');
        $this->filesOnThisCourse($request->validated('bank'), (string) $course);
        $version = $authoring->create($course, $request->validated());

        return to_route('assessment.questions.show', [$offering, $version->question_id]);
    }

    /**
     * A page scoped to one offering files on that offering's course, so the bank it names has to answer
     * to the same course: a bank elsewhere is not this page's to write, exactly as a foreign question
     * is not the revision action's to touch.
     */
    private function filesOnThisCourse(?string $bankId, string $course): void
    {
        if ($bankId === null) {
            return;
        }

        abort_unless(QuestionBank::whereKey($bankId)->where('course_id', $course)->exists(), 404);
    }

    /** Store a picture the question text cites; the signed URL to it comes out with the question. */
    public function figure(
        UploadFigureRequest $request,
        Offering $offering,
        AssessmentItemPolicy $access,
        PrivateFigures $figures,
    ): JsonResponse {
        abort_unless($access->teaches($request->user(), $offering), 404);

        return $figures->upload($request->file('figure'));
    }

    /**
     * Opening a question needs the same bank rule as the list: a lecturer who teaches the course but holds no
     * examination permission may not read an officers-only bank through its direct address, which is where the
     * accepted answers live. The refusal is 403 rather than 404 because the list already named the topic, so the
     * bank's existence is not what is being protected.
     */
    public function show(
        Offering $offering,
        Question $question,
        AssessmentItemPolicy $access,
        QuestionBankBrowser $browser,
    ): Response {
        abort_unless($access->teaches(request()->user(), $offering), 404);
        $course = $offering->curriculumCourse?->course_id ?? abort(422, 'Offering needs a curriculum course.');
        $version = $browser->findLatest($question, $course);
        abort_unless($access->readsBank(request()->user(), $version->question->bank), 403);

        return Inertia::render('Assessments/QuestionPreview', [
            'offering' => $offering->id,
            'question' => $browser->detail($version),
        ]);
    }

    public function edit(
        Offering $offering,
        Question $question,
        AssessmentItemPolicy $access,
        QuestionBankBrowser $browser,
    ): Response {
        abort_unless($access->teaches(request()->user(), $offering), 404);
        $course = $offering->curriculumCourse?->course_id ?? abort(422, 'Offering needs a curriculum course.');
        $version = $browser->findLatest($question, $course);
        abort_unless($access->readsBank(request()->user(), $version->question->bank), 403);
        $detail = $browser->detail($version);

        return Inertia::render('Assessments/QuestionEdit', [
            'offering' => $offering->id,
            'question' => $version->question_id,
            'topic' => $version->question->bank->topic,
            'revision' => $version->revision,
            'frozen' => $detail['frozen'],
            'values' => $detail,
            'figures' => route('assessment.question-banks.figures', $offering),
        ]);
    }

    public function update(
        SaveQuestionRequest $request,
        Offering $offering,
        Question $question,
        AssessmentItemPolicy $access,
        QuestionAuthoring $authoring,
    ): RedirectResponse {
        abort_unless($access->teaches($request->user(), $offering), 404);
        $course = $offering->curriculumCourse?->course_id ?? abort(422, 'Offering needs a curriculum course.');
        $authoring->update($question, $course, $request->validated());

        return to_route('assessment.questions.show', [$offering, $question]);
    }
}
