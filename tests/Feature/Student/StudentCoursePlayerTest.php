<?php

namespace Tests\Feature\Student;

use App\Models\LessonProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The learner's course player on its own URL, and the desk URL that hands a learner over to it.
 */
final class StudentCoursePlayerTest extends StudentCoursePlayerCase
{
    public function test_the_player_reads_on_the_learner_url_and_the_desk_keeps_the_authoring_surface(): void
    {
        $this->travelTo(self::NOON);
        $play = $this->play();
        $this->get($play)->assertRedirect(route('login'));
        $this->loginAs('ada');
        $this->assertSame('Student/CoursePlayer', $this->pageComponent($play));
        $props = $this->data($play);
        $this->assertSame(self::PROPS, array_values(array_intersect(self::PROPS, array_keys($props))));
        $this->assertSame([], array_intersect(self::DESK_ONLY, array_keys($props)));
        $this->assertSame($play, $props['base']);
        $lesson = $props['lessons'][0]['id'];
        $this->get($this->desk())->assertRedirect($play);
        $this->get($this->desk($lesson))->assertRedirect($play.'?lesson='.$lesson);
        $this->loginAs('lecturer');
        $this->get($play)->assertForbidden();
        $this->assertSame('Learning/Content', $this->pageComponent($this->desk()));
        $this->assertArrayNotHasKey('player', $this->data($this->desk()));
        $this->assertTrue($this->data($this->desk())['staff']);
        $this->assertSame('Learning/Content', $this->pageComponent($this->desk().'?preview=1'));
        $this->loginAs('officer');
        $this->get($this->desk())->assertNotFound();
    }

    public function test_the_player_is_the_frozen_shape_over_the_lessons_the_desk_already_released(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        $lessons = $this->data($this->play())['lessons'];
        DB::table('modules')->where('id', $lessons[0]['id'])
            ->update(['updated_at' => '2026-11-20 09:00:00', 'duration_minutes' => 31]);
        $player = $this->player();
        $reading = $player['resources'][0];
        $this->assertSame(self::PLAYER, array_keys($player));
        $this->assertSame(self::HEADER, array_keys($player['header']));
        $this->assertSame(['DEMO-CSC101', 'Blended', 'Demo Lecturer', 0], array_values($player['header']));
        $this->assertSame(self::LESSON, array_keys($lessons[0]));
        $this->assertNull($lessons[0]['duration_minutes']);
        $this->assertSame(31, $this->data($this->play())['lessons'][0]['duration_minutes']);
        $this->assertSame($lessons[0]['id'], $player['currentId']);
        $this->assertSame([null, null, []], [$player['previous'], $player['next'], $player['activities']]);
        $this->assertSame('20 Nov 2026', $player['updatedLabel']);
        $this->assertSame(route('community.board', $this->course(), false), $player['questionHref']);
        $this->assertSame(route('student.downloads', [], false), $player['offlineHref']);
        $this->assertSame(self::RESOURCE, array_keys($reading));
        $this->assertSame(['First reading', 'Text', null, null],
            [$reading['name'], $reading['typeLabel'], $reading['sizeLabel'], $reading['downloadHref']]);
    }

    public function test_only_a_released_lesson_is_offered_and_a_typed_id_cannot_reach_more(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        $course = $this->course();
        $hidden = [$this->lesson($course, 2, 'Never published', 'draft:chapter'),
            $this->lesson($course, 3, 'Opens next week', 'chapter', ['opens_at' => now()->addWeek()]),
            $this->lesson($course, 4, 'Closed last week', 'chapter', ['closes_at' => now()->subDay()])];
        $released = $this->lesson($course, 5, 'Week five', 'chapter');
        $lessons = $this->data($this->play())['lessons'];
        $this->assertSame(['Getting started: Introduction to Computing', 'Week five'], array_column($lessons, 'title'));

        foreach ($hidden as $lesson) {
            $this->assertSame($lessons[0]['id'], $this->player($lesson)['currentId']);
        }

        $this->assertSame($released, $this->player($released)['currentId']);
        $this->assertSame($lessons[0]['id'], $this->player((string) Str::uuid7())['currentId']);
        $foreign = DB::table('modules')->where('offering_id', $this->offeringId('DEMO-CSC102-2026-1'))->value('id');
        $this->get($this->play($foreign))->assertNotFound();
    }

    public function test_a_learner_who_has_lost_the_course_reads_the_missing_page_on_either_url(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        DB::table('enrolments')->where('id', $this->enrolmentId($ada, $this->course()))
            ->update(['status' => 'withdrawn']);
        $this->get($this->play())->assertNotFound();
        $this->get($this->desk())->assertNotFound();
        $this->get(route('learning.index', $this->offeringId('DEMO-CSC101-2026-2')))->assertNotFound();
    }

    public function test_marking_a_lesson_complete_posts_on_the_learner_url_and_returns_to_that_lesson(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        $lesson = $this->data($this->play())['lessons'][0]['id'];
        $this->assertSame(0, (int) $this->player()['header']['progress']);

        $this->post(route('student.courses.complete', ['offering' => $this->course(), 'lesson' => $lesson]))
            ->assertRedirect($this->play($lesson));
        $this->assertSame($lesson, LessonProgress::sole()->module_id);
        $this->assertSame(100, (int) $this->player()['header']['progress']);
    }

    public function test_the_learner_completion_seam_refuses_staff_and_a_lesson_of_another_course(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        $lesson = $this->data($this->play())['lessons'][0]['id'];
        $this->loginAs('lecturer');
        $this->post(route('student.courses.complete', ['offering' => $this->course(), 'lesson' => $lesson]))
            ->assertForbidden();
        $this->loginAs('ada');
        $foreign = (string) DB::table('modules')
            ->where('offering_id', $this->offeringId('DEMO-CSC102-2026-1'))->value('id');
        $this->post(route('student.courses.complete', ['offering' => $this->course(), 'lesson' => $foreign]))
            ->assertNotFound();
        $this->post(route('student.courses.complete',
            ['offering' => $this->course(), 'lesson' => (string) Str::uuid7()]))->assertNotFound();
        $this->assertSame(0, LessonProgress::count());
    }

    public function test_the_player_shows_the_course_own_outcomes_in_the_order_they_were_recorded(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        $course = (string) DB::table('offerings')->where('id', $this->course())->value('curriculum_course_id');
        $other = (string) DB::table('offerings')
            ->where('external_offering_id', 'DEMO-CSC102-2026-1')->value('curriculum_course_id');
        $this->assertSame([], $this->player()['outcomes']);

        $this->outcome($course, 'Explain the double entry behind a journal.', '2026-11-05 09:00:00');
        $this->outcome($other, 'Read the statements of another course.', '2026-11-01 09:00:00');
        $this->outcome($course, 'Post a trial balance and prove it agrees.', '2026-11-01 09:00:00');

        $this->assertSame([
            'Post a trial balance and prove it agrees.',
            'Explain the double entry behind a journal.',
        ], $this->player()['outcomes']);
    }

    private function outcome(string $curriculumCourse, string $statement, string $recorded): void
    {
        $this->record('course_outcomes', ['curriculum_course_id' => $curriculumCourse, 'statement' => $statement,
            'created_at' => $recorded, 'updated_at' => $recorded]);
    }
}
