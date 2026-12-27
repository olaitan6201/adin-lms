<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\RoundingRule;
use App\Models\AcademicSession;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Services\Assessment\ComponentPresets;
use Brick\Math\BigDecimal;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsGradeScales;
use Tests\Support\ReadsFrozenGrade;

/**
 * A result is labelled with the scale the examination officer saved, not with the letters the software shipped
 * with: every line is inclusive, the hundredth below it falls short, and the label follows the set a learner
 * was admitted into. Each book is graded against a single manual component worth one hundred marks, so the
 * recorded figure is the percentage and the only thing under study is the boundary.
 */
final class GradingPolicyBoundaryMatrixTest extends AssessmentCase
{
    use BuildsGradeScales;
    use ReadsFrozenGrade;

    /** A classification scale whose lines sit away from the preset's, so a label cannot come from the preset.
     * @return list<array{minimum: string, grade: string, points: string}> */
    private const CLASSIFICATION = [
        ['minimum' => '80', 'grade' => 'First', 'points' => '4'],
        ['minimum' => '65', 'grade' => 'Upper Second', 'points' => '3'],
        ['minimum' => '55', 'grade' => 'Second', 'points' => '2'],
        ['minimum' => '45', 'grade' => 'Third', 'points' => '1'],
        ['minimum' => '0', 'grade' => 'Fail', 'points' => '0'],
    ];

    /** The institutional A–F scale activation pinned in setUp, at each line and just below it.
     * @return array<string, array{0: string, 1: string}> */
    public static function presetLines(): array
    {
        return [
            'A holds the line' => ['70.00', 'A'],
            'A misses by a hundredth' => ['69.99', 'B'],
            'B holds the line' => ['60.00', 'B'],
            'B misses by a hundredth' => ['59.99', 'C'],
            'C holds the line' => ['50.00', 'C'],
            'C misses by a hundredth' => ['49.99', 'D'],
            'D holds the line' => ['45.00', 'D'],
            'D misses by a hundredth' => ['44.99', 'E'],
            'E holds the line' => ['40.00', 'E'],
            'E misses by a hundredth' => ['39.99', 'F'],
            'full marks' => ['100.00', 'A'],
            'nothing recorded still passes the floor' => ['0.00', 'F'],
        ];
    }

    /** The same walk against the classification scale saved at the office door.
     * @return array<string, array{0: string, 1: string}> */
    public static function classificationLines(): array
    {
        return [
            'First holds the line' => ['80.00', 'First'],
            'First misses by a hundredth' => ['79.99', 'Upper Second'],
            'seventy is no longer the top band' => ['70.00', 'Upper Second'],
            'the preset floor is now a pass line' => ['40.00', 'Fail'],
            'Upper Second holds the line' => ['65.00', 'Upper Second'],
            'Upper Second misses by a hundredth' => ['64.99', 'Second'],
            'Second holds the line' => ['55.00', 'Second'],
            'Second misses by a hundredth' => ['54.99', 'Third'],
            'Third holds the line' => ['45.00', 'Third'],
            'Third misses by a hundredth' => ['44.99', 'Fail'],
            'full marks' => ['100.00', 'First'],
            'nothing recorded still passes the floor' => ['0.00', 'Fail'],
        ];
    }

    #[DataProvider('presetLines')]
    public function test_the_pinned_scale_labels_every_line_it_was_saved_with(string $points, string $band): void
    {
        $this->makeBook([['title' => 'Boundary walk', 'kind' => 'manual', 'maximum' => '100']]);
        $this->markAndLabel($points, $band);
    }

    #[DataProvider('classificationLines')]
    public function test_a_scale_saved_at_the_office_door_is_the_one_the_result_carries(
        string $points,
        string $band,
    ): void {
        $this->saveScale($this->session->id, self::CLASSIFICATION);
        $this->makeBook([['title' => 'Boundary walk', 'kind' => 'manual', 'maximum' => '100']]);

        $policy = Gradebook::sole()->policy;
        $this->assertSame([$this->set->id => 2], $policy->scale_versions);
        $this->assertSame(
            ['First' => '80', 'Upper Second' => '65', 'Second' => '55', 'Third' => '45', 'Fail' => '0'],
            $this->storedBands($policy->id),
        );
        $this->markAndLabel($points, $band);
    }

