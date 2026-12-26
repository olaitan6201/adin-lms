<?php

namespace Tests\Feature\Portal;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GatePortal;
use Tests\TestCase;

/**
 * What the feed account holds, asked of the engine that has to enforce it.
 *
 * The application boundary in {@see PortalFeedBoundaryTest} refuses a connection that is not the approved feed
 * database, but a boundary the code checks is only as strong as the account it dials: an account that could write
 * the view, add an object or hand its select to someone else would make every one of those checks a policy
 * statement rather than a limit. {@see GatePortal} builds the feed the way the institution publishes it — a view
 * over a table the portal owns, granted to a second account holding that grant and nothing else — so the refusals
 * below are the engine's own words, not a fixture agreeing with them.
 *
 * That the view is readable at all, and the table beneath it is not, is proved beside these in
 * {@see PortalSnapshotReadTest}.
 */
#[Group('portal-engine')]
final class PortalFeedAccountTest extends TestCase
{
    use GatePortal;

    protected function tearDown(): void
    {
        $this->dropPortalFeed();

        parent::tearDown();
    }

    #[Test]
    public function the_feed_account_cannot_write_through_the_view_it_reads(): void
    {
        $this->openPortalFeed();
        $this->publishFaculties(1);

        $this->assertRefused(
            "insert into {$this->feedView()} (faculty_code, name, status, source_revision, last_seen_at) values ('FAC900', 'A written faculty', 'active', 900, '2026-12-01 09:00:00')",
            'the published view',
        );
        $this->assertRefused("update {$this->feedView()} set name = 'A renamed faculty' where faculty_code = 'FAC001'", 'the published view');
        $this->assertRefused("delete from {$this->feedView()} where faculty_code = 'FAC001'", 'the published view');

        $this->assertSame(1, $this->feedCount(self::VIEW), 'The feed account changed a record the portal publishes.');
    }

    #[Test]
    public function the_feed_account_cannot_change_the_shape_of_the_feed(): void
    {
        $this->openPortalFeed();
        $this->publishFaculties(1);

        $this->assertRefused("create table {$this->named('portal_spare')} (faculty_code text)", 'a new table beside the feed');
        $this->assertRefused("drop view {$this->feedView()}", 'the published view');
        $this->assertRefused("drop table {$this->feedTable()}", 'the table the portal owns');

        $this->assertSame(1, $this->feedCount(self::VIEW), 'The feed account rearranged the objects it reads.');
    }

    #[Test]
    public function the_feed_account_cannot_widen_its_own_reach(): void
    {
        $this->openPortalFeed();
        $this->publishFaculties(1);
        $this->attemptReach();

        $this->assertRefused("select count(*) from {$this->feedTable()}", 'the table beneath the published view');
        $this->assertSame(1, $this->feedCount(self::VIEW), 'The feed account changed a record it was meant to only read.');
    }

    /**
     * Say the two sentences that would widen the account's reach, then let the caller read whether anything moved.
     *
     * The engines refuse an unauthorised grant differently, and both answers are a refusal: MySQL errors on the
     * statement, while PostgreSQL completes it with a warning and grants nothing at all. So the claim this test
     * makes is about the account's reach after the attempt, which is what the application would be able to do
     * with a leaked credential, rather than about which words the server chose.
     */
    private function attemptReach(): void
    {
        $holder = $this->grantee((string) env('PORTAL_GATE_ROLE'));
        foreach ([
            "grant select on {$this->grantable(self::BASE)} to $holder",
            "grant select on {$this->grantable(self::VIEW)} to $holder with grant option",
        ] as $sentence) {
            try {
                DB::connection(self::FEED)->statement($sentence);
            } catch (QueryException) {
                // MySQL's spelling of no. PostgreSQL's is the warning the statement carries instead.
            }
        }
    }

    /**
     * Ask the feed account for something it was never granted and read back the engine's own refusal.
     *
     * Each sentence is attempted on its own rather than in one batch: an engine that stopped at the first refusal
     * would leave the remaining doors unasked, and the point of the run is that no way from the feed account to a
     * portal write was left open.
     */
    private function assertRefused(string $sentence, string $object): void
    {
        try {
            DB::connection(self::FEED)->statement($sentence);
        } catch (QueryException $refused) {
            $message = $refused->getMessage();
            $spelling = array_filter($this->privilegeRefusal(), fn (string $words): bool => str_contains($message, $words));
            $this->assertNotEmpty(
                $spelling,
                "The feed account was stopped from changing {$object}, but not by a missing grant: $message",
            );

            return;
        }

        $this->fail("The feed account was allowed to change {$object}.");
    }
}
