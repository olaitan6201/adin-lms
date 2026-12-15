<?php

namespace Tests\Feature\Admin;

use App\Enums\QuestionBankAccess;
use App\Models\QuestionBank;
use App\Services\Assessment\ExamIntegrity;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

class CbtDeskTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_officer_sees_banks_sitings_and_the_integrity_log(): void
    {
        $this->authorQuestion();
        $exam = $this->scheduleThroughLecturer($this->examItem());
        app(ExamIntegrity::class)->configure($exam, $this->officer, ['observe_visibility' => true, 'prevent_copy' => true]);

        $this->as($this->marker)->get('/admin/cbt')->assertForbidden();

        $this->as($this->officer)->get('/admin/cbt')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Cbt')
                ->has('banks', 1)
                ->where('banks.0.topic', 'Basics')
                ->where('banks.0.course', $this->offering->curriculumCourse->course->code)
                ->where('banks.0.courseTitle', $this->offering->curriculumCourse->title)
                ->where('banks.0.questions', 1)
                ->where('banks.0.types', 'mcq')
                ->where('banks.0.access', 'open')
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

    public function test_bank_access_is_published_with_the_prototype_states(): void
    {
        $this->authorQuestion();
        QuestionBank::forceCreate([
            'course_id' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Officer only',
            'access' => QuestionBankAccess::Restricted,
        ]);

        $this->as($this->officer)->get('/admin/cbt')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('banks', 2)
                ->where('banks.0.topic', 'Basics')
                ->where('banks.0.access', 'open')
                ->where('banks.1.topic', 'Officer only')
                ->where('banks.1.access', 'restricted'));
    }
}
