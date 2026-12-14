<?php

namespace Tests\Feature\Portal;

use App\Models\AcademicPathway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\PortalFeed;
use Tests\TestCase;

final class PortalCurriculumHydrationTest extends TestCase
{
    use BuildsPortalCatalogue;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_requirement_lands_as_one_plan_holding_both_programme_shapes(): void
    {
        $this->publish();

        $plan = DB::table('curricula')->where('programme_id', $this->programme('BSC'))->sole();

        $this->assertSame(2, DB::table('curricula')->count());
        $this->assertSame(1, (int) $plan->version);
        $this->assertSame('draft', $plan->status);
        $this->assertSame($this->academic('BSC'), $plan->academic_programme_id);
        $this->assertSame(
            DB::table('academic_pathways')->where('academic_programme_id', $this->academic('BSC'))->value('id'),
            $plan->academic_pathway_id
        );
        $this->assertSame(0, DB::table('curriculum_choice_groups')->count());
    }

    #[Test]
    public function a_placement_carries_the_category_of_its_requirement_and_the_wording_of_its_course(): void
    {
        $this->publish();

        $revision = DB::table('course_revisions')->where('course_id', $this->course('CSC101'))->sole();
        $placement = DB::table('curriculum_courses')->where('course_id', $this->course('CSC101'))->sole();
        $elective = DB::table('curriculum_courses')->where('course_id', $this->course('CSC105'))->sole();

        $this->assertSame($revision->id, $placement->course_revision_id);
        $this->assertSame($this->academic('BSC'), $placement->academic_programme_id);
        $this->assertSame($this->stage('BSC', '100'), $placement->programme_level_id);
        $this->assertSame($revision->title, $placement->title);
        $this->assertSame($revision->description, $placement->description);
        $this->assertSame('core', $placement->category);
        $this->assertSame('individual', $placement->requirement_mode);
        $this->assertSame(1, (int) $placement->compulsory);
        $this->assertSame(3.0, (float) $placement->credits);
        $this->assertSame('elective', $elective->category);
        $this->assertSame(0, (int) $elective->compulsory);
        $this->assertSame(4.0, (float) $elective->credits, 'A programme weights a course its own way.');
    }

    #[Test]
    public function a_reference_the_feed_has_not_placed_is_reported_rather_than_guessed(): void
    {
        $this->publish();
        PortalFeed::insert('programme_requirements', [
            $this->requirement('BSC-100-PHI999', course: 'PHI999'),
            $this->requirement('BSC-200-CSC101', pathway: 'BSC-HONOURS'),
        ]);

        $ledger = $this->publish();

        $this->assertSame(4, DB::table('curriculum_courses')->count());
        $this->assertStringContainsString('names courses PHI999', $this->exceptionAbout($ledger, 'BSC-100-PHI999'));
        $this->assertStringContainsString('the published pathways do not carry', $this->exceptionAbout($ledger, 'BSC-200-CSC101'));
    }

    #[Test]
    public function a_category_these_registers_do_not_hold_is_reported_rather_than_written(): void
    {
        $this->publish();
        PortalFeed::insert('programme_requirements', [
            $this->requirement('ABS-100-CSC101', programme: 'ABS', pathway: 'ABS-DEFAULT', category: 'optional'),
        ]);

        $ledger = $this->publish();

        $this->assertSame(4, DB::table('curriculum_courses')->count());
        $this->assertStringContainsString('is not a category these registers hold', $this->exceptionAbout($ledger, 'ABS-100-CSC101'));
    }

    #[Test]
    public function a_plan_an_officer_has_reviewed_is_left_at_the_state_it_reached(): void
    {
        $this->publish();
        $plan = DB::table('curricula')->where('programme_id', $this->programme('BSC'))->sole();
        DB::table('curricula')->where('id', $plan->id)->update(['status' => 'reviewed', 'updated_at' => now()]);
        $sealed = $this->trail();

        $ledger = $this->publish();

        // An approval is a named officer's act, so the column is not one the feed claims: it neither moves it
        // nor reports it, which is what keeps a settled register at silence.
        $this->assertSame('reviewed', DB::table('curricula')->where('id', $plan->id)->value('status'));
        $this->assertSame(0, $ledger->totals()['refused']);
        $this->assertSame(0, $ledger->tables()['curricula']['updated'] ?? 0);
        $this->assertSame($sealed, $this->trail());
    }

