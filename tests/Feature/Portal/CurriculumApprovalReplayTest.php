<?php

namespace Tests\Feature\Portal;

use App\Models\CourseRevision;
use App\Models\CurriculumCourse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\PortalFeed;
use Tests\TestCase;

class CurriculumApprovalReplayTest extends TestCase
{
    use AcademicAccess, BuildsPortalCatalogue, RefreshDatabase;

    public function test_draft_plan_keeps_the_wording_of_its_approved_exact_revision_on_replay(): void
    {
        $this->academicUser('super_admin');
        $this->publishApproved();
        $this->describeUnits();
        $this->publish();
        $entry = CurriculumCourse::where('course_id', $this->course('CSC101'))->sole();
        $url = "/admin/academic-core/course-revisions/$entry->course_revision_id";
        $this->post("$url/review", ['status' => 'draft'])->assertSessionHasNoErrors();
        $this->post("$url/approve", ['status' => 'reviewed'])->assertSessionHasNoErrors();
        PortalFeed::republish('courses', ['course_code' => 'CSC101'], ['title' => 'Unreviewed replacement']);

        $this->publish();

        $this->assertSame('Introduction to Computer Science I', $entry->fresh()->title);
        $this->assertSame('draft', $entry->curriculum->status->value);
    }

    public function test_replay_preserves_reviewed_and_approved_definitions_and_plan_assignments(): void
    {
        $this->academicUser('super_admin');
        $this->publishApproved();
        $this->describeUnits();
        $this->publish();
        $entry = CurriculumCourse::where('course_id', $this->course('CSC101'))->sole();
        $revision = CourseRevision::findOrFail($entry->course_revision_id);
        foreach (CurriculumCourse::where('curriculum_id', $entry->curriculum_id)->get() as $assigned) {
            $url = "/admin/academic-core/course-revisions/$assigned->course_revision_id";
            $this->post("$url/review", ['status' => 'draft'])->assertSessionHasNoErrors();
            $this->post("$url/approve", ['status' => 'reviewed'])->assertSessionHasNoErrors();
        }
        $url = "/admin/academic-core/curriculum/$entry->curriculum_id";
        $this->post("$url/review", ['status' => 'draft'])->assertSessionHasNoErrors();
        $attributes = $entry->getAttributes();
        PortalFeed::republish('courses', ['course_code' => 'CSC101'], ['title' => 'Unreviewed portal title']);
        PortalFeed::republish('programme_requirements', ['requirement_key' => 'BSC-100-CSC101'], ['credit_units' => '9.00000000']);
        PortalFeed::insert('courses', [['course_code' => 'CSC120', 'title' => 'New portal course', 'owning_department_code' => 'CSC',
            'credit_units' => '3.00000000', 'level_code' => '100', 'level_of_study' => 'undergraduate', 'status' => 'active']]);
        PortalFeed::insert('programme_requirements', [$this->requirement('BSC-100-CSC120', course: 'CSC120')]);
        foreach (['reviewed', 'approved'] as $status) {
            $this->publish();
            $this->assertSame('Introduction to Computer Science I', $revision->fresh()->title);
            $this->assertSame($attributes, $entry->fresh()->getAttributes());
            $this->assertSame(3, CurriculumCourse::where('curriculum_id', $entry->curriculum_id)->count());
            if ($status === 'reviewed') {
                $this->post("$url/approve", ['status' => 'reviewed'])->assertSessionHasNoErrors();
            }
        }
    }
}
