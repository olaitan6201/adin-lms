<?php

namespace Tests\Feature\Student;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The learner's course register: the dashboard's own course set plus the lesson checklist of the course the
 * switcher is showing.
 */
final class StudentCoursesTest extends StudentOverviewCase
{
    private const PROPS = ['description', 'courses', 'checklist', 'courseOptionsHref', 'downloadsHref', 'timetableHref'];

    private const CARD = ['id', 'code', 'title', 'lecturer', 'mode', 'progress', 'lessonsCompleted',
        'lessonsTotal', 'nextLesson', 'href'];

    private const CHECKLIST = ['id', 'code', 'rows'];

    private const ROW = ['id', 'sequence', 'title', 'state', 'stateLabel'];

    public function test_the_register_is_for_learners_only_and_is_never_shared_from_a_cache(): void
    {
        $this->get(route('student.courses'))->assertRedirect(route('login'));

        foreach (['lecturer', 'officer'] as $login) {
            $this->loginAs($login);
            $this->get(route('student.courses'))->assertForbidden();
        }

        $plain = User::factory()->create();
        $this->actingAs($plain)->withSession(['security.mfa_user' => $plain->id]);
        $this->get(route('student.courses'))->assertForbidden();
        $this->loginAs('ada');
        $headers = $this->get(route('student.courses'))->assertOk()->headers;
        $this->assertStringContainsString('private', (string) $headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $headers->get('Cache-Control'));
    }

    public function test_the_register_hands_the_learner_their_own_courses_in_the_frozen_shape(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $csc101 = $this->offeringId('DEMO-CSC101-2026-1');
        $this->takeLesson($ada, $csc101);
        $register = $this->data('/student/courses')['courses'];

        $this->assertSame(self::PROPS, array_keys($register));
        $this->assertSame(self::CARD, array_keys($register['courses'][0]));
        $this->assertSame(['DEMO-CSC101', 'DEMO-CSC102'], array_column($register['courses'], 'code'));
        $this->assertSame(array_column($this->overview()['courses'], 'code'), array_column($register['courses'], 'code'));
        $this->assertSame('Two registered courses for the 2026/2027 first semester, 6 units in total.', $register['description']);
        $this->assertSame('Demo Lecturer', $register['courses'][0]['lecturer']);
        $this->assertSame('Blended', $register['courses'][0]['mode']);
        $this->assertSame([100, 0], array_column($register['courses'], 'progress'));
        $this->assertSame([1, 1], array_column($register['courses'], 'lessonsTotal'));
        $this->assertNull($register['courses'][0]['nextLesson']);
        $this->assertSame('Getting started: Programming Fundamentals', $register['courses'][1]['nextLesson']);
        $this->assertSame(route('student.courses.play', $csc101, false), $register['courses'][0]['href']);
        $this->assertSame(route('student.downloads', [], false), $register['downloadsHref']);
        $this->assertSame(route('student.courses.options', [], false), $register['courseOptionsHref']);
        $this->assertSame(route('insights.calendar', [], false), $register['timetableHref']);
    }

    public function test_an_unallocated_offering_names_no_lecturer_and_an_unlisted_mode_shows_no_wire_value(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        DB::table('offerings')->where('external_offering_id', 'DEMO-CSC101-2026-1')->update(['lead_lecturer_id' => null]);
        DB::table('offerings')->where('external_offering_id', 'DEMO-CSC102-2026-1')->update(['delivery_mode' => 'distance']);
        $register = $this->data('/student/courses')['courses'];

        $this->assertNull($register['courses'][0]['lecturer']);
        $this->assertSame('Blended', $register['courses'][0]['mode']);
        $this->assertNull($register['courses'][1]['mode']);
        $this->assertSame('Demo Lecturer', $register['courses'][1]['lecturer']);
    }

