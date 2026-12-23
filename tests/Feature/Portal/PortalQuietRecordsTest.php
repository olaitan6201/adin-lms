<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalReceipts;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The records a snapshot stopped naming, read from the receipts the walk before it left.
 *
 * A published view says nothing when it drops a row, so the feed answers the absence from what it holds: a record an
 * earlier load placed that this walk never read stopped being exported. Reading the receipts rather than weighing
 * counts is what makes the answer a name instead of a suspicion — a view that lost one record and gained another ties
 * even on a count and says nothing at all, which is the shape a retiring institution actually produces. It is also
 * what keeps a declined row off the list: a record the walk read and refused was still exported, and the load that
 * took its bytes is a different walk from the one that last read it.
 *
 * {@see PortalFeedShortfallTest} covers the one shortfall a walk reports about its own rows.
 */
final class PortalQuietRecordsTest extends TestCase
{
    use BuildsPortalReceipts;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_view_that_lost_one_record_and_gained_another_still_names_the_one_it_lost(): void
    {
        $this->publishFaculties();
        $this->hydrate();

        PortalFeed::stopExporting('faculties', ['faculty_code' => 'FBA']);
        PortalFeed::insert('faculties', [['faculty_code' => 'FSH', 'name' => 'Faculty of Science', 'status' => 'active']]);
        $ledger = $this->hydrate();

        // Two records held, two rows published: a count finds no difference, so the quiet faculty used to go unreported.
        $quiet = 'faculties FBA: the registers hold this record and this snapshot no longer exports it; nothing was removed.';
        $run = $this->runs('faculties')->last();
        $this->assertSame([$quiet], $ledger->exceptions());
        $this->assertSame([$quiet], $run->gaps);
        $this->assertSame(PortalFeedOutcome::Partial, $run->outcome);

        // The register keeps the retired faculty and the receipt line that names it, still read by the walk that took it.
        $this->assertSame(3, DB::table('faculties')->count());
        $this->assertSame('Faculty of Business', DB::table('faculties')->where('code', 'FBA')->value('name'));
        $this->assertSame((string) $this->runs('faculties')->first()->id, (string) $this->facultyLine('FBA')->last_read_run_id);
    }

    #[Test]
    public function a_record_the_walk_declined_is_not_reported_as_having_stopped_being_exported(): void
    {
        $this->publishFaculties();
        $this->hydrate();

        PortalFeed::republish('faculties', ['faculty_code' => 'FBA'], ['name' => 'Faculty of Business and Management']);
        $this->hydrate();
        $this->rewind('FBA', 1);
        PortalFeed::republish('faculties', ['faculty_code' => 'FOC'], ['status' => 'inactive']);

        $ledger = $this->hydrate();

        // One row arrives behind the revision the feed already took and one carries a status the registers cannot hold.
        // Both were exported, so neither went quiet: the walk read them and its receipts say so.
        $this->assertSame([], $this->runs('faculties')->last()->gaps);
        $this->assertSame(2, $ledger->refusals());
        $this->assertStringContainsString('so the register stands', $ledger->exceptions()[0]);
        $this->assertStringContainsString('which these registers cannot hold', $ledger->exceptions()[1]);

        // Refusing a row leaves the load that took its bytes named by run_id and moves only the read marker: the
        // second walk is the one both records were last taken by, and the third read them without taking either.
        $walks = $this->runs('faculties')->values();
        $reader = (string) $walks->last()->id;
        $this->assertSame((string) $walks[1]->id, (string) $this->facultyLine('FBA')->run_id);
        $this->assertSame((string) $walks[1]->id, (string) $this->facultyLine('FOC')->run_id);
        $this->assertSame($reader, (string) $this->facultyLine('FBA')->last_read_run_id);
        $this->assertSame($reader, (string) $this->facultyLine('FOC')->last_read_run_id);
    }

    #[Test]
    public function records_beyond_the_ones_the_run_has_room_to_name_are_counted_rather_than_listed(): void
    {
        $this->publishFaculties();
        $this->publishSciences();
        $this->hydrate();

        foreach (['FBA', 'FSH', 'FLW', 'FAS', 'FEN', 'FAG'] as $code) {
            PortalFeed::stopExporting('faculties', ['faculty_code' => $code]);
        }

        $this->hydrate();
        $gaps = $this->runs('faculties')->last()->gaps;

        // Six of the seven records went quiet, so five are named and the sixth is carried on the count rather than
        // written into the run beside every other record an institution retires at once.
        $this->assertCount(6, $gaps);
        $this->assertSame('faculties: 1 more record the feed placed stopped being exported; nothing was removed.', $gaps[5]);
        $this->assertCount(5, array_filter($gaps, fn (string $gap): bool => str_contains($gap, 'no longer exports it')));
        $this->assertSame(7, DB::table('faculties')->count());
    }

    #[Test]
    public function a_preview_files_no_reads_and_so_reports_nothing_as_gone_quiet(): void
    {
        $this->publishFaculties();
        $this->hydrate();
        PortalFeed::stopExporting('faculties', ['faculty_code' => 'FBA']);

        $ledger = $this->hydrate(false);

        // A preview seals no run and notes no read, so the shortfall a writing load would report is news a preview has
        // no receipt to prove — and the line still names the load that last took the record rather than the dry run.
        $quiet = array_values(array_filter($ledger->exceptions(), fn (string $reason): bool => str_contains($reason, 'no longer exports')));
        $this->assertSame([], $quiet);
        $this->assertSame((string) $this->runs('faculties')->sole()->id, (string) $this->facultyLine('FBA')->last_read_run_id);
    }

    /** The publisher's counter for one faculty moved back beneath the revision the feed already accepted. */
    private function rewind(string $code, int $revision): void
    {
        DB::connection(PortalFeed::CONNECTION)->table('faculties')->where('faculty_code', $code)->update(['source_revision' => $revision]);
    }

    private function publishSciences(): void
    {
        PortalFeed::insert('faculties', [
            ['faculty_code' => 'FSH', 'name' => 'Faculty of Science', 'status' => 'active'],
            ['faculty_code' => 'FLW', 'name' => 'Faculty of Law', 'status' => 'active'],
            ['faculty_code' => 'FAS', 'name' => 'Faculty of Arts', 'status' => 'active'],
            ['faculty_code' => 'FEN', 'name' => 'Faculty of Engineering', 'status' => 'active'],
            ['faculty_code' => 'FAG', 'name' => 'Faculty of Agriculture', 'status' => 'active'],
        ]);
    }
}
