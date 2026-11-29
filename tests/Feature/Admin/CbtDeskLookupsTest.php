<?php

namespace Tests\Feature\Admin;

use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

class CbtDeskLookupsTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_lookups_only_offer_unconfigured_examination_items(): void
    {
        $this->authorQuestion();
        $item = $this->examItem();

        $this->as($this->officer)->getJson('/admin/cbt/items?q=Mid')
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $item->id);
        $this->as($this->officer)->getJson("/admin/cbt/blueprint?item={$item->id}")
            ->assertOk()
            ->assertJsonPath('maximum', '10')
            ->assertJsonPath('title', 'Mid-term')
            ->assertJsonCount(1, 'questions')
            ->assertJsonPath('topics.0.topic', 'Basics');

        $this->scheduleThroughLecturer($item);

        $this->as($this->officer)->getJson('/admin/cbt/items?q=Mid')->assertJsonCount(0, 'options');
        $this->as($this->officer)->getJson("/admin/cbt/blueprint?item={$item->id}")->assertNotFound();
        $this->as($this->marker)->getJson("/admin/cbt/blueprint?item={$item->id}")->assertForbidden();
    }

    /** A course carries no title column: the picker reads the curriculum title instead. */
    public function test_course_lookup_finds_a_course_by_code_and_curriculum_title(): void
    {
        $course = $this->offering->curriculumCourse->course;
        $title = $this->offering->curriculumCourse->title;

        $this->as($this->officer)->getJson('/admin/cbt/courses?q='.$course->code)
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $course->id)
            ->assertJsonPath('options.0.label', $course->code.' · '.$title)
            ->assertJsonPath('options.0.description', $course->code);
        $this->as($this->officer)->getJson('/admin/cbt/courses?q='.urlencode($title))
            ->assertOk()
            ->assertJsonPath('options.0.value', $course->id);
        $this->as($this->officer)->getJson('/admin/cbt/courses?q='.mb_substr($course->code, 0, 1))
            ->assertOk()
            ->assertJsonCount(0, 'options');
        $this->as($this->member->student->user)->getJson('/admin/cbt/courses?q='.$course->code)->assertForbidden();
    }
}
