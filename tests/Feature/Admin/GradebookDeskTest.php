<?php

namespace Tests\Feature\Admin;

use App\Models\AssessmentItem;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Offering;
use App\Models\Student;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;

class GradebookDeskTest extends AssessmentCase
{
    public function test_either_spelling_of_the_offering_reference_selects_the_same_sheet(): void
    {
        $this->setupItems(['manual']);

        $this->as($this->officer)->get('/admin/gradebook?offering='.$this->offering->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('course.id', $this->offering->id));
        $this->as($this->officer)->get('/admin/gradebook?offering='.$this->offering->external_offering_id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('course.id', $this->offering->id)
                ->where('course.reference', $this->offering->external_offering_id));
    }

    public function test_officer_reads_the_sheet_policy_standing_and_history(): void
    {
        $grade = $this->computedResult();

        $this->as($this->officer)->get('/admin/gradebook?offering='.$this->offering->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Gradebook')
                ->where('course.id', $this->offering->id)
                ->has('columns', 1)
                ->where('columns.0.title', 'manual')
                ->where('columns.0.maximum', '10')
                ->where('rows.0.id', $this->member->id)
                ->where('rows.0.marks', ['8'])
                ->where('rows.0.total', '80%')
                ->where('rows.0.grade', 'A')
                ->where('rows.0.state', 'computed')
                ->where('rows.0.evidence', "/grades/{$grade->id}/evidence")
                ->where('rows.0.sheet', null)
                ->where('counts.learners', 1)
                ->where('counts.uncomputed', 0)
                ->where('counts.computed', 1)
                ->where('counts.published', 0)
                ->where('policy.version', 'v1')
                ->where('policy.rounding', 'half_up')
                ->where('policy.total', '100%')
                ->where('policy.weights.0.weight', '100%')
                ->where('policy.boundaries.0.grade', 'A')
                ->where('policy.boundaries.0.minimum', '70%')
                ->where('policy.sets.0.label', '2026 intake')
                ->where('policy.sets.0.version', 1)
                ->has('history', 1)
                ->where('history.0.reason', 'Verified answer')
                ->where('routes.page', '/admin/gradebook')
                ->where('routes.offerings', '/admin/gradebook/offerings'));
    }

    public function test_a_published_result_is_the_only_row_offering_the_result_sheet(): void
    {
        $grade = $this->computedResult();
        $review = "/grades/{$grade->id}/review";
        $this->as($this->officer)->post($review, ['decision' => 'approve', 'reason' => 'Checked'])->assertRedirect();
        $this->post($review, ['decision' => 'publish', 'reason' => 'Release'])->assertRedirect();

        $this->as($this->officer)->get('/admin/gradebook?offering='.$this->offering->id)
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows.0.state', 'published')
                ->where('rows.0.sheet', "/grades/{$grade->id}/sheet")
                ->where('counts.published', 1)
                ->where('counts.approved', 0));
        $this->as($this->officer)->get("/grades/{$grade->id}/sheet")->assertOk();
    }

    public function test_an_approved_result_shows_the_waiting_stage(): void
    {
        $grade = $this->computedResult();
        $this->as($this->officer)
            ->post("/grades/{$grade->id}/review", ['decision' => 'approve', 'reason' => 'Checked'])
            ->assertRedirect();

        $this->as($this->officer)->get('/admin/gradebook?offering='.$this->offering->id)
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows.0.state', 'approved')
                ->where('rows.0.sheet', null)
                ->where('counts.approved', 1)
                ->where('counts.computed', 0));
    }

    public function test_an_unmarked_learner_counts_as_not_computed(): void
    {
        $this->setupItems(['manual']);
        Enrolment::factory()->create([
            'offering_id' => $this->offering->id,
            'student_id' => Student::factory()->create(['matric_number' => 'ADIN/22/0099']),
        ]);

        $this->as($this->officer)->get('/admin/gradebook?offering='.$this->offering->id)
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts.learners', 2)
                ->where('counts.uncomputed', 2)
                ->where('rows.1.marks', ['—'])
                ->where('rows.1.state', null)
                ->where('rows.1.evidence', null)
                ->where('history', []));
    }

    public function test_desk_needs_the_assessment_authority_and_a_known_offering(): void
    {
        $this->setupItems(['manual']);
        $this->as($this->member->student->user)->get('/admin/gradebook')->assertForbidden();

        $this->as($this->officer)->get('/admin/gradebook')->assertInertia(
            fn (Assert $page) => $page->where('course', null)->where('policy', null)->where('rows', []),
        );
        $this->as($this->officer)->get('/admin/gradebook?offering='.Offering::factory()->create()->id)
            ->assertNotFound();
        $this->as($this->officer)->get('/admin/gradebook?offering=not-a-uuid')->assertNotFound();
        $this->as($this->officer)->get('/admin/gradebook?offering='.str_repeat('a', 200))
            ->assertRedirect()->assertSessionHasErrors('offering');
    }

    public function test_offering_lookup_lists_only_gradebook_backed_offerings(): void
    {
        $this->setupItems(['manual']);
        $code = AssessmentItem::sole()->gradebook->offering->curriculumCourse->course->code;

        $this->as($this->officer)->getJson('/admin/gradebook/offerings?q='.$code)
            ->assertOk()
            ->assertJsonPath('options.0.value', $this->offering->id)
            ->assertJsonPath('options.0.description', "{$this->offering->semester->session->label} "
                ."· Semester {$this->offering->semester->position} · Ref {$this->offering->external_offering_id}");
        $this->as($this->officer)->getJson('/admin/gradebook/offerings?q=zz')->assertOk()->assertJsonCount(0, 'options');
        $this->as($this->officer)->getJson('/admin/gradebook/offerings?q='.mb_substr($code, 0, 1))
            ->assertOk()->assertJsonCount(0, 'options');
        $this->as($this->officer)->getJson('/admin/gradebook/offerings?q='.mb_substr($code, 0, 2))
            ->assertOk()->assertJsonCount(1, 'options')->assertJsonPath('options.0.value', $this->offering->id);
        $this->as($this->member->student->user)->getJson('/admin/gradebook/offerings?q='.$code)->assertForbidden();
    }

    private function computedResult(): Grade
    {
        $this->setupItems(['manual']);
        $item = AssessmentItem::sole();
        $this->as($this->marker)->post("/assessment-items/{$item->id}/score", [
            'enrolment' => $this->member->id,
            'points' => '8',
            'reason' => 'Verified answer',
        ])->assertRedirect();
        $this->as($this->marker)
            ->post("/gradebooks/{$item->gradebook_id}/compute/{$this->member->id}")
            ->assertRedirect();

        return Grade::sole();
    }
}
