<?php

namespace Tests\Feature\Portal;

use App\Enums\QualityCheckCode;
use App\Enums\QualityCheckState;
use App\Models\AuditLog;
use App\Models\CurriculumCourse;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\TeachingAllocation;
use App\Services\Quality\CatalogueChecks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\TestCase;

final class OfferingPublicationHandoffTest extends TestCase
{
    use AcademicAccess, BuildsPortalCatalogue, BuildsPortalDelivery, RefreshDatabase;

    public function test_an_imported_approved_placement_reaches_publication_confirmation_and_quality(): void
    {
        $actor = $this->academicUser('super_admin');
        $this->publishApprovedDelivery();
        $this->describeUnits();
        $this->publishDelivery();
        $offering = Offering::where('external_offering_id', 'CSC101-2026-2027-1')->sole();
        $entry = CurriculumCourse::where('course_id', $this->course('CSC101'))->sole();
        $data = ['curriculum_course_id' => $entry->id, 'semester_id' => $offering->semester_id,
            'section' => $offering->section, 'delivery_mode' => $offering->delivery_mode];
        $path = "/academics/delivery/$offering->id";
        $this->assertNull($offering->curriculum_course_id);
        $this->assertNull($entry->curriculum->approved_by);
        $this->post("$path/prepare", $data)->assertSessionHasErrors('curriculum_course_id');

        foreach (CurriculumCourse::where('curriculum_id', $entry->curriculum_id)->get() as $assigned) {
            $revisionPath = "/academics/course-revisions/$assigned->course_revision_id";
            $this->post("$revisionPath/review", ['status' => 'draft'])->assertSessionHasNoErrors();
            $this->post("$revisionPath/approve", ['status' => 'reviewed'])->assertSessionHasNoErrors();
        }
        $planPath = "/academics/curriculum/$entry->curriculum_id";
        $this->post("$planPath/review", ['status' => 'draft'])->assertSessionHasNoErrors();
        $this->post("$planPath/approve", ['status' => 'reviewed'])->assertSessionHasNoErrors();
        $later = $entry->courseRevision->replicate();
        $later->forceFill(['revision_number' => 2, 'title' => 'Later course title'])->save();
        $this->post("$path/prepare", $data)->assertSessionHasNoErrors();
        $this->assertSame($entry->id, $offering->refresh()->curriculum_course_id);
        $entry->forceFill(['title' => null])->save();
        $this->get(route('admin.delivery.intake.courses', ['q' => 'Introduction']))->assertOk()
            ->assertJsonFragment(['value' => $entry->id, 'label' => 'CSC101 · Introduction to Computer Science I']);
        $this->get(route('academics.delivery'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('entries', 3)->where('entries.0.id', $entry->id)
            ->where('entries.0.title', 'Introduction to Computer Science I')->etc());
        $this->post("$path/publish")->assertSessionHasErrors('status');
        TeachingAllocation::factory()->create(['offering_id' => $offering->id]);
        $this->post("$path/publish")->assertSessionHasNoErrors();
        $this->get(route('admin.delivery', ['q' => 'Introduction to Computer Science I']))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('offerings', 1)
                ->where('offerings.0.id', $offering->id)
                ->where('offerings.0.title', 'Introduction to Computer Science I')->etc());
        $this->assertSame('published', $offering->refresh()->status->value);
        $this->assertSame($entry->course_revision_id, $offering->taught_course_revision_id);
        $this->assertSame($actor->id, $offering->approved_by);
        $this->assertDatabaseHas('audit_logs', ['subject_key' => AuditLog::subject($offering), 'actor_id' => $actor->id,
            'action' => 'delivery.offering.published']);

        $confirmation = ['assignment' => $entry->id, 'confirmation' => 'The approved imported revision is taught in this section.'];
        $this->post(route('admin.delivery-links.store', $offering), $confirmation)->assertSessionHasNoErrors();
        $this->post(route('admin.delivery-links.store', $offering), $confirmation)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('offering_curriculum_courses', 1);
        $this->assertDatabaseHas('offering_curriculum_courses', ['offering_id' => $offering->id,
            'curriculum_course_id' => $entry->id, 'linked_by' => $actor->id, 'confirmation_note' => $confirmation['confirmation']]);
        $checks = collect(app(CatalogueChecks::class)->rows());
        $this->assertSame(QualityCheckState::Pass, $checks->first(fn ($row) => $row->code === QualityCheckCode::ApprovalTrail)->state);
        $this->assertSame(QualityCheckState::Fail, $checks->first(fn ($row) => $row->code === QualityCheckCode::CourseOutline)->state);
        $this->assertSame(QualityCheckState::Watch, $checks->first(fn ($row) => $row->code === QualityCheckCode::OutcomeMapping)->state);
        $this->publish();
        $this->assertSame($actor->id, $entry->curriculum->fresh()->approved_by);
        $this->assertSame($entry->course_revision_id, $offering->refresh()->taught_course_revision_id);
        $this->assertSame('published', $offering->status->value);
        $this->post("$path/unpublish")->assertSessionHasNoErrors();
        foreach (['section' => 'B', 'semester_id' => Semester::factory()->create()->id,
            'curriculum_course_id' => CurriculumCourse::factory()->create()->id] as $column => $changed) {
            $this->post("$path/prepare", array_replace($data, [$column => $changed]))->assertSessionHasErrors('status');
        }
        $this->assertSame($entry->id, $offering->refresh()->curriculum_course_id);
        $this->assertSame($data['semester_id'], $offering->semester_id);
        $this->assertSame($data['section'], $offering->section);
        $offering->forceFill(['taught_course_revision_id' => $later->id])->save();
        $this->post("$path/publish")->assertSessionHasErrors('status');
        $this->assertSame('unpublished', $offering->refresh()->status->value);
        $this->assertSame($later->id, $offering->taught_course_revision_id);
    }

    public function test_incomplete_approval_evidence_is_not_selectable_or_publishable(): void
    {
        $this->academicUser();
        $this->publishApprovedDelivery();
        $offering = Offering::where('external_offering_id', 'CSC101-2026-2027-1')->sole();
        $entry = CurriculumCourse::where('course_id', $this->course('CSC101'))->sole();
        TeachingAllocation::factory()->create(['offering_id' => $offering->id]);
        $approval = ['status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now()];
        foreach (['status' => 'draft', 'approved_by' => null, 'approved_at' => null] as $column => $missing) {
            foreach (['curricula' => $entry->curriculum_id, 'course_revisions' => $entry->course_revision_id] as $table => $id) {
                DB::table('curricula')->where('id', $entry->curriculum_id)->update($approval);
                DB::table('course_revisions')->where('id', $entry->course_revision_id)->update($approval);
                DB::table($table)->where('id', $id)->update([$column => $missing]);
                $this->get(route('admin.delivery.intake.courses', ['q' => 'CSC101']))->assertOk()->assertJsonMissing(['value' => $entry->id]);
                $this->post("/academics/delivery/$offering->id/prepare", [
                    'curriculum_course_id' => $entry->id, 'semester_id' => $offering->semester_id,
                    'section' => 'A', 'delivery_mode' => 'online',
                ])->assertSessionHasErrors('curriculum_course_id');
                $offering->forceFill(['curriculum_course_id' => $entry->id])->save();
                $this->post("/academics/delivery/$offering->id/publish")->assertSessionHasErrors('status');
                $this->assertSame('draft', $offering->refresh()->status->value);
            }
        }
    }
}
