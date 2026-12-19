<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentComponent;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\GradeInput;
use App\Services\Assessment\DeskPoints;
use Brick\Math\BigDecimal;
use Tests\Support\BuildsComponentSetup;
use Tests\Support\BuildsGradebookRecords;

/**
 * How one enabled percentage becomes the weights the gradebook carries. A component's members are the
 * records the course owns, so the split happens when those records arrive, the policy snapshot moves with
 * them, and a component with no record yet holds its percentage in reserve instead of vanishing from the
 * sheet. Nothing here is created by naming a row in the grading policy, and a percentage outside the
 * institutional range never reaches the gradebook.
 */
class GradebookComponentWeightsTest extends AssessmentCase
{
    use BuildsComponentSetup;
    use BuildsGradebookRecords;

    public function test_the_assignments_component_splits_its_percentage_across_the_assignments_set_afterwards(): void
    {
        $this->as($this->marker)->post($this->desk, $this->fullSetup())->assertSessionHasNoErrors();

        $this->setAssignment('Essay', '20');
        $this->setAssignment('Lab report', '20');

        $shares = AssessmentItem::where('kind', 'assignment')->orderBy('id')->get()
            ->map(fn (AssessmentItem $item): string => DeskPoints::show((string) $item->weight_percent))
            ->all();
        $this->assertSame(['10', '10'], $shares);
        $this->assertSame(
            ['10', '10'],
            $this->snapshotShares(['Essay', 'Lab report']),
        );
        $this->assertSame('100', $this->snapshotTotal());

        $this->setAssignment('Presentation', '40');
        $this->assertSame(
            ['5', '5', '10'],
            AssessmentItem::where('kind', 'assignment')->orderBy('id')->get()
                ->map(fn (AssessmentItem $item): string => DeskPoints::show((string) $item->weight_percent))
                ->all(),
        );
        $this->assertSame(['5', '5', '10'], $this->snapshotShares(['Essay', 'Lab report', 'Presentation']));
        $this->assertSame('100', $this->snapshotTotal());
    }

    /**
     * A course keeps setting assignments after a script has been marked. The recorded points belong to the
     * submission and stay where they are; the component's percentage follows the records the course has,
     * and the result the learner sees is the one the gradebook makes up when it is calculated.
     */
    public function test_an_assignment_joins_a_component_that_already_holds_a_mark(): void
    {
        $this->as($this->marker)->post($this->desk, $this->fullSetup())->assertSessionHasNoErrors();
        $this->setAssignment('Essay', '20');
        $essay = AssessmentItem::where('title', 'Essay')->sole();
        $this->gradebookMark($essay, $this->member, '18', $this->marker, 'Marked from the submission');

        $this->setAssignment('Lab report', '20');

        $this->assertSame(
            ['10', '10'],
            AssessmentItem::where('kind', 'assignment')->orderBy('id')->get()
                ->map(fn (AssessmentItem $item): string => DeskPoints::show((string) $item->weight_percent))
                ->all(),
        );
        $this->assertSame(['10', '10'], $this->snapshotShares(['Essay', 'Lab report']));
        $this->assertSame('100', $this->snapshotTotal());
        $this->assertSame('18', DeskPoints::show((string) AssessmentScore::where('item_id', $essay->id)->sole()->points));
    }

    /**
     * How a component holding several records turns them into a result: its records pool, so the component
     * gives (total obtained / total obtainable) x its own percentage, and the stated figure carries two
     * decimal places. The maxima-proportional shares on the records are that pooled figure divided up, which
     * is why a record never gets a percentage of its own to be marked against.
     */
    public function test_a_component_pools_its_records_before_it_applies_its_percentage(): void
    {
        $this->as($this->marker)->post($this->desk, [
            'components' => [
                ['key' => 'assignment', 'weight' => '20'],
                ['key' => 'exam', 'weight' => '80'],
            ],
        ])->assertSessionHasNoErrors();

        $book = Gradebook::firstOrFail();
        $this->setAssignment('Essay', '20');
        $this->setAssignment('Lab report', '20');
        $this->setAssignment('Project', '40');

        $marks = ['Final' => '60', 'Essay' => '15', 'Lab report' => '16', 'Project' => '30'];
        foreach (AssessmentItem::orderBy('id')->get() as $item) {
            $this->gradebookMark($item, $this->member, $marks[$item->title], $this->marker, 'Marked from the submission');
        }

        $this->as($this->marker)->post("/gradebooks/{$book->id}/compute/{$this->member->id}")->assertRedirect();
        $grade = Grade::firstOrFail();

        // Assignments: (15 + 16 + 30) obtained over (20 + 20 + 40) obtainable x the 20% share = 15.25.
        // Examination: 60 over 80 x the 80% share = 60. Together 75.25, which is the figure the grade keeps.
        $this->assertTrue(BigDecimal::of((string) $grade->total_percent)->isEqualTo('75.25'));
        $this->assertSame(
            ['80', '5', '5', '10'],
            GradeInput::where('grade_id', $grade->id)->orderBy('id')->get()
                ->map(fn (GradeInput $input): string => DeskPoints::show((string) $input->applied_weight))->all(),
        );
    }

