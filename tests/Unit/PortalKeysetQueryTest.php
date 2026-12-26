<?php

namespace Tests\Unit;

use App\Services\Portal\PortalKeyset;
use App\Services\Portal\PortalRow;
use App\Services\Portal\PortalViewContract;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PortalEngineStandIn;
use Tests\TestCase;

/**
 * The two shapes the walk order takes, which of them a count may carry, and the collation each is weighed in.
 *
 * Paging needs the order because the next page is defined as the rows after the last one read. Counting does not,
 * and an engine that checks its grouping — PostgreSQL, or MySQL with its default modes — refuses a query aggregated
 * over a column it is also ordered by, which takes the whole load down rather than the one row. SQLite, which the
 * ordinary suite stands the published views up on, answers such a query happily, so the shape is pinned here.
 *
 * The collation is pinned for the same reason: the institutional export holds its text columns under two of them at
 * once, and a server refuses every comparison of such a column against a value under a third — which is a sentence
 * only the engines that have text collations are ever asked to speak.
 */
final class PortalKeysetQueryTest extends TestCase
{
    #[Test]
    public function a_seal_counts_the_rows_a_walk_can_resume_past_without_ordering_them(): void
    {
        $faculties = DB::table('faculties');
        $query = PortalKeyset::resumable($faculties, 'faculties');
        $query->selectRaw('count(*) as orderable, max(source_revision) as revision');

        $this->assertNull($query->orders);
        $this->assertStringContainsString('faculty_code', $query->toSql());
    }

    #[Test]
    public function one_sentence_names_the_rows_a_seal_counts_and_the_pages_it_filters(): void
    {
        $faculties = DB::table('faculties');
        $levels = DB::table('programme_levels');

        // The counter is weighed as a presence because the pages resume from it, and an engine that types its
        // comparisons refuses to weigh a number against text.
        $this->assertSame("faculty_code <> '' and source_revision is not null", self::plain(PortalKeyset::resumeTest($faculties, 'faculties')));
        $this->assertSame("programme_code <> '' and level_code <> '' and source_revision is not null", self::plain(PortalKeyset::resumeTest($levels, 'programme_levels')));

        // The seal counts what the pages reach, so both are weighed from the same sentence rather than from one
        // that was edited and one that was not.
        $sql = PortalKeyset::resumable(DB::table('programme_levels'), 'programme_levels')->toSql();
        $this->assertStringContainsString(PortalKeyset::resumeTest($levels, 'programme_levels'), $sql);
    }

    #[Test]
    public function a_page_is_ordered_by_the_replay_counter_then_the_whole_identifier(): void
    {
        $query = PortalKeyset::orderable(DB::table('programme_levels'), 'programme_levels');

        $this->assertSame(['source_revision', 'programme_code', 'level_code'], array_map(self::plain(...), self::orders($query)));
    }

    #[Test]
    public function a_walk_an_engine_reads_in_collations_weighs_every_text_column_in_one_of_them(): void
    {
        $feed = PortalEngineStandIn::readingAs('mysql');
        $pinned = ' collate '.PortalKeyset::PIN;

        // The seal, the order and the continuation are the three sentences a walk sends. Each weighs the identifier,
        // so leaving any one of them in the column's own collation would have the server refuse the load at that
        // sentence instead — and an order and filter that disagree would read a row twice or pass one over.
        $this->assertSame("faculty_code{$pinned} <> '' and source_revision is not null", PortalKeyset::resumeTest($feed->table('faculties'), 'faculties'));
        $this->assertSame(['source_revision', 'faculty_code'.$pinned], self::orders(PortalKeyset::order($feed->table('faculties'), 'faculties')));

        $seen = PortalRow::from('faculties', array_merge(
            array_fill_keys(PortalViewContract::columns('faculties'), 'unset'),
            ['faculty_code' => 'FOC', 'source_revision' => '95634476.000000', 'last_seen_at' => '2026-12-01 09:00:00'],
        ));
        $this->assertStringContainsString("faculty_code{$pinned} > ?", PortalKeyset::after($feed->table('faculties'), $seen)->toSql());
    }

    #[Test]
    public function a_walk_an_engine_that_has_no_such_collations_speaks_none(): void
    {
        // utf8mb4_bin is MySQL wording. The feed is read from PostgreSQL too, and a file stands the published views
        // up for the ordinary suite, so a clause both cannot hear would break the load on every host but the one it
        // was written for.
        foreach (['pgsql', 'sqlite'] as $engine) {
            $feed = PortalEngineStandIn::readingAs($engine);

            $this->assertStringNotContainsString('collate', PortalKeyset::resumeTest($feed->table('faculties'), 'faculties'), $engine);
            $this->assertSame(['source_revision', 'faculty_code'], self::orders(PortalKeyset::order($feed->table('faculties'), 'faculties')), $engine);
        }
    }

    /**
     * A sentence with the pinned collation taken back out of it.
     *
     * Which engines say that clause is the whole subject of the two collation cases below, so the cases above are
     * read with it removed: they are about which columns a walk names and in what order, which the clause does not
     * change but which a server engine would otherwise spell differently from the file the ordinary suite runs on.
     */
    private static function plain(string $sentence): string
    {
        return str_replace(' collate '.PortalKeyset::PIN, '', $sentence);
    }

    /**
     * The columns a builder was told to order by, whether it named one or spelled the sentence out.
     *
     * @return list<string>
     */
    private static function orders(Builder $query): array
    {
        return array_map(
            fn (array $order): string => $order['sql'] ?? $order['column'],
            $query->orders ?? [],
        );
    }
}
