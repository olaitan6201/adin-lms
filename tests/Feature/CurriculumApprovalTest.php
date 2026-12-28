<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\AuditLog;
use App\Models\CourseRevision;
use App\Models\Curriculum;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsCoreCompatibilityGraph;
use Tests\TestCase;

class CurriculumApprovalTest extends TestCase
{
    use AcademicAccess, BuildsCoreCompatibilityGraph, RefreshDatabase;

    public function test_an_officer_reviews_and_approves_the_exact_revision_and_plan_once(): void
    {
        $actor = $this->academicUser('super_admin');
        $plan = $this->pathwayVersion(CurriculumStatus::Draft);
        $entry = $this->fullAssignment($plan);
        $revision = CourseRevision::findOrFail($entry->course_revision_id);
        $revisionUrl = "/admin/academic-core/course-revisions/$revision->id";
        $planUrl = "/admin/academic-core/curriculum/$plan->id";
        $this->post("$revisionUrl/approve", ['status' => 'draft'])->assertSessionHasErrors('status');
        $this->post("$revisionUrl/review", ['status' => 'draft', 'approved_by' => $actor->id])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNull($revision->fresh()->approved_by);
        $this->post("$planUrl/review", ['status' => 'draft'])->assertSessionHasErrors('status');
        $this->post("$revisionUrl/approve", ['status' => 'reviewed'])->assertSessionHasNoErrors();
        $this->assertSame($actor->id, $revision->fresh()->approved_by);
        $this->assertNotNull($revision->fresh()->approved_at);
        $this->post("$planUrl/review", ['status' => 'draft'])->assertSessionHasNoErrors();
        $this->post("$planUrl/approve", ['status' => 'reviewed'])->assertSessionHasNoErrors();
        $this->assertSame(CurriculumStatus::Approved, $plan->fresh()->status);
        $this->assertSame($actor->id, $plan->fresh()->approved_by);
        $this->assertNotNull($plan->fresh()->approved_at);
        $this->get("/admin/academic-core?section=versions&version=$plan->id")
            ->assertInertia(fn (Page $page) => $page->where('version.approved_by', $actor->full_name));
        $this->get("/admin/academic-core?course=$revision->course_id&revision=$revision->id")
            ->assertInertia(fn (Page $page) => $page->where('course.revision.approved_by', $actor->full_name));
        $this->post("$planUrl/approve", ['status' => 'reviewed'])->assertSessionHasNoErrors();
        $this->assertSame(1, AuditLog::where('action', 'curriculum.pathway.approved')->count());
        $this->assertSame(1, AuditLog::where('action', 'course_revision.approved')->count());
        $this->post("$planUrl/review", ['status' => 'approved'])->assertSessionHasErrors('status');
        $this->assertSame(CurriculumStatus::Approved, $plan->fresh()->status);
    }

    public function test_editors_can_review_but_cannot_approve_or_supply_provenance(): void
    {
        $this->academicUser();
        $revision = CourseRevision::factory()->create();
        $url = "/admin/academic-core/course-revisions/$revision->id";
        $this->post("$url/review", ['status' => 'draft'])->assertSessionHasNoErrors();
        $this->post("$url/approve", ['status' => 'reviewed'])->assertForbidden();
        $this->assertSame(CurriculumStatus::Reviewed, $revision->fresh()->status);
        $this->assertNull($revision->fresh()->approved_by);
        $this->academicUser('quality_assurance_officer');
        $this->post("$url/review", ['status' => 'reviewed'])->assertForbidden();
        $this->assertSame(1, AuditLog::where('action', 'course_revision.reviewed')->count());
    }

    public function test_empty_plans_and_incomplete_revisions_do_not_enter_review(): void
    {
        $this->academicUser('super_admin');
        $audits = AuditLog::count();
        $plan = Curriculum::factory()->create();
        $revision = CourseRevision::factory()->create(['title' => ' ', 'description' => '']);
        $this->post("/admin/academic-core/curriculum/$plan->id/review", ['status' => 'draft'])->assertSessionHasErrors('status');
        $this->post("/admin/academic-core/course-revisions/$revision->id/review", ['status' => 'draft'])->assertSessionHasErrors('status');
        $this->assertSame(CurriculumStatus::Draft, $plan->fresh()->status);
        $this->assertSame(CurriculumStatus::Draft, $revision->fresh()->status);
        $this->assertDatabaseCount('audit_logs', $audits);
    }

    public function test_repeated_approval_does_not_endorse_a_record_missing_provenance(): void
    {
        $this->academicUser('super_admin');
        $revision = CourseRevision::factory()->create(['status' => 'approved', 'approved_by' => null, 'approved_at' => null]);
        $this->post("/admin/academic-core/course-revisions/$revision->id/approve", ['status' => 'reviewed'])
            ->assertSessionHasErrors('status');
        $this->assertNull($revision->fresh()->approved_by);
        $this->assertSame(0, AuditLog::where('action', 'course_revision.approved')->count());
    }

    public function test_exact_revision_selection_does_not_substitute_the_latest_definition(): void
    {
        $this->academicUser('super_admin');
        $old = CourseRevision::factory()->reviewed()->create(['title' => 'Reviewed definition',
            'standard_units' => '3.25000000', 'learning_outcomes' => "First outcome\nSecond outcome"]);
        CourseRevision::factory()->create(['course_id' => $old->course_id, 'revision_number' => 2, 'title' => 'Later draft']);
        $url = "/admin/academic-core?course=$old->course_id&revision=$old->id";
        $this->get($url)->assertInertia(fn (Page $page) => $page
            ->where('course.revision.id', $old->id)
            ->where('course.revision.title', 'Reviewed definition')
            ->where('course.revision.number', 1)
            ->where('course.revision.units', '3.25')
            ->where('course.revision.learning_outcomes', ['First outcome', 'Second outcome'])
            ->where('course.revision.actions.approve', "/admin/academic-core/course-revisions/$old->id/approve"));
        $other = CourseRevision::factory()->create();
        $this->get("/admin/academic-core?course=$old->course_id&revision=$other->id")->assertNotFound();
        $this->get("/admin/academic-core?revision=$old->id")->assertSessionHasErrors('course');
    }
}