    public function test_an_enabled_component_holds_its_percentage_until_the_course_sets_a_record(): void
    {
        $this->as($this->marker)->post($this->desk, [
            'components' => [
                ['key' => 'assignment', 'weight' => '20'],
                ['key' => 'exam', 'weight' => '80'],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['Final'], AssessmentItem::pluck('title')->all());
        $this->assertSame('20', DeskPoints::show((string) AssessmentComponent::where('title', 'Assignments and quizzes')->sole()->weight_percent));
        $this->assertSame('100%', $this->lecturerPolicy()['total']);

        $components = $this->lecturerPolicy()['components'];
        $this->assertSame('Assignments and quizzes', $components[0]['title']);
        $this->assertSame('20', $components[0]['weight']);
        $this->assertTrue($components[0]['enabled']);
        $this->assertSame([], $components[0]['members']);
        $this->assertSame([false, false, false, true], array_column(array_slice($components, 1), 'enabled'));
    }

    public function test_five_assignments_under_one_component_total_by_the_lecturers_formula(): void
    {
        $this->as($this->marker)->post($this->desk, [
            'components' => [
                ['key' => 'assignment', 'weight' => '20'],
                ['key' => 'exam', 'weight' => '80'],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $book = Gradebook::firstOrFail();
        foreach (range(1, 5) as $index) {
            $this->setAssignment('Assignment '.$index, '20');
        }

        $points = [
            'Final' => '80',
            'Assignment 1' => '18',
            'Assignment 2' => '15',
            'Assignment 3' => '20',
            'Assignment 4' => '10',
            'Assignment 5' => '12',
        ];
        foreach (AssessmentItem::orderBy('id')->get() as $item) {
            $this->gradebookMark($item, $this->member, $points[$item->title], $this->marker, 'Marked from the submission');
        }

        $this->as($this->marker)->post("/gradebooks/{$book->id}/compute/{$this->member->id}")->assertRedirect();
        $grade = Grade::firstOrFail();
        $this->assertTrue(BigDecimal::of((string) $grade->total_percent)->isEqualTo('95'));
        $this->assertSame('A', $grade->grade);
        $this->assertSame(
            ['80', '4', '4', '4', '4', '4'],
            GradeInput::where('grade_id', $grade->id)->orderBy('id')->get()
                ->map(fn (GradeInput $input): string => DeskPoints::show((string) $input->applied_weight))->all(),
        );
    }

    public function test_no_component_may_carry_more_than_the_institutional_cap(): void
    {
        $this->as($this->marker)->post($this->desk, [
            'components' => [
                ['key' => 'assignment', 'weight' => '60'],
                ['key' => 'exam', 'weight' => '40'],
            ],
        ])->assertSessionHasErrors('components');

        $this->assertSame(0, Gradebook::count());
    }

    public function test_the_final_examination_may_not_carry_less_than_the_institutional_floor(): void
    {
        $this->as($this->marker)->post($this->desk, [
            'components' => [
                ['key' => 'assignment', 'weight' => '20'],
                ['key' => 'attendance', 'weight' => '20'],
                ['key' => 'manual', 'weight' => '20'],
                ['key' => 'continuous', 'weight' => '20'],
                ['key' => 'exam', 'weight' => '20'],
            ],
        ])->assertSessionHasErrors('components');

        $this->assertSame(0, Gradebook::count());
    }
}
