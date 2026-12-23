<?php

namespace Tests\Feature\Admin;

use App\Enums\PortalFeedAuditAction;
use App\Models\AuditLog;
use App\Models\PortalFeedRun;
use App\Services\Admin\IntegrationRegistry;
use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What the integrations desk is allowed to claim about the inbound portal feed, which is what its own receipts
 * hold: the connection is configured, a walk was read at a recorded time, and a walk finished. Those are three
 * states rather than one word, so a feed nobody has run is listed as configured without being called healthy, a
 * load that stopped short names the views it stopped on, and a mutation audit entry is not read as a walk.
 */
final class IntegrationRegistryPortalFeedTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_feed_with_no_connection_names_the_connection_it_is_waiting_on(): void
    {
        $row = $this->feed();

        $this->assertSame('not_configured', $row['state']);
        $this->assertStringContainsString('is not defined', $row['detail']);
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
    public function a_readable_feed_that_has_never_been_walked_says_so_rather_than_being_read_as_checked(): void
    {
        $this->openFeed();

        $row = $this->feed();

        $this->assertSame('configured', $row['state']);
        $this->assertStringContainsString('no run has filed a receipt yet', $row['detail']);
    }

    #[Test]
    public function a_walk_that_finished_is_dated_with_the_publisher_generation_it_read(): void
    {
        $this->openFeed();
        $read = now()->subMinutes(9);
        $this->walk('offerings', 'completed', $read, 27);

        $detail = $this->feed()['detail'];

        $this->assertStringContainsString($read->format('j M Y, H:i'), $detail);
        $this->assertStringContainsString('at publisher generation 27', $detail);
        $this->assertStringContainsString('every view it walked finished', $detail);
        $this->assertStringContainsString('never been read for 19 view(s)', $detail);
    }

    #[Test]
    public function a_walk_that_came_up_short_is_not_announced_as_a_finished_feed(): void
    {
        $this->openFeed();
        $carried = now()->subDays(2);
        $this->walk('courses', 'completed', $carried);
        $this->walk('offerings', 'partial', now()->subHour());

        $detail = $this->feed()['detail'];

        $this->assertStringContainsString('offerings (partial) did not finish', $detail);
        $this->assertStringContainsString('The last walk that finished was '.$carried->addSeconds(30)->format('j M Y, H:i'), $detail);
        $this->assertStringNotContainsString('every view it walked finished', $detail);
    }

    #[Test]
    public function a_walk_that_never_sealed_is_named_as_still_running(): void
    {
        $this->openFeed();
        $this->walk('enrolments', 'running', now()->subMinutes(2));

        $detail = $this->feed()['detail'];

        $this->assertStringContainsString('enrolments is still filed as running', $detail);
        $this->assertStringContainsString('No walk has ever finished.', $detail);
    }

    #[Test]
    public function an_audit_reconciliation_in_the_trail_is_not_read_as_a_walk_that_happened(): void
    {
        $this->openFeed();
        AuditLog::forceCreate([
            'actor_id' => null,
            'subject_key' => PortalHydrationLedger::SUBJECT,
            'action' => PortalFeedAuditAction::Reconciled->value,
            'occurred_at' => now()->subHours(3),
            'details' => ['table' => 'offerings', 'created' => 31, 'updated' => 0, 'skipped' => 0],
        ]);

        $this->assertStringContainsString('no run has filed a receipt yet', $this->feed()['detail']);
    }

    #[Test]
    public function a_view_the_feed_only_reads_for_another_record_is_explained_not_counted_as_untouched(): void
    {
        $this->openFeed();
        $this->walk('students', 'completed', now()->subMinutes(4));

        $detail = $this->feed()['detail'];

        $this->assertStringContainsString('file_objects is read on behalf of a students record naming a portal file', $detail);
        $this->assertStringContainsString('never been read for 18 view(s)', $detail, 'The held view is off the count of reads nobody made.');
    }

    private function walk(string $view, string $outcome, Carbon $started, int $generation = 7): void
    {
        PortalFeedRun::forceCreate([
            'source' => PortalHydrationLedger::SUBJECT,
            'view' => $view,
            'publisher_revision' => $generation,
            'rows_published' => 3,
            'rows_orderable' => 3,
            'rows_read' => 3,
            'rows_refused' => 0,
            'outcome' => $outcome,
            'started_at' => $started,
            'sealed_at' => $outcome === 'running' ? null : $started->copy()->addSeconds(30),
        ]);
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
            'portal.view_database' => 'myyoujmp_portalro',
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
