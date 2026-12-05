<?php

namespace Tests\Feature;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Gradebook;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

class LecturerCbtLookupsTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_the_course_picker_only_answers_with_courses_the_lecturer_teaches(): void
    {
        $course = $this->offering->curriculumCourse->course;
        $outside = $this->outsideTheDesk();

        $this->as($this->marker)->getJson('/lecturer/cbt/courses?q='.urlencode($course->code))
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $course->id)
            ->assertJsonPath('options.0.description', $course->code);
        $this->as($this->marker)->getJson('/lecturer/cbt/courses?q='.$outside->bank->course->code)
            ->assertOk()
            ->assertJsonCount(0, 'options');
        $this->as($this->marker)->getJson('/lecturer/cbt/courses?q='.mb_substr($course->code, 0, 1))
            ->assertOk()
            ->assertJsonCount(0, 'options');
        $this->as($this->officerLecturer())->getJson('/lecturer/cbt/courses?q='.$outside->bank->course->code)
            ->assertOk()
            ->assertJsonCount(0, 'options');
        $this->as($this->officer)->getJson('/lecturer/cbt/courses?q='.$course->code)->assertForbidden();
    }

    public function test_the_item_lookup_offers_unscheduled_exams_from_taught_offerings_only(): void
    {
        $this->authorQuestion();
        $item = $this->examItem();
        $this->scheduleThroughLecturer($item);

        $this->as($this->marker)->getJson('/lecturer/cbt/items?q=Mid')
            ->assertOk()
            ->assertJsonCount(0, 'options');

        $outside = $this->outsideTheDesk();
        $draft = AssessmentItem::forceCreate([
            'gradebook_id' => Gradebook::where('offering_id', $outside->offering->id)->sole()->id,
            'title' => 'Elsewhere draft',
            'kind' => ItemKind::Exam,
            'weight_percent' => '100',
            'maximum_score' => '10',
        ]);

        $this->as($this->marker)->getJson('/lecturer/cbt/items?q=Elsewhere')
            ->assertOk()
            ->assertJsonCount(0, 'options');
        $this->as($this->officerLecturer())->getJson('/lecturer/cbt/items?q=Elsewhere')
            ->assertOk()
            ->assertJsonCount(0, 'options');

        $this->as($this->marker)->getJson("/lecturer/cbt/blueprint?item={$draft->id}")->assertNotFound();
        $this->as($this->marker)->getJson("/lecturer/cbt/blueprint?item={$outside->item->id}")->assertNotFound();
        $this->as($this->marker)->getJson("/lecturer/cbt/blueprint?item={$item->id}")->assertNotFound();
    }

    public function test_the_blueprint_answers_for_a_taught_item_before_its_first_sitting(): void
    {
        $this->authorQuestion();
        $item = $this->examItem();

        $this->as($this->marker)->getJson('/lecturer/cbt/items?q=Mid')
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $item->id);
        $this->as($this->marker)->getJson("/lecturer/cbt/blueprint?item={$item->id}")
            ->assertOk()
            ->assertJsonPath('title', 'Mid-term')
            ->assertJsonPath('maximum', '10')
            ->assertJsonCount(1, 'questions')
            ->assertJsonPath('topics.0.topic', 'Basics');

        $this->as($this->marker)->getJson('/lecturer/cbt/blueprint')->assertStatus(422);
        $this->as($this->marker)->getJson('/lecturer/cbt/items?q='.str_repeat('x', 192))->assertStatus(422);
        $this->scheduleThroughLecturer($item);
        $this->as($this->marker)->getJson("/lecturer/cbt/blueprint?item={$item->id}")->assertNotFound();
    }

    public function test_a_record_outside_the_taught_offerings_is_not_readable_from_the_desk(): void
    {
        $outside = $this->outsideTheDesk();

        $this->as($this->marker)->getJson("/lecturer/cbt/banks/{$outside->bank->id}")->assertNotFound();
        $this->as($this->marker)->getJson("/lecturer/cbt/examinations/{$outside->exam->id}")->assertNotFound();
        $this->as($this->officerLecturer())->getJson("/lecturer/cbt/examinations/{$outside->exam->id}")->assertNotFound();
        $this->as($this->officer)->getJson("/lecturer/cbt/banks/{$outside->bank->id}")->assertForbidden();
    }
}