    public function test_one_percentage_becomes_the_label_of_the_set_the_learner_was_admitted_into(): void
    {
        $this->saveScale($this->session->id, self::CLASSIFICATION);
        $repeater = $this->admissionSet('2025', '2025 repeaters');
        $repeatSession = AcademicSession::factory()->create(['label' => '2025 repeaters']);
        $this->saveScale($repeatSession->id, ComponentPresets::boundaries());
        $other = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $this->placeInSet($other, $repeater, $this->officer, 1, null, $repeatSession);

        $this->makeBook([['title' => 'Shared line', 'kind' => 'manual', 'maximum' => '100']]);
        $item = AssessmentItem::sole();
        $book = Gradebook::sole()->id;
        $grades = [];
        foreach ([$this->member, $other] as $learner) {
            $this->as($this->marker)->post("/assessment-items/$item->id/score", [
                'enrolment' => $learner->id,
                'points' => '70.00',
                'reason' => 'Both learners were awarded the same mark',
            ])->assertSessionHasNoErrors();
            $this->post("/gradebooks/$book/compute/{$learner->id}")->assertRedirect();
            $grades[$learner->id] = Grade::where('enrolment_id', $learner->id)->sole();
        }

        foreach ($grades as $enrolmentId => $grade) {
            $this->assertTrue(
                BigDecimal::of((string) $grade->total_percent)->isEqualTo('70.00'),
                "Enrolment $enrolmentId did not pool to seventy percent.",
            );
        }
        $this->assertSame('Upper Second', $grades[$this->member->id]->grade);
        $this->assertSame('A', $grades[$other->id]->grade, 'Both sets were graded on one scale.');
    }

    public function test_a_learner_the_pinned_sets_cannot_place_is_left_without_a_label(): void
    {
        $this->makeBook([['title' => 'Boundary walk', 'kind' => 'manual', 'maximum' => '100']]);
        $item = AssessmentItem::sole();
        $this->as($this->marker)->post("/assessment-items/$item->id/score", [
            'enrolment' => $this->member->id,
            'points' => '70.00',
            'reason' => 'Marked while the placement still matched the pinned set',
        ])->assertSessionHasNoErrors();

        $transfer = $this->admissionSet('2024', '2024 readmission');
        $this->placeInSet($this->member, $transfer, $this->officer, 2, null, AcademicSession::factory()->create(['label' => '2024 readmission']));

        // The reason is read where the boundary always carries it: an HTML error page prints the message only while
        // the application is running in debug, and the desk an institution runs is not.
        $this->postJson('/gradebooks/'.Gradebook::sole()->id."/compute/{$this->member->id}")
            ->assertStatus(422)
            ->assertJson(['message' => 'No matching grade boundary.']);
        $this->assertDatabaseCount('grades', 0);
    }

    public function test_a_policy_written_without_set_groups_labels_from_its_own_single_scale(): void
    {
        $this->saveScale($this->session->id, self::CLASSIFICATION);
        $this->makeBook(
            [['title' => 'Legacy walk', 'kind' => 'manual', 'maximum' => '100']],
            RoundingRule::HalfUp,
            ['boundaries' => ComponentPresets::boundaries(), 'grade_scale_version' => 1],
        );

        $this->assertNull(Gradebook::sole()->policy->scale_versions);
        $this->markAndLabel('70.00', 'A');
    }

    /** Records one mark on the book's only component and reads the label the boundary rows gave it. */
    private function markAndLabel(string $points, string $band): void
    {
        $item = AssessmentItem::sole();
        $this->as($this->marker)->post("/assessment-items/$item->id/score", [
            'enrolment' => $this->member->id,
            'points' => $points,
            'reason' => 'The figure this boundary line is studied on',
        ])->assertSessionHasNoErrors();

        $score = AssessmentScore::sole();
        $this->assertTrue(BigDecimal::of((string) $score->points)->isEqualTo($points), "The desk did not hold $points on the ledger.");
        $this->assertFrozenGrade($item, $points, $band, '100', $score->id);
    }
}
