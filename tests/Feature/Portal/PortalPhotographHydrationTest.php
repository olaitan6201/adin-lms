<?php

namespace Tests\Feature\Portal;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The picture a learner's record carries, read out of the portal onto this installation's own media store.
 *
 * A published link is a claim about where bytes are, not an instruction to send a request there, so these tests
 * hold the two halves apart: the address is weighed against the configured host before anything is asked for, and
 * the bytes are weighed against what a learner picture can be before anything is written.
 */
final class PortalPhotographHydrationTest extends TestCase
{
    use BuildsPortalCatalogue;
    use BuildsPortalDelivery;
    use RefreshDatabase;

    private const string HOST = 'eportal.test';

    private const string PATH = '/storage/pictures/FILE-0001.jpg';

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
        $this->assertSame($this->token(), $file->checksum);
        $this->assertSame($this->learner('STU-000001'), $photo->student_id);
        $this->assertStringStartsWith('/9j/', $photo->jpeg_base64, 'The stored bytes are the normalised JPEG, not the portal row.');
        $this->assertSame(1, $ledger->tables()['files']['created']);
        $this->assertSame(1, $ledger->tables()['student_photos']['created']);
    }

    #[Test]
    public function a_link_the_portal_wrote_to_another_host_is_refused_without_a_request(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture('https://elsewhere.test/storage/pictures/FILE-0001.jpg');

        $ledger = $this->publishDelivery();

        $this->assertSame(0, DB::table('files')->count());
        $this->assertSame(0, DB::table('student_photos')->count());
        $this->assertStringContainsString('not an address this feed will be sent to', $this->exceptionAbout($ledger, 'FILE-0001'));
        Http::assertSentCount(0);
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
        Http::assertSentCount(0);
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
    public function a_picture_already_held_under_the_published_token_is_left_alone(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture();
        $this->publishDelivery();
        $sealed = $this->trail();

        $again = $this->publishDelivery();
        $counts = $again->tables()['files'] ?? [];

        $this->assertSame(0, ($counts['created'] ?? 0) + ($counts['updated'] ?? 0));
        $this->assertSame(1, $counts['skipped'] ?? 0);
        $this->assertSame($sealed, $this->trail());
        $this->assertSame(1, DB::table('student_photos')->count());
        Http::assertSentCount(1, 'A token the registers already hold asks the portal for nothing.');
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

    /**
     * The host the feed is allowed to read from, serving every path behind it as a picture.
     */
    private function allow(): void
    {
        $this->serve($this->jpeg());
    }

    /**
     * @param  string  $bytes  what the portal answers for the published link
     */
    private function serve(string $bytes): void
    {
        config(['portal.media_host' => self::HOST]);
        Http::fake([
            'https://'.self::HOST.'*' => Http::response($bytes, 200),
        ]);
    }

    private function publishPicture(string $link = 'https://'.self::HOST.self::PATH, string $mime = 'image/jpeg', int $bytes = 4096): void
    {
        PortalFeed::republish('students', ['student_code' => 'STU-000001'], ['photo_file_key' => 'FILE-0001']);
        PortalFeed::insert('file_objects', [$this->object('FILE-0001', 'FILE-0001.jpg', $mime, $bytes, $link)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function object(string $key, string $name, string $mime, int $bytes = 4096, ?string $link = null): array
    {
        return [
            'file_key' => $key,
            'file_name' => $name,
            'mime_type' => $mime,
            'byte_size' => $bytes,
            'sha256' => $this->token(),
            'download_url' => $link ?? 'https://'.self::HOST.'/storage/pictures/'.$key.'.jpg',
            'updated_at' => '2026-12-01 09:00:00',
        ];
    }

    /**
     * The portal's change token for the object: a digest of its path and timestamp, so a replay that finds it
     * unchanged has nothing to fetch.
     */
    private function token(): string
    {
        return hash('sha256', self::PATH.'|2026-12-01 09:00:00');
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(64, 64);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }
}
