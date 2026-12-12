<?php

namespace Tests\Feature\Student;

use App\Models\User;
use App\Services\Student\StudentResultPoints;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Insights\AssessmentFixture;

/**
 * The learner's results screen: every published revision, the examination arm, the standing behind the
 * tiles, and nothing unreleased.
 */
final class StudentResultsTest extends StudentOverviewCase
{
    use AssessmentFixture;

    private const PROPS = ['description', 'tiles', 'released', 'pending', 'rows', 'history', 'policy', 'sheet', 'queryHref'];

    private const ROW = ['id', 'code', 'title', 'ca', 'mid', 'final', 'total', 'grade'];

    private const STANDING_KEYS = ['label', 'value', 'hint'];

    private const STANDINGS = ['GPA this session', 'Units registered', 'Units earned', 'Class position'];

    private const SESSION_KEYS = ['session', 'courses', 'units', 'gpa'];

    private const POLICY = [
        ['arm' => 'Continuous assessment', 'weight' => '40.00', 'note' => 'of each course'],
        ['arm' => 'Mid-term', 'weight' => '20.00', 'note' => ''],
        ['arm' => 'Final examination', 'weight' => '40.00', 'note' => 'and is moderated before release'],
    ];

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
        $tiles = $results['tiles'];

        $this->assertSame(self::PROPS, array_keys($results));
        $this->assertSame(self::ROW, array_keys($results['rows'][0]));
        $this->assertSame('DEMO-CSC101', $results['rows'][0]['code']);
        $this->assertSame('Introduction to Computing', $results['rows'][0]['title']);
        $this->assertSame('20', $results['rows'][0]['ca']);
        $this->assertSame('12', $results['rows'][0]['mid']);
        $this->assertSame('18', $results['rows'][0]['final']);
        $this->assertSame('45', $results['rows'][0]['total']);
        $this->assertSame('PASS', $results['rows'][0]['grade']);
        $this->assertSame('One published result is released to you for the 2026/2027 first semester.', $results['description']);
        $this->assertSame(route('community.inbox', [], false), $results['queryHref']);
        $this->assertSame(self::STANDINGS, array_column($tiles, 'label'));
        $this->assertSame(self::STANDING_KEYS, array_keys($tiles[0]));
        $this->assertSame(1, $results['released']);
        $this->assertSame(1, $results['pending']);
        $this->assertSame(route('student.results.sheet', [], false), $results['sheet']);
        $this->assertSame([], $results['history']);
    }

    public function test_a_figure_with_no_scale_behind_it_reads_a_dash_that_names_the_missing_source(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $tiles = $this->results()['tiles'];

        $this->assertSame(['—', '6', '—', '—'], array_column($tiles, 'value'));
        $this->assertSame(StudentResultPoints::GAP_PINS, $tiles[0]['hint']);
        $this->assertSame('Across your registered courses', $tiles[1]['hint']);
        $this->assertSame(StudentResultPoints::GAP_PINS, $tiles[2]['hint']);
        $this->assertSame('No programme register lists you yet', $tiles[3]['hint']);
        $this->assertSame([], $this->results()['policy']);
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

    public function test_a_revision_waiting_for_publication_is_a_count_that_leaks_nothing_at_all(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $results = $this->results();
        $payload = json_encode($results, JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('NOT-MODERATED', $payload);
        $this->assertStringNotContainsString('UNRELEASED', $payload);
        $this->assertSame(['45'], array_column($results['rows'], 'total'));
        $this->assertSame(1, $results['released']);
        $this->assertSame(1, $results['pending']);
    }

    public function test_a_pinned_scale_a_programme_register_and_frozen_weights_back_every_figure(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $policy = DB::table('grades')->where('revision', 1)->value('policy_id');
        $this->pinScale((string) $policy);
        $this->weightPolicy((string) $policy);
        $this->registerClass((string) $policy);
        $results = $this->results();
        $tiles = $results['tiles'];

        $this->assertSame('4', $tiles[0]['value']);
        $this->assertSame('Credit-weighted on the 5-point scale for 2026/2027', $tiles[0]['hint']);
        $this->assertSame('3', $tiles[2]['value']);
        $this->assertSame('Band PASS and above on your scale', $tiles[2]['hint']);
        $this->assertSame('2', $tiles[3]['value']);
        $this->assertSame('of 3 with published results in BSc Computing', $tiles[3]['hint']);
        $this->assertSame(self::POLICY, $results['policy']);
    }

    public function test_an_earlier_session_is_history_and_the_running_session_is_not(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $this->releasePastSession((string) $ada->student->id, (string) DB::table('grades')->where('revision', 1)->value('policy_id'));
        $history = $this->results()['history'];

        $this->assertSame(self::SESSION_KEYS, array_keys($history[0]));
        $this->assertSame('2024/25', $history[0]['session']);
        $this->assertSame('1 course', $history[0]['courses']);
        $this->assertSame('2 units released', $history[0]['units']);
        $this->assertSame('—', $history[0]['gpa']);
        $this->assertSame(['2024/25'], array_column($history, 'session'));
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
        $this->assertSame(['Seven published results are released to you for the 2026/2027 first semester.'], [$results['description']]);
        $this->assertSame(7, $results['released']);
        $this->assertSame(1, $results['pending']);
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
        $this->assertSame(route('community.inbox', [], false), $registered['queryHref']);
        $this->assertSame(0, $registered['released']);
        $this->assertSame(2, $registered['pending']);
        $this->assertNull($registered['sheet']);
        $this->assertSame([], $registered['history']);
        $this->assertSame([], $registered['policy']);
        $this->assertSame(['—', '6', '—', '—'], array_column($registered['tiles'], 'value'));
        $this->assertSame('No result is released to you for 2026/2027', $registered['tiles'][0]['hint']);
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

    /**
     * The five-point scale the tiles are measured on: A carries the span, PASS the weakest credit, FAIL nothing.
     */
    private function pinScale(string $policy): void
    {
        foreach (['A' => [90, 5], 'PASS' => [50, 4], 'FAIL' => [0, 0]] as $letter => [$minimum, $points]) {
            $this->record('grade_boundaries', ['policy_id' => $policy, 'grade' => $letter,
                'minimum_percent' => $minimum, 'points' => $points]);
        }
    }

    /**
     * The frozen arms of the policy, in the order the score sheet prints them.
     */
    private function weightPolicy(string $policy): void
    {
        $book = DB::table('gradebooks')->value('id');

        foreach ([['assignment', 40, 100], ['manual', 20, 50], ['exam', 40, 100]] as $step => [$kind, $weight, $maximum]) {
            $item = $this->record('assessment_items', ['gradebook_id' => $book, 'title' => "Weighted $kind",
                'kind' => $kind, 'weight_percent' => $weight, 'maximum_score' => $maximum]);
            $this->record('grading_policy_items', ['policy_id' => $policy, 'assessment_item_id' => $item,
                'position' => $step, 'title' => "Weighted $kind", 'kind' => $kind,
                'weight_percent' => $weight, 'maximum_score' => $maximum]);
        }
    }

    /**
     * A programme register of three learners, each with a published result: one above, one level with ada.
     */
    private function registerClass(string $policy): void
    {
        $programme = DB::table('programmes')->value('id');
        $level = DB::table('academic_levels')->value('id');
        $session = DB::table('academic_sessions')->where('label', '2026/2027')->value('id');
        $offering = DB::table('offerings')->where('external_offering_id', 'DEMO-CSC101-2026-1')->value('id');
        $ada = DB::table('students')->where('external_student_id', 'DEMO-ADA')->value('id');
        $tunde = DB::table('students')->where('external_student_id', 'DEMO-TUNDE')->value('id');

        foreach ([$ada, $tunde, $this->record('students', ['external_student_id' => 'DEMO-PEER', 'source_name' => 'Peer Demo'])] as $step => $student) {
            $this->record('student_sessions', ['student_id' => $student, 'session_id' => $session,
                'programme_id' => $programme, 'level_id' => $level]);

            if ($step === 0) {
                continue;
            }

            $enrolment = $this->seat((string) $student, (string) $offering);
            $this->record('grades', ['policy_id' => $policy, 'enrolment_id' => $enrolment, 'revision' => 1,
                'total_percent' => 60 + $step, 'grade' => $step === 1 ? 'A' : 'PASS', 'moderation_status' => 'approved',
                'approved_by' => DB::table('users')->where('email', 'officer@demo.example.test')->value('id'),
                'approved_at' => now()->subMinutes($step + 1), 'published_at' => now()->subMinutes($step + 1)]);
        }
    }

    /**
     * A registered seat on the class offering, reused when the demo campus already enrolled the learner.
     */
    private function seat(string $student, string $offering): string
    {
        $held = DB::table('enrolments')->where('student_id', $student)->where('offering_id', $offering)->value('id');

        return $held === null
            ? $this->record('enrolments', ['student_id' => $student, 'offering_id' => $offering,
                'status' => 'registered', 'source_revision' => 1, 'enrolled_at' => now()])
            : (string) $held;
    }

    /**
     * A published result earned in a session the calendar has left behind, worth two units.
     */
    private function releasePastSession(string $student, string $policy): void
    {
        $session = $this->record('academic_sessions', ['label' => '2024/25', 'starts_on' => '2024-09-01', 'ends_on' => '2025-07-31']);
        $term = $this->record('semesters', ['session_id' => $session, 'position' => 1,
            'starts_on' => '2024-09-01', 'ends_on' => '2025-01-31']);
        $course = $this->record('courses', ['department_id' => DB::table('departments')->where('code', 'DEMO-CS')->value('id'),
            'code' => 'DEMO-PAST']);
        $entry = $this->record('curriculum_courses', ['curriculum_id' => DB::table('curricula')->value('id'),
            'course_id' => $course, 'title' => 'Past course', 'description' => 'Fixture', 'credits' => '2',
            'level_id' => DB::table('academic_levels')->value('id'), 'semester_position' => 1, 'compulsory' => true]);
        $offering = $this->record('offerings', ['external_offering_id' => 'DEMO-PAST-2024-1',
            'curriculum_course_id' => $entry, 'semester_id' => $term, 'section' => 'A', 'status' => 'published',
            'delivery_mode' => 'blended', 'approved_by' => DB::table('users')->where('email', 'officer@demo.example.test')->value('id'),
            'approved_at' => now()]);
        $enrolment = $this->record('enrolments', ['student_id' => $student, 'offering_id' => $offering,
            'status' => 'registered', 'source_revision' => 1, 'enrolled_at' => now()]);
        $this->record('grades', ['policy_id' => $policy, 'enrolment_id' => $enrolment, 'revision' => 1,
            'total_percent' => 61, 'grade' => 'PASS', 'moderation_status' => 'approved',
            'approved_by' => DB::table('users')->where('email', 'officer@demo.example.test')->value('id'),
            'approved_at' => now()->subYear(), 'published_at' => now()->subYear()]);
    }
}
