<?php

namespace Tests\Feature\Admin;

use App\Enums\PortalFeedAuditAction;
use App\Models\AuditLog;
use App\Services\Admin\IntegrationRegistry;
use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What the integrations desk is allowed to claim about the inbound portal feed: only what a real config
 * read and the audit trail behind it support, including the silence of a feed nobody has run yet.
 */
final class IntegrationRegistryPortalFeedTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_feed_switched_off_names_the_switch_it_is_waiting_on(): void
    {
        config(['portal.enabled' => false]);

        $row = $this->feed();

        $this->assertSame('not_configured', $row['state']);
        $this->assertStringContainsString('PORTAL_FEED_ENABLED', $row['detail']);
    }

    #[Test]
    public function a_feed_with_no_account_is_not_listed_as_connected(): void
    {
        $this->openFeed();
        config(["database.connections.{$this->connectionName()}.username" => null]);

        $row = $this->feed();

        $this->assertSame('not_configured', $row['state']);
        $this->assertStringContainsString('PORTAL_USERNAME', $row['detail']);
    }

    #[Test]
    public function a_readable_feed_reports_the_reconciliation_that_has_not_happened(): void
    {
        $this->openFeed();

        $row = $this->feed();

        $this->assertSame('configured', $row['state']);
        $this->assertStringContainsString('no load has filed a reconciliation yet', $row['detail']);
    }

    #[Test]
    public function a_reconciliation_in_the_trail_is_dated_on_the_desk(): void
    {
        $this->openFeed();
        $filed = now()->subHours(3);
        AuditLog::forceCreate([
            'actor_id' => null,
            'subject_key' => PortalHydrationLedger::SUBJECT,
            'action' => PortalFeedAuditAction::Reconciled->value,
            'occurred_at' => $filed,
            'details' => ['table' => 'offerings', 'created' => 31, 'updated' => 0, 'skipped' => 0],
        ]);

        $this->assertStringContainsString($filed->format('j M Y, H:i'), $this->feed()['detail']);
    }

    #[Test]
    public function an_entry_filed_on_a_record_is_not_read_as_the_feeds_own(): void
    {
        $this->openFeed();
        AuditLog::forceCreate([
            'actor_id' => null,
            'subject_key' => 'users:01a2435a-0e37-78f9-8856-af2ac2373877',
            'action' => 'portal_feed.reconciled',
            'occurred_at' => now()->subYear(),
            'details' => ['table' => 'offerings'],
        ]);

        $this->assertStringContainsString('no load has filed a reconciliation yet', $this->feed()['detail']);
    }

    /**
     * The feed's own connection, which the test environment renames so a developer's live credentials can
     * never be dialled from a suite run.
     */
    private function connectionName(): string
    {
        return (string) config('portal.connection', 'portal');
    }

    private function openFeed(): void
    {
        $name = $this->connectionName();
        config([
            'portal.enabled' => true,
            "database.connections.{$name}.driver" => 'mysql',
            "database.connections.{$name}.database" => 'myyoujmp_portalro',
            "database.connections.{$name}.username" => 'portal_reader',
        ]);
    }

    /** @return array<string, string> */
    private function feed(): array
    {
        foreach (app(IntegrationRegistry::class)->connections() as $row) {
            if ($row['id'] === 'portal-academic-feed') {
                return $row;
            }
        }

        $this->fail('The integrations desk lists no academic portal feed.');
    }
}
