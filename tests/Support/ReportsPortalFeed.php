<?php

namespace Tests\Support;

use App\Enums\PortalFeedOutcome;
use App\Models\PortalFeedRun;
use App\Services\Portal\PortalFeedHandshake;
use App\Services\Portal\PortalHydration;
use App\Services\Portal\PortalHydrationLedger;
use Carbon\CarbonImmutable;

/**
 * Receipts filed by hand, for a desk that has to answer from them alone.
 *
 * The handshake reports the feed from `portal_feed_runs` and must never dial the portal to settle a question, so
 * these helpers write the receipts a walk would have left rather than standing a feed up to be walked. The
 * connection is configured by name only, which is what a configured-but-never-run feed looks like to the desk.
 */
trait ReportsPortalFeed
{
    /** @return list<string> every view the hydration pipeline reads. */
    protected function views(): array
    {
        return array_merge(...array_values(PortalHydration::PASSES));
    }

    protected function openFeed(): void
    {
        $name = $this->connectionName();
        config([
            'portal.view_database' => 'myyoujmp_portalro',
            "database.connections.{$name}.driver" => 'mysql',
            "database.connections.{$name}.database" => 'myyoujmp_portalro',
            "database.connections.{$name}.username" => 'portal_reader',
        ]);
    }

    /**
     * One sealed walk for one view, at a moment the test may name.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function walked(string $view, PortalFeedOutcome $outcome, array $overrides = []): PortalFeedRun
    {
        $started = $overrides['started_at'] ?? now();

        return PortalFeedRun::forceCreate($overrides + [
            'source' => PortalHydrationLedger::SUBJECT,
            'view' => $view,
            'publisher_revision' => 7,
            'rows_published' => 3,
            'rows_orderable' => 3,
            'rows_read' => 3,
            'rows_refused' => 0,
            'outcome' => $outcome,
            'started_at' => $started,
            'sealed_at' => $outcome === PortalFeedOutcome::Running ? null : CarbonImmutable::parse($started)->addSeconds(40),
        ]);
    }

    /** The name the feed's reader dials, which is the one connection a desk answer must leave alone. */
    protected function connectionName(): string
    {
        return (string) config('portal.connection', 'portal');
    }

    protected function handshake(): PortalFeedHandshake
    {
        return app(PortalFeedHandshake::class);
    }
}
