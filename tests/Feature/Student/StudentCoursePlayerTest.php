<?php

namespace Tests\Feature\Student;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The learner's course player, served at the URL the app already owns for course content.
 */
final class StudentCoursePlayerTest extends StudentCoursePlayerCase
{
    public function test_a_learner_opens_the_player_and_staff_keep_the_authoring_desk(): void
    {
        $this->travelTo(self::NOON);
        $url = $this->desk();
        $this->get($url)->assertRedirect(route('login'));
        $this->loginAs('ada');
        $this->assertSame('Student/CoursePlayer', $this->pageComponent($url));
        $props = $this->data($url);
        $this->assertSame(self::PROPS, array_values(array_intersect(self::PROPS, array_keys($props))));
        $this->assertSame([], array_intersect(self::DESK_ONLY, array_keys($props)));
        $this->loginAs('lecturer');
        $this->assertSame('Learning/Content', $this->pageComponent($url));
        $this->assertArrayNotHasKey('player', $this->data($url));
        $this->assertTrue($this->data($url)['staff']);
        $this->assertSame('Learning/Content', $this->pageComponent($url.'?preview=1'));
        $this->loginAs('officer');
        $this->get($url)->assertNotFound();
    }

    public function test_the_player_is_the_frozen_shape_over_the_lessons_the_desk_already_released(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        $lessons = $this->data($this->desk())['lessons'];
        DB::table('modules')->where('id', $lessons[0]['id'])->update(['updated_at' => '2026-11-20 09:00:00']);
        $player = $this->player();
        $reading = $player['resources'][0];
        $this->assertSame(self::PLAYER, array_keys($player));
        $this->assertSame(self::HEADER, array_keys($player['header']));
        $this->assertSame(['DEMO-CSC101', 'Blended', 'Demo Lecturer', 0], array_values($player['header']));
        $this->assertSame(self::LESSON, array_keys($lessons[0]));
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
        $lessons = $this->data($this->desk())['lessons'];
        $this->assertSame(['Getting started: Introduction to Computing', 'Week five'], array_column($lessons, 'title'));

        foreach ($hidden as $lesson) {
            $this->assertSame($lessons[0]['id'], $this->player($lesson)['currentId']);
        }

        $this->assertSame($released, $this->player($released)['currentId']);
        $this->assertSame($lessons[0]['id'], $this->player((string) Str::uuid7())['currentId']);
        $foreign = DB::table('modules')->where('offering_id', $this->offeringId('DEMO-CSC102-2026-1'))->value('id');
        $this->get($this->desk($foreign))->assertNotFound();
    }

    public function test_a_learner_who_has_lost_the_course_reads_the_missing_page_the_desk_gives(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        DB::table('enrolments')->where('id', $this->enrolmentId($ada, $this->course()))
            ->update(['status' => 'withdrawn']);
        $this->get($this->desk())->assertNotFound();
        $this->get(route('learning.index', $this->offeringId('DEMO-CSC101-2026-2')))->assertNotFound();
    }
}
