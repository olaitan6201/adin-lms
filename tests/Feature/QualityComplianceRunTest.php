<?php

namespace Tests\Feature;

use App\Enums\QualityAuditAction;
use App\Enums\QualityCheckCode;
use App\Models\QualityCheckResult;
use App\Models\QualityFinding;
use App\Models\QualityRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsQualityDesk;
use Tests\TestCase;

/**
 * The compliance run at the HTTP and persistence boundary: a run records its sequence, one
 * evidence row per proved check, the findings derived from the failures, and the audit trail
 * naming the reviewer as the actor.
 */
final class QualityComplianceRunTest extends TestCase
{
    use BuildsQualityDesk;
    use RefreshDatabase;

    private const LEDGER = [
        'approval_trail:pass' => 3,
        'assessment_plan:fail' => 1,
        'assessment_plan:pass' => 2,
        'course_outline:fail' => 1,
        'course_outline:pass' => 1,
        'instructor_allocation:fail' => 1,
        'instructor_allocation:pass' => 2,
        'outcome_mapping:fail' => 1,
        'outcome_mapping:pass' => 1,
        'teaching_materials:fail' => 1,
        'teaching_materials:pass' => 1,
        'teaching_materials:watch' => 1,
    ];

    public function test_run_records_the_run_per_check_evidence_and_findings(): void
    {
        $actor = $this->signInQualityOfficer();
        $this->seedComplianceCatalogue();

        $this->post('/admin/qa/run')->assertRedirect(route('quality.index'));

        $run = QualityRun::sole();
        $this->assertSame(1, $run->sequence);
        $this->assertSame('completed', $run->state->value);
        $this->assertSame($actor->id, $run->actor_id);
        $this->assertNotNull($run->completed_at);
        $this->assertStringContainsString('facult', $run->scope);
        $this->assertSame("Checks run {$run->sequence} recorded.", session('status'));
        $this->assertSame(self::LEDGER, $this->states($run));
        $this->assertSame(5, QualityFinding::count());

        $outline = QualityFinding::where('check_code', 'course_outline')->sole();
        $this->assertSame('low', $outline->severity->value);
        $this->assertSame('open', $outline->state->value);
        $this->assertSame($actor->id, $outline->raised_by);
        $this->assertSame($run->id, $outline->last_run_id);
        $this->assertSame('Approved catalogue entry has no recorded outline', $outline->title);
        $this->assertSame('curriculum_courses:'.$this->deficient->id, $outline->subject_key);
        $this->assertNull($outline->owner_id);

        $allocation = QualityFinding::where('check_code', 'instructor_allocation')->sole();
        $this->assertSame('high', $allocation->severity->value);
        $this->assertSame($actor->id, $allocation->owner_id);
        $this->assertSame($this->neglectedOffering()->id, explode(':', $allocation->subject_key)[1]);

        $this->assertDatabaseHas('audit_logs', [
            'subject_key' => 'quality_runs:'.$run->id,
            'action' => QualityAuditAction::ChecksRun->value,
            'actor_id' => $actor->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'subject_key' => 'quality_findings:'.$outline->id,
            'action' => QualityAuditAction::FindingRecorded->value,
            'actor_id' => $actor->id,
        ]);
        $this->assertSame(5, QualityFinding::query()->where('state', 'open')->count());
        $this->assertSame(1, QualityCheckResult::query()->where('state', 'watch')->count());
    }

