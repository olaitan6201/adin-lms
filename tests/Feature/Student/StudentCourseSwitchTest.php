<?php

namespace Tests\Feature\Student;

use Illuminate\Support\Str;

/**
 * The reference the register's checklist card follows, and the course list the switcher may move it to.
 */
final class StudentCourseSwitchTest extends StudentOverviewCase
{
    public function test_the_checklist_switches_to_the_course_the_learner_asks_for(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        $second = $this->offeringId('DEMO-CSC102-2026-1');
        $switched = $this->data("/student/courses?course={$second}")['courses']['checklist'];

        $this->assertSame($second, $switched['id']);
        $this->assertSame('DEMO-CSC102', $switched['code']);
        $this->assertNotContains('Getting started: Introduction to Computing', array_column($switched['rows'], 'title'));
    }

    public function test_a_course_the_learner_does_not_hold_never_owns_the_checklist(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        $first = $this->offeringId('DEMO-CSC101-2026-1');
        $draft = $this->offeringId('DEMO-CSC101-2026-2');

        $this->assertSame($first, $this->data("/student/courses?course={$draft}")['courses']['checklist']['id']);
        $this->assertSame($first, $this->data('/student/courses?course='.Str::uuid())['courses']['checklist']['id']);
    }

    public function test_the_course_lookup_answers_only_with_the_learners_own_courses(): void
    {
        $this->travelTo(self::NOON);
        $this->get(route('student.courses.options', ['q' => 'csc']))->assertRedirect(route('login'));
        $this->loginAs('lecturer');
        $this->get(route('student.courses.options', ['q' => 'csc']))->assertForbidden();
        $this->loginAs('ada');
        $answer = $this->getJson(route('student.courses.options', ['q' => 'csc']))->assertOk();
        $options = $answer->json('options');
        $register = $this->data('/student/courses')['courses'];

        $this->assertSame(['value', 'label', 'description'], array_keys($options[0]));
        $this->assertSame(array_column($register['courses'], 'id'), array_column($options, 'value'));
        $this->assertNotContains($this->offeringId('DEMO-CSC101-2026-2'), array_column($options, 'value'));
        $this->assertStringContainsString('DEMO-CSC101', $options[0]['label']);
        $this->assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'));
        $this->assertSame([], $this->getJson(route('student.courses.options', ['q' => 'c']))->assertOk()->json('options'));
        $this->assertSame([], $this->getJson(route('student.courses.options', ['q' => 'absent']))->assertOk()->json('options'));
    }
}
