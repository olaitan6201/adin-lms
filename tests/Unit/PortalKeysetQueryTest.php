<?php

namespace Tests\Unit;

use App\Services\Portal\PortalKeyset;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The two shapes the walk order takes, and which of them a count may carry.
 *
 * Paging needs the order because the next page is defined as the rows after the last one read. Counting does not,
 * and an engine that checks its grouping — PostgreSQL, or MySQL with its default modes — refuses a query aggregated
 * over a column it is also ordered by, which takes the whole load down rather than the one row. SQLite, which the
 * ordinary suite stands the published views up on, answers such a query happily, so the shape is pinned here.
 */
final class PortalKeysetQueryTest extends TestCase
{
    #[Test]
    public function a_seal_counts_the_rows_a_walk_can_resume_past_without_ordering_them(): void
    {
        $query = PortalKeyset::resumable(DB::table('faculties'), 'faculties');
        $query->selectRaw('count(*) as orderable, max(source_revision) as revision');

        $this->assertNull($query->orders);
        $this->assertStringContainsString('faculty_code', $query->toSql());
    }

    #[Test]
    public function one_sentence_names_the_rows_a_seal_counts_and_the_pages_it_filters(): void
    {
        $this->assertSame("faculty_code <> '' and source_revision is not null", PortalKeyset::resumeTest('faculties'));
        $this->assertSame("programme_code <> '' and level_code <> '' and source_revision is not null", PortalKeyset::resumeTest('programme_levels'));

        // The counter is weighed as a presence because the pages resume from it, and an engine that types its
        // comparisons refuses to weigh a number against text.

        // The seal counts what the pages reach, so both are weighed from the same sentence rather than from one
        // that was edited and one that was not.
        $sql = PortalKeyset::resumable(DB::table('programme_levels'), 'programme_levels')->toSql();
        $this->assertStringContainsString(PortalKeyset::resumeTest('programme_levels'), $sql);
    }

    #[Test]
    public function a_page_is_ordered_by_the_replay_counter_then_the_whole_identifier(): void
    {
        $query = PortalKeyset::orderable(DB::table('programme_levels'), 'programme_levels');

        $this->assertSame(['source_revision', 'programme_code', 'level_code'], array_column($query->orders, 'column'));
    }
}
