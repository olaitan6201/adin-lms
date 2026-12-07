<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\AttemptQuestion;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\ExamSlot;
use App\Models\Question;
use App\Models\QuestionBank;
use Brick\Math\BigDecimal;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The objective mark comes from the mark the author set on the paper, the two prose marks from the marker.
 * One score revision carries all three, and a correction is versioned over it rather than rewritten.
 */
class MixedPaperMarkTest extends AssessmentCase
{
    /**
     * The paper's banks in slot order: one fill-the-gap question, then the two a marker grades by hand. Each
     * bank holds that single question, so the paper is the three of them at five marks apiece.
     *
     * @var array<string, array<string, mixed>>
     */
    private const BANKS = [
        'Basics' => ['kind' => 'gap_fill', 'prompt' => 'Fill {{a}}', 'gaps' => [['four']]],
        'Theory' => ['kind' => 'essay', 'prompt' => 'Explain'],
        'Lab' => ['kind' => 'programming', 'prompt' => 'Write a loop'],
    ];

    public function test_two_subjective_awards_and_the_named_objective_mark_are_versioned_together(): void
    {
        $this->makeBook([['title' => 'exam', 'kind' => 'exam', 'maximum' => '15']]);
        $this->authorTheBankedQuestions();
        $item = AssessmentItem::sole();
        $paper = [];

        foreach (array_keys(self::BANKS) as $topic) {
            $paper[] = ['question' => $this->questionId($topic), 'points' => '5'];
        }

        $this->as($this->marker)->post('/lecturer/cbt/examinations', [
            'item' => $item->id,
            'title' => $item->title,
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'duration_seconds' => 600,
            'shuffle_choices' => false,
            'shuffle_questions' => false,
            'banks' => array_map($this->bankId(...), array_keys(self::BANKS)),
            'obtainable' => '15',
            'paper' => $paper,
        ])->assertSessionHasNoErrors();
        $this->assertSame([5, 5, 5], $this->slotMarks(Examination::sole()));

        $user = $this->member->student->user;
        $this->as($user)->post('/examinations/'.Examination::sole()->id.'/start')->assertRedirect();
        $attempt = ExaminationAttempt::sole();
        $paper = "/attempts/$attempt->id";
        $drawn = AttemptQuestion::orderBy('position')->get();
        $this->assertSame([5, 5, 5], $drawn->map(fn (AttemptQuestion $q): int => (int) $q->possible_points)->all());
        [$objective, $essay, $lab] = $drawn->pluck('id')->all();
        $this->putJson("$paper/answers/$objective", ['revision' => 0, 'answer' => ['a' => 'four']])->assertOk();
        $this->post("$paper/finish")->assertRedirect();
        $this->assertTrue(BigDecimal::of((string) AttemptQuestion::findOrFail($objective)->awarded_points)->isEqualTo('5'));

        $mark = "$paper/review";
        $base = ['base_revision' => 0, 'reason' => 'Checked against solutions'];
        $this->as($this->marker)->postJson($mark, $base + ['awards' => [$essay => 2]])->assertUnprocessable()->assertJsonValidationErrors('awards');
        $this->postJson($mark, $base + ['awards' => [$essay => 2, $lab => 6]])->assertUnprocessable()->assertJsonValidationErrors("awards.$lab");
        $this->postJson($mark, $base + ['awards' => [$essay => 2, $lab => 4, $objective => 0]])->assertUnprocessable()->assertJsonValidationErrors('awards');
        $this->assertNull(AttemptQuestion::findOrFail($essay)->awarded_points);
        $this->assertDatabaseCount('assessment_scores', 0);
        $this->post($mark, $base + ['awards' => [$essay => '2.5', $lab => '4']])->assertSessionHasNoErrors();
        $this->assertTrue(BigDecimal::of((string) AssessmentScore::where('revision', 1)->sole()->points)->isEqualTo('11.5'));
        $this->post($mark, $base + ['awards' => [$essay => '1']])->assertConflict();
        $this->assertNull(AssessmentScore::where('revision', 1)->sole()->released_at);
        $this->as($this->marker)->post($mark, [
            'base_revision' => 1, 'reason' => 'Corrected essay award', 'awards' => [$essay => 3], 'release' => 1,
        ])->assertSessionHasNoErrors();
        $this->get($mark)->assertInertia(fn (Page $p) => $p->where('revision', 2)->has('history', 2)
            ->where('history.0.awards.1.points', '3')->where('history.1.awards.1.points', '2.5'));
        $this->assertTrue(BigDecimal::of((string) AssessmentScore::where('revision', 2)->sole()->points)->isEqualTo('12'));
        $this->assertNotNull(AssessmentScore::where('revision', 2)->sole()->released_at);
    }

    /** The three banks of the paper, each holding the one question it carries. */
    private function authorTheBankedQuestions(): void
    {
        foreach (self::BANKS as $topic => $question) {
            $this->as($this->marker)->post('/lecturer/cbt/questions', [
                'course' => $this->offering->curriculumCourse->course_id,
                'topic' => $topic,
            ] + $question)->assertSessionHasNoErrors();
        }
    }

    private function bankId(string $topic): string
    {
        return (string) QuestionBank::where('topic', $topic)->sole()->id;
    }

    private function questionId(string $topic): string
    {
        return (string) Question::whereHas('bank', fn ($bank) => $bank->where('topic', $topic))->sole()->id;
    }

    /** What the composed blueprint pays each slot, in paper order. */
    private function slotMarks(Examination $exam): array
    {
        return ExamSlot::where('exam_id', $exam->id)->orderBy('position')->pluck('points')->map(fn ($points): int => (int) $points)->all();
    }
}
