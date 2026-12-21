<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalReader;
use App\Services\Portal\PortalRow;
use DomainException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\PortalFeed;
use Tests\TestCase;

final class PortalReaderTest extends TestCase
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
    public function it_walks_the_feed_oldest_revision_first_and_ties_on_the_natural_key(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('faculties', [
            ['faculty_code' => 'F-300', 'name' => 'Late', 'status' => 'active', 'source_revision' => 9],
            ['faculty_code' => 'F-100', 'name' => 'First', 'status' => 'active', 'source_revision' => 2],
            ['faculty_code' => 'F-200', 'name' => 'Second', 'status' => 'archived', 'source_revision' => 2],
        ]);

        $this->assertSame(3, $this->reader->count('faculties'));
        $this->assertSame(['F-100', 'F-200', 'F-300'], $this->codes());
    }

    #[Test]
    public function it_pages_a_view_without_skipping_or_repeating_a_row(): void
    {
        PortalFeed::boot();
        $rows = [];
        foreach (range(1, 5) as $index) {
            $rows[] = ['cohort_code' => 'C-'.$index, 'label' => 'Cohort '.$index, 'status' => 'active'];
        }

        PortalFeed::insert('cohorts', $rows);
        $pages = [];
        foreach ($this->reader->batches('cohorts', 2) as $page) {
            $pages[] = count($page);
        }

        $this->assertSame([2, 2, 1], $pages);
        $this->assertSame(['C-1', 'C-2'], array_map(fn (PortalRow $row): string => $row->required('cohort_code'), $this->reader->take('cohorts', 2, 0)));
        $this->assertSame('C-5', $this->reader->take('cohorts', 2, 4)[0]->required('cohort_code'));
    }

    #[Test]
    public function an_association_walks_on_every_half_of_its_key_when_one_revision_carries_several_rows(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('enrolments', [
            ['student_code' => 'S-2', 'offering_code' => 'A-1', 'registration_code' => 'R-3', 'status' => 'registered', 'enrolled_at' => '2026-09-01 09:00:00', 'completed_at' => null, 'source_revision' => 4],
            ['student_code' => 'S-1', 'offering_code' => 'B-1', 'registration_code' => 'R-2', 'status' => 'registered', 'enrolled_at' => '2026-09-01 09:00:00', 'completed_at' => null, 'source_revision' => 4],
            ['student_code' => 'S-1', 'offering_code' => 'A-1', 'registration_code' => 'R-1', 'status' => 'registered', 'enrolled_at' => '2026-09-01 09:00:00', 'completed_at' => null, 'source_revision' => 4],
        ]);

        $pairs = [];
        foreach ($this->reader->rows('enrolments') as $row) {
            $pairs[] = $row->label();
        }

        // The published revision ties across the whole batch, so only the full key puts a learner's offerings
        // in one order. Ordering by the leading column alone leaves the walk in whatever order the rows came.
        $this->assertSame([
            'enrolments S-1/A-1',
            'enrolments S-1/B-1',
            'enrolments S-2/A-1',
        ], $pairs);
    }

    #[Test]
    public function a_name_outside_the_contract_never_reaches_the_database(): void
    {
        PortalFeed::boot();
        $this->expectException(DomainException::class);

        $this->reader->count('sqlite_master');
    }

    /**
     * @return list<string>
     */
    private function codes(): array
    {
        $codes = [];
        foreach ($this->reader->rows('faculties') as $row) {
            $codes[] = $row->required('faculty_code');
        }

        return $codes;
    }

    #[Test]
    public function a_value_the_portal_left_empty_stays_empty(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('programme_pathways', [[
            'pathway_code' => 'BSC-DEFAULT',
            'programme_code' => 'BSC',
            'specialization_code' => null,
            'name' => 'General',
            'status' => 'active',
            'valid_from' => null,
            'valid_to' => null,
        ]]);
        $row = $this->reader->rows('programme_pathways')->current();

        $this->assertNull($row->optional('specialization_code'));
        $this->assertSame('BSC-DEFAULT', $row->required('pathway_code'));
        $this->assertSame(1, $row->revision());
        $this->assertSame('2026-12-01 09:00:00', $row->seenAt());
        $this->assertNull($row->moment('valid_to'));

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('programme_pathways row has no specialization_code');
        $row->required('specialization_code');
    }

    #[Test]
    public function a_column_the_portal_never_published_cannot_be_asked_for(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('faculties', [['faculty_code' => 'F', 'name' => 'N', 'status' => 'active']]);
        $row = $this->reader->rows('faculties')->current();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('does not publish internal_id');
        $row->optional('internal_id');
    }

    #[Test]
    public function a_row_that_omits_a_published_column_is_rejected_at_the_door(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('faculties returned no value for name');
        PortalRow::from('faculties', ['faculty_code' => 'F', 'source_revision' => 1, 'last_seen_at' => 'now']);
    }
}
