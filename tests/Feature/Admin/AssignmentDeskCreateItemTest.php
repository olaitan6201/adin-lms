<?php

namespace Tests\Feature\Admin;

use App\Models\AssessmentItem;
use App\Models\CurriculumCourse;
use App\Models\Gradebook;
use App\Models\Offering;
use App\Models\User;
use App\Services\Assessment\DeskPoints;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsComponentSetup;

/**
 * The admin desk's creation door: an examination officer opens an assignment on a course with a title and a
 * maximum, the unconfigured item is created on that course's gradebook, and the assignments component
 * re-shares its percentage across the records it now covers. A lecturer has no admin assessment permission,
 * so the door answers the teaching actor only through the course desk.
 */
class AssignmentDeskCreateItemTest extends AssessmentCase
{
    use BuildsComponentSetup;

    public function test_an_officer_creates_the_item_and_the_component_reshares_its_percentage(): void
    {
        $this->openGradebook();
        $this->setAssignment('Essay', '20');

        $this->as($this->officer)->post('/admin/assignments/items', $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/assignments');

        $item = AssessmentItem::where('title', 'Lab report')->sole();
        $this->assertSame('assignment', $item->kind->value);
        $this->assertSame('20', DeskPoints::show((string) $item->maximum_score));
        $this->assertSame('Assignments and quizzes', $item->component->title);
        $this->assertSame(
            ['10', '10'],
            AssessmentItem::where('kind', 'assignment')->orderBy('id')->get()
                ->map(fn (AssessmentItem $row): string => DeskPoints::show((string) $row->weight_percent))
                ->all(),
        );
        $this->assertSame(['10', '10'], $this->snapshotShares(['Essay', 'Lab report']));
        $this->assertSame('100', $this->snapshotTotal());
    }

    public function test_the_desk_lists_a_created_item_as_pending_until_it_is_configured(): void
    {
        $this->openGradebook();
        $this->setAssignment('Essay', '20');
        $this->as($this->officer)->post('/admin/assignments/items', $this->payload())->assertSessionHasNoErrors();
        $item = AssessmentItem::where('title', 'Lab report')->sole();

        $this->as($this->officer)->get('/admin/assignments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Assignments')
                ->has('pending', 1)
                ->where('pending.0.id', $item->id)
                ->where('pending.0.title', 'Lab report')
                ->where('pending.0.maximum', '20')
                ->where('pending.0.weight', '10')
                ->where('pending.0.course', $this->offering->curriculumCourse->course->code));
    }

    public function test_the_door_refuses_an_actor_without_the_admin_assessment_permission(): void
    {
        $this->openGradebook();
        $before = AssessmentItem::count();

        $this->as($this->marker)->post('/admin/assignments/items', $this->payload())->assertForbidden();
        $this->actingAs(User::factory()->create())->post('/admin/assignments/items', $this->payload())
            ->assertForbidden();

        $this->assertSame($before, AssessmentItem::count());
    }

    public function test_an_offering_without_a_gradebook_is_refused_and_creates_nothing(): void
    {
        $stranger = Offering::factory()->create(['curriculum_course_id' => CurriculumCourse::factory()]);
        $this->assertSame(0, Gradebook::count());

        $this->as($this->officer)->post('/admin/assignments/items', $this->payload(['offering' => $stranger->id]))
            ->assertSessionHasErrors('offering');

        $this->assertSame(0, AssessmentItem::count());
    }

    public function test_a_maximum_that_is_not_positive_or_is_absurd_fails_validation(): void
    {
        $this->openGradebook();

        foreach (['0', '-5', '1000001', 'twelve'] as $maximum) {
            $this->as($this->officer)->post('/admin/assignments/items', $this->payload(['maximum' => $maximum]))
                ->assertSessionHasErrors('maximum');
        }

        $this->as($this->officer)->post('/admin/assignments/items', $this->payload(['title' => '']))
            ->assertSessionHasErrors('title');
        $this->assertSame(0, AssessmentItem::where('kind', 'assignment')->count());
    }

    /** @param  array<string, mixed>  $overrides @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'offering' => $this->offering->id,
            'title' => 'Lab report',
            'maximum' => '20',
        ], $overrides);
    }

    /**
     * The course's components and percentages, written by the lecturer through the setup door named at its
     * route. Named rather than spelled out because this slice is moving that door in the same pass.
     */
    private function openGradebook(): void
    {
        $this->as($this->marker)
            ->post(route('lecturer.gradebook.setup', $this->offering), $this->fullSetup())
            ->assertSessionHasNoErrors();
    }
}
