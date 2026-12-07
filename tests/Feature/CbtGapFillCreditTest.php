<?php

namespace Tests\Feature;

use App\Models\AssessmentItem;
use App\Models\AttemptQuestion;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\ExaminationResponse;
use App\Models\ExamSlot;
use App\Models\QuestionVersion;
use Brick\Math\BigDecimal;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

/**
 * What a fill-the-gap script earns: the accepted answers are compared folded, each gap carries an equal
 * share of the question, and nothing keyed outside the declared gaps can move the mark.
 */
class CbtGapFillCreditTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_an_answer_folded_for_case_and_surrounding_spaces_wins_every_gap(): void
    {
        [$attempt, $question] = $this->gapAttempt();

        $this->save($attempt, $question, ['a' => '  INSULIN ', 'b' => ' Glucagon '])->assertOk();
        $this->post("/attempts/{$attempt->id}/finish")->assertRedirect();
        $this->assertTrue(BigDecimal::of((string) $question->fresh()->awarded_points)->isEqualTo(10));
    }

    public function test_filling_one_of_two_gaps_awards_exactly_half_the_question(): void
    {
        [$attempt, $question] = $this->gapAttempt();

        $this->save($attempt, $question, ['a' => 'insulin', 'b' => 'adrenaline'])->assertOk();
        $this->post("/attempts/{$attempt->id}/finish")->assertRedirect();
        $this->assertTrue(BigDecimal::of((string) $question->fresh()->awarded_points)->isEqualTo(5));
    }

    public function test_a_script_that_fills_no_gap_earns_nothing(): void
    {
        [$attempt, $question] = $this->gapAttempt();

        $this->save($attempt, $question, ['a' => 'thyroid', 'b' => 'adrenaline'])->assertOk();
        $this->post("/attempts/{$attempt->id}/finish")->assertRedirect();
        $this->assertTrue(BigDecimal::of((string) $question->fresh()->awarded_points)->isEqualTo(0));
    }

    public function test_the_paper_shows_the_blanks_it_asked_for_but_never_the_accepted_answers(): void
    {
        [$attempt] = $this->gapAttempt();

        $this->as($this->member->student->user)->get("/attempts/{$attempt->id}")
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->where('questions.0.kind', 'gap_fill')
                ->where('questions.0.prompt', fn (string $prompt): bool => str_contains($prompt, '{{a}}')
                    && str_contains($prompt, '{{b}}'))
                ->where('questions', fn (mixed $questions): bool => ! str_contains(
                    mb_strtolower(json_encode($questions)),
                    'insulin',
                ))
            );
    }

    public function test_one_word_repeated_for_both_blanks_only_credits_the_gap_that_asked_for_it(): void
    {
        [$attempt, $question] = $this->gapAttempt();

        $this->save($attempt, $question, ['a' => 'insulin', 'b' => 'insulin'])->assertOk();
        $this->post("/attempts/{$attempt->id}/finish")->assertRedirect();
        $this->assertTrue(BigDecimal::of((string) $question->fresh()->awarded_points)->isEqualTo(5));
    }

    public function test_an_answer_keyed_outside_the_declared_gaps_is_refused_and_nothing_is_stored(): void
    {
        [$attempt, $question] = $this->gapAttempt();

        $this->save($attempt, $question, ['a' => 'insulin', 'z' => 'insulin'])->assertStatus(422);
        $this->save($attempt, $question, ['a' => 'insulin', 'b' => 'glucagon', 'c' => 'extra'])->assertStatus(422);
        $this->save($attempt, $question, ['a' => ['insulin']])->assertStatus(422);
        $this->save($attempt, $question, ['a' => 'insulin'])->assertOk();
        $this->assertSame(1, ExaminationResponse::where('attempt_question_id', $question->id)->count());

        $this->post("/attempts/{$attempt->id}/finish")->assertRedirect();
        $this->assertTrue(BigDecimal::of((string) $question->fresh()->awarded_points)->isEqualTo(5));
    }

    /**
     * A gap-fill sitting whose paper the bank draw composes, with an enrolled candidate: the attempt and the
     * question it carries. The bank holds exactly this one question, so the draw gives the sitting a single slot
     * worth the whole item maximum, which is what keeps each of the two gaps worth an exact half.
     *
     * @return array{0: ExaminationAttempt, 1: AttemptQuestion}
     */
    private function gapAttempt(): array
    {
        $this->setupItems(['exam']);
        $item = AssessmentItem::sole();
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Gaps',
            'kind' => 'gap_fill',
            'prompt' => 'The {{a}} gland releases {{b}} when blood sugar falls.',
            'gaps' => [['insulin'], ['glucagon']],
        ])->assertSessionHasNoErrors();
        $version = QuestionVersion::sole();
        $this->as($this->marker)
            ->post('/lecturer/cbt/examinations', $this->bankedSitting($item->id, [$version->question->bank_id], $item->title))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Examination::count());
        $exam = Examination::sole();
        $slot = ExamSlot::where('exam_id', $exam->id)->sole();
        $this->assertSame($version->question->bank_id, $slot->draw_from_bank_id);
        $this->assertTrue(BigDecimal::of((string) $slot->points)->isEqualTo((string) $item->maximum_score));
        $this->as($this->member->student->user)->post("/examinations/{$exam->id}/start")->assertRedirect();
        $attempt = ExaminationAttempt::where('exam_id', $exam->id)->latest('id')->sole();
        $question = AttemptQuestion::where('attempt_id', $attempt->id)->sole();
        $this->assertSame($version->id, $question->version_id);

        return [$attempt, $question];
    }

    /** @param array<string, string|array<int, string>> $answer */
    private function save(ExaminationAttempt $attempt, AttemptQuestion $question, array $answer): TestResponse
    {
        $revision = ExaminationResponse::where('attempt_question_id', $question->id)->count();

        return $this->as($this->member->student->user)
            ->putJson("/attempts/{$attempt->id}/answers/{$question->id}", [
                'revision' => $revision,
                'answer' => $answer,
            ]);
    }
}
