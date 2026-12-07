<?php

namespace Tests\Feature;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Examination;
use App\Models\Gradebook;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

/**
 * The scheduling drawer's reads, in the order the drawer asks them: the offering this lecturer delivers,
 * the unscheduled examination items of that offering, the banks its course holds, and the blueprint of the
 * item picked. No read answers past the taught offerings, and none offers the estate for an unchosen course.
 */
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

    public function test_the_offering_picker_answers_with_taught_offerings_only(): void
    {
        $outside = $this->outsideTheDesk();

        $this->as($this->marker)->getJson('/lecturer/cbt/offerings?q='.$this->offering->external_offering_id)
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $this->offering->external_offering_id)
            ->assertJsonPath('options.0.record', $this->offering->id);
        $this->as($this->marker)->getJson('/lecturer/cbt/offerings?q='.$outside->offering->external_offering_id)
            ->assertOk()
            ->assertJsonCount(0, 'options');
        $this->as($this->officer)->getJson('/lecturer/cbt/offerings')->assertForbidden();
    }

    public function test_the_item_and_bank_lookups_follow_the_chosen_offering(): void
    {
        $this->authorQuestion();
        $item = $this->examItem();
        $outside = $this->outsideTheDesk();

        $this->as($this->marker)->getJson('/lecturer/cbt/items?q=Mid')
            ->assertOk()
            ->assertJsonCount(0, 'options');
        $this->as($this->marker)->getJson("/lecturer/cbt/items?q=Mid&offering={$outside->offering->id}")
            ->assertOk()
            ->assertJsonCount(0, 'options');
        $this->as($this->marker)->getJson('/lecturer/cbt/items?offering='.$this->offering->id)
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $item->id)
            ->assertJsonPath('options.0.label', 'Mid-term')
            ->assertJsonPath('options.0.description', $this->offering->external_offering_id);
        $this->as($this->marker)->getJson('/lecturer/cbt/banks?offering='.$this->offering->id)
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.label', 'Basics');
        $this->as($this->marker)->getJson('/lecturer/cbt/banks?q=Basics')
            ->assertOk()
            ->assertJsonCount(0, 'options');
        $this->as($this->marker)->getJson("/lecturer/cbt/banks?offering={$outside->offering->id}")
            ->assertOk()
            ->assertJsonCount(0, 'options');

        $this->as($this->marker)->getJson('/lecturer/cbt/items?q='.str_repeat('x', 192))->assertStatus(422);
        $this->as($this->marker)->getJson('/lecturer/cbt/items?offering=not-a-uuid')->assertStatus(422);
    }

    public function test_the_blueprint_lists_the_banks_of_the_items_course_and_no_question_rows(): void
    {
        $version = $this->authorQuestion();
        $item = $this->examItem();

        $this->as($this->marker)->getJson("/lecturer/cbt/blueprint?item={$item->id}")
            ->assertOk()
            ->assertJsonPath('item', $item->id)
            ->assertJsonPath('title', 'Mid-term')
            ->assertJsonPath('maximum', '10')
            ->assertJsonCount(1, 'banks')
            ->assertJsonPath('banks.0.id', $version->question->bank_id)
            ->assertJsonPath('banks.0.title', 'Basics')
            ->assertJsonPath('banks.0.items', 1)
            ->assertJsonPath('banks.0.types', 'mcq')
            ->assertJsonMissingPath('questions')
            ->assertJsonMissingPath('topics');

        $this->as($this->marker)->getJson('/lecturer/cbt/blueprint')->assertStatus(422);
        $this->scheduleThroughLecturer($item);
        $this->as($this->marker)->getJson("/lecturer/cbt/blueprint?item={$item->id}")->assertNotFound();
    }

    public function test_an_item_outside_the_taught_offerings_is_never_schedulable_from_the_desk(): void
    {
        $outside = $this->outsideTheDesk();
        $draft = AssessmentItem::forceCreate([
            'gradebook_id' => Gradebook::where('offering_id', $outside->offering->id)->sole()->id,
            'title' => 'Elsewhere draft',
            'kind' => ItemKind::Exam,
            'weight_percent' => '100',
            'maximum_score' => '10',
        ]);

        $this->as($this->marker)->getJson("/lecturer/cbt/blueprint?item={$draft->id}")->assertNotFound();
        $this->as($this->marker)->getJson("/lecturer/cbt/blueprint?item={$outside->item->id}")->assertNotFound();
        $this->as($this->marker)->getJson('/lecturer/cbt/items?offering='.$outside->offering->id.'&q=Elsewhere')
            ->assertOk()
            ->assertJsonCount(0, 'options');
        $this->as($this->officerLecturer())->getJson('/lecturer/cbt/items?offering='.$outside->offering->id.'&q=Elsewhere')
            ->assertOk()
            ->assertJsonCount(0, 'options');

        $this->as($this->marker)->getJson("/lecturer/cbt/banks/{$outside->bank->id}")->assertNotFound();
        $this->as($this->marker)->getJson("/lecturer/cbt/examinations/{$outside->exam->id}")->assertNotFound();
        $this->as($this->officerLecturer())->getJson("/lecturer/cbt/examinations/{$outside->exam->id}")->assertNotFound();
        $this->as($this->officer)->getJson("/lecturer/cbt/banks/{$outside->bank->id}")->assertForbidden();

        $this->assertSame(0, Examination::where('item_id', $draft->id)->count());
        $this->assertSame([$outside->exam->id], Examination::pluck('id')->all());
    }
}
