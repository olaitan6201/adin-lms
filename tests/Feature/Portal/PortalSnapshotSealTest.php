<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalFeedUnreadable;
use App\Services\Portal\PortalReader;
use App\Services\Portal\PortalSnapshot;
use App\Services\Portal\PortalSourceSnapshot;
use Generator;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\PortalEngineStandIn;
use Tests\TestCase;

/**
 * Whether the walk opens the read transaction its seals describe, and closes it whatever happened inside.
 *
 * Two seals agree about one snapshot only if the engine handed the pages between them that same snapshot, and
 * PostgreSQL gives a fresh one to every statement at its default isolation. These cases watch the sentence the
 * reader sends rather than the rows behind it, which is what holds a server engine to the rule on the engine-free
 * suite; {@see PortalSnapshotReadTest} asks the same question of a real cluster.
 */
final class PortalSnapshotSealTest extends TestCase
{
    #[Test]
    public function a_walk_opens_its_read_transaction_as_one_snapshot_before_it_reads_anything(): void
    {
        $feed = PortalEngineStandIn::readingAs('pgsql');
        $this->publish($feed);

        $read = 0;
        $reader = app(PortalReader::class);
        [$opened, $closed] = $reader->snapshot('faculties', function (PortalSnapshot $opened, Generator $pages) use (&$read): void {
            foreach ($pages as $page) {
                $read += count($page);
            }
        });

        $statement = PortalSourceSnapshot::after('pgsql');
        $this->assertIsString($statement);
        $this->assertSame(2, $opened->published);
        $this->assertSame($opened->published, $read);
        $this->assertSame($read, $closed->published);

        // Spoken once for a walk that read pages and closed a seal afterwards, and ahead of every read. An
        // isolation level named after the first statement would raise only the reads that came later.
        $this->assertSame(1, $feed->spoken($statement));
        $this->assertSame('statement: '.$statement, $feed->trace[0]);
    }

    #[Test]
    public function a_mysql_walk_is_pinned_ahead_of_the_transaction_it_opens(): void
    {
        $feed = PortalEngineStandIn::readingAs('mysql');
        $this->publish($feed);

        app(PortalReader::class)->snapshot('faculties', function (PortalSnapshot $opened, Generator $pages): void {
            $pages->current();
        });

        // A driver-level BEGIN carries no clause, so the only sentence that can reach this transaction is one the
        // reader says before opening it. Spoken after the open it would describe the next walk instead.
        $statement = PortalSourceSnapshot::before('mysql');
        $this->assertIsString($statement);
        $this->assertSame(1, $feed->spoken($statement));
        $this->assertSame('statement: '.$statement, $feed->trace[0]);
    }

    #[Test]
    public function a_feed_needs_no_statement_the_engine_cannot_answer(): void
    {
        $feed = PortalEngineStandIn::readingAs('sqlite');
        $this->publish($feed);

        $read = 0;
        $reader = app(PortalReader::class);
        [$opened, $closed] = $reader->snapshot('faculties', function (PortalSnapshot $opened, Generator $pages) use (&$read): void {
            foreach ($pages as $page) {
                $read += count($page);
            }
        });

        $this->assertSame($opened->published, $read);
        $this->assertSame(2, $closed->published);
        $this->assertSame(0, $feed->spoken('statement: '));
    }

    #[Test]
    public function a_walk_that_breaks_part_way_leaves_the_feed_holding_nothing(): void
    {
        $feed = PortalEngineStandIn::readingAs('pgsql');
        $this->publish($feed);
        $reader = app(PortalReader::class);

        try {
            $reader->snapshot('faculties', function (PortalSnapshot $opened, Generator $pages): void {
                $pages->current();

                throw new RuntimeException('The registers refused a row.');
            });
            $this->fail('The walk should have stopped where the registers broke.');
        } catch (RuntimeException $broken) {
            $this->assertSame('The registers refused a row.', $broken->getMessage());
        }

        $this->assertSame(0, $feed->transactionLevel(), 'A handle left inside a read transaction pins the publisher snapshot over every walk that follows.');
    }

    #[Test]
    public function a_feed_that_refuses_the_snapshot_sentence_is_the_boundary_that_did_not_answer(): void
    {
        // Two orders the refusal can arrive in: a sentence naming the transaction about to open is spoken ahead of
        // the open, and one naming the transaction already open is spoken after it. Either way the walk stops at the
        // boundary that refused it, and neither order leaves an open for the next read to inherit.
        foreach (['mysql' => 'set transaction', 'pgsql' => 'read only'] as $engine => $needle) {
            $feed = PortalEngineStandIn::readingAs($engine);
            $feed->refuses = $needle;
            $this->publish($feed);

            try {
                app(PortalReader::class)->snapshot('faculties', function (PortalSnapshot $opened, Generator $pages): void {
                    $pages->current();
                });
                $this->fail($engine.' refused the sentence and the walk read on anyway.');
            } catch (PortalFeedUnreadable $refused) {
                $this->assertSame(PortalEngineStandIn::CONNECTION, $refused->connection);
            }

            $this->assertSame(0, $feed->transactionLevel(), $engine.' left its open behind when the sentence broke.');
            $this->assertNotContains('read', $feed->trace, $engine.' read rows under a snapshot it never pinned.');
        }
    }

    #[Test]
    public function a_seal_counts_whole_and_resumable_rows_from_one_read(): void
    {
        $feed = PortalEngineStandIn::readingAs('mysql');
        $feed->table('faculties')->insert([
            ['faculty_code' => 'FAC', 'name' => 'Faculty of Arts', 'source_revision' => 1, 'last_seen_at' => '2026-12-01 09:00:00'],
            ['faculty_code' => '', 'name' => 'A faculty that publishes no code', 'source_revision' => 2, 'last_seen_at' => '2026-12-01 09:00:00'],
        ]);
        $feed->trace = [];

        [$opened, $closed] = app(PortalReader::class)->snapshot('faculties', function (PortalSnapshot $opened, Generator $pages): void {
            // A walk that read no page still answers for two seals, so two reads is one statement each.
        });

        // Counted twice, the whole view and its resumable part could disagree for a reason that has nothing to do
        // with the walk: a publisher committing between the two counts files a gap the load never crossed.
        $this->assertSame(2, $opened->published, 'A row with no complete identifier is still published.');
        $this->assertSame(1, $opened->orderable, 'A row with no complete identifier is not one a walk can resume past.');
        $this->assertSame(2, $feed->spoken('read'));
        $this->assertSame($opened->published, $closed->published);
        $this->assertSame($opened->revision, $closed->revision);
    }

    /** Two faculties under their own replay counters, then a trace that describes only the walk. */
    private function publish(PortalEngineStandIn $feed): void
    {
        $feed->table('faculties')->insert([
            ['faculty_code' => 'FAC', 'name' => 'Faculty of Arts', 'source_revision' => 1, 'last_seen_at' => '2026-12-01 09:00:00'],
            ['faculty_code' => 'SCI', 'name' => 'Faculty of Science', 'source_revision' => 2, 'last_seen_at' => '2026-12-01 09:00:00'],
        ]);
        $feed->trace = [];
    }
}
