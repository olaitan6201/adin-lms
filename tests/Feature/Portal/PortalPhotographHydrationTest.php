<?php

namespace Tests\Feature\Portal;

use App\Models\PortalFeedRecord;
use App\Models\PortalFeedRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\BuildsPortalPicture;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The picture a learner's record carries, read out of the portal onto this installation's own media store.
 *
 * A published file view describes every object the institution stores, and the registers only have somewhere for
 * a learner's picture to land. These tests weigh what the pass leaves out — an application slip nobody points at,
 * bytes that cannot be a picture — against what it writes, since a load that silently drops both reads the same.
 */
final class PortalPhotographHydrationTest extends TestCase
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
    public function a_picture_the_portal_links_on_the_configured_host_lands_on_the_learners_record(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture();

        $ledger = $this->publishDelivery();
        $file = DB::table('files')->sole();
        $photo = DB::table('student_photos')->sole();

        $this->assertSame('portal:FILE-0001', $file->object_key);
        $this->assertSame('FILE-0001.jpg', $file->filename);
        $this->assertSame('image/jpeg', $file->media_type);
        $this->assertSame('validated', $file->validation_status);
        $this->assertNotNull($file->size_bytes);
        $this->assertSame($this->learner('STU-000001'), $photo->student_id);
        $this->assertStringStartsWith('/9j/', $photo->jpeg_base64, 'The stored bytes are the normalised JPEG, not the portal row.');
        $this->assertSame(1, $ledger->tables()['files']['created']);
        $this->assertSame(1, $ledger->tables()['student_photos']['created']);
    }

    #[Test]
    public function an_object_the_portal_publishes_as_another_kind_is_reported_rather_than_stored(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture(mime: 'application/pdf', bytes: 900_000);

        $ledger = $this->publishDelivery();

        $this->assertSame(0, DB::table('files')->count());
        $this->assertStringContainsString('a learner picture here is a JPEG inside 256 KiB', $this->exceptionAbout($ledger, 'FILE-0001'));
        Http::assertSentCount(0, 'A row that declares itself unfit costs no request.');
    }

    #[Test]
    public function bytes_that_are_not_a_picture_are_reported_and_the_object_is_left_out(): void
    {
        $this->serve('not an image at all');
        $this->publishDelivery();
        $this->publishPicture();

        $ledger = $this->publishDelivery();

        $this->assertSame(0, DB::table('files')->count());
        $this->assertSame(0, DB::table('student_photos')->count());
        $this->assertStringContainsString('not a JPEG under 256 KiB', $this->exceptionAbout($ledger, 'FILE-0001'));
    }

    #[Test]
    public function an_object_no_learner_hangs_a_picture_on_is_passed_over(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture();
        PortalFeed::insert('file_objects', [$this->object('FILE-9999', 'statement.pdf', 'application/pdf')]);

        $ledger = $this->publishDelivery();

        // The view publishes every object the portal stores; only the one a learner points at has a register to
        // land in, and the rest are left out without a line each, which would bury what an officer can act on.
        $this->assertSame(1, DB::table('files')->count());
        $this->assertSame('portal:FILE-0001', DB::table('files')->value('object_key'));
        $this->assertSame([], $this->refusalsFor($ledger, 'FILE-9999'));
    }

    #[Test]
    public function a_preview_reads_the_picture_and_writes_no_register(): void
    {
        $this->allow();
        $this->stageFeed();
        $this->publishPicture();

        $preview = $this->publishDelivery(false);

        $this->assertSame(0, DB::table('files')->count());
        $this->assertSame(0, DB::table('student_photos')->count());
        $this->assertSame(0, $this->trail());

        $loaded = $this->publishDelivery();
        $this->assertSame($loaded->tables()['files'], $preview->tables()['files']);
        $this->assertSame($loaded->tables()['student_photos'], $preview->tables()['student_photos']);
    }

    #[Test]
    public function an_installation_that_names_no_media_host_reports_a_picture_it_cannot_read(): void
    {
        config(['portal.media_host' => null]);
        $this->publishDelivery();
        $this->publishPicture();

        $ledger = $this->publishDelivery();

        $this->assertSame(0, DB::table('files')->count());
        $this->assertStringContainsString('PORTAL_MEDIA_HOST names no host', $this->exceptionAbout($ledger, 'file_objects'));
        $this->assertStringContainsString('a picture for 1 learner', $this->exceptionAbout($ledger, 'file_objects'));
        $this->assertCount(1, $this->refusalsFor($ledger, 'file_objects'), 'One line names the setting, not one per learner.');
        Http::assertSentCount(0);
    }

    #[Test]
    public function an_institution_mark_is_named_for_the_desk_that_sets_it(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture();
        PortalFeed::insert('institution', [[
            'institution_code' => 'ADIN', 'legal_name' => 'Adin Open University', 'displayed_name' => 'Adin',
            'logo_file_key' => 'FILE-0002',
        ]]);

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString('an officer sets on the operations desk', $this->exceptionAbout($ledger, 'FILE-0002'));
        $this->assertSame(0, DB::table('files')->where('object_key', 'portal:FILE-0002')->count());
    }

    #[Test]
    public function the_receipt_line_for_a_held_picture_names_the_file_it_became(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture();

        $this->publishDelivery();
        $line = PortalFeedRecord::where('view', 'file_objects')->sole();

        // The bytes are fetched after the walk released the portal's snapshot, so the line the batch sealed is
        // opened again before they land. A file the registers hold whose receipt names no record reads as a row
        // the feed never placed, which is the state a later replay would then re-ask the host about.
        $this->assertSame('files', $line->target_table);
        $this->assertSame((string) DB::table('files')->sole()->id, $line->target_id);
        $this->assertSame(PortalFeedRun::where('view', 'file_objects')->value('id'), $line->run_id);
    }

    #[Test]
    public function a_picture_the_host_does_not_serve_is_counted_as_a_row_the_load_refused(): void
    {
        $this->serveNothing();
        $this->publishDelivery();
        $this->publishPicture();

        $this->publishDelivery();
        $run = PortalFeedRun::where('view', 'file_objects')->sole();

        // The refusal happens outside every batch, where the walk's own counting has already closed: a run that
        // reports a quiet register while the ledger names a picture nobody served hides the gap from the desk.
        $this->assertSame(1, $run->rows_read);
        $this->assertSame(1, $run->rows_refused);
        $this->assertNull(PortalFeedRecord::where('view', 'file_objects')->sole()->target_table);
    }
}
