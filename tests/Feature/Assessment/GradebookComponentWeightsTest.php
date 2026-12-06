<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentComponent;
use App\Models\AssessmentItem;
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
 * sheet. Nothing here is created by naming a row in the grading policy.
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

    public function test_an_enabled_component_holds_its_percentage_until_the_course_sets_a_record(): void
    {
        $this->as($this->marker)->post($this->desk, ['components' => [['key' => 'assignment', 'weight' => '100']]])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, AssessmentItem::count());
        $this->assertSame('100', DeskPoints::show((string) AssessmentComponent::sole()->weight_percent));
        $this->assertSame('100%', $this->lecturerPolicy()['total']);

        $components = $this->lecturerPolicy()['components'];
        $this->assertSame('Assignments and quizzes', $components[0]['title']);
        $this->assertSame('100', $components[0]['weight']);
        $this->assertTrue($components[0]['enabled']);
        $this->assertSame([], $components[0]['members']);
        $this->assertSame([false, false, false, false], array_column(array_slice($components, 1), 'enabled'));
    }

    public function test_five_assignments_under_one_component_total_by_the_lecturers_formula(): void
    {
        $this->as($this->marker)->post($this->desk, [
            'components' => [['key' => 'assignment', 'weight' => '100']],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $book = Gradebook::firstOrFail();
        foreach (range(1, 5) as $index) {
            $this->setAssignment('Assignment '.$index, '20');
        }

        $points = ['18', '15', '20', '10', '12'];
        foreach (AssessmentItem::orderBy('id')->get() as $index => $item) {
            $this->gradebookMark($item, $this->member, $points[$index], $this->marker, 'Marked from the submission');
        }

        $this->as($this->marker)->post("/gradebooks/{$book->id}/compute/{$this->member->id}")->assertRedirect();
        $grade = Grade::firstOrFail();
        $this->assertTrue(BigDecimal::of((string) $grade->total_percent)->isEqualTo('75'));
        $this->assertSame('A', $grade->grade);
        $this->assertSame(
            ['20', '20', '20', '20', '20'],
            GradeInput::where('grade_id', $grade->id)->orderBy('id')->get()
                ->map(fn (GradeInput $input): string => DeskPoints::show((string) $input->applied_weight))->all(),
        );
    }

    public function test_an_amendment_cannot_move_a_component_items_weight_or_maximum(): void
    {
        $this->as($this->marker)->post($this->desk, $this->fullSetup())->assertSessionHasNoErrors();
        $items = AssessmentItem::orderBy('id')->get()->map(fn (AssessmentItem $item): array => [
            'id' => $item->id,
            'title' => $item->title,
            'kind' => $item->kind->value,
            'weight' => (string) $item->weight_percent,
            'maximum' => (string) $item->maximum_score,
        ])->all();
        $items[0]['weight'] = '5';
        $items[1]['weight'] = '3';

        $this->as($this->officer)->post($this->desk, [
            'reason' => 'Rebalance the assignment component',
            'rounding' => 'half_up',
            'boundaries' => [['minimum' => '0', 'grade' => 'F'], ['minimum' => '70', 'grade' => 'A']],
            'items' => $items,
        ])->assertSessionHasErrors('items');
        $this->assertSame(1, Gradebook::count());
    }
}
