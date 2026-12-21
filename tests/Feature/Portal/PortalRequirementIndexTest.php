<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalReader;
use App\Services\Portal\PortalRequirementIndex;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The published requirements read by the name the portal minted for each one.
 *
 * A key that happens to spell programme, level and course is a coincidence of one extract, so the index is asked
 * to answer from the columns published beside the key. These cases separate the three things a reader can be
 * shown: a row that names a complete requirement, a row missing a half of what it stands for, and a key the view
 * carries no row for at all.
 */
final class PortalRequirementIndexTest extends TestCase
{
    private PortalRequirementIndex $index;

    protected function setUp(): void
    {
        parent::setUp();

        PortalFeed::boot();
        $this->index = new PortalRequirementIndex(new PortalReader);
    }

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_key_answers_the_row_published_under_it_rather_than_its_own_spelling(): void
    {
        $this->publish(['requirement_key' => 'REQ-7f3a91', 'programme_code' => 'ABS', 'level_code' => '300', 'course_code' => 'GST111']);

        $this->assertSame(['programme' => 'ABS', 'level' => '300', 'course' => 'GST111'], $this->index->requirement('REQ-7f3a91'));
    }

    #[Test]
    public function a_row_without_the_tuple_it_stands_for_names_no_requirement_and_says_why(): void
    {
        $this->publish(['requirement_key' => 'BSC-100', 'programme_code' => 'BSC', 'level_code' => '100', 'course_code' => '']);

        $this->assertNull($this->index->requirement('BSC-100'));
        $this->assertStringContainsString('carry it without the programme, level and course it stands for', $this->index->reason('BSC-100'));
    }

    #[Test]
    public function a_key_the_view_carries_no_row_for_is_reported_as_the_portals_absence(): void
    {
        $this->publish(['requirement_key' => 'BSC-100-CSC101', 'programme_code' => 'BSC', 'level_code' => '100', 'course_code' => 'CSC101']);

        $this->assertNull($this->index->requirement('BSC-100-CSC999'));
        $this->assertStringContainsString('carry no requirement named BSC-100-CSC999', $this->index->reason('BSC-100-CSC999'));
    }

    #[Test]
    public function a_row_rewritten_later_answers_as_the_view_now_reads(): void
    {
        $this->publish(['requirement_key' => 'BSC-100-CSC101', 'programme_code' => 'BSC', 'level_code' => '100', 'course_code' => 'CSC101']);
        PortalFeed::republish('programme_requirements', ['requirement_key' => 'BSC-100-CSC101'], ['course_code' => 'CSC105']);

        $this->assertSame('CSC105', $this->index->requirement('BSC-100-CSC101')['course']);
    }

    /**
     * One published requirement row, with the columns the view asks every row to carry.
     *
     * @param  array<string, mixed>  $row
     */
    private function publish(array $row): void
    {
        PortalFeed::insert('programme_requirements', [$row + [
            'pathway_code' => 'BSC-DEFAULT',
            'category' => 'core',
            'requirement_mode' => 'individual',
            'credit_units' => '3.00000000',
            'semester_position' => 1,
            'is_compulsory' => '1',
        ]]);
    }
}
