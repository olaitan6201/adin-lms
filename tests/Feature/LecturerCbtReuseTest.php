<?php

namespace Tests\Feature;

use App\Enums\QuestionBankAccess;
use App\Models\CurriculumCourse;
use App\Models\Offering;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use App\Models\TeachingAllocation;
use Illuminate\Database\Eloquent\Builder;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

/**
 * The New bank door's reuse action: a bank is opened on the questions of one the lecturer already holds, as
 * configuration and the latest text of its questions, never as a second paper. The copy lands beside the
 * source on the same course, because a bank of another course is another lecturer's paper.
 */
class LecturerCbtReuseTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_a_bank_copied_on_its_course_carries_the_latest_text_of_its_questions(): void
    {
        $version = $this->authorQuestion();
        $source = $version->question->bank;
        $this->as($this->marker)->put("/lecturer/cbt/questions/{$version->question_id}", $this->revision('Revised before the copy'))
            ->assertSessionHasNoErrors();
        $course = (string) $this->offering->curriculumCourse->course_id;

        $this->as($this->marker)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => $source->id,
            'course' => $course,
            'title' => 'Basics, reused',
        ])->assertOk()->assertJsonPath('bank.title', 'Basics, reused')->assertJsonPath('bank.items', 1);

        $copy = QuestionBank::where('course_id', $course)->where('topic', 'Basics, reused')->sole();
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

    public function test_a_bank_of_another_course_is_refused_as_a_copy_source(): void
    {
        $version = $this->authorQuestion();
        $source = $version->question->bank;
        // Taught, so the refusal below is the same-course rule and not an out-of-scope record.
        $other = $this->secondOffering();

        $this->as($this->marker)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => $source->id,
            'course' => $other->curriculumCourse->course_id,
            'title' => 'Basics, reused',
        ])->assertStatus(422)->assertJsonValidationErrors([
            'from_bank' => 'Copy a bank from the same course, so the questions belong to what you are teaching.',
        ]);

        $this->assertSame(0, QuestionBank::where('course_id', $other->curriculumCourse->course_id)->count());
        $this->assertSame(1, Question::count());
    }

    public function test_a_bank_copy_needs_a_readable_source_of_the_course_and_a_free_title(): void
    {
        $version = $this->authorQuestion();
        $course = (string) $this->offering->curriculumCourse->course_id;
        $outside = $this->outsideTheDesk();
        $barren = QuestionBank::forceCreate(['course_id' => $course, 'topic' => 'Written next term']);
        QuestionBank::forceCreate(['course_id' => $course, 'topic' => 'Basics, reused']);

        $this->as($this->marker)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => $outside->bank->id, 'course' => $course, 'title' => 'Borrowed copy',
        ])->assertNotFound();
        $this->as($this->marker)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => $barren->id, 'course' => $course, 'title' => 'Nothing to copy',
        ])->assertStatus(422)->assertJsonValidationErrors(['from_bank' => 'That bank holds no questions to copy yet.']);
        $this->as($this->marker)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => $version->question->bank_id, 'course' => $course, 'title' => 'Basics, reused',
        ])->assertStatus(422)->assertJsonValidationErrors(['title' => 'This course already holds a bank with that title.']);
        $this->as($this->marker)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => 'not-a-uuid', 'course' => $course, 'title' => 'Anything',
        ])->assertStatus(422)->assertJsonValidationErrors('from_bank');
        $this->as($this->officer)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => $version->question->bank_id, 'course' => $course, 'title' => 'Not a lecturer',
        ])->assertForbidden();

        $this->assertSame(3, QuestionBank::where('course_id', $course)->count());
    }

    public function test_a_restricted_source_bank_stays_closed_to_a_lecturer_without_the_permission(): void
    {
        $version = $this->authorQuestion();
        $source = $version->question->bank;
        $source->forceFill(['access' => QuestionBankAccess::Restricted])->save();

        $this->as($this->marker)->postJson('/lecturer/cbt/banks/copy', [
            'from_bank' => $source->id, 'course' => $this->offering->curriculumCourse->course_id, 'title' => 'Locked copy',
        ])->assertForbidden();
        $this->assertSame(1, QuestionBank::count());
    }

    /** A second offering on a fresh course that this same lecturer teaches: the course a copy cannot reach. */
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
}
