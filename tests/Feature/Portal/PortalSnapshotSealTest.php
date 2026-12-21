<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalReader;
use App\Services\Portal\PortalSnapshot;
use App\Services\Portal\PortalSourceSnapshot;
use Generator;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PortalEngineStandIn;
use Tests\TestCase;

/**
 * Whether the walk opens the read transaction its seals describe.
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

        $statement = PortalSourceSnapshot::statement('pgsql');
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