    public function test_every_recorded_row_names_the_rule_area_and_its_own_evidence(): void
    {
        $this->signInQualityOfficer();
        $this->seedComplianceCatalogue();
        $this->post('/admin/qa/run')->assertRedirect();
        $run = QualityRun::sole();

        $outline = $this->row($run, QualityCheckCode::CourseOutline, 'curriculum_courses:'.$this->deficient->id);
        $this->assertSame('Course outline', $outline->area);
        $this->assertSame('fail', $outline->state->value);
        $this->assertStringContainsString('recorded course outline', $outline->rule);
        $this->assertStringContainsString('No outline recorded in catalogue v', $outline->evidence);

        $materials = $this->row($run, QualityCheckCode::TeachingMaterials, 'offerings:'.$this->barrenOffering()->id);
        $this->assertSame('watch', $materials->state->value);
        $this->assertSame('No lesson material is attached to this offering', $materials->evidence);

        $stored = $this->row($run, QualityCheckCode::TeachingMaterials, 'offerings:'.$this->neglectedOffering()->id);
        $this->assertSame('fail', $stored->state->value);
        $this->assertSame('1 of 1 materials have no file, link or text version', $stored->evidence);

        $plan = $this->row($run, QualityCheckCode::AssessmentPlan, 'gradebooks:'.$this->gradebookFor($this->neglectedOffering())->id);
        $this->assertSame('fail', $plan->state->value);
        $this->assertSame('Weights total 105 per cent across 2 items', $plan->evidence);

        $allocation = $this->row($run, QualityCheckCode::InstructorAllocation, 'offerings:'.$this->neglectedOffering()->id);
        $this->assertSame('No instructor allocated', $allocation->evidence);

        $mapping = $this->row($run, QualityCheckCode::OutcomeMapping, 'curriculum_courses:'.$this->deficient->id);
        $this->assertSame('0 of 1 outcomes mapped', $mapping->evidence);
    }

    public function test_re_running_records_a_new_version_without_rewriting_history(): void
    {
        $this->signInQualityOfficer();
        $this->seedComplianceCatalogue();
        $this->post('/admin/qa/run')->assertRedirect();
        $first = QualityRun::sole();
        $width = QualityCheckResult::where('run_id', $first->id)->count();
        $finding = QualityFinding::where('check_code', 'course_outline')->sole();
        $raisedAt = $finding->first_recorded_at;
        $seenAt = $finding->last_seen_at;

        $this->travel(5)->minutes();
        $this->post('/admin/qa/run')->assertRedirect();

        $second = QualityRun::where('sequence', 2)->sole();
        $this->assertSame(2, QualityRun::count());
        $this->assertSame(2, $second->sequence);
        $this->assertSame('completed', $first->fresh()->state->value);
        $this->assertSame($width, QualityCheckResult::where('run_id', $first->id)->count());
        $this->assertSame($width, QualityCheckResult::where('run_id', $second->id)->count());
        $this->assertSame($width * 2, QualityCheckResult::count());
        $this->assertSame(6, QualityCheckResult::query()->distinct('check_code')->count('check_code'));
        $this->assertSame(5, QualityFinding::count());
        $this->assertTrue($raisedAt->eq($finding->fresh()->first_recorded_at));
        $this->assertTrue($finding->fresh()->last_seen_at->greaterThan($seenAt));
        $this->assertSame($second->id, $finding->fresh()->last_run_id);
    }

    public function test_run_is_refused_without_the_compliance_grant(): void
    {
        $this->signInWithoutCompliance();
        $this->seedComplianceCatalogue();

        $this->post('/admin/qa/run')->assertForbidden();
        $this->post(route('quality.run'))->assertForbidden();
        $this->assertSame(0, QualityRun::count());
        $this->assertSame(0, QualityCheckResult::count());
        $this->assertSame(0, QualityFinding::count());
    }

    public function test_run_is_refused_before_sign_in(): void
    {
        $this->post('/admin/qa/run')->assertRedirect(route('login'));
        $this->assertSame(0, QualityRun::count());
    }

    /** @return array<string, int> */
    private function states(QualityRun $run): array
    {
        return QualityCheckResult::where('run_id', $run->id)->get()
            ->map(fn (QualityCheckResult $row): string => $row->check_code->value.':'.$row->state->value)
            ->countBy()->sortKeys()->all();
    }

    private function row(QualityRun $run, QualityCheckCode $code, string $subject): QualityCheckResult
    {
        return QualityCheckResult::query()->where('run_id', $run->id)
            ->where('check_code', $code->value)->where('subject_key', $subject)->firstOrFail();
    }
}
