<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalFeedUnreadable;
use App\Services\Portal\PortalReader;
use App\Services\Portal\PortalSourceSnapshot;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PortalEngineStandIn;
use Tests\TestCase;

/**
 * What the feed calls a server that refuses the walk's own reads.
 *
 * Until handoff item P1 lands, the published views hold their text columns under more than one collation, and a
 * connection told to use a third is refused every comparison the walk sends — while the same column still reads,
 * orders and null-tests happily. That failure is news about this installation's settings rather than about a row the
 * portal sent badly, so it arrives naming the knob to turn or the export to ask about. A walk that could not tell the
 * two apart would blame the registers for a misconfigured connection, and a person reading the receipt would go and
 * re-check the publisher.
 *
 * {@see PortalSnapshotSealTest} covers a refusal raised at the transaction's open.
 */
final class PortalCollationRefusalTest extends TestCase
{
    #[Test]
    public function a_read_the_server_refuses_over_text_collations_names_the_setting_that_broke_it(): void
    {
        $feed = PortalEngineStandIn::readingAs('mysql');
        $feed->refusesRead = 'faculties';

        try {
            app(PortalReader::class)->snapshot('faculties', function (): void {});
            $this->fail('A connection that refused its own comparisons reported a feed that answered.');
        } catch (PortalFeedUnreadable $refused) {
            $this->assertSame(PortalEngineStandIn::CONNECTION, $refused->connection);
            $this->assertStringContainsString('PORTAL_DB_COLLATION', $refused->getMessage());
            $this->assertStringContainsString('P1', $refused->getMessage());
            $this->assertInstanceOf(QueryException::class, $refused->getPrevious());
        }

        // Spoken once and then refused on a read: the open was sound, so this is the walk breaking inside its own
        // transaction — which is exactly the case where a handle left open would pin the publisher snapshot.
        $this->assertSame(1, $feed->spoken(PortalSourceSnapshot::before('mysql')));
        $this->assertContains('read', $feed->trace);
        $this->assertSame(0, $feed->transactionLevel());
    }

    #[Test]
    public function a_read_that_refused_for_another_reason_is_still_the_failure_the_walk_made(): void
    {
        $feed = PortalEngineStandIn::readingAs('mysql');
        $feed->refusesRead = 'faculties';
        $feed->readRefusal = "SQLSTATE[42S02]: Base table or view not found: 1146 Table 'portalro_test.faculties' doesn't exist";

        try {
            app(PortalReader::class)->snapshot('faculties', function (): void {});
            $this->fail('A read that refused went unanswered.');
        } catch (PortalFeedUnreadable $translated) {
            $this->fail('A failure that is not about collations was reported as a misconfigured connection.');
        } catch (QueryException $refused) {
            $this->assertStringContainsString('1146', $refused->getMessage());
        }

        $this->assertSame(0, $feed->transactionLevel(), 'A read that broke on its own terms still owes a closed transaction.');
    }
}
