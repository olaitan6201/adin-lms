<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalHydrationRun;
use App\Services\Portal\PortalReader;
use App\Services\Portal\PortalRow;
use App\Services\Portal\PortalSnapshot;
use App\Services\Portal\PortalViewFeed;
use Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * What a hydration walk knows about the view it read, before its receipt may call the register complete.
 *
 * The seal is taken twice: once inside the read transaction that holds the snapshot, once after it closes.
 * A snapshot cannot observe the publisher moving inside itself, so only the second read answers whether the
 * view stood still, and a walk that found fewer rows than it began with says so rather than going quiet.
 *
 * The walks here are dry runs, and a dry run still reads the receipts: a preview that reported a row as placed
 * when the stored revision already outranks it would promise a load the real one cannot do.
 */
final class PortalSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private PortalReader $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->reader = new PortalReader;
    }

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_walk_that_ends_inside_its_own_snapshot_has_nothing_to_report(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('cohorts', [
            ['cohort_code' => 'C-1', 'label' => 'First', 'status' => 'active'],
            ['cohort_code' => 'C-2', 'label' => 'Second', 'status' => 'active'],
            ['cohort_code' => 'C-3', 'label' => 'Third', 'status' => 'active'],
        ]);

        $read = 0;
        [$opened, $closed] = $this->reader->snapshot('cohorts', function (PortalSnapshot $seal, Generator $pages) use (&$read): void {
            foreach ($pages as $page) {
                $read += count($page);
            }
        });

        $this->assertSame(3, $opened->published);
        $this->assertSame(3, $read);
        $this->assertSame(3, $opened->revision);
        $this->assertSame([], $opened->gaps($closed, $read));
    }

    #[Test]
    public function a_row_beyond_the_contract_is_left_out_of_the_walk_and_named_in_the_receipt(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('cohorts', [
            ['cohort_code' => 'C-1', 'label' => 'Held', 'status' => 'active'],
            ['cohort_code' => '', 'label' => 'Unidentified', 'status' => 'active'],
            ['cohort_code' => 'C-2', 'label' => 'Held too', 'status' => 'active'],
        ]);

        $read = [];
        $feed = new PortalViewFeed($this->reader);
        $run = new PortalHydrationRun(false);
        $feed->walk($run, 'cohorts', function (PortalHydrationRun $placed, PortalRow $row) use (&$read): void {
            $read[] = $row->required('cohort_code');
            $placed->ledger()->count('cohorts', 'skipped');
        });

        $this->assertSame(3, $this->reader->count('cohorts'));
        $this->assertSame(['C-1', 'C-2'], $read);
        $this->assertSame([
            'cohorts: the feed holds 3 rows and the walk can resume past 2, because some publish no complete identifier or carry no replay counter.',
        ], $run->ledger()->exceptions());
    }

    #[Test]
    public function a_row_that_carries_no_replay_counter_is_left_out_of_the_walk_instead_of_stopping_it(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('cohorts', [
            ['cohort_code' => 'C-1', 'label' => 'Unnumbered', 'status' => 'active', 'source_revision' => null],
            ['cohort_code' => 'C-2', 'label' => 'Held', 'status' => 'active'],
            ['cohort_code' => 'C-3', 'label' => 'Held too', 'status' => 'active'],
        ]);

        $read = [];
        $feed = new PortalViewFeed($this->reader);
        $run = new PortalHydrationRun(false);
        $feed->walk($run, 'cohorts', function (PortalHydrationRun $placed, PortalRow $row) use (&$read): void {
            $read[] = $row->required('cohort_code');
            $placed->ledger()->count('cohorts', 'skipped');
        });

        // Each page is resumed from the counter of the last row of the one before it, so a row that publishes none
        // would break the load as soon as it reached the front of a page. A counter is part of what a walk resumes
        // from, and a row without one is reported beside a row without an identifier.
        $this->assertSame(3, $this->reader->count('cohorts'));
        $this->assertSame(['C-2', 'C-3'], $read);
        $this->assertSame([
            'cohorts: the feed holds 3 rows and the walk can resume past 2, because some publish no complete identifier or carry no replay counter.',
        ], $run->ledger()->exceptions());
    }

    #[Test]
    public function a_publisher_that_moved_while_the_walk_read_leaves_the_load_partial(): void
    {
        $opened = new PortalSnapshot('courses', 3, 3, 7);
        $closed = new PortalSnapshot('courses', 4, 4, 8);

        $this->assertSame([
            'courses: the publisher moved while the walk read (3 rows at revision 7, 4 at revision 8), so this load is partial and a replay is needed.',
        ], $opened->gaps($closed, 3));
    }

    #[Test]
    public function a_walk_that_stopped_short_of_its_own_snapshot_names_the_rows_it_left(): void
    {
        $seal = new PortalSnapshot('courses', 5, 5, 9);

        $this->assertSame([
            'courses: the snapshot held 5 rows and the walk read 3, so it stopped short of the records it began with.',
        ], $seal->gaps($seal, 3));
    }

    #[Test]
    public function a_feed_that_cannot_be_dialled_refuses_the_snapshot_before_trying_to(): void
    {
        try {
            $this->reader->snapshot('faculties', function (PortalSnapshot $seal, Generator $pages): void {
                $this->fail('A feed with no connection must not reach a walk.');
            });
            $this->fail('A feed with no connection must refuse the snapshot.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('is not defined', $exception->getMessage());
        }
    }
}
