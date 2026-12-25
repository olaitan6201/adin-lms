<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\Grade;
use App\Models\GradeInput;
use App\Models\SubmissionVersion;
use App\Services\Assessment\DeskPoints;
use Brick\Math\BigDecimal;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ImportsGradingPolicyPackage;
use Tests\Support\ReadsFrozenGrade;

/**
 * A grading policy configured as configuration: the rounding rule, the boundary scale and the scored rubric a
 * course package carries have to be the ones that grade the course it is imported into, and a policy the engine
 * cannot read has to be refused before any of it lands. Every expected figure is worked out by hand from
 * GradeCalculation: points over maximum times weight, pooled, then rounded once at two decimal places.
 */
final class GradingPolicyPackageConfigTest extends AssessmentCase
{
    use ImportsGradingPolicyPackage;
    use ReadsFrozenGrade;

    /** Rounding as the package writes it, the mark on the twelve-mark component, the percent and the label.
     * Tutorials carries five of ten at forty percent, so the pooled total is the mark times five plus twenty.
     * A tie at the third decimal separates half_up from the other two; a figure past the tie separates floor.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}> */
    public static function importedPolicies(): array
    {
        return [
            'tie rounded up' => ['half_up', '10.197', '70.99', 'Pass'],
            'tie bankered to the even digit' => ['half_even', '10.197', '70.98', 'Pass'],
            'tie truncated' => ['floor', '10.197', '70.98', 'Pass'],
            'past a tie rounded up' => ['half_up', '10.1974', '70.99', 'Pass'],
            'past a tie bankered' => ['half_even', '10.1974', '70.99', 'Pass'],
            'past a tie truncated' => ['floor', '10.1974', '70.98', 'Pass'],
            'the imported merit line holds' => ['half_up', '10.999', '75.00', 'Merit'],
            'the imported merit line truncates below' => ['floor', '10.999', '74.99', 'Pass'],
        ];
    }

    /** @return array<string, array{0: array<string, mixed>, 1: list<array<string, mixed>>, 2: string}> */
    public static function rejectedPolicies(): array
    {
        return [
            'a rounding rule the engine does not have' => [['rounding' => 'nearest'], self::packageComponents(), 'Invalid or unsupported assessment definition.'],
            'a scale with no boundary at zero' => [['boundaries' => [self::SCALE[0], self::SCALE[1], self::SCALE[2]]], self::packageComponents(), 'Every set scale must include a boundary at 0%.'],
            'a scored rubric on a component nobody submits' => [[], [self::row('manual', 'Essay', '100', '10', self::RUBRIC)], 'Invalid or unsupported assessment definition.'],
        ];
    }

    #[DataProvider('importedPolicies')]
    public function test_the_rounding_rule_a_package_carries_is_the_one_that_grades_the_course(
        string $rounding,
        string $mark,
        string $percent,
        string $band,
    ): void {
        $book = $this->import(['rounding' => $rounding], self::packageComponents());
        $this->assertSame($rounding, $book->policy->rounding_rule->value);
        $marks = [$mark, '5'];
        foreach (AssessmentItem::where('gradebook_id', $book->id)->orderBy('id')->get() as $position => $item) {
            $this->as($this->marker)->post("/assessment-items/$item->id/score", [
                'enrolment' => $this->member->id,
                'points' => $marks[$position],
                'reason' => 'Marked at the desk the component belongs to',
            ])->assertSessionHasNoErrors();
        }

        $this->post("/gradebooks/$book->id/compute/{$this->member->id}")->assertRedirect();
        $result = Grade::sole();
        $this->assertTrue(
            BigDecimal::of((string) $result->total_percent)->isEqualTo($percent),
            "The package rule $rounding should have stored $percent, not {$result->total_percent}.",
        );
        $this->assertSame($band, $result->grade, 'The package scale did not label the result.');
        $this->assertSame(2, GradeInput::count(), 'The frozen result did not keep both components.');
    }

    public function test_a_scored_rubric_a_package_carries_is_the_sheet_the_desk_scores_against(): void
    {
        $book = $this->import([], [self::row('assignment', 'Evidence essay', '100', '10', self::RUBRIC)]);
        $item = AssessmentItem::where('gradebook_id', $book->id)->sole();
        $this->assertSame(
            [['0', '3', '5'], ['0', '2', '5']],
            array_map(
                fn (array $criterion): array => array_column($criterion['levels'], 'points'),
                $item->rubric['criteria'],
            ),
            'The rubric did not arrive with the levels the package carried.',
        );

        $this->as($this->member->student->user)->post('/assignments/'.Assignment::sole()->id, [
            'body' => 'My claim and the sources behind it.',
        ])->assertSessionHasNoErrors();
        $version = SubmissionVersion::sole();
        $criteria = $item->rubric['criteria'];
        $this->as($this->marker)->post("/submission-versions/$version->id/marks", [
            'reason' => 'Both criteria only partly met',
            'selections' => [
                ['criterion' => $criteria[0]['id'], 'level' => $criteria[0]['levels'][1]['id'], 'feedback' => 'A claim.'],
                ['criterion' => $criteria[1]['id'], 'level' => $criteria[1]['levels'][1]['id'], 'feedback' => 'One source.'],
            ],
        ])->assertSessionHasNoErrors();

        $score = AssessmentScore::sole();
        $this->assertSame('5', DeskPoints::show((string) $score->points), 'The desk paid other levels than the arrived rubric carries.');
        $this->assertFrozenGrade($item, '50.00', 'Refer', '10', $score->id);
    }

    #[DataProvider('rejectedPolicies')]
    public function test_a_policy_the_engine_cannot_read_is_refused_before_any_of_it_lands(
        array $policy,
        array $items,
        string $message,
    ): void {
        $target = $this->draftTarget();
        $this->as($this->marker)->postJson("/operations/courses/$target->id/import", [
            'package' => $this->packageFile(array_merge(self::packagePolicy(), $policy), $items),
        ])->assertUnprocessable()->assertJsonPath('errors.package.0', $message);
        $this->assertDatabaseCount('gradebooks', 0);
        $this->assertDatabaseCount('grade_boundaries', 0);
        $this->assertDatabaseCount('assessment_items', 0);
    }
}
