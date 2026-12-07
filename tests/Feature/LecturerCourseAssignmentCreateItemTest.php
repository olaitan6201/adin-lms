<?php

namespace Tests\Feature;

use App\Models\AssessmentItem;
use App\Models\Gradebook;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\User;
use App\Services\Assessment\DeskPoints;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsAssignmentDesk;
use Tests\Support\BuildsComponentSetup;

/**
 * The course desk's creation door: the teaching lecturer opens an assignment with a title and a maximum on
 * the offering named in the route. The offering is never taken from the payload, so a course this lecturer
 * does not teach cannot be written through it, and its assignments component re-shares its percentage.
 */
class LecturerCourseAssignmentCreateItemTest extends AssessmentCase
{
    use BuildsAssignmentDesk;
    use BuildsComponentSetup;

    public function test_the_teaching_lecturer_creates_the_item_and_the_component_reshares(): void
    {
        $this->openGradebook();
        $this->setAssignment('Essay', '20');

        $this->as($this->marker)->post($this->door(), ['title' => 'Lab report', 'maximum' => '20'])
            ->assertSessionHasNoErrors()
            ->assertRedirect($this->deskUrl($this->offering));

        $item = AssessmentItem::where('title', 'Lab report')->sole();
        $this->assertSame('assignment', $item->kind->value);
        $this->assertSame('20', DeskPoints::show((string) $item->maximum_score));
        $this->assertSame($this->offering->id, $item->gradebook->offering_id);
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

    public function test_the_course_desk_lists_the_new_item_as_pending_without_a_course_column(): void
    {
        $this->openGradebook();
        $this->setAssignment('Essay', '20');
        $this->as($this->marker)->post($this->door(), ['title' => 'Lab report', 'maximum' => '20'])
            ->assertSessionHasNoErrors();
        $item = AssessmentItem::where('title', 'Lab report')->sole();

        $this->as($this->marker)->get($this->deskUrl($this->offering))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Lecturer/CourseAssignments')
                ->has('pending', 1)
                ->where('pending.0.id', $item->id)
                ->where('pending.0.title', 'Lab report')
                ->where('pending.0.maximum', '20')
                ->where('pending.0.weight', '10')
                ->missing('pending.0.course'));
    }

    public function test_an_actor_without_the_course_ownership_is_refused_and_nothing_is_created(): void
    {
        $this->openGradebook();
        $outsider = Lecturer::factory()->create()->user;
        $before = AssessmentItem::count();

        $this->as($outsider)->post($this->door(), ['title' => 'Lab report', 'maximum' => '20'])->assertForbidden();
        $this->actingAs(User::factory()->create())->post($this->door(), ['title' => 'Lab report', 'maximum' => '20'])
            ->assertForbidden();
        $this->as($this->member->student->user)
            ->post($this->door(), ['title' => 'Lab report', 'maximum' => '20'])
            ->assertForbidden();

        $this->assertSame($before, AssessmentItem::count());
    }

    public function test_another_course_is_not_written_through_this_desk_even_when_it_owns_a_gradebook(): void
    {
        $foreign = $this->foreignOffering();
        $before = AssessmentItem::count();

        $this->as($this->marker)
            ->post($this->door($foreign->item->gradebook->offering_id), ['title' => 'Essay', 'maximum' => '20'])
            ->assertForbidden();

        $this->assertSame($before, AssessmentItem::count());
    }

    public function test_a_course_without_a_gradebook_is_refused_with_a_validation_error(): void
    {
        $this->assertSame(0, Gradebook::count());

        $this->as($this->marker)->post($this->door(), ['title' => 'Lab report', 'maximum' => '20'])
            ->assertSessionHasErrors('title');

        $this->assertSame(0, AssessmentItem::count());
    }

    public function test_a_maximum_that_is_not_positive_or_is_absurd_fails_validation(): void
    {
        $this->openGradebook();

        foreach (['0', '-5', '1000001', 'twelve'] as $maximum) {
            $this->as($this->marker)->post($this->door(), ['title' => 'Lab report', 'maximum' => $maximum])
                ->assertSessionHasErrors('maximum');
        }

        $this->as($this->marker)->post($this->door(), ['title' => 'x', 'maximum' => '20'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, AssessmentItem::where('kind', 'assignment')->count());
    }

    private function door(Offering|string|null $offering = null): string
    {
        return $this->deskUrl($offering ?? $this->offering).'/items';
    }

    private function deskUrl(Offering|string $offering): string
    {
        return '/lecturer/courses/'.($offering instanceof Offering ? $offering->id : $offering).'/assignments';
    }

    /**
     * The course's components and percentages, written through the setup door named at its route. Named
     * rather than spelled out because this slice is moving that door in the same pass.
     */
    private function openGradebook(): void
    {
        $this->as($this->marker)
            ->post(route('lecturer.gradebook.setup', $this->offering), $this->fullSetup())
            ->assertSessionHasNoErrors();
    }
}
