<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentCriterionFeedback;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\SubmissionVersion;
use App\Services\Assessment\DeskPoints;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AuthorsPromptKinds;
use Tests\Support\ReadsFrozenGrade;
use Tests\Support\SitsPalettePaper;

/**
 * Every source a course accepts a mark from, walked through the grading policy the book carries.
 *
 * Each source enters through the door that owns it — the ledger kinds directly, an assignment through its
 * submission's marking desk, an examination through the marking desk after a paper has been sat — and the
 * figure it leaves must reach the frozen result unchanged. Expected numbers are written out per row rather
 * than recomputed inside the test, so a change in the engine has to argue with a figure a person worked out
 * by hand: points / maximum × weight, at two decimal places of a percentage.
 */
final class GradingPolicyScoreSourcesTest extends ScoredAssignmentCase
{
    use AuthorsPromptKinds;
    use ReadsFrozenGrade;
    use SitsPalettePaper;

    /**
     * The item kind, its maximum, the mark the desk records, the percent that mark owes, and the band.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>
     */
    public static function directSources(): array
    {
        return [
            'manual mark' => ['manual', '10', '7.125', '71.25', 'A'],
            'attendance' => ['attendance', '8', '4.75', '59.38', 'C'],
            'continuous assessment' => ['continuous', '60', '26.9994', '45.00', 'D'],
        ];
    }

    /**
     * Which level of each criterion the marker selects: 1.25 + 2.5, then the whole rubric at 3.75 + 6.25.
     *
     * @return array<string, array{0: int, 1: int, 2: string, 3: string, 4: string}>
     */
    public static function rubricSelections(): array
    {
        return [
            'both criteria only partly met' => [1, 1, '3.75', '37.50', 'F'],
            'the whole rubric awarded' => [2, 2, '10', '100.00', 'A'],
        ];
    }

