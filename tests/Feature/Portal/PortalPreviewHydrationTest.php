<?php

namespace Tests\Feature\Portal;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * What a dry run is allowed to do, which is nothing the load would not have done anyway.
 *
 * An operator reads a preview before letting the feed near the registers, so the counters have to be the ones the
 * load reaches and the registers have to be untouched afterwards, receipts included. The stand opens on an
 * installation whose schools are landed but whose tracks an officer has only just approved: that is the moment a
 * preview is worth taking, and the pass that answers it has work to report.
 */
final class PortalPreviewHydrationTest extends TestCase
{
    use BuildsPortalCatalogue;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_preview_reports_the_counters_the_load_will_reach_and_writes_no_row(): void
    {
        $this->publish();
        $this->approveTracks();
        $sealed = $this->trail();

        $preview = $this->publish(false);

        $this->assertSame(0, DB::table('academic_pathways')->count());
        $this->assertSame(0, DB::table('curricula')->count());
        $this->assertSame(0, DB::table('curriculum_courses')->count());
        $this->assertSame($sealed, $this->trail(), 'A preview files no receipt beside the rows it did not write.');

        $loaded = $this->publish();
        $this->assertSame($loaded->tables()['courses'], $preview->tables()['courses']);
        $this->assertSame($loaded->tables()['course_revisions'], $preview->tables()['course_revisions']);
        $this->assertSame($loaded->tables()['academic_pathways'], $preview->tables()['academic_pathways']);
        $this->assertSame($loaded->tables()['curricula'], $preview->tables()['curricula']);
        $this->assertSame($loaded->tables()['curriculum_courses'], $preview->tables()['curriculum_courses']);
        $this->assertSame($loaded->totals(), $preview->totals());
    }
}
