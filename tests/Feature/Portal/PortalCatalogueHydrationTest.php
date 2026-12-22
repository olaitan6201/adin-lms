<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedAuditAction;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\PortalFeed;
use Tests\TestCase;

final class PortalCatalogueHydrationTest extends TestCase
{
    use BuildsPortalCatalogue;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_course_lands_as_a_unit_and_the_revision_that_describes_it(): void
    {
        $ledger = $this->publish();

        $unit = DB::table('courses')->where('code', 'CSC101')->sole();
        $revision = DB::table('course_revisions')->where('course_id', $unit->id)->sole();

        $this->assertSame($this->department('CSC'), $unit->department_id);
        $this->assertSame('Introduction to Computer Science I', $revision->title);
        $this->assertSame('', $revision->description, 'Prose the portal did not publish is the course desk to write.');
        $this->assertSame(3.0, (float) $revision->standard_units);
        $this->assertSame('draft', $revision->status);
        $this->assertNull($revision->approved_by);
        $this->assertSame(3, $ledger->tables()['course_revisions']['created']);
    }

    #[Test]
    public function a_unit_whose_weight_the_portal_wrote_as_prose_lands_neither_record(): void
    {
        $this->publish();
        PortalFeed::insert('courses', [
            ['course_code' => 'CSC130', 'title' => 'Technical Writing', 'owning_department_code' => 'CSC', 'credit_units' => 'three', 'level_code' => '100', 'level_of_study' => 'undergraduate', 'status' => 'active'],
        ]);

        $ledger = $this->publish();

        // The weight and the wording come off one row, so the unit is reported rather than landed as a course the
        // desk can open and cannot read: a revision holding text where its units belong answers every later credit
        // question by asking a number of a word.
        $this->assertSame(3, DB::table('courses')->count());
        $this->assertSame(3, DB::table('course_revisions')->count(), 'The units already placed stand unchanged.');
        $this->assertStringContainsString(
            'the portal publishes three where credit_units should hold an amount of units.',
            $this->exceptionAbout($ledger, 'CSC130'),
        );
    }

    #[Test]
    public function a_course_two_programmes_share_is_kept_once_and_required_twice(): void
    {
        $this->publishApproved();

        $shared = DB::table('courses')->where('code', 'GST111')->sole();

        $this->assertSame($this->department('BUS'), $shared->department_id);
        $this->assertSame(1, DB::table('course_revisions')->where('course_id', $shared->id)->count());
        $this->assertSame(2, DB::table('curriculum_courses')->where('course_id', $shared->id)->count());
        $this->assertSame([1, 2], DB::table('curriculum_courses')->where('course_id', $shared->id)->orderBy('semester_position')->pluck('semester_position')->all());
    }

    #[Test]
    public function a_description_the_portal_publishes_later_reaches_the_plan_that_carries_it(): void
    {
        $this->publishApproved();
        PortalFeed::republish('courses', ['course_code' => 'CSC101'], [
            'description' => 'Foundations of computing, taught from the first term.',
        ]);

        $ledger = $this->publish();

        $this->assertSame('Foundations of computing, taught from the first term.', $this->text('course_revisions', 'CSC101', 'description'));
        $this->assertSame('Foundations of computing, taught from the first term.', $this->text('curriculum_courses', 'CSC101', 'description'));
        $this->assertSame(1, $ledger->tables()['course_revisions']['updated']);
        $this->assertSame(1, $ledger->tables()['curriculum_courses']['updated']);
        $this->assertSame(1, AuditLog::where('action', PortalFeedAuditAction::Corrected->value)
            ->where('subject_key', AuditLog::key('course_revisions', $this->revision('CSC101')))
            ->count());
    }

    #[Test]
    public function a_column_the_portal_publishes_nothing_for_is_left_as_the_desk_holds_it(): void
    {
        $this->publishApproved();
        DB::table('course_revisions')->where('id', $this->revision('CSC105'))->update([
            'description' => 'A summary an officer wrote for the catalogue.',
            'learning_outcomes' => 'Reads a recurrence and names its terms.',
            'syllabus' => 'An outline an officer wrote.',
            'updated_at' => now(),
        ]);

        $second = $this->publish();

        $revision = DB::table('course_revisions')->where('id', $this->revision('CSC105'))->sole();
        $this->assertSame('A summary an officer wrote for the catalogue.', $revision->description);
        $this->assertSame('Reads a recurrence and names its terms.', $revision->learning_outcomes);
        $this->assertSame('An outline an officer wrote.', $revision->syllabus);
        $this->assertSame(0, $second->totals()['updated']);
        $this->assertSame(0, $second->totals()['refused']);
    }

    #[Test]
    public function an_approved_revision_keeps_its_wording_and_the_decision_that_locked_it(): void
    {
        $this->publish();
        $revision = $this->revision('CSC101');
        DB::table('course_revisions')->where('id', $revision)->update([
            'description' => 'A summary an officer wrote for the catalogue.',
            'status' => 'approved',
            'approved_at' => now(),
            'updated_at' => now(),
        ]);
        PortalFeed::republish('courses', ['course_code' => 'CSC101'], [
            'title' => 'Renamed by the portal',
            'description' => 'Foundations of computing, taught from the first term.',
        ]);

        $ledger = $this->publish();
        $row = DB::table('course_revisions')->where('id', $revision)->sole();

        // An approval is an officer's decision, so the revision and the wording it locked stand as the desk has
        // them, and the load names the parent it would have moved rather than moving it.
        $this->assertSame('approved', $row->status);
        $this->assertSame('Introduction to Computer Science I', $row->title);
        $this->assertSame('A summary an officer wrote for the catalogue.', $row->description);
        $this->assertStringContainsString(
            'the portal would move its status',
            $this->exceptionAbout($ledger, $this->course('CSC101')),
        );
    }

    /**
     * The one column this row of the register holds, read back for the course named.
     */
    private function text(string $table, string $code, string $column): ?string
    {
        return DB::table($table)->where('course_id', $this->course($code))->value($column);
    }
}
