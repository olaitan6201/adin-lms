<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentComponent;
use App\Models\AssessmentItem;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\GradeBoundary;
use App\Models\GradeInput;
use App\Services\Assessment\DeskPoints;
use Brick\Math\BigDecimal;
use Tests\Support\BuildsGradebookRecords;

class LecturerGradebookSetupTest extends AssessmentCase
{
    use BuildsGradebookRecords;

    public function test_the_lecturers_component_setup_becomes_the_gradebook_policy(): void
    {
        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors()->assertRedirect();

        $book = Gradebook::firstOrFail();
        $this->assertSame(5, AssessmentComponent::where('gradebook_id', $book->id)->count());
        $this->assertSame(9, AssessmentItem::where('gradebook_id', $book->id)->count());
        $this->assertSame(AssessmentItem::count(), AssessmentItem::whereNotNull('component_id')->count());
        $this->assertSame('half_up', $book->policy->rounding_rule->value);
        $this->assertSame(
            ['A' => '70', 'B' => '60', 'C' => '50', 'D' => '45', 'E' => '40', 'F' => '0'],
            GradeBoundary::where('policy_id', $book->policy_id)->orderByDesc('minimum_percent')
                ->get()->mapWithKeys(fn (GradeBoundary $band): array => [
                    $band->grade => DeskPoints::show((string) $band->minimum_percent),
                ])->all(),
        );

        $assignments = AssessmentItem::where('kind', 'assignment')->orderBy('id')->get();
        $this->assertCount(5, $assignments);
        foreach ($assignments as $assignment) {
            $this->assertTrue(BigDecimal::of((string) $assignment->weight_percent)->isEqualTo('4'));
        }

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'gradebook.activate',
            'subject_key' => 'gradebooks:'.$book->id,
            'actor_id' => $this->marker->id,
        ]);
    }

    public function test_five_assignments_under_one_component_total_by_the_lecturers_formula(): void
    {
        $this->as($this->marker)->post($this->desk, [
            'components' => [[
                'key' => 'assignment',
                'weight' => '100',
                'items' => array_map(
                    fn (int $index): array => ['title' => 'Assignment '.$index, 'maximum' => '20'],
                    range(1, 5),
                ),
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $book = Gradebook::firstOrFail();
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

    public function test_incomplete_or_unknown_component_setups_are_rejected(): void
    {
        $cases = [
            'total' => array_slice($this->components()['components'], 0, 1),
            'unknown key' => [['key' => 'quiz', 'weight' => '100', 'items' => [['title' => 'Quiz 1', 'maximum' => '10']]]],
            'empty items' => [['key' => 'exam', 'weight' => '100', 'items' => []]],
            'duplicate title' => [[
                'key' => 'assignment',
                'weight' => '100',
                'items' => [['title' => 'Essay', 'maximum' => '10'], ['title' => 'Essay', 'maximum' => '10']],
            ]],
        ];
        foreach ($cases as $name => $components) {
            $this->as($this->marker)->post($this->desk, ['components' => $components])
                ->assertSessionHasErrors();
            $this->assertSame(0, Gradebook::count(), $name);
        }

        $this->as($this->marker)->post($this->desk, $this->components() + [
            'rounding' => 'half_up',
            'boundaries' => [['minimum' => '0', 'grade' => 'F']],
            'items' => [['title' => 'Manual mark', 'kind' => 'manual', 'weight' => '100', 'maximum' => '10']],
        ])->assertSessionHasErrors('components');
        $this->assertSame(0, Gradebook::count());
    }

    public function test_the_lecturer_cannot_replace_an_activated_gradebook(): void
    {
        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();
        $this->as($this->marker)->post($this->desk, $this->components())->assertForbidden();
        $this->assertSame(5, AssessmentComponent::count());
    }

    public function test_an_amendment_cannot_move_a_component_items_weight_or_maximum(): void
    {
        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();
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

    public function test_the_desk_offers_the_setup_until_the_gradebook_is_activated(): void
    {
        $offering = $this->offering->id;
        $before = $this->as($this->marker)->get("/lecturer/gradebook/{$offering}")->assertOk()->inertiaProps();
        $this->assertNull($before['policy']);
        $this->assertSame(['assignment', 'attendance', 'manual', 'continuous', 'exam'], array_column($before['setup']['components'], 'key'));
        $this->assertSame(
            ['A' => '70 - 100', 'B' => '60 - 69', 'C' => '50 - 59', 'D' => '45 - 49', 'E' => '40 - 44', 'F' => '0 - 39'],
            array_column($before['setup']['boundaries'], 'range', 'grade'),
        );
        $this->assertSame("/courses/{$offering}/assessments", $before['routes']['activate']);

        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();
        $after = $this->as($this->marker)->get("/lecturer/gradebook/{$offering}")->assertOk()->inertiaProps();
        $this->assertNull($after['setup']);
        $this->assertNull($after['routes']['activate']);
        $this->assertSame('100%', $after['policy']['total']);
    }

    /** @return array{components: list<array<string, mixed>>} */
    private function components(): array
    {
        return ['components' => [
            ['key' => 'assignment', 'weight' => '20', 'items' => array_map(
                fn (int $index): array => ['title' => 'Assignment '.$index, 'maximum' => '20'],
                range(1, 5),
            )],
            ['key' => 'attendance', 'weight' => '10', 'items' => [['title' => 'Participation', 'maximum' => '10']]],
            ['key' => 'manual', 'weight' => '20', 'items' => [['title' => 'Mid-term', 'maximum' => '20']]],
            ['key' => 'continuous', 'weight' => '10', 'items' => [['title' => 'Practical', 'maximum' => '10']]],
            ['key' => 'exam', 'weight' => '40', 'items' => [['title' => 'Final', 'maximum' => '40']]],
        ]];
    }
}
