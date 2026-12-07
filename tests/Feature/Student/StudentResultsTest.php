<?php

namespace Tests\Feature\Student;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Insights\AssessmentFixture;

/**
 * The learner's results screen: every published revision, the examination arm, and nothing unreleased.
 */
final class StudentResultsTest extends StudentOverviewCase
{
    use AssessmentFixture;

    private const PROPS = ['description', 'units', 'rows', 'queryHref'];

    private const ROW = ['id', 'code', 'title', 'ca', 'mid', 'final', 'total', 'grade'];

    public function test_the_results_screen_is_for_learners_only_and_is_never_shared_from_a_cache(): void
    {
        $this->get(route('student.results'))->assertRedirect(route('login'));

        foreach (['lecturer', 'officer'] as $login) {
            $this->loginAs($login);
            $this->get(route('student.results'))->assertForbidden();
        }

        $plain = User::factory()->create();
        $this->actingAs($plain)->withSession(['security.mfa_user' => $plain->id]);
        $this->get(route('student.results'))->assertForbidden();
        $this->loginAs('ada');
        $headers = $this->get(route('student.results'))->assertOk()->headers;
        $this->assertStringContainsString('private', (string) $headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $headers->get('Cache-Control'));
    }

    public function test_the_released_row_holds_the_frozen_shape_and_the_examination_lands_in_final(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $this->freezeInputs(DB::table('grades')->where('revision', 1)->sole());
        $results = $this->results();

        $this->assertSame(self::PROPS, array_keys($results));
        $this->assertSame(self::ROW, array_keys($results['rows'][0]));
        $this->assertSame('DEMO-CSC101', $results['rows'][0]['code']);
        $this->assertSame('Introduction to Computing', $results['rows'][0]['title']);
        $this->assertSame('20', $results['rows'][0]['ca']);
        $this->assertSame('12', $results['rows'][0]['mid']);
        $this->assertSame('18', $results['rows'][0]['final']);
        $this->assertSame('45', $results['rows'][0]['total']);
        $this->assertSame('PASS', $results['rows'][0]['grade']);
        $this->assertSame('6', $results['units']);
        $this->assertSame('One published result is released to you for the 2026/27 first semester.', $results['description']);
        $this->assertSame(route('community.inbox', [], false), $results['queryHref']);
    }

    public function test_a_component_the_frozen_inputs_do_not_carry_reads_null_and_never_zero(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $row = $this->results()['rows'][0];

        $this->assertNull($row['ca']);
        $this->assertNull($row['mid']);
        $this->assertNull($row['final']);
        $this->assertSame('45', $row['total']);
    }

    public function test_a_revision_that_is_not_published_never_reaches_the_props_or_leaks_its_numbers(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $first = $this->results()['rows'];
        $rev2 = DB::table('grades')->where('revision', 2)->sole();
        $rev3 = DB::table('grades')->where('revision', 3)->sole();

        $this->assertSame(['PASS'], array_column($first, 'grade'));
        $this->assertNotContains('97', array_column($first, 'total'));
        $this->assertNotContains('98', array_column($first, 'total'));

        DB::table('grades')->where('id', $rev2->id)->update(['moderation_status' => 'approved',
            'approved_by' => $ada->id, 'approved_at' => now(), 'published_at' => now()]);
        $newest = $this->results()['rows'];

        $this->assertSame(['UNRELEASED'], array_column($newest, 'grade'));
        $this->assertSame(['97'], array_column($newest, 'total'));
        $this->assertNotContains('NOT-MODERATED', array_column($newest, 'grade'));
        $this->assertNotContains('98', array_column($newest, 'total'));

        DB::table('grades')->where('id', $rev3->id)->update(['moderation_status' => 'approved',
            'approved_by' => $ada->id, 'approved_at' => now(), 'published_at' => now()->addDay()]);

        $this->assertSame(['97'], array_column($this->results()['rows'], 'total'));
    }

    public function test_every_released_course_appears_so_the_dashboard_row_limit_is_not_inherited(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $this->releaseSixMoreCourses($ada->id, (string) $ada->student->id);
        $results = $this->results();
        $codes = array_column($results['rows'], 'code');

        $this->assertCount(7, $results['rows']);
        $this->assertSame(['DEMO-CSC101', 'DEMO-X01', 'DEMO-X02', 'DEMO-X03', 'DEMO-X04', 'DEMO-X05', 'DEMO-X06'], $codes);
        $this->assertSame(['Seven published results are released to you for the 2026/27 first semester.'], [$results['description']]);
        $this->assertCount(6, $this->overview()['results']);
    }

    public function test_a_learner_with_nothing_published_reads_the_honest_empty_state(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        $registered = $this->results();

        $this->assertSame(self::PROPS, array_keys($registered));
        $this->assertSame([], $registered['rows']);
        $this->assertSame('No published result has been released to you yet.', $registered['description']);
        $this->assertSame('6', $registered['units']);
        $this->assertSame(route('community.inbox', [], false), $registered['queryHref']);
    }

    /** @return array<string, mixed> */
    private function results(): array
    {
        return $this->data('/student/results')['results'];
    }

    /**
     * Six further published offerings so the screen must show seven rows where the dashboard shows six.
     */
    private function releaseSixMoreCourses(string $approver, string $student): void
    {
        $policy = DB::table('gradebooks')->value('policy_id');
        $semester = DB::table('semesters')->where('position', 1)->value('id');
        $curriculum = DB::table('curricula')->value('id');
        $level = DB::table('academic_levels')->value('id');
        $department = DB::table('departments')->where('code', 'DEMO-CS')->value('id');

        for ($step = 1; $step <= 6; $step++) {
            $course = $this->record('courses', ['department_id' => $department, 'code' => "DEMO-X0$step"]);
            $entry = $this->record('curriculum_courses', ['curriculum_id' => $curriculum, 'course_id' => $course,
                'title' => "Extra course $step", 'description' => 'Fixture', 'credits' => '2', 'level_id' => $level,
                'semester_position' => 1, 'compulsory' => true]);
            $offering = $this->record('offerings', ['external_offering_id' => "DEMO-X0$step-2026-1",
                'curriculum_course_id' => $entry, 'semester_id' => $semester, 'section' => 'A', 'status' => 'published',
                'delivery_mode' => 'blended', 'approved_by' => $approver, 'approved_at' => now()]);
            $enrolment = $this->record('enrolments', ['student_id' => $student, 'offering_id' => $offering,
                'status' => 'registered', 'source_revision' => 1, 'enrolled_at' => now()]);
            $this->record('grades', ['policy_id' => $policy, 'enrolment_id' => $enrolment, 'revision' => 1,
                'total_percent' => 50 + $step, 'grade' => 'PASS', 'moderation_status' => 'approved',
                'approved_by' => $approver, 'approved_at' => now()->subMinutes($step), 'published_at' => now()->subMinutes($step)]);
        }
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
