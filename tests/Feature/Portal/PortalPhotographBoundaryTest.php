<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalMediaFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\BuildsPortalPicture;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * Where the feed is willing to go for a picture, and when it asks.
 *
 * A published download link is text the portal wrote, so an installation whose own network keeps a port open is
 * exposed to whatever a row invents. These tests hold the two guards the walk depends on: the address is weighed
 * against the configured host before a request leaves, and the request waits until the portal read transaction
 * has closed so the whole load is not billed to one long-held snapshot.
 */
final class PortalPhotographBoundaryTest extends TestCase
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
    public function a_link_the_portal_wrote_to_another_host_is_refused_without_a_request(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture('https://elsewhere.test'.self::PATH);

        $ledger = $this->publishDelivery();

        $this->assertSame(0, DB::table('files')->count());
        $this->assertSame(0, DB::table('student_photos')->count());
        $this->assertStringContainsString('not an address this feed will be sent to', $this->exceptionAbout($ledger, 'FILE-0001'));
        Http::assertSentCount(0);
    }

    /**
     * @param  string  $link  a published address that is not one to follow on the allow-listed host
     */
    #[Test]
    #[DataProvider('unfollowableLinks')]
    public function an_address_that_is_not_a_plain_https_path_on_the_configured_host_costs_no_request(string $link): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture($link);

        $ledger = $this->publishDelivery();

        $this->assertSame(0, DB::table('files')->count());
        $this->assertStringContainsString('not an address this feed will be sent to', $this->exceptionAbout($ledger, 'FILE-0001'));
        Http::assertSentCount(0);
    }

    #[Test]
    public function a_link_the_export_left_blank_is_reported_as_an_address_that_is_not_there(): void
    {
        $this->allow();
        $this->publishDelivery();
        $this->publishPicture('');

        $ledger = $this->publishDelivery();

        // A cell published blank reads as an empty string, so the report names the absence rather than quoting a
        // link that shows an officer nothing between the words.
        $this->assertStringContainsString('links it as nothing, which is not an address', $this->exceptionAbout($ledger, 'FILE-0001'));
        Http::assertSentCount(0);
    }

    #[Test]
    public function nothing_served_behind_the_published_link_is_reported_and_the_learner_keeps_no_picture(): void
    {
        $this->serveNothing();
        $this->publishDelivery();
        $this->publishPicture();

        $ledger = $this->publishDelivery();

        $this->assertSame(0, DB::table('files')->count());
        $this->assertSame(0, DB::table('student_photos')->count());
        $this->assertStringContainsString('nothing is served behind the link', $this->exceptionAbout($ledger, 'FILE-0001'));
        Http::assertSentCount(2, 'An absent picture is asked about twice, which is all the fetcher spends on it.');
    }

    #[Test]
    public function a_media_host_written_with_capitals_is_still_the_host_the_feed_reads(): void
    {
        $this->allow();
        config(['portal.media_host' => 'EPortal.TEST']);
        $this->publishDelivery();
        $this->publishPicture();

        $this->publishDelivery();

        // A published link's authority is weighed lower-cased, so an allow-list kept in the capitalised form an
        // operator typed would refuse every picture while appearing to name a host.
        $this->assertSame(1, DB::table('files')->count());
        $this->assertSame(1, DB::table('student_photos')->count());
    }

    #[Test]
    public function a_body_longer_than_a_picture_can_be_is_refused_and_never_buffered_whole(): void
    {
        $this->serve(str_repeat('x', 4_000_000));
        $this->publishDelivery();
        $this->publishPicture();

        $ledger = $this->publishDelivery();
        $served = app(PortalMediaFetcher::class)->get(self::PATH);

        // The row declared 4 KiB, and a declared size is the portal's word for an object rather than a ceiling on
        // what its host answers with, so the read stops near the ceiling a learner picture carries.
        $this->assertIsString($served);
        $this->assertLessThan(300_000, strlen($served), 'A body of any length was taken into memory whole.');
        $this->assertSame(0, DB::table('files')->count());
        $this->assertStringContainsString('not a JPEG under 256 KiB', $this->exceptionAbout($ledger, 'FILE-0001'));
    }

    #[Test]
    public function a_hop_the_media_host_answers_with_is_not_followed_and_files_nothing(): void
    {
        config(['portal.media_host' => self::HOST]);
        Http::fake([
            'https://'.self::HOST.'*' => Http::response('', 302, ['Location' => 'https://'.self::HOST.'/storage/pictures/OTHER.jpg']),
        ]);
        $this->publishDelivery();
        $this->publishPicture();

        $ledger = $this->publishDelivery();

        $this->assertSame(0, DB::table('files')->count());
        $this->assertStringContainsString('nothing is served behind the link', $this->exceptionAbout($ledger, 'FILE-0001'));
        Http::assertSentCount(1, 'A redirect would carry the request past the one host the allow-list approved.');
    }

    #[Test]
    public function the_bytes_are_asked_for_once_the_portal_snapshot_is_released(): void
    {
        config(['portal.media_host' => self::HOST]);
        $levels = [];
        Http::fake([
            'https://'.self::HOST.'*' => function () use (&$levels) {
                $levels[] = DB::connection(PortalFeed::CONNECTION)->transactionLevel();

                return Http::response($this->jpeg());
            },
        ]);
        $this->publishDelivery();
        $this->publishPicture();

        $this->publishDelivery();

        $this->assertSame([0], $levels, 'A request made during the walk holds the publisher snapshot open for every learner behind it.');
        $this->assertSame(1, DB::table('files')->count());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unfollowableLinks(): array
    {
        $path = self::PATH;

        return [
            'plain http' => ['http://'.self::HOST.$path],
            'no scheme' => ['//'.self::HOST.$path],
            'credentials in the link' => ['https://officer@'.self::HOST.$path],
            'a port the host does not name' => ['https://'.self::HOST.':8443'.$path],
            'a host that only begins with it' => ['https://'.self::HOST.'.attacker.test'.$path],
            'no path at all' => ['https://'.self::HOST],
            'text rather than an address' => ['the storage bucket behind eportal'],
        ];
    }
}
