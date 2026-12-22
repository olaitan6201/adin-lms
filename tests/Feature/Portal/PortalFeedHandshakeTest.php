<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedOutcome;
use App\Models\PortalFeedRun;
use App\Services\Portal\PortalFeedHandshake;
use App\Services\Portal\PortalHydration;
use App\Services\Portal\PortalHydrationLedger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The feed as its own receipts describe it, and the one thing the receipts cannot be: a read that happened.
 *
 * The desk answers on every page load, so the handshake has to be cheap and it has to be honest about which of
 * three separate states it is reporting — the connection is configured, a walk was read at a recorded time, and a
 * walk finished. A handshake that dialled the portal to settle the question would put a source scan behind an admin
 * screen and call a feed healthy because a query answered, so these cases also prove nothing was dialled.
 */
final class PortalFeedHandshakeTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_configured_feed_nobody_has_walked_is_configured_and_never_checked(): void
    {
        $this->openFeed();

        $report = $this->handshake()->report();

        $this->assertTrue($report['configured']);
        $this->assertNull($report['checked_at'], 'A complete configuration document is a shape, not a read that happened.');
        $this->assertNull($report['complete_at']);
        $this->assertCount(count($this->views()), $report['unread']);
    }

    #[Test]
    public function answering_the_desk_never_opens_the_portal_connection(): void
    {
        $this->openFeed();
        $this->walked('offerings', PortalFeedOutcome::Completed);
        $dialed = [];
        DB::listen(function (QueryExecuted $query) use (&$dialed): void {
            $dialed[] = $query->connectionName;
        });

        $this->handshake()->report();

        $this->assertNotEmpty($dialed, 'The receipts are read, so a silent suite would prove nothing.');
        $this->assertNotContains($this->connectionName(), $dialed, 'Only the portal connection is left alone.');
    }

    #[Test]
    public function a_replay_that_moved_no_column_is_still_a_walk_that_finished(): void
    {
        $this->openFeed();
        $sealed = $this->walked('offerings', PortalFeedOutcome::Completed, [
            'rows_read' => 0,
            'rows_refused' => 0,
        ])->sealed_at;

        $report = $this->handshake()->report();

        $this->assertNotNull($report['checked_at']);
        $this->assertSame($this->date($sealed), $this->date($report['complete_at']));
        $this->assertSame([], $report['short']);
        $this->assertSame([], $report['stalled']);
        $this->assertSame(0, $report['refused']);
    }

    #[Test]
    public function the_newest_walk_of_a_view_is_what_the_feed_stands_on(): void
    {
        $this->openFeed();
        $this->walked('offerings', PortalFeedOutcome::Failed, ['started_at' => now()->subDays(3)]);
        $this->walked('offerings', PortalFeedOutcome::Completed, ['started_at' => now()->subHour()]);
        $this->walked('faculties', PortalFeedOutcome::Running);

        $report = $this->handshake()->report();

        $this->assertSame([], $report['short'], 'A view an older load broke and a newer one carried stands as carried.');
        $this->assertSame(['faculties'], $report['stalled']);
    }

    #[Test]
    public function a_view_whose_newest_walk_came_up_short_names_the_word_it_sealed_on(): void
    {
        $this->openFeed();
        $this->walked('offerings', PortalFeedOutcome::Partial);
        $this->walked('enrolments', PortalFeedOutcome::Failed);
        $this->walked('courses', PortalFeedOutcome::Completed);

        $report = $this->handshake()->report();

        $this->assertSame(['enrolments (failed)', 'offerings (partial)'], $report['short']);
        $this->assertCount(count($this->views()) - 3, $report['unread'], 'Only the three walked views count as read.');
    }

    #[Test]
    public function declined_rows_and_an_unorderable_snapshot_are_reported_apart_from_a_short_walk(): void
    {
        $this->openFeed();
        $this->walked('offerings', PortalFeedOutcome::Completed, [
            'rows_refused' => 4,
            'rows_published' => 9,
            'rows_orderable' => 2,
            'publisher_revision' => 27,
        ]);

        $report = $this->handshake()->report();

        $this->assertSame(4, $report['refused'], 'A row the register declined is a record to settle, not a read to rerun.');
        $this->assertTrue($report['publisher_gap']);
        $this->assertSame(27, $report['generation']);
        $this->assertSame([], $report['short']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function walked(string $view, PortalFeedOutcome $outcome, array $overrides = []): PortalFeedRun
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

    /** @return list<string> */
    private function views(): array
    {
        return array_merge(...array_values(PortalHydration::PASSES));
    }

    private function date(?CarbonImmutable $moment): string
    {
        return $moment === null ? '' : $moment->format('Y-m-d H:i:s');
    }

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

    private function handshake(): PortalFeedHandshake
    {
        return app(PortalFeedHandshake::class);
    }
}
