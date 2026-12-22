<?php

namespace Tests\Feature\Portal;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The requirement an offering answers, read as the name the portal gave it rather than as a string to split.
 *
 * A published view identifies each requirement by `requirement_key`, which the portal mints. The extract's keys
 * happen to read programme, level and course, and nothing in the contract promises that: a reader that took the
 * key apart would link an offering to whatever halves fell out and would drop the level it cannot join on. These
 * cases put a key that is not three codes in front of the pass, and then ask what happens when the level the key
 * names is not the level the plan holds.
 */
final class PortalRequirementKeyTest extends TestCase
{
    use BuildsPortalCatalogue;
    use BuildsPortalDelivery;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_key_that_is_not_three_codes_lands_on_the_requirement_it_names(): void
    {
        $this->publishApprovedDelivery();
        PortalFeed::insert('programme_requirements', [
            $this->requirement('REQ-04d9c1f2-88', pathway: 'BSC-DEFAULT', course: 'CSC101'),
        ]);
        $this->answer('REQ-OPAQUE', 'CSC101-2026-2027-1', 'REQ-04d9c1f2-88');

        $ledger = $this->publishDelivery();
        $link = DB::table('offering_curriculum_courses')->sole();

        $this->assertSame('REQ-04d9c1f2-88', $link->equivalence_reference);
        $this->assertSame($this->placementOf('CSC101'), $link->curriculum_course_id);
        $this->assertSame(1, $ledger->tables()['offering_curriculum_courses']['created']);
    }

    #[Test]
    public function a_level_the_programme_does_not_carry_stops_the_link(): void
    {
        $this->publishApprovedDelivery();
        PortalFeed::insert('programme_requirements', [
            $this->requirement('BSC-400-CSC105', course: 'CSC105', level: '400'),
        ]);
        $this->answer('REQ-NOLEVEL', 'CSC105-2026-2027-2', 'BSC-400-CSC105');

        $ledger = $this->publishDelivery();

        // The requirement is published and its course is in the plan, so only the level the key answers to is
        // missing. Splitting the key would have thrown the level away and linked the offering anyway.
        $this->assertSame(0, DB::table('offering_curriculum_courses')->count());
        $this->assertStringContainsString('answers BSC at level 400, which the programme does not carry', $this->exceptionAbout($ledger, 'REQ-NOLEVEL'));
    }

    #[Test]
    public function a_plan_that_holds_the_course_at_another_level_reports_the_link_it_could_not_make(): void
    {
        $this->publishApprovedDelivery();
        PortalFeed::insert('programme_levels', [
            ['programme_code' => 'BSC', 'level_code' => '200', 'label' => '200 Level', 'position' => 2, 'status' => 'active'],
        ]);
        PortalFeed::insert('programme_requirements', [
            $this->requirement('BSC-200-CSC101', course: 'CSC101', level: '200'),
        ]);
        PortalFeed::republish('programme_requirements', ['requirement_key' => 'BSC-100-CSC101'], []);
        $this->answer('REQ-OUTRUN', 'CSC101-2026-2027-1', 'BSC-100-CSC101');

        $ledger = $this->publishDelivery();

        // One course inside one plan is one placement, and the restated 100-level requirement arrives after the
        // 200 one, so the plan settles at 200. The link the 100-level key cannot make truthfully is an officer's
        // to reconcile, not the feed's to guess.
        $this->assertSame(0, DB::table('offering_curriculum_courses')->count());
        $this->assertStringContainsString('the plan holds CSC101 at a level other than 100', $this->exceptionAbout($ledger, 'REQ-OUTRUN'));
    }

    /** The plan's placement of one course, as the registers hold it. */
    private function placementOf(string $code): ?string
    {
        $id = DB::table('curriculum_courses')
            ->join('courses', 'courses.id', '=', 'curriculum_courses.course_id')
            ->where('courses.code', $code)
            ->value('curriculum_courses.id');

        return $id === null ? null : (string) $id;
    }
}
