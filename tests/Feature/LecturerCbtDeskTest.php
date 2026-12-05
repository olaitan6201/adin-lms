<?php

namespace Tests\Feature;

use App\Enums\QuestionBankAccess;
use App\Services\Assessment\ExamIntegrity;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

class LecturerCbtDeskTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_a_lecturer_reads_only_the_records_of_the_offerings_they_teach(): void
    {
        $version = $this->authorQuestion();
        $exam = $this->scheduleThroughLecturer($this->examItem());
        app(ExamIntegrity::class)->configure($exam, $this->officer, true, true);
        $outside = $this->outsideTheDesk();
        app(ExamIntegrity::class)->configure($outside->exam, $this->officer, false, true);

        $this->as($this->officer)->get('/lecturer/cbt')->assertForbidden();
        $this->as($this->member->student->user)->get('/lecturer/cbt')->assertForbidden();

        $this->as($this->marker)->get('/lecturer/cbt')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Lecturer/Cbt')
                ->has('banks', 1)
                ->where('banks.0.topic', 'Basics')
                ->where('banks.0.detail', "/lecturer/cbt/banks/{$version->question->bank_id}")
                ->has('exams', 1)
                ->where('exams.0.title', 'Mid-term')
                ->where('exams.0.state', 'open')
                ->where('exams.0.guard', true)
                ->where('exams.0.detail', "/lecturer/cbt/examinations/{$exam->id}")
                ->has('log', 1)
                ->where('log.0.event', 'Integrity policy updated')
                ->where('log.0.exam', 'Mid-term')
                ->where('counts.banks', 1)
                ->where('counts.exams', 1)
                ->where('counts.accommodations', 0)
                ->where('capabilities.author', false)
                ->has('courses', 1)
                ->where('courses.0.value', $this->offering->curriculumCourse->course_id)
                ->where('routes.page', '/lecturer/cbt')
                ->where('routes.examinations', '/lecturer/cbt/examinations'));
    }

    public function test_an_open_bank_keeps_its_marking_key_from_a_lecturer_without_the_permission(): void
    {
        $version = $this->authorQuestion();
        $bankId = $version->question->bank_id;

        $this->as($this->marker)->getJson("/lecturer/cbt/banks/{$bankId}")
            ->assertOk()
            ->assertJsonPath('topic', 'Basics')
            ->assertJsonPath('questions.0.prompt', 'Original prompt')
            ->assertJsonMissingPath('questions.0.values')
            ->assertJsonMissingPath('questions.0.update');
    }

    public function test_a_restricted_bank_is_closed_until_the_lecturer_holds_the_examination_permission(): void
    {
        $version = $this->authorQuestion();
        $restricted = $version->question->bank;
        $restricted->forceFill(['access' => QuestionBankAccess::Restricted])->save();

        $this->as($this->marker)->get('/lecturer/cbt')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('banks', 1)
                ->where('banks.0.access', 'restricted')
                ->whereNull('banks.0.detail'));
        $this->as($this->marker)->getJson("/lecturer/cbt/banks/{$restricted->id}")->assertForbidden();

        $officer = $this->officerLecturer();
        $this->as($officer)->get('/lecturer/cbt')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('capabilities.author', true)
                ->where('banks.0.detail', "/lecturer/cbt/banks/{$restricted->id}"));

        $this->as($officer)->getJson("/lecturer/cbt/banks/{$restricted->id}")
            ->assertOk()
            ->assertJsonPath('questions.0.values.accepted', 'Safe')
            ->assertJsonPath('questions.0.update', "/lecturer/cbt/questions/{$version->question_id}");
    }

    public function test_a_sitting_shows_its_paper_without_stems_to_a_lecturer_who_may_not_edit(): void
    {
        $this->authorQuestion();
        $exam = $this->scheduleThroughLecturer($this->examItem());

        $this->as($this->marker)->getJson("/lecturer/cbt/examinations/{$exam->id}")
            ->assertOk()
            ->assertJsonPath('title', 'Mid-term')
            ->assertJsonPath('slots.0.kind', 'Fixed question')
            ->assertJsonPath('slots.0.question', 'Fixed question · revision 1')
            ->assertJsonPath('sections.0.section', 'Basics')
            ->assertJsonPath('policy.Observe visibility', false);

        $this->as($this->officerLecturer())->getJson("/lecturer/cbt/examinations/{$exam->id}")
            ->assertOk()
            ->assertJsonPath('slots.0.question', 'Original prompt');
    }
}
