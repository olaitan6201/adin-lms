<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentComponent;
use App\Models\AssessmentItem;
use App\Models\Gradebook;
use App\Models\GradeBoundary;
use App\Services\Assessment\DeskPoints;
use Tests\Support\BuildsComponentSetup;

/**
 * The contract of the lecturer's gradebook setup door: one percentage per component, nothing else the
 * lecturer may name. The records a component covers belong to the course, the setup cannot replace an
 * activated gradebook, and the desk stops offering it once the policy exists.
 */
class LecturerGradebookSetupTest extends AssessmentCase
{
    use BuildsComponentSetup;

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
        $this->assertSame("/lecturer/gradebook/{$offering}/setup", $before['routes']['activate']);

        $this->as($this->marker)->post($this->desk, $this->fullSetup())->assertSessionHasNoErrors();
        $after = $this->as($this->marker)->get("/lecturer/gradebook/{$offering}")->assertOk()->inertiaProps();
        $this->assertNull($after['setup']);
        $this->assertNull($after['routes']['activate']);
        $this->assertSame('100%', $after['policy']['total']);
    }

    public function test_the_lecturers_component_setup_becomes_the_gradebook_policy(): void
    {
        $this->as($this->marker)->post($this->desk, $this->fullSetup())->assertSessionHasNoErrors()->assertRedirect();

        $book = Gradebook::firstOrFail();
        $this->assertSame(5, AssessmentComponent::where('gradebook_id', $book->id)->count());
        $this->assertSame(4, AssessmentItem::where('gradebook_id', $book->id)->count());
        $this->assertSame(0, AssessmentItem::where('kind', 'assignment')->count());
        $this->assertSame(AssessmentItem::count(), AssessmentItem::whereNotNull('component_id')->count());
        $this->assertSame('half_up', $book->policy->rounding_rule->value);
        $this->assertSame(
            ['A' => '70', 'B' => '60', 'C' => '50', 'D' => '45', 'E' => '40', 'F' => '0'],
            GradeBoundary::where('policy_id', $book->policy_id)->orderByDesc('minimum_percent')
                ->get()->mapWithKeys(fn (GradeBoundary $band): array => [
                    $band->grade => DeskPoints::show((string) $band->minimum_percent),
                ])->all(),
        );
        $this->assertSame('20', DeskPoints::show((string) AssessmentComponent::where('gradebook_id', $book->id)
            ->where('title', 'Assignments and quizzes')->value('weight_percent')));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'gradebook.activate',
            'subject_key' => 'gradebooks:'.$book->id,
            'actor_id' => $this->marker->id,
        ]);
    }

    public function test_the_setup_cannot_name_the_records_a_component_covers(): void
    {
        $this->as($this->marker)->post($this->desk, ['components' => [[
            'key' => 'assignment',
            'weight' => '100',
            'items' => [['title' => 'Invented essay', 'maximum' => '20']],
        ]]])->assertSessionHasErrors('components.0.items');

        $this->assertSame(0, Gradebook::count());
        $this->assertSame(0, AssessmentItem::where('title', 'Invented essay')->count());
    }

    public function test_incomplete_or_unknown_component_setups_are_rejected(): void
    {
        $cases = [
            'total' => array_slice($this->fullSetup()['components'], 0, 1),
            'unknown key' => [['key' => 'quiz', 'weight' => '100']],
            'missing weight' => [['key' => 'exam']],
            'zero weight' => [['key' => 'exam', 'weight' => '0']],
        ];
        foreach ($cases as $name => $components) {
            $this->as($this->marker)->post($this->desk, ['components' => $components])
                ->assertSessionHasErrors();
            $this->assertSame(0, Gradebook::count(), $name);
        }

        $this->as($this->marker)->post($this->desk, $this->fullSetup() + [
            'rounding' => 'half_up',
            'boundaries' => [['minimum' => '0', 'grade' => 'F']],
            'items' => [['title' => 'Manual mark', 'kind' => 'manual', 'weight' => '100', 'maximum' => '10']],
        ])->assertSessionHasErrors(['items', 'boundaries', 'rounding']);
        $this->assertSame(0, Gradebook::count());
    }

    public function test_the_lecturer_cannot_replace_an_activated_gradebook(): void
    {
        $this->as($this->marker)->post($this->desk, $this->fullSetup())->assertSessionHasNoErrors();
        $this->as($this->marker)->post($this->desk, $this->fullSetup())->assertForbidden();
        $this->assertSame(5, AssessmentComponent::count());
    }
}
