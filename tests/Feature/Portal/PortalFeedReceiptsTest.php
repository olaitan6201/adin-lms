<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedOutcome;
use App\Models\PortalFeedRecord;
use App\Models\PortalFeedRun;
use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalReceipts;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * What a hydration run says about itself afterwards, and the promise that it says it truthfully.
 *
 * The registers cannot answer whether a load finished: a row that moved and a row that stood still look alike,
 * and a replay that changed nothing leaves no audit entry at all. The run row is that operational record, so
 * every case here asks whether it describes what actually happened to the data beside it, including the loads an
 * operator capped and the ones that promised nothing.
 *
 * {@see PortalFeedLinesTest} covers the per-row half of the same receipt, and {@see PortalFeedShortfallTest} the
 * runs that came back short.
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
}
