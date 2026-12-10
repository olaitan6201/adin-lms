<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalViewContract;
use App\Services\Portal\PortalViewDdl;
use DomainException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PortalFeed;
use Tests\TestCase;

final class PortalViewContractTest extends TestCase
{
    #[Test]
    public function it_publishes_the_twenty_one_views_the_portal_exports(): void
    {
        $this->assertCount(21, PortalViewContract::views());
        $this->assertSame(PortalViewContract::views(), array_keys(PortalViewContract::VIEWS));
        $this->assertContains('programme_requirements', PortalViewContract::views());
        $this->assertContains('staff_role_assignments', PortalViewContract::views());
    }

    #[Test]
    public function every_view_ends_with_the_replay_tail_and_starts_with_its_natural_key(): void
    {
        foreach (PortalViewContract::VIEWS as $view => $columns) {
            $this->assertSame(PortalViewContract::TAIL, array_slice($columns, -2), $view);
            $this->assertNotContains($columns[0], PortalViewContract::TAIL, $view);
            $this->assertSame($columns[0], PortalViewContract::naturalKey($view), $view);
            $this->assertCount(count(array_unique($columns)), $columns, $view);
        }
    }

    #[Test]
    public function it_matches_the_stand_in_tables_a_test_stands_the_feed_up_from(): void
    {
        $sql = (string) file_get_contents(PortalFeed::fixture());
        preg_match_all('/CREATE TABLE `(\w+)` \(\n(?P<body>.*?)\n\);/s', $sql, $blocks);

        $this->assertCount(21, $blocks[1]);
        foreach ($blocks[1] as $index => $view) {
            $columns = [];
            foreach (explode("\n", $blocks['body'][$index]) as $line) {
                preg_match('/`(\w+)`\s+\w+/', trim($line), $column);
                $columns[] = $column[1];
            }

            $this->assertSame(PortalViewContract::columns($view), $columns, $view);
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
