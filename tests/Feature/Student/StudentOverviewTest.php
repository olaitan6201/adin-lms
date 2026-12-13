<?php

namespace Tests\Feature\Student;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Insights\AssessmentFixture;

final class StudentOverviewTest extends StudentOverviewCase
{
    use AssessmentFixture;

    public function test_a_signed_in_learner_reads_their_own_figures_in_every_contract_slot(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->assessmentFixture($ada);
        $this->takeLesson($ada, $course->id);
        $this->markAttendance($ada, $course->id);
        $overview = $this->overview();

        $this->assertSame(self::KEYS, array_keys($overview));
        $this->assertStringContainsString((string) $ada->full_name, $overview['greeting']);
        $this->assertSame('2 registered courses are running for the 2026/2027 first semester. 1 assignment outstanding, 1 due today.', $overview['description']);
        $this->assertSame(self::TILES, array_column($overview['tiles'], 'id'));
        $this->assertSame(self::TILE_KEYS, array_keys($overview['tiles'][0]));
        $this->assertSame(self::TILES, array_keys($tiles = array_column($overview['tiles'], null, 'id')));
        $this->assertSame('2', $tiles['courses']['value']);
        $this->assertSame('6 units', $tiles['courses']['changeLabel']);
        $this->assertNull($tiles['courses']['change']);
        $this->assertSame('1', $tiles['lessons']['value']);
        $this->assertSame('+1', $tiles['lessons']['change']);
        $this->assertSame('up', $tiles['lessons']['changeTone']);
        $this->assertSame('1', $tiles['pending']['value']);
        $this->assertSame('1 due today', $tiles['pending']['changeLabel']);
        $this->assertSame('50%', $tiles['attendance']['value']);
        $this->assertNull($tiles['attendance']['change']);
        $this->assertSame('2 sessions recorded', $tiles['attendance']['changeLabel']);
    }

    public function test_the_lists_name_the_learners_own_courses_lessons_deadlines_and_targets(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->assessmentFixture($ada);
        $this->takeLesson($ada, $course->id);
        $overview = $this->overview();

        $this->assertSame(['id', 'code', 'title', 'progress', 'lessonsCompleted', 'lessonsTotal', 'href'], array_keys($overview['courses'][0]));
        $this->assertSame(['DEMO-CSC101', 'DEMO-CSC102'], array_column($overview['courses'], 'code'));
        $this->assertSame([100, 0], array_column($overview['courses'], 'progress'));
        $this->assertSame([1, 0], array_column($overview['courses'], 'lessonsCompleted'));
        $this->assertSame('2 registered courses for the 2026/2027 first semester', $overview['coursesSubtitle']);
        $this->assertSame(route('student.courses', [], false), $overview['coursesHref']);
        $this->get($overview['courses'][0]['href'])->assertOk();

        $this->assertSame(['code', 'title', 'summary', 'progress', 'href', 'offlineHref', 'figures'], array_keys($overview['study']));
        $this->assertSame('DEMO-CSC101', $overview['study']['code']);
        $this->assertSame('Getting started: Introduction to Computing', $overview['study']['title']);
        $this->assertSame('First reading is ready in this lesson. You have opened every released lesson in DEMO-CSC101.', $overview['study']['summary']);
        $this->assertSame(route('student.courses.play', $course->id, false), $overview['resume']['href']);
        $this->assertSame('Resume DEMO-CSC101', $overview['resume']['label']);
        $this->assertSame(route('student.downloads', [], false), $overview['downloadsHref']);
        $this->assertSame(route('student.downloads', [], false), $overview['study']['offlineHref']);
        $this->assertSame(['Lessons completed this week', 'Next quiz', 'Feedback waiting'], array_column($overview['study']['figures'], 'label'));
        $this->assertSame('Submitted work', $overview['study']['figures'][2]['hint']);
        $this->get(strtok($overview['study']['href'], '#'))->assertOk();

        $this->assertSame(['id', 'when', 'iso', 'today', 'title', 'meta'], array_keys($overview['upcoming'][0]));
        $this->assertSame(['=Outstanding', 'Submitted work'], array_column($overview['upcoming'], 'title'));
        $this->assertSame('Deadlines and sessions in the next two weeks', $overview['upcomingSubtitle']);
        $this->assertSame('the next two weeks', $overview['upcomingHorizon']);
        $this->assertSame('Today, 13:00', $overview['upcoming'][0]['when']);
        $this->assertTrue($overview['upcoming'][0]['today']);

        $this->assertSame(['id', 'title', 'code', 'due', 'state', 'tone', 'href'], array_keys($overview['pending'][0]));
        $this->assertSame(['=Outstanding'], array_column($overview['pending'], 'title'));
        $this->assertSame('26 Nov, 13:00', $overview['pending'][0]['due']);
        $this->assertSame('Not submitted', $overview['pending'][0]['state']);
        $this->assertSame('amber', $overview['pending'][0]['tone']);
        $this->assertSame(1, $overview['pendingCount']);
        $this->get($overview['pending'][0]['href'])->assertOk();
    }

