<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\QualityAuditAction;
use App\Enums\RoleCode;
use App\Models\CourseOutcome;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\OutcomeMapping;
use App\Models\ProgrammeOutcome;
use App\Models\QualityFinding;
use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use Database\Seeders\AuthoritySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsQualityDesk;
use Tests\TestCase;

final class QualityDeskTest extends TestCase
{
    use BuildsQualityDesk;
    use RefreshDatabase;

    private function signIn(RoleCode $role): void
    {
        $user = User::factory()->create();
        app(ChangeRoleGrant::class)->apply($user->id, $role, 'institution', false);
        $this->actingAs($user)->withSession(['security.mfa_user' => $user->id]);
    }

    public function test_desk_requires_institutional_compliance_read(): void
    {
        $this->seed(AuthoritySeeder::class);
        $this->get('/admin/qa')->assertRedirect(route('login'));
        $this->signIn(RoleCode::InstitutionalAdmin);
        $this->get('/admin/qa')->assertForbidden();
        $this->signIn(RoleCode::SuperAdmin);
        $this->get('/admin/qa')->assertOk();
    }

    public function test_qa_sees_live_version_evidence_and_reviewed_queue_without_approval_authority(): void
    {
        $this->seed(AuthoritySeeder::class);
        $this->signIn(RoleCode::QualityAssuranceOfficer);
        $empty = $this->get('/admin/qa')->assertOk()->viewData('page');
        $this->assertSame('Admin/Quality', $empty['component']);
        $this->assertSame([], $empty['props']['evidence']);
        $this->assertSame([], $empty['props']['queue']);
        $approved = Curriculum::factory()->create(['status' => CurriculumStatus::Approved]);
        $reviewed = Curriculum::factory()->create(['status' => CurriculumStatus::Reviewed]);
        Curriculum::factory()->create();
        $entry = CurriculumCourse::factory()->create(['curriculum_id' => $approved->id]);
        $mapped = ProgrammeOutcome::forceCreate(['curriculum_id' => $approved->id, 'statement' => 'Analyse results']);
        ProgrammeOutcome::forceCreate(['curriculum_id' => $approved->id, 'statement' => 'Communicate results']);
        foreach (['Interpret charts', 'Identify outliers'] as $statement) {
            $course = CourseOutcome::forceCreate(['curriculum_course_id' => $entry->id, 'statement' => $statement]);
            OutcomeMapping::forceCreate(['course_outcome_id' => $course->id, 'programme_outcome_id' => $mapped->id]);
        }

        $props = $this->get('/admin/qa')->assertOk()->viewData('page')['props'];
        $this->assertSame(1, $props['approvedCount']);
        $this->assertSame(1, $props['reviewedCount']);
        $this->assertSame(2, $props['evidence'][0]['outcomes']);
        $this->assertSame(1, $props['evidence'][0]['mapped']);
        $this->assertSame(["/academics/curriculum/$approved->id"], array_column($props['evidence'], 'href'));
        $this->assertSame(["/academics/curriculum/$reviewed->id"], array_column($props['queue'], 'href'));
        foreach ([$props['catalogueHref'], $props['evidence'][0]['href'], $props['queue'][0]['href']] as $href) {
            $this->get($href)->assertOk();
        }
        $this->post("/academics/curriculum/$reviewed->id/approve")->assertForbidden();
        $this->assertSame(CurriculumStatus::Reviewed, $reviewed->fresh()->status);
    }

    /**
     * The desk after a recorded run: the dates render, the browser shows the outcome the server
     * wrote, and the next reviewer decision is a link the desk can actually be asked to follow.
     */
    public function test_desk_reloads_with_the_recorded_run_and_the_reviewers_next_action(): void
    {
        $this->signInQualityOfficer();
        $this->seedComplianceCatalogue();
        $this->post('/admin/qa/run')->assertRedirect(route('quality.index'));
        $finding = QualityFinding::where('check_code', 'course_outline')->sole();

        $props = $this->get('/admin/qa')->assertOk()->viewData('page')['props'];
        $row = collect($props['findings'])->firstWhere('id', $finding->id);

        $this->assertSame('Checks run 1 recorded.', $props['flash']);
        $this->assertSame(1, $props['run']['sequence']);
        $this->assertSame('completed', $props['run']['state']);
        $this->assertNotSame('Never', $props['summary']['lastRun']);
        $this->assertNotEmpty($props['checks']);
        $this->assertNotSame('Not recorded', $row['age']);
        $this->assertSame('Acknowledge', $row['decision']);
        $this->assertSame("/admin/qa/findings/$finding->id/decision", $row['href']);

        $this->post($row['href'], ['reason' => 'The lecturer was told to file the outline.'])
            ->assertRedirect(route('quality.index'));
        $this->assertSame('acknowledged', $finding->fresh()->state->value);
        $this->assertSame('Finding marked Acknowledged.', session('status'));
        $this->assertDatabaseHas('audit_logs', [
            'subject_key' => 'quality_findings:'.$finding->id,
            'action' => QualityAuditAction::FindingDecided->value,
            'actor_id' => $this->qualityActor?->id,
        ]);
    }
}
