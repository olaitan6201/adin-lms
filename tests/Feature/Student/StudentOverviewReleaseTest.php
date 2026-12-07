<?php

namespace Tests\Feature\Student;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Insights\AssessmentFixture;

/**
 * The released-results card: published revisions only, split by the kind that feeds each column.
 */
final class StudentOverviewReleaseTest extends StudentOverviewCase
{
    use AssessmentFixture;

    public function test_a_published_revision_without_a_frozen_input_shows_no_ca_or_mid(): void
    {
        $this->travelTo(self::NOON);
        $this->assessmentFixture($this->loginAs('ada'));
        $row = $this->overview()['results'][0];

        $this->assertSame(['id', 'code', 'title', 'ca', 'mid', 'total', 'grade'], array_keys($row));
        $this->assertSame('DEMO-CSC101', $row['code']);
        $this->assertSame('45', $row['total']);
        $this->assertSame('PASS', $row['grade']);
        $this->assertNull($row['ca']);
        $this->assertNull($row['mid']);
    }

    public function test_the_frozen_inputs_split_into_ca_and_mid_and_leave_the_examination_out(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $this->freezeInputs(DB::table('grades')->where('revision', 1)->sole());
        $row = $this->overview()['results'][0];

        $this->assertSame('20', $row['ca']);
        $this->assertSame('12', $row['mid']);
        $this->assertSame('45', $row['total']);
        $this->assertSame('PASS', $row['grade']);
    }

    public function test_unpublished_and_moderation_pending_revisions_never_reach_the_props(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $before = $this->overview()['results'];

        $this->assertCount(1, $before);
        $this->assertSame(['PASS'], array_column($before, 'grade'));

        DB::table('grades')->where('revision', 2)->update(['moderation_status' => 'approved',
            'approved_by' => $ada->id, 'approved_at' => now(), 'published_at' => now()]);
        $after = $this->overview()['results'];

        $this->assertCount(1, $after);
        $this->assertSame('97', $after[0]['total']);
        $this->assertSame('UNRELEASED', $after[0]['grade']);
        $this->assertNotContains('NOT-MODERATED', array_column($after, 'grade'));
        $this->assertNotContains('98', array_column($after, 'total'));
    }

    public function test_another_learners_course_deadline_and_grade_never_reach_the_props(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->assessmentFixture($ada);
        $tunde = User::where('email', 'tunde@demo.example.test')->firstOrFail();
        $rival = $this->enrolmentId($tunde, $course->id);
        $this->record('grades', ['policy_id' => DB::table('gradebooks')->value('policy_id'), 'enrolment_id' => $rival,
            'revision' => 1, 'total_percent' => 99, 'grade' => 'DISTINCTION', 'moderation_status' => 'approved',
            'approved_by' => $ada->id, 'approved_at' => now(), 'published_at' => now()]);
        $handed = $this->record('submissions', ['assignment_id' => $this->assignmentId('=Outstanding'), 'enrolment_id' => $rival]);
        $version = $this->record('submission_versions', ['submission_id' => $handed, 'revision' => 1,
            'receipt' => 'RECEIPT-TUNDE', 'submitted_at' => now(), 'submitted_by' => $tunde->id]);
        $this->record('submission_recipients', ['version_id' => $version, 'enrolment_id' => $rival]);

        $this->loginAs('ada');
        $mine = $this->overview();
        $this->assertSame(['PASS'], array_column($mine['results'], 'grade'));
        $this->assertSame(['45'], array_column($mine['results'], 'total'));
        $this->assertSame(['=Outstanding'], array_column($mine['pending'], 'title'));

        $this->loginAs('tunde');
        $theirs = $this->overview();
        $this->assertSame(['DEMO-CSC101'], array_column($theirs['courses'], 'code'));
        $this->assertSame(['99'], array_column($theirs['results'], 'total'));
        $this->assertNotContains('45', array_column($theirs['results'], 'total'));
        $this->assertNotContains('PASS', array_column($theirs['results'], 'grade'));
        $this->assertSame(['Submitted work'], array_column($theirs['pending'], 'title'));
    }

    /**
     * One published revision frozen against an examination, a manual paper and a tutorial.
     */
    private function freezeInputs(object $published): void
    {
        $book = DB::table('gradebooks')->value('id');
        $exam = DB::table('assessment_scores')->where('revision', 1)->value('id');
        $manual = $this->score($book, $published, 'Midterm paper', 'manual', 20, 30, 50);
        $tutorial = $this->score($book, $published, 'Tutorial 1', 'assignment', 8, 25, 10);
        $inputs = [$exam => 40, $manual => 30, $tutorial => 25];
        $maxima = [$exam => 100, $manual => 50, $tutorial => 10];

        foreach ($inputs as $score => $weight) {
            $this->record('grade_inputs', ['grade_id' => $published->id, 'score_id' => $score,
                'applied_weight' => $weight, 'maximum_score' => $maxima[$score]]);
        }
    }

    private function score(string $book, object $published, string $title, string $kind, int $points, int $weight, int $maximum): string
    {
        $item = $this->record('assessment_items', ['gradebook_id' => $book, 'title' => $title, 'kind' => $kind,
            'weight_percent' => $weight, 'maximum_score' => $maximum]);

        return $this->record('assessment_scores', ['item_id' => $item, 'enrolment_id' => $published->enrolment_id,
            'revision' => 1, 'points' => $points, 'reason' => 'Fixture', 'changed_at' => now(), 'released_at' => now()]);
    }
}
