<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentItem;
use App\Models\AttemptQuestion;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\ExamSlot;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use Illuminate\Support\Collection;
use Tests\Support\BuildsCbtDesk;

/**
 * A sitting's paper is composed from the banks it was scheduled against. The desk authors no question of
 * its own and pins no revision: every slot names a scheduled bank, one paper never asks the same question
 * twice, and a second sitting over the same bank draws the revisions that already exist.
 */
class BankDrawSlotTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_two_papers_draw_distinct_existing_questions_from_the_same_bank(): void
    {
        $this->setupItems(['exam', 'exam']);
        $this->bankTwoEssays();
        $bank = QuestionBank::sole();
        $items = AssessmentItem::all();

        $this->as($this->marker)->postJson('/lecturer/cbt/examinations', [
            'banks' => [$bank->id, $bank->id],
        ] + $this->bankedSitting($items[0]->id))->assertStatus(422)->assertJsonValidationErrors('banks.0');
        $this->assertSame(0, Examination::count());

        $drawn = collect();
        foreach ($items as $item) {
            $exam = $this->scheduleThroughLecturer($item);
            $slots = ExamSlot::where('exam_id', $exam->id)->orderBy('position')->pluck('draw_from_bank_id')->all();
            $this->assertSame([$bank->id, $bank->id], $slots);
            $this->as($this->member->student->user)->post("/examinations/$exam->id/start")->assertRedirect();
            $attempt = ExaminationAttempt::where('exam_id', $exam->id)->sole();
            $drawn = $drawn->merge(
                AttemptQuestion::with('version.question')->where('attempt_id', $attempt->id)->orderBy('position')->get(),
            );
        }

        $this->assertSame(2, Question::count());
        $this->assertSame(2, QuestionVersion::count());
        $this->assertSame(4, $drawn->count());
        $this->assertEqualsCanonicalizing(QuestionVersion::pluck('id')->all(), $drawn->pluck('version_id')->unique()->all());
        $this->assertBothPapersDrawTheBank($drawn, $bank);
    }

    /**
     * Each paper carries both bank questions, once each, and every revision it drew belongs to the bank
     * the sitting was scheduled against.
     */
    private function assertBothPapersDrawTheBank(Collection $drawn, QuestionBank $bank): void
    {
        foreach ($drawn->groupBy('attempt_id') as $paper) {
            $this->assertSame([1, 2], $paper->pluck('position')->all());
            $this->assertSame(2, $paper->pluck('version_id')->unique()->count());
            $this->assertSame([$bank->id, $bank->id], $paper->pluck('version.question.bank_id')->all());
        }
    }

    /** The whole pool both papers draw from: two essays filed into one bank by the lecturer desk. */
    private function bankTwoEssays(): void
    {
        foreach (['Explain a queue', 'Explain a stack'] as $prompt) {
            $this->as($this->marker)->post('/lecturer/cbt/questions', [
                'course' => $this->offering->curriculumCourse->course_id,
                'topic' => 'Algorithms',
                'kind' => 'essay',
                'prompt' => $prompt,
            ])->assertSessionHasNoErrors();
        }
    }
}
