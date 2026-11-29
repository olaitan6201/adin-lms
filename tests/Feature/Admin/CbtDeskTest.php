<?php

namespace Tests\Feature\Admin;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\QuestionVersion;
use App\Services\Assessment\ExamIntegrity;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;

class CbtDeskTest extends AssessmentCase
{
    public function test_officer_sees_banks_sitings_and_the_integrity_log(): void
    {
        $this->authorQuestion();
        $exam = $this->scheduleThroughLecturer($this->examItem());
        app(ExamIntegrity::class)->configure($exam, $this->officer, true, true);

        $this->as($this->marker)->get('/admin/cbt')->assertForbidden();

        $this->as($this->officer)->get('/admin/cbt')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Cbt')
                ->has('banks', 1)
                ->where('banks.0.topic', 'Basics')
                ->where('banks.0.questions', 1)
                ->where('banks.0.types', 'mcq')
                ->has('exams', 1)
                ->where('exams.0.title', 'Mid-term')
                ->where('exams.0.state', 'open')
                ->where('exams.0.candidates', 1)
                ->where('exams.0.attempts', 0)
                ->where('exams.0.release', 'Manual approval')
                ->where('counts.banks', 1)
                ->has('log', 1)
                ->where('log.0.event', 'Integrity policy updated')
                ->where('log.0.exam', 'Mid-term')
                ->where('defaults.durationSeconds', 3600)
                ->where('routes.questions', '/admin/cbt/questions'));
    }

    public function test_officer_authors_and_revises_a_question_in_a_bank(): void
    {
        $version = $this->authorQuestion();
        $question = $version->question;

        $this->as($this->officer)->put("/admin/cbt/questions/{$question->id}", [
            'topic' => 'Basics',
            'kind' => 'mcq',
            'prompt' => 'Choose the safer answer',
            'options' => "Unsafe\nSafer",
            'accepted' => 'Safer',
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/cbt');

        $this->assertSame(2, QuestionVersion::where('question_id', $question->id)->count());
        $this->assertSame('Original prompt', $version->fresh()->prompt);
        $this->as($this->officer)->getJson("/admin/cbt/banks/{$question->bank_id}")
            ->assertOk()
            ->assertJsonPath('topic', 'Basics')
            ->assertJsonPath('courseId', $this->offering->curriculumCourse->course_id)
            ->assertJsonPath('questions.0.revision', 2)
            ->assertJsonPath('questions.0.values.prompt', 'Choose the safer answer')
            ->assertJsonPath('questions.0.update', "/admin/cbt/questions/{$question->id}");

        $this->as($this->officer)->post('/admin/cbt/questions', [
            'topic' => 'Without a course',
            'kind' => 'essay',
            'prompt' => 'Discuss.',
        ])->assertSessionHasErrors('course');
    }

    public function test_officer_schedules_an_examination_once_and_it_is_audited(): void
    {
        $version = $this->authorQuestion();
        $item = $this->examItem();
        $payload = $this->sitting($item->id, $version->id);

        $this->as($this->officer)->post('/admin/cbt/examinations', $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/cbt');

        $exam = Examination::sole();
        $this->assertSame('Mid-term', $item->fresh()->title);
        $this->assertSame($exam->id, AuditLog::where('action', 'examination.scheduled')->sole()->subject_key);
        $this->as($this->officer)->post('/admin/cbt/examinations', $payload)->assertSessionHasErrors('item');
        $this->assertSame(1, Examination::count());

        $assignment = AssessmentItem::forceCreate([
            'gradebook_id' => $item->gradebook_id,
            'title' => 'Essay',
            'kind' => ItemKind::Assignment,
            'weight_percent' => '0',
            'maximum_score' => '10',
            'rubric' => null,
        ]);
        $this->as($this->officer)->post('/admin/cbt/examinations', $this->sitting($assignment->id, $version->id))
            ->assertSessionHasErrors('item');
        $this->assertSame(1, Examination::count());

        $this->as($this->officer)->getJson("/admin/cbt/examinations/{$exam->id}")
            ->assertOk()
            ->assertJsonPath('title', 'Mid-term')
            ->assertJsonPath('maximum', '10')
            ->assertJsonPath('slots.0.kind', 'Fixed question')
            ->assertJsonPath('slots.0.points', '10')
            ->assertJsonPath('attempts', [])
            ->assertJsonPath('policy.Observe visibility', false);
    }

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

    private function authorQuestion(): QuestionVersion
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Basics',
            'kind' => 'mcq',
            'prompt' => 'Original prompt',
            'options' => "Unsafe\nSafe",
            'accepted' => 'Safe',
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/cbt');

        return QuestionVersion::sole();
    }

    private function examItem(): AssessmentItem
    {
        $this->setupItems(['exam']);
        $item = AssessmentItem::sole();
        $item->forceFill(['title' => 'Mid-term'])->save();

        return $item;
    }

    private function scheduleThroughLecturer(AssessmentItem $item): Examination
    {
        $version = QuestionVersion::sole();
        $this->as($this->marker)->post("/assessment-items/{$item->id}/exam", [
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'duration_seconds' => 600,
            'max_attempts' => 1,
            'selections' => [['version_id' => $version->id, 'points' => '10']],
        ])->assertSessionHasNoErrors();

        return Examination::sole();
    }

    /** @return array<string, mixed> */
    private function sitting(string $item, string $version): array
    {
        return [
            'item' => $item,
            'title' => 'Mid-term',
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'duration_seconds' => 600,
            'max_attempts' => 1,
            'selections' => [['version_id' => $version, 'points' => '10']],
        ];
    }
}