    #[DataProvider('directSources')]
    public function test_a_directly_recorded_mark_is_held_exactly_and_frozen_into_the_result(
        string $kind,
        string $maximum,
        string $points,
        string $percent,
        string $band,
    ): void {
        $this->makeBook([['title' => ucfirst($kind).' component', 'kind' => $kind, 'maximum' => $maximum]]);
        $item = AssessmentItem::sole();
        $this->as($this->marker)->post("/assessment-items/$item->id/score", [
            'enrolment' => $this->member->id,
            'points' => $points,
            'reason' => 'Recorded at the desk that owns the row',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $score = AssessmentScore::sole();
        $this->assertSame(
            $points,
            DeskPoints::show((string) $score->points),
            "The ledger re-wrote the $kind mark of $points.",
        );
        $this->assertFrozenGrade($item, $percent, $band, $maximum, $score->id);
    }

    public function test_a_rubric_that_only_guides_keeps_the_points_the_marker_judged(): void
    {
        $this->makeBook([['title' => 'Guide essay', 'kind' => 'assignment', 'maximum' => '25']]);
        $item = AssessmentItem::sole();
        $this->as($this->marker)->post("/assessment-items/$item->id/assignment", [
            'instructions' => 'Explain the evidence for your argument.',
            'opens_at' => now()->subHour(),
            'due_at' => now()->addHour(),
            'closes_at' => now()->addDay(),
            'formats' => ['txt'],
            'max_bytes' => 1000,
            'rubric' => 'Judgement, evidence, and how far the argument reaches.',
        ])->assertSessionHasNoErrors();
        $this->as($this->member->student->user)->post('/assignments/'.Assignment::sole()->id, [
            'body' => 'My argument and the sources behind it.',
        ])->assertSessionHasNoErrors();
        $version = SubmissionVersion::sole();

        $this->as($this->marker)->post("/submission-versions/$version->id/marks", [
            'reason' => 'Judged against the guide the author wrote',
            'points' => '17.5',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $score = AssessmentScore::sole();
        $this->assertSame('17.5', DeskPoints::show((string) $score->points));
        $this->assertSame($version->id, $score->submission_version_id);
        $this->assertSame([], $item->fresh()->rubric['criteria'] ?? [], 'The desk turned the guide into levels.');
        $this->assertDatabaseCount('assessment_criterion_feedback', 0);
        $this->post("/submission-versions/$version->id/marks", [
            'reason' => 'Levels chosen on a sheet that has none',
            'selections' => [['criterion' => (string) Str::uuid(), 'level' => (string) Str::uuid()]],
        ])->assertSessionHasErrors('selections');
        $this->assertSame(1, AssessmentScore::count(), 'A refused marking wrote a second revision.');
        $this->assertFrozenGrade($item, '70.00', 'A', '25', $score->id);
    }

    #[DataProvider('rubricSelections')]
    public function test_a_scored_rubric_lends_the_book_the_sum_of_the_levels_a_marker_selects(
        int $argument,
        int $evidence,
        string $points,
        string $percent,
        string $band,
    ): void {
        $desk = $this->scoredAssignment();
        $this->as($this->marker)->post("/submission-versions/{$desk['version']->id}/marks", [
            'reason' => 'Scored against the rubric',
            'selections' => $this->selections($desk['rubric'], $argument, $evidence),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $score = AssessmentScore::sole();
        $this->assertSame($points, DeskPoints::show((string) $score->points));
        $this->assertSame(
            [
                $desk['rubric']['criteria'][0]['levels'][$argument]['points'],
                $desk['rubric']['criteria'][1]['levels'][$evidence]['points'],
            ],
            AssessmentCriterionFeedback::orderBy('position')->get()
                ->map(fn (AssessmentCriterionFeedback $row): string => DeskPoints::show((string) $row->points))
                ->all(),
            'The rubric was scored on levels the book does not remember.',
        );
        $this->assertFrozenGrade($desk['item'], $percent, $band, '10', $score->id);
    }

    public function test_a_final_exam_enters_the_book_at_the_figure_the_marking_desk_closed_with(): void
    {
        $this->authorThePalette();
        $item = $this->paletteItem();
        $exam = $this->schedulePalette($item);
        $attempt = $this->seatAt($this->member, $exam);
        $this->answerThePaper($attempt);
        $this->as($this->marker)->post("/attempts/$attempt->id/review", $this->marking([
            'awards' => $this->handMarkedAwards($attempt),
        ]))->assertSessionHasNoErrors();

        $score = AssessmentScore::sole();
        $this->assertSame(
            '28',
            DeskPoints::show((string) $score->points),
            'Four auto-scored fives and four hand-marked twos do not add to twenty-eight.',
        );
        $this->assertSame($attempt->id, $score->attempt_id);
        $this->assertFrozenGrade($item, '70.00', 'A', '40', $score->id);
    }

    /** @return array{title: string, kind: string, guide: string, maximum: string, criteria: list<array<string, mixed>>} */
    protected function scoredItem(): array
    {
        return [
            'title' => 'Rubric essay',
            'kind' => 'assignment',
            'guide' => 'Mark the claim and the sources behind it.',
            'maximum' => '10',
            'criteria' => [
                ['title' => 'Argument', 'description' => 'State a clear claim.', 'levels' => [
                    ['label' => 'Missing', 'points' => '0', 'description' => 'No claim.'],
                    ['label' => 'Partly', 'points' => '1.25', 'description' => 'A claim without reach.'],
                    ['label' => 'Complete', 'points' => '3.75', 'description' => 'A claim the reader can follow.'],
                ]],
                ['title' => 'Evidence', 'description' => 'Support the claim.', 'levels' => [
                    ['label' => 'Missing', 'points' => '0', 'description' => 'No evidence.'],
                    ['label' => 'Partly', 'points' => '2.5', 'description' => 'One source behind it.'],
                    ['label' => 'Complete', 'points' => '6.25', 'description' => 'Sources that carry the claim.'],
                ]],
            ],
        ];
    }
}