    public function test_the_checklist_belongs_to_the_first_course_and_keeps_the_other_courses_out(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $first = $this->offeringId('DEMO-CSC101-2026-1');
        $seen = $this->lesson($first, 2, 'Office hours', 'topic');
        $this->lesson($this->offeringId('DEMO-CSC102-2026-1'), 2, 'Another course lesson', 'weekly');
        $this->takeLesson($ada, $first);
        $this->record('lesson_progress', ['enrolment_id' => $this->enrolmentId($ada, $first), 'module_id' => $seen,
            'last_seen' => now(), 'completed_at' => null]);
        $checklist = $this->data('/student/courses')['courses']['checklist'];
        $rows = $checklist['rows'];

        $this->assertSame(self::CHECKLIST, array_keys($checklist));
        $this->assertSame($first, $checklist['id']);
        $this->assertSame('DEMO-CSC101', $checklist['code']);
        $this->assertSame(self::ROW, array_keys($rows[0]));
        $this->assertSame(['Getting started: Introduction to Computing', 'Office hours'], array_column($rows, 'title'));
        $this->assertNotContains('Another course lesson', array_column($rows, 'title'));
        $this->assertSame(['Lesson 1', 'Lesson 2'], array_column($rows, 'sequence'));
        $this->assertSame(['complete', 'in progress'], array_column($rows, 'state'));
        $this->assertSame(['Done', 'In progress'], array_column($rows, 'stateLabel'));
    }

    public function test_an_unpublished_or_later_lesson_stays_out_and_a_locked_one_is_never_next(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        $first = $this->offeringId('DEMO-CSC101-2026-1');
        $this->lesson($first, 2, 'Practice set 3.1', 'chapter', [
            'prerequisite_id' => DB::table('modules')->where('offering_id', $first)->orderBy('position')->value('id'),
        ]);
        $this->lesson($first, 3, 'Never published', 'draft:chapter');
        $this->lesson($first, 4, 'Opens next week', 'chapter', ['opens_at' => now()->addWeek()]);
        $register = $this->data('/student/courses')['courses'];
        $rows = $register['checklist']['rows'];

        $this->assertSame(['Lesson 1', 'Lesson 2'], array_column($rows, 'sequence'));
        $this->assertSame(['available', 'locked'], array_column($rows, 'state'));
        $this->assertSame(['Available', 'Locked'], array_column($rows, 'stateLabel'));
        $this->assertSame(1, $register['courses'][0]['lessonsTotal']);
        $this->assertSame('Getting started: Introduction to Computing', $register['courses'][0]['nextLesson']);
        $this->assertNotContains('Practice set 3.1', array_column($register['courses'], 'nextLesson'));
        $this->assertNotContains('Never published', array_column($rows, 'title'));
        $this->assertNotContains('Opens next week', array_column($rows, 'title'));
    }

    public function test_a_learner_with_nothing_registered_reads_an_honest_empty_register(): void
    {
        $this->travelTo(self::NOON);
        $learner = Student::factory()->create();
        $this->actingAs($learner->user)->withSession(['security.mfa_user' => $learner->user->id]);
        $register = $this->data('/student/courses')['courses'];

        $this->assertSame(self::PROPS, array_keys($register));
        $this->assertSame('No registered course is published to you yet.', $register['description']);
        $this->assertSame([], $register['courses']);
        $this->assertNull($register['checklist']);
        $this->assertSame(route('student.courses.options', [], false), $register['courseOptionsHref']);
        $this->assertNull($register['downloadsHref']);
        $this->assertSame(route('insights.calendar', [], false), $register['timetableHref']);
        $this->assertSame([], $this->getJson(route('student.courses.options', ['q' => 'csc']))->assertOk()->json('options'));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function lesson(string $offering, int $position, string $title, string $kind, array $extra = []): string
    {
        return $this->record('modules', ['offering_id' => $offering, 'position' => $position, 'title' => $title,
            'kind' => $kind, 'body' => 'Fixture lesson'] + $extra);
    }
}
