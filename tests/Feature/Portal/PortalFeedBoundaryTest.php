<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalReader;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * Which configured shapes the feed refuses, and how much of a refusal arrives before a server is dialled.
 *
 * Each reason below is answered from settings alone. A suite that could reach the machine's live portal could
 * not tell this boundary from an ordinary connection error, and neither answer would be worth reading out.
 */
final class PortalFeedBoundaryTest extends TestCase
{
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
    public function a_feed_with_no_connection_is_refused_before_any_connection_is_opened(): void
    {
        $this->assertFalse($this->reader->available());
        $this->assertStringContainsString('is not defined', $this->reader->reasonUnavailable());

        try {
            $this->reader->rows('faculties')->current();
            $this->fail('A feed with no connection must refuse the read.');
        } catch (RuntimeException $exception) {
            // The refusal arrives as this sentence rather than a driver error, which is the proof the
            // server connection was never attempted.
            $this->assertSame('Cannot read the academic portal feed because the portal connection '
                .'"'.$this->reader->connectionName().'" is not defined.', $exception->getMessage());
        }
    }

    #[Test]
    public function a_server_connection_without_an_account_is_named(): void
    {
        config([
            'portal.view_database' => 'myyoujmp_portalro',
            'database.connections.portal_test' => ['driver' => 'mysql', 'database' => 'myyoujmp_portalro'],
        ]);

        $this->assertFalse($this->reader->available());
        $this->assertStringContainsString('PORTAL_USERNAME', $this->reader->reasonUnavailable());
        $this->expectException(RuntimeException::class);

        $this->reader->assertAvailable();
    }

    #[Test]
    public function a_connection_outside_the_approved_view_database_is_refused(): void
    {
        config([
            'portal.view_database' => 'approved_view_feed',
            'database.connections.portal_test' => [
                'driver' => 'mysql',
                'database' => 'unapproved_source',
                'username' => 'view_reader',
            ],
        ]);

        $this->assertFalse($this->reader->available());
        $this->assertStringContainsString('unapproved_source', $this->reader->reasonUnavailable());

        try {
            $this->reader->rows('faculties')->current();
            $this->fail('A connection aimed at another database must refuse the read.');
        } catch (RuntimeException $exception) {
            // The named database in the sentence is the proof: the driver never answered, so no server was
            // dialled to find out whether the portal base tables happen to be readable.
            $this->assertStringContainsString('is not the approved published view database', $exception->getMessage());
        }
    }

    #[Test]
    public function an_unapproved_view_database_is_named_as_the_missing_decision(): void
    {
        config([
            'portal.view_database' => null,
            'database.connections.portal_test' => [
                'driver' => 'mysql',
                'database' => 'myyoujmp_portalro',
                'username' => 'view_reader',
            ],
        ]);

        $this->assertFalse($this->reader->available());
        $this->assertStringContainsString('PORTAL_VIEW_DATABASE', $this->reader->reasonUnavailable());
    }

    #[Test]
    public function the_feed_may_not_share_the_lms_database_connection(): void
    {
        config([
            'database.default' => 'mysql',
            'database.connections.mysql' => ['driver' => 'mysql', 'database' => 'adin_lms', 'username' => 'adin_app'],
            'portal.connection' => 'mysql',
            'portal.view_database' => 'myyoujmp_portalro',
        ]);

        $this->assertFalse($this->reader->available());
        $this->assertStringContainsString('the LMS\'s own database connection', $this->reader->reasonUnavailable());
    }

    #[Test]
    public function the_feed_may_not_read_as_the_lms_database_account(): void
    {
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => ['driver' => 'pgsql', 'database' => 'adin_lms', 'username' => 'adin_app'],
            'portal.view_database' => 'myyoujmp_portalro',
            'database.connections.portal_test' => [
                'driver' => 'mysql',
                'database' => 'myyoujmp_portalro',
                'username' => 'adin_app',
            ],
        ]);

        $this->assertFalse($this->reader->available());
        $this->assertStringContainsString('LMS database account', $this->reader->reasonUnavailable());
    }

    #[Test]
    public function the_feed_may_not_read_as_an_account_another_of_the_lms_connections_holds(): void
    {
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => ['driver' => 'pgsql', 'database' => 'adin_lms', 'username' => 'adin_app'],
            'database.connections.reporting' => ['driver' => 'mysql', 'database' => 'adin_lms', 'username' => 'adin_reports'],
            'portal.view_database' => 'myyoujmp_portalro',
            'database.connections.portal_test' => [
                'driver' => 'mysql',
                'database' => 'myyoujmp_portalro',
                'username' => 'adin_reports',
            ],
        ]);

        // The application's own credentials are not the only ones that hold the registers: a reporting handle on the
        // same server was granted what its owner needed, and a feed dialling it reads as that rather than as the
        // account a DBA named for the published views alone.
        $this->assertFalse($this->reader->available());
        $this->assertStringContainsString('LMS database account', $this->reader->reasonUnavailable());
    }

    #[Test]
    public function a_database_name_written_with_spare_space_still_names_the_approved_view_database(): void
    {
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => ['driver' => 'pgsql', 'database' => 'adin_lms', 'username' => 'adin_app'],
            'portal.view_database' => 'myyoujmp_portalro',
            'database.connections.portal_test' => [
                'driver' => 'mysql',
                'database' => ' myyoujmp_portalro ',
                'username' => 'view_reader',
            ],
        ]);

        // Both halves of the comparison are read as a name rather than as the characters an operator typed, so a
        // padded value answers as the database it means instead of refusing a feed nobody misconfigured.
        $this->assertTrue($this->reader->available());
    }
}
