<?php

namespace Tests\Feature\Admin;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Gradebook;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

/**
 * The officer drawer's scheduling reads, in the order the drawer asks them: the offerings the institution
 * lists, the examination items of one that have no sitting yet, the banks that course holds and the questions
 * those banks carry. The officer acts institution-wide, so nothing narrows these but the reference the drawer
 * named — and a reference it has not named yet answers an empty list rather than the estate.
 */
class CbtDeskLookupsTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_the_offering_picker_answers_across_the_institution(): void
    {
        $outside = $this->outsideTheDesk();

        $this->as($this->officer)->getJson('/admin/cbt/offerings?q='.$this->offering->external_offering_id)
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $this->offering->external_offering_id)
            ->assertJsonPath('options.0.record', $this->offering->id);
        // An offering no lecturer on the desk teaches is still the officer's to build a paper for.
        $this->as($this->officer)->getJson('/admin/cbt/offerings?q='.$outside->offering->external_offering_id)
            ->assertOk()
            ->assertJsonPath('options.0.record', $outside->offering->id);
        $this->as($this->member->student->user)->getJson('/admin/cbt/offerings')->assertForbidden();
    }

    public function test_the_item_and_bank_lookups_follow_the_chosen_offering(): void
    {
        $version = $this->authorQuestion();
        $item = $this->examItem();
        $outside = $this->outsideTheDesk();
        $draft = AssessmentItem::forceCreate([
            'gradebook_id' => Gradebook::where('offering_id', $outside->offering->id)->sole()->id,
            'title' => 'Elsewhere draft',
            'kind' => ItemKind::Exam,
            'weight_percent' => '100',
            'maximum_score' => '10',
        ]);

        $this->as($this->officer)->getJson('/admin/cbt/items?q=Mid')->assertOk()->assertJsonCount(0, 'options');
        $this->as($this->officer)->getJson('/admin/cbt/items?offering='.$this->offering->id)
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $item->id)
            ->assertJsonPath('options.0.label', 'Mid-term')
            ->assertJsonPath('options.0.description', $this->offering->external_offering_id);
        // The officer reaches an offering no lecturer on the desk teaches, but never an item already sat on.
        $this->as($this->officer)->getJson('/admin/cbt/items?offering='.$outside->offering->id.'&q=Elsewhere')
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $draft->id);
        $this->as($this->officer)->getJson('/admin/cbt/banks?offering='.$this->offering->id)
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.label', 'Basics');
        $this->as($this->officer)->getJson('/admin/cbt/banks?q=Basics')->assertOk()->assertJsonCount(0, 'options');
        $this->as($this->officer)->getJson('/admin/cbt/banks?course='.$this->offering->curriculumCourse->course_id)
            ->assertOk()
            ->assertJsonPath('options.0.value', $version->question->bank_id)
            ->assertJsonPath('options.0.description', $this->offering->curriculumCourse->course->code);
        $this->as($this->officer)->getJson('/admin/cbt/banks?offering='.$outside->offering->id)
            ->assertOk()
            ->assertJsonPath('options.0.label', 'Elsewhere');

        $this->as($this->officer)->getJson('/admin/cbt/items?q='.str_repeat('x', 192))->assertStatus(422);
        $this->as($this->officer)->getJson('/admin/cbt/items?offering=not-a-uuid')->assertStatus(422);
    }

    public function test_lookups_only_offer_unconfigured_examination_items(): void
    {
        $version = $this->authorQuestion();
        $item = $this->examItem();

        $this->as($this->officer)->getJson("/admin/cbt/blueprint?item={$item->id}")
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
        $this->as($this->officer)->getJson('/admin/cbt/blueprint')->assertStatus(422);

        $this->scheduleThroughLecturer($item);

        $this->as($this->officer)->getJson("/admin/cbt/blueprint?item={$item->id}")->assertNotFound();
        $this->as($this->officer)->getJson('/admin/cbt/items?offering='.$this->offering->id)
            ->assertOk()
            ->assertJsonCount(0, 'options');
        $this->as($this->marker)->getJson("/admin/cbt/blueprint?item={$item->id}")->assertForbidden();
    }

    public function test_the_paper_picker_lists_the_questions_of_the_named_banks(): void
    {
        $version = $this->authorQuestion();
        $basics = $version->question->bank;
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Advanced',
        ] + $this->revision('Asked from the second shelf'))->assertSessionHasNoErrors();
        $offering = $this->offering->id;

        $this->as($this->officer)->getJson("/admin/cbt/paper?offering=$offering&banks[]={$basics->id}")
            ->assertOk()
            ->assertJsonCount(1, 'questions')
            ->assertJsonPath('questions.0.id', $version->question_id)
            ->assertJsonPath('questions.0.prompt', 'Original prompt')
            ->assertJsonPath('questions.0.bankId', $basics->id)
            ->assertJsonPath('truncated', false);
        $this->as($this->officer)->getJson("/admin/cbt/paper?offering=$offering")->assertStatus(422);
        $this->as($this->officer)->getJson("/admin/cbt/paper?banks[]={$basics->id}")->assertStatus(422);

        $outside = $this->outsideTheDesk();
        $this->as($this->officer)->getJson("/admin/cbt/paper?offering={$outside->offering->id}&banks[]={$basics->id}")
            ->assertOk()
            ->assertJsonCount(0, 'questions');
        $this->as($this->member->student->user)->getJson("/admin/cbt/paper?offering=$offering&banks[]={$basics->id}")
            ->assertForbidden();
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
