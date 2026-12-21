<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\QualityCheckCode;
use App\Enums\QualityCheckState;
use App\Models\CourseRevision;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Offering;
use App\Models\Semester;
use App\Services\Quality\CatalogueChecks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsCoreCompatibilityGraph;
use Tests\TestCase;

class QualityApprovalEvidenceTest extends TestCase
{
    use AcademicAccess, BuildsCoreCompatibilityGraph, RefreshDatabase;

    public function test_pathway_checks_require_the_same_provenance_and_exact_pin_as_publication(): void
    {
        $actor = $this->academicUser('super_admin');
        $plan = $this->pathwayVersion(CurriculumStatus::Approved);
        $plan->forceFill(['approved_by' => $actor->id, 'approved_at' => now()])->save();
        $entry = $this->fullAssignment($plan);
        $revision = CourseRevision::findOrFail($entry->course_revision_id);
        $approval = ['status' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now()];
        $revision->forceFill($approval)->save();
        $offering = Offering::factory()->create(['curriculum_course_id' => $entry->id,
            'taught_course_revision_id' => $revision->id, 'status' => 'published', 'semester_id' => Semester::factory()->create()->id,
            'section' => 'A', 'delivery_mode' => 'online', 'approved_by' => $actor->id, 'approved_at' => now()]);
        $this->assertSame(QualityCheckState::Pass, $this->standing($offering));

        foreach ([$plan, $revision] as $record) {
            foreach (['status' => 'draft', 'approved_by' => null, 'approved_at' => null] as $column => $missing) {
                $record->forceFill([$column => $missing])->save();
                $this->assertSame(QualityCheckState::Fail, $this->standing($offering), "$column on ".$record->getTable());
                $record->forceFill($approval)->save();
            }
        }
        $later = CourseRevision::factory()->create(['course_id' => $entry->course_id, 'revision_number' => 2] + $approval);
        foreach ([null, $later->id] as $pin) {
            $offering->forceFill(['taught_course_revision_id' => $pin])->save();
            $this->assertSame(QualityCheckState::Fail, $this->standing($offering));
        }
    }

    public function test_legacy_approved_catalogues_retain_their_delivery_contract(): void
    {
        $actor = $this->academicUser('super_admin');
        $plan = Curriculum::factory()->create(['status' => 'approved']);
        $entry = CurriculumCourse::factory()->create(['curriculum_id' => $plan->id]);
        $offering = Offering::factory()->create(['curriculum_course_id' => $entry->id,
            'status' => 'published', 'semester_id' => Semester::factory()->create()->id, 'section' => 'A',
            'delivery_mode' => 'online', 'approved_by' => $actor->id, 'approved_at' => now()]);
        $this->assertSame(QualityCheckState::Pass, $this->standing($offering));
    }

    private function standing(Offering $offering): QualityCheckState
    {
        return collect(app(CatalogueChecks::class)->rows())->first(fn ($row) => $row->code === QualityCheckCode::ApprovalTrail && $row->subjectKey === 'offerings:'.$offering->id)->state;
    }
}
