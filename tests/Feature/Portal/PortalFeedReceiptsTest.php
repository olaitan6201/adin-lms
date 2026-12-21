<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedOutcome;
use App\Models\PortalFeedRecord;
use App\Models\PortalFeedRun;
use App\Services\Portal\PortalHydrationLedger;
use App\Services\Portal\PortalHydrationRun;
use App\Services\Portal\PortalReader;
use App\Services\Portal\PortalRow;
use App\Services\Portal\PortalViewFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\BuildsPortalReceipts;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * What a hydration run says about itself afterwards, and the promise that it says it truthfully.
 *
 * The registers cannot answer whether a load finished: a row that moved and a row that stood still look alike,
 * and a replay that changed nothing leaves no audit entry at all. The run row is that operational record, so
 * every case here asks whether it describes what actually happened to the data beside it — including the loads
 * that were capped, previewed or stopped mid-batch, and the records the feed fell quiet about, which are the ones
 * a count alone would misreport.
 *
 * {@see PortalFeedLinesTest} covers the per-row half of the same receipt.
 */
final class PortalFeedReceiptsTest extends TestCase
{
    use BuildsPortalReceipts;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_load_reports_the_view_it_walked_and_how_far_it_reached(): void
    {
        $this->publishFaculties();

        $this->hydrate();

        $run = $this->runs('faculties')->sole();
        $this->assertSame(PortalHydrationLedger::SUBJECT, $run->source);
        $this->assertSame(PortalFeedOutcome::Completed, $run->outcome);
        $this->assertSame(2, $run->rows_published);
        $this->assertSame(2, $run->rows_orderable);
        $this->assertSame(2, $run->rows_read);
        $this->assertSame(0, $run->rows_refused);
        $this->assertSame([], $run->gaps);
        $this->assertNotNull($run->sealed_at);
        $this->assertNull($run->cap);
    }

    #[Test]
    public function a_view_the_feed_left_empty_still_reports_a_finished_run(): void
    {
        PortalFeed::boot();

        $this->hydrate();

        // A view an unconfigured setting keeps the feed away from is walked by nothing and so receipts nothing,
        // which is the honest shape of `file_objects` without a media host rather than a run that reads no rows.
        $this->assertSame(0, PortalFeedRun::where('view', 'file_objects')->count());
        $this->assertGreaterThan(0, PortalFeedRun::count());
        $this->assertSame(PortalFeedRun::count(), PortalFeedRun::where('outcome', PortalFeedOutcome::Completed->value)->count());
        $this->assertSame(0, $this->runs('faculties')->sole()->rows_read);
        $this->assertSame(0, PortalFeedRecord::count());
    }

    #[Test]
    public function a_preview_reports_nothing_because_it_promised_nothing(): void
    {
        $this->publishFaculties();

        $this->hydrate(writes: false);

        $this->assertSame(0, PortalFeedRun::count());
        $this->assertSame(0, PortalFeedRecord::count());
        $this->assertSame(0, DB::table('faculties')->count());
    }

    #[Test]
    public function a_load_the_operator_capped_is_partial_and_does_not_claim_a_complete_run(): void
    {
        $this->publishFaculties();

        $this->hydrate(limit: 1);

        $capped = $this->runs('faculties')->sole();
        $this->assertSame(1, $capped->cap);
        $this->assertSame(1, $capped->rows_read);
        $this->assertSame(PortalFeedOutcome::Partial, $capped->outcome);
        $this->assertSame(1, PortalFeedRecord::where('view', 'faculties')->count());
        $this->assertNull($this->facultyLine('FOC')->complete_run_id);

        $this->hydrate();

        // The capped run left FOC's line pointing at nothing; the full run that followed placed FBA as well, so
        // both lines now name a complete load and neither still carries the partial one.
        $this->assertSame(2, PortalFeedRecord::where('view', 'faculties')->count());
        $this->assertSame(0, PortalFeedRecord::where('view', 'faculties')->whereNull('complete_run_id')->count());
        $this->assertSame((string) $this->runs('faculties')->last()->id, (string) $this->facultyLine('FOC')->complete_run_id);
    }

