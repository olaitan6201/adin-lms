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
        $this->assertSame('Level 100 study in Introduction to Computer Science I.', $revision->description);
        $this->assertSame(3.0, (float) $revision->standard_units);
        $this->assertSame('draft', $revision->status);
        $this->assertNull($revision->approved_by);
        $this->assertSame(3, $ledger->tables()['course_revisions']['created']);
    }

    #[Test]
    public function a_course_two_programmes_share_is_kept_once_and_required_twice(): void
    {
        $this->publish();

        $shared = DB::table('courses')->where('code', 'GST111')->sole();

        $this->assertSame($this->department('BUS'), $shared->department_id);
        $this->assertSame(1, DB::table('course_revisions')->where('course_id', $shared->id)->count());
        $this->assertSame(2, DB::table('curriculum_courses')->where('course_id', $shared->id)->count());
        $this->assertSame([1, 2], DB::table('curriculum_courses')->where('course_id', $shared->id)->orderBy('semester_position')->pluck('semester_position')->all());
    }

    #[Test]
    public function a_description_the_portal_publishes_later_reaches_the_plan_that_carries_it(): void
    {
        $this->publish();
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
        $this->publish();
        DB::table('course_revisions')->where('id', $this->revision('CSC105'))->update([
            'learning_outcomes' => 'Reads a recurrence and names its terms.',
            'syllabus' => 'An outline an officer wrote.',
            'updated_at' => now(),
        ]);

        $second = $this->publish();

        $revision = DB::table('course_revisions')->where('id', $this->revision('CSC105'))->sole();
        $this->assertSame('Reads a recurrence and names its terms.', $revision->learning_outcomes);
        $this->assertSame('An outline an officer wrote.', $revision->syllabus);
        $this->assertSame(0, $second->totals()['updated']);
        $this->assertSame(0, $second->totals()['refused']);
    }

    /**
     * The one column this row of the register holds, read back for the course named.
     */
    private function text(string $table, string $code, string $column): ?string
    {
        return DB::table($table)->where('course_id', $this->course($code))->value($column);
    }
}
