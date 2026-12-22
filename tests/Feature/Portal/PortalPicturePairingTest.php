<?php

namespace Tests\Feature\Portal;

use App\Models\PortalFeedRecord;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\BuildsPortalPicture;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * A learner's picture is two rows, so a load cut off between them has to leave neither.
 *
 * The bytes land on a `files` row first and the portrait hangs off it second, and the resting check weighs the file
 * row: bytes filed without the picture beside them read as a portrait already held, so the host is never asked again
 * and the learner keeps no image next to a record that says they do. These cases close the connection between the two
 * writes, then replay the load, since a half picture the next pass cannot see is worse than one that never arrived.
 */
final class PortalPicturePairingTest extends TestCase
{
    use BuildsPortalCatalogue;
    use BuildsPortalDelivery;
    use BuildsPortalPicture;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_load_cut_off_as_the_portrait_is_filed_keeps_neither_half_of_the_picture(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture();
        $this->cutAtPortrait();

        try {
            $this->publishDelivery();
            $this->fail('A write the connection refused reaches the operator instead of settling quietly.');
        } catch (RuntimeException $interrupted) {
            $this->assertStringContainsString('as the portrait was being filed', $interrupted->getMessage());
        }

        $this->assertSame(0, DB::table('files')->count());
        $this->assertSame(0, DB::table('student_photos')->count());
        $this->assertNull(PortalFeedRecord::where('view', 'file_objects')->sole()->target_table);
    }

    #[Test]
    public function the_load_after_an_interrupted_picture_asks_the_host_and_files_both_halves(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture();
        $this->cutAtPortrait();

        try {
            $this->publishDelivery();
        } catch (RuntimeException) {
            // The cut is the setup; what the next pass finds in the registers is the point.
        }

        $this->publishDelivery();

        // Nothing was left to read as a picture already held, so the replay has no reason to spare the host a request.
        $this->assertSame(1, DB::table('files')->count());
        $this->assertSame(1, DB::table('student_photos')->count());
        $this->assertSame('files', PortalFeedRecord::where('view', 'file_objects')->sole()->target_table);
    }

    /**
     * Fail the next write of a learner's portrait, once, as though the connection closed mid-load.
     *
     * The trap is the only way to part the two rows on a server that would otherwise accept both: the file row is
     * written first, so a failure raised on the portrait is exactly the interruption the pair has to survive.
     */
    private function cutAtPortrait(): void
    {
        $open = true;
        DB::listen(function (QueryExecuted $query) use (&$open): void {
            $sql = strtolower($query->sql);
            if (! $open || ! str_contains($sql, 'insert') || ! str_contains($sql, 'student_photos')) {
                return;
            }

            $open = false;

            throw new RuntimeException('the connection closed as the portrait was being filed');
        });
    }
}
