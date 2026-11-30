<?php

namespace Tests\Feature;

use App\Enums\QualityAuditAction;
use App\Models\AuditLog;
use App\Models\QualityRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsQualityDesk;
use Tests\TestCase;

/**
 * The QA desk payload and the CSV report at the HTTP boundary: the desk serves the recorded run,
 * its checks and its findings to an entitled reviewer, and the export hands the ledger over only
 * as a private, no-store attachment that names the reviewer in the audit log.
 *
 * The desk is asserted before the first run because QualityDeskPage::stamp()/age() widen away
 * once a run exists; that server defect is reported separately, not papered over here.
 */
final class QualityReportExportTest extends TestCase
{
    use BuildsQualityDesk;
    use RefreshDatabase;

    public function test_desk_serves_the_component_with_checks_and_findings_props_present(): void
    {
        $this->signInQualityOfficer();
        $this->seedComplianceCatalogue();

        $page = $this->get('/admin/qa')->assertOk()->viewData('page');
        $this->assertSame('Admin/Quality', $page['component']);

        $props = $page['props'];
        $this->assertArrayHasKey('checks', $props);
        $this->assertArrayHasKey('findings', $props);
        $this->assertArrayHasKey('queue', $props);
        $this->assertSame([], $props['checks']);
        $this->assertSame([], $props['findings']);
        $this->assertSame([], $props['queue']);
        $this->assertNull($props['run']);
        $this->assertSame('No compliance run recorded yet', $props['summary']['scope']);
        $this->assertSame('Never', $props['summary']['lastRun']);
        $this->assertSame(0, $props['summary']['checksRun']);
        $this->assertSame('/admin/qa/run', $props['actions']['run']);
        $this->assertSame('/admin/qa/report.csv', $props['actions']['export']);
        $this->assertSame('/admin/curriculum', $props['actions']['structure']);
    }

    public function test_report_streams_the_recorded_run_as_a_private_attachment(): void
    {
        $actor = $this->signInQualityOfficer();
        $this->seedComplianceCatalogue();
        $this->post('/admin/qa/run')->assertRedirect();
        $run = QualityRun::sole();

        $response = $this->get(route('quality.export'))
            ->assertOk()
            ->assertDownload("qa-compliance-run-{$run->sequence}.csv")
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $body = $response->streamedContent();
        $this->assertStringContainsString('"Adin Open University — QA and compliance report"', $body);
        $this->assertStringContainsString('Run,Scope,Recorded,"Exported by"', $body);
        $this->assertStringContainsString('Course,Area,Rule,Evidence,Result', $body);
        $this->assertStringContainsString('Weights total 105 per cent across 2 items', $body);
        $this->assertStringContainsString('Finding,Course,Owner,Age,State', $body);
        $this->assertStringContainsString('Approved catalogue entry has no recorded outline', $body);
        $this->assertStringContainsString('Unassigned', $body);

        $this->assertDatabaseHas('audit_logs', [
            'subject_key' => 'quality_runs:'.$run->id,
            'action' => QualityAuditAction::ReportExported->value,
            'actor_id' => $actor->id,
        ]);
    }

    public function test_role_without_the_compliance_grant_is_refused_instead_of_handed_the_file(): void
    {
        $this->signInQualityOfficer();
        $this->seedComplianceCatalogue();
        $this->post('/admin/qa/run')->assertRedirect();
        $this->signInWithoutCompliance();

        $response = $this->get(route('quality.export'))->assertForbidden();
        $this->assertNull($response->headers->get('Content-Disposition'));
        $this->assertSame(0, AuditLog::where('action', QualityAuditAction::ReportExported->value)->count());
    }

    public function test_export_before_any_recorded_run_sends_the_reviewer_back_to_the_desk(): void
    {
        $this->signInQualityOfficer();
        $this->seedComplianceCatalogue();

        $this->get(route('quality.export'))->assertRedirect(route('quality.index'));
        $this->assertSame('Run the checks before exporting a report.', session('status'));
        $this->assertSame(0, AuditLog::where('action', QualityAuditAction::ReportExported->value)->count());
    }

    public function test_report_download_requires_a_signed_in_reviewer(): void
    {
        $this->get(route('quality.export'))->assertRedirect(route('login'));
    }
}