    #[Test]
    public function a_walk_stopped_mid_batch_keeps_its_committed_batches_and_names_the_one_that_did_not_finish(): void
    {
        $this->publishFaculties();
        $this->publishCohorts();

        $feed = new PortalViewFeed(new PortalReader);
        $run = new PortalHydrationRun(true);
        $feed->walk($run, 'faculties', function (PortalHydrationRun $placed, PortalRow $row): void {
            $placed->place($row->view, 'faculties', ['code' => $row->required('faculty_code')], ['name' => $row->required('name')]);
        });

        try {
            $feed->walk($run, 'cohorts', function (PortalHydrationRun $placed, PortalRow $row): void {
                $placed->place($row->view, 'entry_cohorts', ['code' => $row->required('cohort_code')], ['label' => $row->required('label')]);
                if ($row->required('cohort_code') === 'FT-2027') {
                    throw new RuntimeException('the desk stopped the load');
                }
            });
            $this->fail('A writer that throws must reach the operator through the run.');
        } catch (RuntimeException $thrown) {
            $this->assertSame('the desk stopped the load', $thrown->getMessage());
        }

        // The cohort the failing batch placed never committed, and neither did its receipt line: a receipt may
        // only name a record the LMS holds. The faculties batch it followed stands untouched, and the failed run
        // counts the rows its committed batches reached rather than the ones it had merely read.
        $this->assertSame(2, DB::table('faculties')->count());
        $this->assertSame(2, PortalFeedRecord::where('view', 'faculties')->count());
        $this->assertSame(0, DB::table('entry_cohorts')->count());
        $this->assertSame(0, PortalFeedRecord::where('view', 'cohorts')->count());

        $failed = $this->runs('cohorts')->sole();
        $this->assertSame(PortalFeedOutcome::Failed, $failed->outcome);
        $this->assertNotNull($failed->sealed_at);
        $this->assertSame(['the desk stopped the load'], $failed->gaps);
        $this->assertSame(0, $failed->rows_read);
    }

    #[Test]
    public function a_record_the_feed_stopped_exporting_stays_in_the_register_and_is_reported(): void
    {
        $this->publishFaculties();
        $this->hydrate();

        PortalFeed::stopExporting('faculties', ['faculty_code' => 'FBA']);
        $ledger = $this->hydrate();

        // A row the publisher stopped exporting is news about the export, not permission to delete: the faculty
        // and the receipt line the earlier load placed both stand, and the run says the feed went quiet about it.
        $this->assertSame(2, DB::table('faculties')->count());
        $this->assertSame(2, PortalFeedRecord::where('view', 'faculties')->count());
        $this->assertSame('Faculty of Business', DB::table('faculties')->where('code', 'FBA')->value('name'));
        $this->assertSame((string) $this->runs('faculties')->first()->id, (string) $this->facultyLine('FBA')->run_id);

        $quiet = 'faculties: the registers hold 2 records the feed has placed and this snapshot publishes 1, so 1 record stopped being exported; nothing was removed.';
        $run = $this->runs('faculties')->last();
        $this->assertSame(1, $run->rows_read);
        $this->assertSame(PortalFeedOutcome::Partial, $run->outcome);
        $this->assertSame([$quiet], $ledger->exceptions());
        $this->assertSame([$quiet], $run->gaps);
    }

    #[Test]
    public function a_row_the_writer_reported_is_counted_among_the_refused(): void
    {
        $this->publishFaculties();
        PortalFeed::insert('departments', [
            ['department_code' => 'CSC', 'faculty_code' => 'FOC', 'name' => 'Computer Science'],
            ['department_code' => 'PHY', 'faculty_code' => 'ZZZ', 'name' => 'Physics'],
        ]);
        $feed = new PortalViewFeed(new PortalReader);
        $run = new PortalHydrationRun(true);

        $feed->walk($run, 'faculties', function (PortalHydrationRun $placed, PortalRow $row): void {
            $key = ['code' => $row->required('faculty_code')];
            $placed->place($row->view, 'faculties', $key, ['name' => $row->required('name')]);
        });

        $feed->walk($run, 'departments', function (PortalHydrationRun $placed, PortalRow $row) use ($feed): void {
            $faculty = $feed->refer($placed, $row, 'faculties', ['code' => $row->required('faculty_code')]);
            if ($faculty === null) {
                return;
            }

            $key = ['code' => $row->required('department_code')];
            $placed->place($row->view, 'departments', $key, ['faculty_id' => $faculty, 'name' => $row->required('name')], ['faculty_id']);
        });

        // PHY was read, named in the run's refusals and placed nowhere. A count that only notices the rows the
        // walk declined before it called a writer reports a load that refused nothing, and the operator reading
        // this run has no way to learn that the portal published a department hanging off a faculty it never sent.
        $this->assertSame(1, DB::table('departments')->count());
        $this->assertCount(1, $run->ledger()->exceptions());
        $this->assertSame(2, $this->runs('departments')->sole()->rows_read);
        $this->assertSame(1, $this->runs('departments')->sole()->rows_refused);
    }

    private function publishCohorts(): void
    {
        PortalFeed::insert('cohorts', [
            ['cohort_code' => 'FT-2026', 'label' => '2026 Full-time', 'status' => 'active'],
            ['cohort_code' => 'FT-2027', 'label' => '2027 Full-time', 'status' => 'active'],
        ]);
    }
}