    public function test_notices_are_the_learners_own_published_posts_newest_first_and_capped(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->assessmentFixture($ada);
        $author = User::where('email', 'lecturer@demo.example.test')->firstOrFail();
        $posts = [
            'Assembly in the hall at noon on Monday, and the venue list follows after that.' => [null, -1, 'Mid-term timetable is out'],
            'Coursework clinic is open' => [$course->id, -2, null],
            'Lab keys at the desk' => [$this->offeringId('DEMO-CSC102-2026-1'), -3, null],
            'Supper old notice' => [$course->id, -4, null],
            'Outside our courses' => [$this->offeringId('DEMO-CSC101-2026-2'), -5, null],
            'Not published yet' => [null, 2, null],
        ];

        foreach ($posts as $body => [$offering, $hours, $title]) {
            $this->record('announcements', ['offering_id' => $offering, 'author_id' => $author->id, 'title' => $title,
                'body' => $body, 'published_at' => now()->addHours($hours)]);
        }

        $this->record('announcements', ['offering_id' => null, 'author_id' => $author->id, 'body' => 'Never published', 'published_at' => null]);
        $notices = $this->overview()['notices'];

        $this->assertSame(['id', 'title', 'meta', 'time'], array_keys($notices[0]));
        $this->assertSame(['Mid-term timetable is out', 'Coursework clinic is open', 'Lab keys at the desk'], array_column($notices, 'title'));
        $this->assertSame(['Institution', 'DEMO-CSC101', 'DEMO-CSC102'], array_column($notices, 'meta'));
        $this->assertNotContains('Never published', array_column($notices, 'title'));
        $this->assertNotContains('Outside our courses', array_column($notices, 'title'));
    }

    public function test_a_learner_with_no_record_at_all_still_renders_every_list_empty(): void
    {
        $this->travelTo(self::NOON);
        $learner = Student::factory()->create();
        $this->actingAs($learner->user)->withSession(['security.mfa_user' => $learner->user->id]);
        $overview = $this->overview();

        $this->assertSame(self::KEYS, array_keys($overview));
        $this->assertSame('No registered course is published to you yet.', $overview['description']);
        $this->assertNull($overview['study']);
        $this->assertNull($overview['resume']);
        $this->assertNull($overview['downloadsHref']);
        $this->assertNull($overview['coursesHref']);
        $this->assertSame([], $overview['upcoming']);
        $this->assertSame([], $overview['courses']);
        $this->assertSame([], $overview['pending']);
        $this->assertSame([], $overview['results']);
        $this->assertSame([], $overview['notices']);
        $this->assertSame(0, $overview['pendingCount']);
        $this->assertSame('0 registered courses for the 2026/2027 first semester', $overview['coursesSubtitle']);
        $this->assertSame(self::TILES, array_column($overview['tiles'], 'id'));
        $tiles = array_column($overview['tiles'], null, 'id');
        $this->assertSame('0', $tiles['courses']['value']);
        $this->assertSame('0 units', $tiles['courses']['changeLabel']);
        $this->assertSame('0', $tiles['lessons']['value']);
        $this->assertNull($tiles['lessons']['change']);
        $this->assertSame('none this week', $tiles['lessons']['changeLabel']);
        $this->assertNull($tiles['lessons']['changeTone']);
        $this->assertNull($tiles['attendance']['value']);
        $this->assertNull($tiles['attendance']['change']);
        $this->assertSame('0 sessions recorded', $tiles['attendance']['changeLabel']);
        $this->assertSame('Nothing outstanding', $tiles['pending']['changeLabel']);
    }

    public function test_a_study_group_and_a_scheduled_class_state_themselves_rather_than_an_invented_row(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->assessmentFixture($ada);
        $group = $this->record('study_groups', ['offering_id' => $course->id, 'name' => 'Fixture team']);
        $mates = [$this->enrolmentId($ada, $course->id), $this->enrolmentId($this->tunde(), $course->id)];

        foreach ($mates as $mate) {
            $this->record('group_members', ['group_id' => $group, 'enrolment_id' => $mate]);
        }

        $this->record('classes', ['offering_id' => $course->id, 'title' => 'Guest lecture', 'status' => 'scheduled',
            'starts_at' => now()->addDay()->setTime(9, 30), 'ends_at' => now()->addDay()->setTime(10, 30)]);
        DB::table('assignments')->where('id', $this->assignmentId('=Outstanding'))->update(['group_work' => true]);
        $overview = $this->overview();
        $row = $overview['pending'][0];

        $this->assertSame('Group of 2', $row['state']);
        $this->assertSame('sky', $row['tone']);
        $this->assertSame('Tomorrow, 09:30', $overview['upcoming'][2]['when']);
        $this->assertSame('DEMO-CSC101 · live class', $overview['upcoming'][2]['meta']);
    }

    public function test_the_quiz_figure_gives_a_date_in_its_value_and_names_the_quiz_in_its_hint(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->assessmentFixture($ada);
        $lesson = DB::table('modules')->where('offering_id', $course->id)->orderBy('position')->value('id');
        $this->linkQuiz((string) $lesson, (string) DB::table('assessment_items')->where('title', 'Exam One')->value('id'));
        $quiz = $this->overview()['study']['figures'][1];

        $this->assertSame('Thursday', $quiz['value']);
        $this->assertSame('Exam One · Getting started: Introduction to Computi...', $quiz['hint']);
    }

    public function test_an_unscheduled_quiz_says_so_instead_of_borrowing_the_lesson_title(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->assessmentFixture($ada);
        $lesson = DB::table('modules')->where('offering_id', $course->id)->orderBy('position')->value('id');
        $item = $this->record('assessment_items', ['gradebook_id' => DB::table('gradebooks')->where('offering_id', $course->id)->value('id'),
            'weight_percent' => 10, 'maximum_score' => 50, 'title' => 'Paper without a slot', 'kind' => 'exam']);
        $this->linkQuiz((string) $lesson, $item);
        $quiz = $this->overview()['study']['figures'][1];

        $this->assertSame('No date set', $quiz['value']);
        $this->assertSame('Paper without a slot · Getting started: Introduction to Computi...', $quiz['hint']);
    }

    private function linkQuiz(string $lessonId, string $itemId): void
    {
        $this->record('module_quizzes', ['module_id' => $lessonId, 'assessment_item_id' => $itemId]);
    }

    private function tunde(): User
    {
        return User::where('email', 'tunde@demo.example.test')->firstOrFail();
    }
}