    #[Test]
    public function a_plan_the_registers_left_without_an_academic_tuple_is_filled_by_the_feed(): void
    {
        $this->publish();
        $plan = DB::table('curricula')->where('programme_id', $this->programme('BSC'))->sole();
        DB::table('curriculum_courses')->where('curriculum_id', $plan->id)->delete();

        // A plan written before the academic core has the tuple as a gap rather than a choice, and the state it
        // carries beside the gap stays the desk's.
        DB::table('curricula')->where('id', $plan->id)->update([
            'academic_programme_id' => null,
            'academic_pathway_id' => null,
            'status' => 'reviewed',
            'updated_at' => now(),
        ]);

        $ledger = $this->publish();
        $held = DB::table('curricula')->where('id', $plan->id)->first();

        $this->assertSame($this->academic('BSC'), $held->academic_programme_id);
        $this->assertSame($this->pathway('BSC'), $held->academic_pathway_id);
        $this->assertSame('reviewed', $held->status);
        $this->assertSame(3, DB::table('curriculum_courses')->where('curriculum_id', $plan->id)->count());
        $this->assertSame(0, $ledger->totals()['refused']);
    }

    #[Test]
    public function a_plan_held_under_another_academic_programme_carries_no_placement(): void
    {
        $this->publish();
        $plan = DB::table('curricula')->where('programme_id', $this->programme('BSC'))->sole();
        $elsewhere = AcademicPathway::factory()->create();
        DB::table('curriculum_courses')->where('curriculum_id', $plan->id)->delete();

        // A plan an officer merged into a programme the portal does not publish: the tuple is the desk's, and the
        // courses hanging off it are checked against a composite key this record no longer answers.
        DB::table('curricula')->where('id', $plan->id)->update([
            'academic_programme_id' => $elsewhere->academic_programme_id,
            'academic_pathway_id' => $elsewhere->id,
            'updated_at' => now(),
        ]);
        $sealed = $this->trail();

        $ledger = $this->publish();

        $this->assertSame(0, DB::table('curriculum_courses')->where('curriculum_id', $plan->id)->count());
        $this->assertSame(1, DB::table('curriculum_courses')->count());
        $this->assertSame(0, $ledger->tables()['curriculum_courses']['created'] ?? 0);
        $this->assertSame(0, $ledger->tables()['curriculum_courses']['updated'] ?? 0);
        $this->assertStringContainsString('would move its academic_programme_id', $this->exceptionAbout($ledger, 'curricula '));
        $this->assertStringContainsString('is not one this feed writes', $this->exceptionAbout($ledger, 'BSC-100-CSC101'));

        // Nothing moved, so the trail stays closed: a refused row cannot file a reconciliation it did not write.
        $this->assertSame($sealed, $this->trail());
    }

    #[Test]
    public function a_replay_writes_nothing_and_leaves_the_trail_as_it_was(): void
    {
        $this->publish();
        $sealed = $this->trail();

        $second = $this->publish();

        $this->assertSame(0, $second->totals()['created']);
        $this->assertSame(0, $second->totals()['updated']);
        $this->assertSame(0, $second->totals()['refused']);
        $this->assertSame($sealed, $this->trail());
        $this->assertSame(3, DB::table('courses')->count());
        $this->assertSame(2, DB::table('curricula')->count());
        $this->assertSame(4, DB::table('curriculum_courses')->count());
    }

    #[Test]
    public function a_preview_reports_the_counters_the_load_will_reach_and_writes_no_row(): void
    {
        $preview = $this->publish(false);

        $this->assertSame(0, DB::table('curriculum_courses')->count());
        $this->assertSame(0, DB::table('curricula')->count());
        $this->assertSame(0, $this->trail());

        $loaded = $this->publish();
        $this->assertSame($loaded->tables()['courses'], $preview->tables()['courses']);
        $this->assertSame($loaded->tables()['course_revisions'], $preview->tables()['course_revisions']);
        $this->assertSame($loaded->tables()['curricula'], $preview->tables()['curricula']);
        $this->assertSame($loaded->tables()['curriculum_courses'], $preview->tables()['curriculum_courses']);
        $this->assertSame($loaded->totals(), $preview->totals());
    }
}
