<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\RoundingRule;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Grade;
use App\Models\GradeInput;
use App\Services\Assessment\DeskPoints;
use Brick\Math\BigDecimal;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ReadsFrozenGrade;

/**
 * Which way a borderline figure rounds is institutional policy, so a tie follows the rule the book carries rather
 * than the engine's default. Every row sits at the second decimal place of a percentage, where a rule can be seen
 * choosing, and is hand-worked from GradeCalculation: points over maximum times weight, pooled, rounded once.
 */
final class GradingPolicyRoundingMatrixTest extends ScoredAssignmentCase
{
    use ReadsFrozenGrade;

    /** Rule, ledger kind, its maximum, the recorded mark, the percent the rule owes, and the band.
     * @return array<string, array{0: RoundingRule, 1: string, 2: string, 3: string, 4: string, 5: string}> */
    public static function roundingTies(): array
    {
        return [
            'manual tie at the A line, rounded up' => [RoundingRule::HalfUp, 'manual', '10', '6.9995', '70.00', 'A'],
            'manual tie at the A line, truncated' => [RoundingRule::Floor, 'manual', '10', '6.9995', '69.99', 'B'],
            'manual tie at the D line, rounded up' => [RoundingRule::HalfUp, 'manual', '10', '4.4995', '45.00', 'D'],
            'manual tie at the D line, bankered' => [RoundingRule::HalfEven, 'manual', '10', '4.4995', '45.00', 'D'],
            'manual tie at the D line, truncated' => [RoundingRule::Floor, 'manual', '10', '4.4995', '44.99', 'E'],
            'manual tie on an even digit, rounded up' => [RoundingRule::HalfUp, 'manual', '10', '7.2345', '72.35', 'A'],
            'manual tie on an even digit, bankered down' => [RoundingRule::HalfEven, 'manual', '10', '7.2345', '72.34', 'A'],
            'manual tie on an even digit, truncated' => [RoundingRule::Floor, 'manual', '10', '7.2345', '72.34', 'A'],
            'attendance tie, rounded up' => [RoundingRule::HalfUp, 'attendance', '8', '4.75', '59.38', 'C'],
            'attendance tie, truncated' => [RoundingRule::Floor, 'attendance', '8', '4.75', '59.37', 'C'],
            'continuous tie past the A line, rounded up' => [RoundingRule::HalfUp, 'continuous', '60', '42.003', '70.01', 'A'],
            'continuous tie past the A line, bankered' => [RoundingRule::HalfEven, 'continuous', '60', '42.003', '70.00', 'A'],
            'continuous tie past the A line, truncated' => [RoundingRule::Floor, 'continuous', '60', '42.003', '70.00', 'A'],
        ];
    }

    /** The same 59.375 tie from a rubric: the sum the levels lend is what the policy rounds.
     * @return array<string, array{0: RoundingRule, 1: string}> */
    public static function rubricTies(): array
    {
        return [
            'rubric sum, rounded up' => [RoundingRule::HalfUp, '59.38'],
            'rubric sum, truncated' => [RoundingRule::Floor, '59.37'],
        ];
    }

    /** 63.333 repeating is no tie at all: every rule must land on 63.33, which holds only while no component
     * is rounded on its own. @return array<string, array{0: RoundingRule}> */
    public static function pooledTies(): array
    {
        return [
            'pooled under half up' => [RoundingRule::HalfUp],
            'pooled under bankers' => [RoundingRule::HalfEven],
            'pooled under truncation' => [RoundingRule::Floor],
        ];
    }

    /** @return array<string, array{0: RoundingRule, 1: list<string>, 2: string}> */
    public static function refusals(): array
    {
        return [
            'no rounding policy' => [RoundingRule::None, ['100'], 'A rounding policy is required for weighted results.'],
            'weights short of 100' => [RoundingRule::HalfUp, ['60', '30'], 'Weights must total 100%.'],
        ];
    }

    #[DataProvider('roundingTies')]
    public function test_a_direct_mark_is_rounded_the_way_the_book_carries(
        RoundingRule $rounding,
        string $kind,
        string $maximum,
        string $points,
        string $percent,
        string $band,
    ): void {
        $this->makeBook([['title' => ucfirst($kind).' tie', 'kind' => $kind, 'maximum' => $maximum]], $rounding);
        $item = AssessmentItem::sole();
        $this->as($this->marker)->post("/assessment-items/$item->id/score", [
            'enrolment' => $this->member->id,
            'points' => $points,
            'reason' => 'The row this rounding policy is studied on',
        ])->assertSessionHasNoErrors();

        $score = AssessmentScore::sole();
        $this->assertSame($points, DeskPoints::show((string) $score->points));
        $this->assertFrozenGrade($item, $percent, $band, $maximum, $score->id);
    }

