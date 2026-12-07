<?php

namespace Tests\Feature;

use App\Enums\Assessment\ItemKind;
use App\Enums\QuestionBankAccess;
use App\Models\AssessmentItem;
use App\Models\CurriculumCourse;
use App\Models\Examination;
use App\Models\ExamSlot;
use App\Models\Gradebook;
use App\Models\Offering;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use App\Models\TeachingAllocation;
use Illuminate\Database\Eloquent\Builder;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

/**
 * The two reuse actions of the scheduling drawer. A bank is copied as configuration and the latest text of
 * its questions, never as a second paper; a previous sitting hands back its window, length and shuffle
 * choices for the new item and keeps its own drawn paper to itself.
 */
class LecturerCbtReuseTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_a_bank_copied_to_another_taught_offering_carries_its_latest_questions(): void
    {
        $version = $this->authorQuestion();
        $source = $version->question->bank;
        $this->as($this->marker)->put("/lecturer/cbt/questions/{$version->question_id}", $this->revision('Revised before the copy'))
            ->assertSessionHasNoErrors();
        $target = $this->secondOffering();

        $this->as($this->marker)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => $source->id,
            'offering' => $target->id,
            'title' => 'Basics, reused',
        ])->assertOk()->assertJsonPath('bank.title', 'Basics, reused')->assertJsonPath('bank.items', 1);

        $copy = QuestionBank::where('course_id', $target->curriculumCourse->course_id)->sole();
        $this->assertSame('Basics, reused', $copy->topic);
        $this->assertSame($source->access->value, $copy->access->value);
        $this->assertSame(2, Question::count());
        $this->assertSame(3, QuestionVersion::count());

        $copied = QuestionVersion::whereHas('question', fn (Builder $q) => $q->where('bank_id', $copy->id))->sole();
        $latest = QuestionVersion::where('question_id', $version->question_id)->orderByDesc('revision')->first();
        $this->assertSame('Revised before the copy', $copied->prompt);
        $this->assertSame(1, $copied->revision);
        $this->assertSame($latest->marking_key, $copied->marking_key);
        $this->assertSame($latest->options, $copied->options);
        $this->assertSame($latest->kind, $copied->kind);
    }

    public function test_a_bank_copy_needs_both_courses_taught_and_a_title_the_course_has_not_taken(): void
    {
        $version = $this->authorQuestion();
        $source = $version->question->bank;
        $outside = $this->outsideTheDesk();
        $target = $this->secondOffering();
        $barren = QuestionBank::forceCreate([
            'course_id' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Written next term',
        ]);
        QuestionBank::forceCreate(['course_id' => $target->curriculumCourse->course_id, 'topic' => 'Basics, reused']);

        $this->as($this->marker)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => $source->id, 'offering' => $outside->offering->id, 'title' => 'Elsewhere copy',
        ])->assertNotFound();
        $this->as($this->marker)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => $outside->bank->id, 'offering' => $this->offering->id, 'title' => 'Borrowed copy',
        ])->assertNotFound();
        $this->as($this->marker)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => $barren->id, 'offering' => $this->offering->id, 'title' => 'Nothing to copy',
        ])->assertStatus(422)->assertJsonValidationErrors('from_bank');
        $this->as($this->marker)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => $source->id, 'offering' => $target->id, 'title' => 'Basics, reused',
        ])->assertStatus(422)->assertJsonValidationErrors('title');
        $this->as($this->officer)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => $source->id, 'offering' => $this->offering->id, 'title' => 'Not a lecturer',
        ])->assertForbidden();

        $this->assertSame(1, QuestionBank::where('course_id', $target->curriculumCourse->course_id)->count());
    }

    public function test_a_restricted_source_bank_stays_closed_to_a_lecturer_without_the_permission(): void
    {
        $version = $this->authorQuestion();
        $source = $version->question->bank;
        $source->forceFill(['access' => QuestionBankAccess::Restricted])->save();
        $target = $this->secondOffering();

        $this->as($this->marker)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => $source->id, 'offering' => $target->id, 'title' => 'Locked copy',
        ])->assertForbidden();
        $this->assertSame(0, QuestionBank::where('course_id', $target->curriculumCourse->course_id)->count());
    }

    public function test_a_previous_sitting_hands_back_its_configuration_and_keeps_its_paper(): void
    {
        $this->authorQuestion();
        $exam = $this->scheduleThroughLecturer($this->examItem());
        $resit = $this->secondItem('Mid-term resit');
        $drawn = ExamSlot::where('exam_id', $exam->id)->count();

        $this->as($this->marker)->postJson('/lecturer/cbt/examinations/copy-config', [
            'from_exam' => $exam->id,
            'item' => $resit->id,
        ])->assertOk()
            ->assertJsonPath('item', $resit->id)
            ->assertJsonPath('window_seconds', 7200)
            ->assertJsonPath('duration_seconds', 600)
            ->assertJsonPath('shuffle_choices', true)
            ->assertJsonPath('shuffle_questions', true)
            ->assertJsonMissingPath('slots')
            ->assertJsonMissingPath('attempts')
            ->assertJsonMissingPath('questions')
            ->assertJsonMissingPath('banks');

        $this->assertSame(1, Examination::count());
        $this->assertSame($drawn, ExamSlot::where('exam_id', $exam->id)->count());

        $this->as($this->marker)->post('/lecturer/cbt/examinations', $this->bankedSitting($resit->id))
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Examination::count());
    }

    public function test_a_sitting_or_item_outside_the_desk_is_never_offered_as_a_previous_one(): void
    {
        $this->authorQuestion();
        $exam = $this->scheduleThroughLecturer($this->examItem());
        $outside = $this->outsideTheDesk();

        $this->as($this->marker)->postJson('/lecturer/cbt/examinations/copy-config', [
            'from_exam' => $outside->exam->id, 'item' => $this->secondItem('Elsewhere resit')->id,
        ])->assertNotFound();
        $this->as($this->marker)->postJson('/lecturer/cbt/examinations/copy-config', [
            'from_exam' => $exam->id, 'item' => $outside->item->id,
        ])->assertNotFound();
        $this->as($this->marker)->postJson('/lecturer/cbt/examinations/copy-config', [
            'from_exam' => $exam->id, 'item' => $exam->item_id,
        ])->assertNotFound();
        $this->as($this->marker)->postJson('/lecturer/cbt/examinations/copy-config', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['from_exam', 'item']);
        $this->as($this->officer)->postJson('/lecturer/cbt/examinations/copy-config', [
            'from_exam' => $exam->id, 'item' => $exam->item_id,
        ])->assertForbidden();
    }

    /** A second offering on a fresh course that this same lecturer teaches: the target of a bank copy. */
    private function secondOffering(): Offering
    {
        $offering = Offering::factory()->create(['curriculum_course_id' => CurriculumCourse::factory()]);
        TeachingAllocation::factory()->create([
            'offering_id' => $offering->id,
            'lecturer_id' => $this->marker->lecturer->id,
        ]);
        $this->artisan('authority:grant', [
            'user' => $this->marker->id,
            'role' => 'lecturer',
            'scope' => 'offering:'.$offering->id,
        ])->assertSuccessful();

        return $offering;
    }

    /** Another unscheduled examination item on the taught offering. */
    private function secondItem(string $title): AssessmentItem
    {
        return AssessmentItem::forceCreate([
            'gradebook_id' => Gradebook::where('offering_id', $this->offering->id)->sole()->id,
            'title' => $title,
            'kind' => ItemKind::Exam,
            'weight_percent' => '0',
            'maximum_score' => '10',
        ]);
    }
}
