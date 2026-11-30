<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\LoginEvent;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * Administration desk feature tests for the six prototype tabs and the audit
 * export, mounted from routes/web/administration.php.
 */
final class AdministrationDeskTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
    }

    public function test_the_desk_is_an_authenticated_operations_surface(): void
    {
        $this->get('/admin/administration')->assertRedirect('/login');

        $this->academicUser('institutional_admin');
        $this->get('/admin/administration')->assertForbidden();
    }

    public function test_the_desk_serves_the_six_prototype_tabs_from_real_stores(): void
    {
        $operator = $this->academicUser('ict_admin');
        LoginEvent::forceCreate(['user_id' => $operator->id, 'outcome' => 'password.failed', 'occurred_at' => now()]);
        AuditLog::forceCreate(['actor_id' => $operator->id, 'action' => 'operations.backup_evidence',
            'subject_key' => 'BK-1', 'occurred_at' => now(), 'details' => ['outcome' => 'passed']]);

        $this->get('/admin/administration')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Administration')
            ->where('settings.consentNotice', '1')
            ->where('settings.deliveryChannels.0', 'email')
            ->has('integrations.connections', 4)
            ->has('integrations.portability', 2)
            ->where('security.events.0.label', 'Failed password check')
            ->where('security.windowCount', 1)
            ->has('audit.rows', 2)
            ->has('infrastructure.receipts')
            ->has('backup')
            ->where('privacy.retentionDays', null)
            ->where('routes.privacyDesk', '/operations/privacy')
            ->where('routes.consentDesk', '/operations/consent')
            ->where('routes.sessions', '/security/sessions')
            ->where('routes.auditExport', '/admin/administration/audit/export'));
    }

    public function test_the_desk_links_the_data_protection_flow_it_documents(): void
    {
        $this->academicUser('super_admin');

        $this->get('/admin/administration')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Administration')
            ->where('routes.privacyDesk', '/operations/privacy')
            ->where('routes.consentDesk', '/operations/consent')
            ->where('privacy.totalCases', 0));
        $this->assertTrue($this->app['router']->getRoutes()->hasNamedRoute('operations.privacy'));
        $this->assertTrue($this->app['router']->getRoutes()->hasNamedRoute('operations.consent.show'));
    }

    public function test_the_audit_export_streams_the_real_ledger_as_csv(): void
    {
        $operator = $this->academicUser('ict_admin');
        AuditLog::forceCreate(['actor_id' => $operator->id, 'action' => 'retention.changed',
            'subject_key' => 'withdrawn_feedback_consent_days', 'occurred_at' => now(), 'details' => ['days' => 30]]);

        $response = $this->get('/admin/administration/audit/export')->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=utf-8');
        $response->assertHeaderContains('Cache-Control', 'no-store');
        $body = $response->getContent();
        $this->assertStringContainsString('occurred_at,actor,action,subject,details', $body);
        $this->assertStringContainsString('retention.changed', $body);
        $this->assertStringContainsString('withdrawn_feedback_consent_days', $body);
    }

    public function test_guest_cannot_reach_the_audit_export(): void
    {
        $this->get('/admin/administration/audit/export')->assertRedirect('/login');
    }
}
