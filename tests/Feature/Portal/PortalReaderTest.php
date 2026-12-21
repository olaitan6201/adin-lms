<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalReader;
use App\Services\Portal\PortalRow;
use DomainException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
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
    public function it_walks_the_feed_oldest_revision_first_and_ties_on_its_key(): void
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
        $this->publishCohorts(5);

        $this->assertSame([['C-1', 'C-2'], ['C-3', 'C-4'], ['C-5']], $this->cohorts(2));
    }

    #[Test]
    public function a_page_continues_from_the_row_it_reached_rather_than_the_rows_it_counted(): void
    {
        PortalFeed::boot();
        $this->publishCohorts(5);

        $seen = [];
        $retired = false;
        foreach ($this->reader->batches('cohorts', 2) as $page) {
            foreach ($page as $row) {
                $seen[] = $row->required('cohort_code');
            }

            // The publisher withdraws a cohort the walk has already read. A counted window shifts every later
            // row one place back and steps over one; a walk resumed from the row it reached cannot.
            if ($retired) {
                continue;
            }

            $retired = true;
            DB::connection(PortalFeed::CONNECTION)->table('cohorts')->where('cohort_code', 'C-1')->delete();
        }

        $this->assertSame(['C-1', 'C-2', 'C-3', 'C-4', 'C-5'], $seen);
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

    private function publishCohorts(int $count): void
    {
        $rows = [];
        foreach (range(1, $count) as $index) {
            $rows[] = ['cohort_code' => 'C-'.$index, 'label' => 'Cohort '.$index, 'status' => 'active'];
        }

        PortalFeed::insert('cohorts', $rows);
    }

    /**
     * The cohorts a paged walk carried away, page by page, in the order it reached them.
     *
     * @return list<list<string>>
     */
    private function cohorts(int $size): array
    {
        $pages = [];
        foreach ($this->reader->batches('cohorts', $size) as $page) {
            $pages[] = array_map(fn (PortalRow $row): string => $row->required('cohort_code'), $page);
        }

        return $pages;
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
