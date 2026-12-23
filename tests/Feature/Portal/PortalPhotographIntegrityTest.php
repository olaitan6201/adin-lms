<?php

namespace Tests\Feature\Portal;

use App\Models\PortalFeedRecord;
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
 * What the picture register says it knows about a learner's bytes, and what makes it ask again.
 *
 * The file view publishes a `sha256` column, but the view spells it over the object's stored path and its
 * timestamp, so it answers whether the portal published the row again and nothing about the bytes behind it. A
 * register that filed that value as a checksum would report a fingerprint nobody weighed. These tests hold the two
 * halves apart: the token and the receipt decide whether to fetch, and the digest comes from the bytes kept.
 */
final class PortalPhotographIntegrityTest extends TestCase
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
    public function the_fingerprint_beside_a_picture_describes_the_bytes_held_rather_than_the_token_published(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture();

        $this->publishDelivery();
        $file = DB::table('files')->sole();
        $held = $this->held();

        $this->assertSame(hash('sha256', $held), $file->checksum, 'The digest describes what these registers keep.');
        $this->assertSame(strlen($held), (int) $file->size_bytes);
        $this->assertNotSame($this->token(), $file->checksum, 'A path and a moment are not a fingerprint of the picture.');
    }

    #[Test]
    public function a_picture_the_publisher_has_not_moved_is_left_alone_without_a_request(): void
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
        Http::assertSentCount(1, 'A token the registers already answer for asks the media host for nothing.');
    }

    #[Test]
    public function a_picture_the_portal_publishes_again_is_read_again_and_filed_under_its_own_digest(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture();
        $this->publishDelivery();
        $kept = $this->held();

        $this->republishPicture('2026-12-05 08:00:00');
        // Re-stubbing restarts the request count, so the figure below covers the run that followed the moved token.
        $this->serve($this->jpeg(32));
        $ledger = $this->publishDelivery();
        $held = $this->held();

        $this->assertNotSame($kept, $held, 'The portal published a different picture, and the register holds it.');
        $this->assertSame(1, $ledger->tables()['files']['updated']);
        $this->assertSame(hash('sha256', $held), DB::table('files')->value('checksum'));
        $this->assertSame(strlen($held), (int) DB::table('files')->value('size_bytes'));
        Http::assertSentCount(1, 'A moved token is the reason to ask, which is all it can be.');
    }

    #[Test]
    public function a_picture_once_filed_under_the_published_token_is_read_until_it_holds_a_digest(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture();
        $this->publishDelivery();
        DB::table('files')->update(['checksum' => $this->token(), 'size_bytes' => 4096]);

        $ledger = $this->publishDelivery();
        $held = $this->held();

        $this->assertSame(1, $ledger->tables()['files']['updated']);
        $this->assertSame(hash('sha256', $held), DB::table('files')->value('checksum'));
        Http::assertSentCount(2, 'A stored value that only repeats the token weighs nothing, so the bytes are asked for again.');
    }

    #[Test]
    public function a_picture_the_receipts_no_longer_answer_for_is_asked_about_again(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture();
        $this->publishDelivery();
        PortalFeedRecord::query()->where('view', 'file_objects')->delete();

        $ledger = $this->publishDelivery();
        $counts = $ledger->tables()['files'] ?? [];

        $this->assertSame(1, $counts['skipped'] ?? 0);
        $this->assertSame(0, ($counts['created'] ?? 0) + ($counts['updated'] ?? 0));
        Http::assertSentCount(2, 'Silence rests on a receipt this feed wrote for the row, not on a token it repeats.');
    }

    #[Test]
    public function a_picture_the_host_refused_once_is_asked_about_again_when_it_answers(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture();
        $this->publishDelivery();
        $kept = $this->held();

        $moved = $this->jpeg(32);
        $this->republishPicture('2026-12-05 08:00:00');
        $this->serve($moved, 503);
        $refused = $this->publishDelivery();

        $this->assertStringContainsString('nothing is served behind the link', $this->exceptionAbout($refused, 'FILE-0001'));
        $this->assertSame($kept, $this->held(), 'A host that answered nothing filed nothing.');

        // Re-stubbing restarts the request count, so the figure below covers only the run that found the host answering.
        $this->serve($moved);
        $this->publishDelivery();
        $held = $this->held();

        $this->assertNotSame($kept, $held, 'A refused row is not a payload these registers took.');
        $this->assertSame(hash('sha256', $held), DB::table('files')->value('checksum'));
        $this->assertSame(strlen($held), (int) DB::table('files')->value('size_bytes'));
        Http::assertSentCount(1, 'A receipt that kept the earlier digest is what sends the next load back to the host.');
    }

    /**
     * The bytes this installation kept for the learner's picture, which is what a digest has to describe.
     */
    private function held(): string
    {
        return (string) base64_decode((string) DB::table('student_photos')->value('jpeg_base64'), true);
    }
}
