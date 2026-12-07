<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\AttemptQuestion;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\ExamSlot;
use App\Models\QuestionBank;
use Brick\Math\BigDecimal;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCbtDesk;

/**
 * A paper whose questions are not worth whole marks. Nobody types a slot weight any more: the bank draw
 * shares the item maximum out in hundredths, and those fractions survive objective scoring, the wait for a
 * subjective script and the marker's review.
 */
final class FractionalMatchingScoreTest extends AssessmentCase
{
    use BuildsCbtDesk;

    /** @return array<string, array{0: int, 1: string, 2: string}> */
    public static function awards(): array
    {
        return [
            'both pairs correct' => [2, '1.25', '2.5'],
            'one pair correct' => [1, '0.625', '1.875'],
        ];
    }

    #[DataProvider('awards')]
    public function test_fractional_slot_maximum_survives_scoring_and_manual_review(int $pairs, string $credit, string $total): void
    {
        $item = $this->quarterPointItem();
        $numerals = $this->fileIntoBank('Numerals', [
            'kind' => 'matching',
            'prompt' => 'Match the numerals',
            'matching' => [['left' => 'One', 'right' => 'I'], ['left' => 'Two', 'right' => 'II']],
        ]);
        $notation = $this->fileIntoBank('Notation', [
            'kind' => 'essay',
            'prompt' => 'Explain the notation',
            'guide' => 'One mark for the symbol and one for the value.',
        ]);

        $this->as($this->marker)->post('/lecturer/cbt/examinations', [
            'item' => $item->id,
            'title' => $item->title,
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'duration_seconds' => 600,
            'shuffle_choices' => false,
            'shuffle_questions' => false,
            'banks' => [$numerals, $notation],
        ])->assertSessionHasNoErrors();

        $exam = Examination::sole();
        $drawn = ExamSlot::where('exam_id', $exam->id)->orderBy('position')->get();
        $this->assertSame([$numerals, $notation], $drawn->pluck('draw_from_bank_id')->all());
        foreach ($drawn as $slot) {
            $this->assertTrue(BigDecimal::of((string) $slot->points)->isEqualTo('1.25'));
        }

        $this->as($this->member->student->user)->post("/examinations/$exam->id/start")->assertRedirect();
        $paper = '/attempts/'.ExaminationAttempt::sole()->id;
        [$matching, $essay] = AttemptQuestion::with('version')->orderBy('position')->get()->all();

        $answers = array_slice($matching->version->marking_key['matching']['pairs'], 0, $pairs, true);
        $this->putJson("$paper/answers/$matching->id", ['revision' => 0, 'answer' => $answers])->assertOk();
        $this->post("$paper/finish")->assertRedirect();
        $this->assertTrue(BigDecimal::of((string) $matching->refresh()->awarded_points)->isEqualTo($credit));
        $this->assertSame(0, AssessmentScore::count());

        $this->as($this->marker)->post("$paper/review", [
            'base_revision' => 0,
            'awards' => [$essay->id => '1.25'],
            'reason' => 'Checked the explanation',
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, (int) AssessmentScore::sole()->revision);
        $this->assertTrue(BigDecimal::of((string) AssessmentScore::sole()->points)->isEqualTo($total));
    }

    /** The examination item the draw has to pay out in quarters: a maximum of 2.5 over two slots. */
    private function quarterPointItem(): AssessmentItem
    {
        $this->makeBook([['title' => 'exam', 'kind' => 'exam', 'maximum' => '2.5']]);
        $this->as($this->marker);

        return AssessmentItem::sole();
    }

    /**
     * File one question in a bank of its own. A bank that holds a single question makes the draw give the
     * paper exactly one slot for it, which is how a fraction of the item maximum reaches a question.
     *
     * @param  array<string, mixed>  $question
     */
    private function fileIntoBank(string $topic, array $question): string
    {
        $this->as($this->marker)->post('/lecturer/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => $topic,
        ] + $question)->assertSessionHasNoErrors();

        return (string) QuestionBank::where('topic', $topic)->sole()->id;
    }
}