    #[DataProvider('rubricTies')]
    public function test_a_rubric_sum_is_rounded_the_way_the_book_carries(
        RoundingRule $rounding,
        string $percent,
    ): void {
        $desk = $this->scoredAssignment(rounding: $rounding);
        $this->as($this->marker)->post("/submission-versions/{$desk['version']->id}/marks", [
            'reason' => 'Both criteria only partly met',
            'selections' => $this->selections($desk['rubric']),
        ])->assertSessionHasNoErrors();

        $score = AssessmentScore::sole();
        $this->assertSame('4.75', DeskPoints::show((string) $score->points), 'The two levels are not worth 4.75.');
        $this->assertFrozenGrade($desk['item'], $percent, 'C', '8', $score->id);
    }

    #[DataProvider('refusals')]
    public function test_a_book_the_policy_cannot_close_is_refused_at_the_calculation_door(
        RoundingRule $rounding,
        array $weights,
        string $message,
    ): void {
        $this->makeBook(array_map(fn (string $weight, int $position): array => [
            'title' => "Component $position",
            'kind' => 'manual',
            'maximum' => '10',
            'weight' => $weight,
        ], $weights, array_keys($weights)), $rounding);
        $items = AssessmentItem::orderBy('id')->get();
        foreach ($items as $item) {
            $this->as($this->marker)->post("/assessment-items/$item->id/score", [
                'enrolment' => $this->member->id,
                'points' => '8',
                'reason' => 'Every item is marked, so the policy is the only fault left',
            ])->assertSessionHasNoErrors();
        }

        // The reason is read where the boundary always carries it: an HTML error page prints the message only while
        // the application is running in debug, and the desk an institution runs is not.
        $this->postJson("/gradebooks/{$items[0]->gradebook_id}/compute/{$this->member->id}")
            ->assertStatus(422)
            ->assertJson(['message' => $message]);
        $this->assertDatabaseCount('grades', 0);
        $this->assertDatabaseCount('grade_inputs', 0);
    }

    #[DataProvider('pooledTies')]
    public function test_each_component_stays_exact_until_the_policy_rounds_the_pooled_total_once(
        RoundingRule $rounding,
    ): void {
        $this->makeBook([
            ['title' => 'Lab work', 'kind' => 'manual', 'maximum' => '9', 'weight' => '30'],
            ['title' => 'Seminar marks', 'kind' => 'manual', 'maximum' => '3', 'weight' => '70'],
        ], $rounding);
        $items = AssessmentItem::orderBy('id')->get();
        foreach (['5', '2'] as $position => $points) {
            $this->as($this->marker)->post("/assessment-items/{$items[$position]->id}/score", [
                'enrolment' => $this->member->id,
                'points' => $points,
                'reason' => 'Both components carry a mark',
            ])->assertSessionHasNoErrors();
        }
        $this->post("/gradebooks/{$items[0]->gradebook_id}/compute/{$this->member->id}")->assertRedirect();

        $result = Grade::sole();
        $this->assertTrue(
            BigDecimal::of((string) $result->total_percent)->isEqualTo('63.33'),
            '5 of 9 at thirty percent and 2 of 3 at seventy percent pool to 63.333 repeating; rounding each'
                .' component first would have read 63.34, and the ledger instead says '.$result->total_percent.'.',
        );
        $this->assertSame('B', $result->grade);
        $this->assertSame(
            ['30/9', '70/3'],
            GradeInput::get()
                ->map(fn (GradeInput $input): string => DeskPoints::show((string) $input->applied_weight)
                    .'/'.DeskPoints::show((string) $input->maximum_score))
                ->sort()
                ->values()
                ->all(),
            'A component was frozen at a weight or maximum the sheet does not carry.',
        );
    }

    /** @return array{title: string, kind: string, guide: string, maximum: string, criteria: list<array<string, mixed>>} */
    protected function scoredItem(): array
    {
        return [
            'title' => 'Rounding rubric',
            'kind' => 'assignment',
            'guide' => 'Judge each criterion on its own scale.',
            'maximum' => '8',
            'criteria' => [
                ['title' => 'Argument', 'description' => 'State a clear claim.', 'levels' => [
                    ['label' => 'Missing', 'points' => '0', 'description' => 'No claim.'],
                    ['label' => 'Partly', 'points' => '1.75', 'description' => 'A claim without reach.'],
                    ['label' => 'Complete', 'points' => '3', 'description' => 'A claim the reader can follow.'],
                ]],
                ['title' => 'Evidence', 'description' => 'Support the claim.', 'levels' => [
                    ['label' => 'Missing', 'points' => '0', 'description' => 'No evidence.'],
                    ['label' => 'Partly', 'points' => '3', 'description' => 'One source behind it.'],
                    ['label' => 'Complete', 'points' => '5', 'description' => 'Sources that carry the claim.'],
                ]],
            ],
        ];
    }
}
