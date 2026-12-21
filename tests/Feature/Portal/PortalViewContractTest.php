<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalRow;
use App\Services\Portal\PortalViewContract;
use App\Services\Portal\PortalViewDdl;
use DomainException;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PortalFeed;
use Tests\TestCase;

final class PortalViewContractTest extends TestCase
{
    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function it_publishes_the_twenty_one_views_the_portal_exports(): void
    {
        $this->assertCount(21, PortalViewContract::views());
        $this->assertSame(PortalViewContract::views(), array_keys(PortalViewContract::VIEWS));
        $this->assertContains('programme_requirements', PortalViewContract::views());
        $this->assertContains('staff_role_assignments', PortalViewContract::views());
    }

    #[Test]
    public function every_view_ends_with_the_replay_tail_and_declares_its_key_in_full(): void
    {
        foreach (PortalViewContract::VIEWS as $view => $columns) {
            $this->assertSame(PortalViewContract::TAIL, array_slice($columns, -2), $view);
            $this->assertNotContains($columns[0], PortalViewContract::TAIL, $view);
            $this->assertCount(count(array_unique($columns)), $columns, $view);

            $key = PortalViewContract::keyColumns($view);
            $this->assertSame($key, array_values(array_unique($key)), $view);
            $this->assertEmpty(array_diff($key, $columns), $view);
            $this->assertArrayHasKey($view, PortalViewContract::KEYS, $view);
        }
    }

    #[Test]
    public function an_association_view_is_keyed_on_every_column_that_identifies_its_record(): void
    {
        // The published view carries one row per record, and a row that stands for a pairing has no single
        // identifying column: ordering or reporting by the leading one collapses two records into one.
        $this->assertSame(['student_code', 'offering_code'], PortalViewContract::keyColumns('enrolments'));
        $this->assertSame(['programme_code', 'level_code'], PortalViewContract::keyColumns('programme_levels'));

        $composites = array_keys(array_filter(PortalViewContract::KEYS, fn (array $key): bool => count($key) > 1));
        $this->assertSame(['enrolments', 'programme_levels'], $composites);
    }

    #[Test]
    public function a_view_the_portal_never_published_has_no_key_to_page_on(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Unknown portal view: tuition_invoices.');

        PortalViewContract::keyColumns('tuition_invoices');
    }

    #[Test]
    public function a_reported_row_names_every_half_of_its_key(): void
    {
        $row = PortalRow::from('enrolments', [
            'student_code' => 'STU-9',
            'offering_code' => 'GST-101',
            'registration_code' => 'REG-9',
            'status' => 'registered',
            'enrolled_at' => '2026-09-01 00:00:00',
            'completed_at' => null,
            'source_revision' => 1,
            'last_seen_at' => '2026-12-01 09:00:00',
        ]);

        $this->assertSame('enrolments STU-9/GST-101', $row->label());
    }

    #[Test]
    public function a_second_row_for_one_published_record_is_refused_by_the_feed_itself(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('programme_levels', [[
            'programme_code' => 'BSC', 'level_code' => '100', 'label' => 'Year 1', 'position' => 1, 'status' => 'active',
        ]]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('UNIQUE constraint failed');

        PortalFeed::insert('programme_levels', [[
            'programme_code' => 'BSC', 'level_code' => '100', 'label' => 'Year 1 again', 'position' => 2, 'status' => 'active',
        ]]);
    }

    #[Test]
    public function it_matches_the_stand_in_tables_a_test_stands_the_feed_up_from(): void
    {
        $sql = (string) file_get_contents(PortalFeed::fixture());
        preg_match_all('/CREATE TABLE `(\w+)` \(\n(?P<body>.*?)\n\);/s', $sql, $blocks);

        $this->assertCount(21, $blocks[1]);
        foreach ($blocks[1] as $index => $view) {
            $columns = [];
            $declared = [];
            foreach (explode("\n", $blocks['body'][$index]) as $line) {
                if (preg_match('/^,?\s*PRIMARY KEY \((.*)\)$/', trim($line), $key) === 1) {
                    $declared = array_map(
                        fn (string $column): string => trim($column, ' `'),
                        explode(',', $key[1]),
                    );

                    continue;
                }

                if (preg_match('/`(\w+)`\s+\w+/', trim($line), $column) === 1) {
                    $columns[] = $column[1];
                }
            }

            $this->assertSame(PortalViewContract::columns($view), $columns, $view);
            $this->assertSame(PortalViewContract::keyColumns($view), $declared, $view);
        }
    }

    #[Test]
    public function a_name_the_portal_never_published_never_reaches_a_query(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Unknown portal view: students; DROP TABLE users');

        PortalViewContract::columns('students; DROP TABLE users');
    }

    #[Test]
    public function it_names_the_view_that_came_out_of_the_export_as_invalid_sql(): void
    {
        $this->assertSame('staff_role_assignments', PortalViewDdl::BROKEN_VIEW);
        $this->assertCount(9, PortalViewContract::columns(PortalViewDdl::BROKEN_VIEW));
    }
}
