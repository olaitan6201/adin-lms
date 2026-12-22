<?php

namespace Tests\Feature\Portal;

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
