<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentItem;
use App\Models\AttemptQuestion;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\File;
use App\Models\Question;
use App\Services\Assessment\PrivateFigures;
use Brick\Math\BigDecimal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The script a marker reads before awarding: one row per question in the order the paper set them, each
 * answer written back in the author's own words, the picture behind a signed URL, and the door shut on
 * everyone else and on a script that has not been handed in yet.
 */
final class MarkPaperScreenTest extends AssessmentCase
{
    public function test_the_script_shows_each_answer_in_the_authors_words(): void
    {
        ['attempt' => $attempt, 'rows' => $rows] = $this->satPaper(handIn: true);
        [$gaps, $pairs, $essay] = $rows;
        $this->as($this->marker);

        $screen = $this->get("/attempts/$attempt->id/review")
            ->assertOk()
            ->assertInertia(fn (Page $p) => $p->component('Assessments/MarkPaper')
                ->where('attempt', $attempt->id)
                ->has('questions', 3)
                ->where('revision', 0)
                ->where('history', []))
            ->inertiaProps('questions');

        $this->assertSame([$gaps->id, $pairs->id, $essay->id], array_column($screen, 'id'));
        $this->assertSame([true, true, false], array_column($screen, 'objective'));
        foreach ($screen as $row) {
            $this->assertTrue(BigDecimal::of((string) $row['possible'])->isEqualTo('5'));
        }

        $this->assertStringContainsString('signature=', $screen[0]['prompt']);
        $this->assertStringContainsString('![Chart](', $screen[0]['prompt']);
        $this->assertSame("{{a}} → four\n{{b}} → 7", $screen[0]['answer']);
        $this->assertSame('One mark each.', $screen[0]['marking_guide']);
        $this->assertSame(['four', 'seven'], $screen[0]['marking_keywords']);

        // The pairs are read back as the words the author filed, never the opaque ids the sitting saved
        // against, and a jsonb column returns an object's keys in its own order.
        $left = $pairs->version->marking_key['matching']['left'];
        $this->assertStringNotContainsString($left[0]['id'], $screen[1]['answer']);
        $this->assertEqualsCanonicalizing(
            ['Paris → France', 'Berlin → Germany', 'Rome → Italy'],
            explode("\n", $screen[1]['answer']),
        );
        $this->assertSame('', $screen[1]['marking_guide']);
        $this->assertSame([], $screen[1]['marking_keywords']);

        $this->assertSame('', $screen[2]['answer']);
        $this->assertSame('Two marks for the trend.', $screen[2]['marking_guide']);
        $this->assertSame(['trend', 'source'], $screen[2]['marking_keywords']);
        $this->assertNull($screen[2]['awarded']);
        foreach ([$screen[0], $screen[1]] as $row) {
            $this->assertTrue(BigDecimal::of((string) $row['awarded'])->isEqualTo('5'));
        }
    }

    public function test_the_script_stays_closed_until_the_paper_is_in_and_on_readers_who_do_not_mark(): void
    {
        $attempt = $this->satPaper(handIn: false)['attempt'];
        $review = "/attempts/$attempt->id/review";
        $this->assertNull($attempt->submitted_at);

        $this->as($this->marker)->get($review)->assertConflict();
        $this->as($this->member->student->user)->get($review)->assertForbidden();
        $this->as($this->officer)->get($review)->assertForbidden();

        $this->as($this->member->student->user)->post("/attempts/$attempt->id/finish")->assertRedirect();
        $this->as($this->marker)->get($review)->assertOk();
    }

    /**
     * A three-question paper — two gaps, three pairs, one essay — and the enrolled candidate sitting it.
     * The hand-in is optional so the same paper can be read before it is submitted.
     *
     * @return array{attempt: ExaminationAttempt, rows: array<int, AttemptQuestion>}
     */
    private function satPaper(bool $handIn): array
    {
        Storage::fake('academic');
        $chart = $this->uploadFigure();
        $this->makeBook([['title' => 'exam', 'kind' => 'exam', 'maximum' => '15']]);
        $filed = [
            $this->file('Fillers', [
                'kind' => 'gap_fill',
                'prompt' => 'Read ![Chart]('.app(PrivateFigures::class)->path($chart).') then fill {{a}} and {{b}}',
                'gaps' => [['four'], ['seven', '7']],
                'guide' => 'One mark each.',
                'keywords' => ['four', 'seven'],
            ]),
            $this->file('Pairs', [
                'kind' => 'matching',
                'prompt' => 'Match each capital',
                'matching' => [
                    ['left' => 'Paris', 'right' => 'France'],
                    ['left' => 'Berlin', 'right' => 'Germany'],
                    ['left' => 'Rome', 'right' => 'Italy'],
                ],
            ]),
            $this->file('Prose', [
                'kind' => 'essay',
                'prompt' => 'Explain the chart',
                'guide' => 'Two marks for the trend.',
                'keywords' => ['trend', 'source'],
            ]),
        ];

        $item = AssessmentItem::sole();
        $this->as($this->marker)->post('/lecturer/cbt/examinations', [
            'item' => $item->id,
            'title' => $item->title,
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'duration_seconds' => 600,
            'shuffle_choices' => false,
            'shuffle_questions' => false,
            'banks' => array_map(fn (Question $q): string => (string) $q->bank_id, $filed),
            'obtainable' => '15',
            'paper' => array_map(fn (Question $q): array => ['question' => $q->id, 'points' => '5'], $filed),
        ])->assertSessionHasNoErrors();
        $exam = Examination::sole();

        $this->as($this->member->student->user)->post("/examinations/$exam->id/start")->assertRedirect();
        $attempt = ExaminationAttempt::sole();
        $rows = AttemptQuestion::with('version')->where('attempt_id', $attempt->id)
            ->orderBy('position')->get()->all();
        if ($handIn) {
            $this->answerTheGapFill($attempt, $rows[0]);
            $this->answerThePairs($attempt, $rows[1]);
            $this->post("/attempts/$attempt->id/finish")->assertRedirect();
        }

        return ['attempt' => $attempt, 'rows' => $rows];
    }

    private function answerTheGapFill(ExaminationAttempt $attempt, AttemptQuestion $question): void
    {
        $this->putJson("/attempts/$attempt->id/answers/$question->id", [
            'revision' => 0,
            'answer' => ['a' => 'four', 'b' => '7'],
        ])->assertOk();
    }

    /** Every item matched to its own answer, which is the whole credit the question carries. */
    private function answerThePairs(ExaminationAttempt $attempt, AttemptQuestion $question): void
    {
        $matching = $question->version->marking_key['matching'];
        $answer = [];
        foreach ($matching['left'] as $item) {
            $answer[$item['id']] = $matching['pairs'][$item['id']];
        }

        $this->putJson("/attempts/$attempt->id/answers/$question->id", [
            'revision' => 0,
            'answer' => $answer,
        ])->assertOk();
    }

    private function file(string $topic, array $question): Question
    {
        $this->as($this->marker)->post('/lecturer/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => $topic,
        ] + $question)->assertSessionHasNoErrors();

        return Question::whereHas('bank', fn ($bank) => $bank->where('topic', $topic))->sole();
    }

    private function uploadFigure(): File
    {
        $this->as($this->marker)->postJson('/lecturer/cbt/figures', [
            'figure' => UploadedFile::fake()->image('growth chart.png'),
        ])->assertOk();

        return File::sole();
    }
}
