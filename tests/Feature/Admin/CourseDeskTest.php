<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Module;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCourseRecord;

class CourseDeskTest extends AssessmentCase
{
    use BuildsCourseRecord;

    public function test_an_administrator_reads_the_selected_course_record(): void
    {
        $listing = $this->record();
        $this->setupItems(['assignment', 'exam']);

        $this->as($this->marker)->get('/admin/course?course='.$listing->course_id)->assertForbidden();
        $this->as($this->member->student->user)->get('/admin/course?course='.$listing->course_id)->assertForbidden();

        $this->as($this->administrator())->get('/admin/course?course='.$listing->course_id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Course')
                ->where('course.id', $listing->course_id)
                ->where('course.code', $listing->course->code)
                ->where('course.department', $listing->course->department->name)
                ->where('course.listings', 1)
                ->where('course.definition.id', $listing->id)
                ->where('course.definition.title', 'Financial Accounting III')
                ->where('course.definition.purpose', 'Group reporting from ledger to consolidated statements.')
                ->where('course.definition.outline', 'Foreign currency, then consolidation.')
                ->where('course.definition.credits', '3.5')
                ->where('course.definition.level', $listing->level->label)
                ->where('course.definition.semesterPosition', 2)
                ->where('course.definition.compulsory', true)
                ->where('course.definition.category', 'core')
                ->where('course.definition.requirementMode', 'individual')
                ->where('course.definition.programme', $listing->curriculum->programme->name)
                ->where('course.definition.version', 1)
                ->where('course.definition.state', 'draft')
                ->whereNull('course.definition.approvedAt')
                ->has('course.outcomes', 1)
                ->where('course.outcomes.0.statement', 'Consolidate a group.')
                ->where('course.outcomes.0.mapped.0', 'Communicate technical findings.')
                ->has('course.prerequisites', 1)
                ->where('course.prerequisites.0.code', $this->prerequisite->code)
                ->where('course.prerequisites.0.title', 'Financial Accounting I')
                ->has('course.offerings', 1)
                ->where('course.offerings.0.id', $this->offering->id)
                ->where('course.offerings.0.label', $this->offering->external_offering_id)
                ->where('course.offerings.0.listing', 'Financial Accounting III')
                ->where('course.offerings.0.mode', 'blended')
                ->where('course.offerings.0.state', 'draft')
                ->where('course.offerings.0.learners', 1)
                ->where('course.offerings.0.lecturers.0', $this->marker->full_name)
                ->has('structure', 2)
                ->where('structure.0.offering', $this->offering->external_offering_id)
                ->where('structure.0.title', 'Ledgers')
                ->where('structure.0.kind', 'chapter')
                ->where('structure.0.state', 'published')
                ->where('structure.0.materials', 1)
                ->where('structure.1.kind', 'weekly')
                ->where('structure.1.state', 'draft')
                ->where('structure.1.materials', 0)
                ->where('policy.offering', $this->offering->external_offering_id)
                ->where('policy.name', 'Offering '.$this->offering->id)
                ->where('policy.version', 'v1')
                ->where('policy.rounding', 'half_up')
                ->where('policy.total', '100%')
                ->where('policy.items.0.component', 'assignment')
                ->where('policy.items.0.weight', '50%')
                ->where('policy.items.0.maximum', '10')
                ->where('routes.page', '/admin/course')
                ->where('routes.courses', '/admin/course/courses')
                ->where('routes.revision', '/admin/academic-core?course='.$listing->course_id)
                ->where('routes.curriculum', '/admin/academic-core?curriculum='.$listing->curriculum_id));
    }

    public function test_a_course_without_delivery_rows_reads_with_documented_empty_sections(): void
    {
        $listing = $this->record();
        $this->offering->forceFill(['external_offering_id' => null])->save();
        LearningMaterial::query()->whereIn('module_id', Module::query()->where('offering_id', $this->offering->id)->pluck('id'))->delete();
        Module::query()->where('offering_id', $this->offering->id)->delete();

        $this->as($this->administrator())->get('/admin/course?course='.$listing->course_id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('course.offerings.0.label', $listing->course->code.' · Financial Accounting III')
                ->where('structure', [])
                ->where('policy', null));
    }

    public function test_an_absent_or_unknown_selection_renders_the_empty_state(): void
    {
        $this->record();
        $orphan = Course::factory()->create();

        $this->as($this->administrator())->get('/admin/course')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Course')
                ->where('course', null)
                ->where('structure', [])
                ->where('policy', null)
                ->where('routes.revision', null)
                ->where('routes.curriculum', null));

        $this->as($this->administrator())->get('/admin/course?course='.$orphan->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('course.id', $orphan->id)
                ->where('course.code', $orphan->code)
                ->whereNull('course.definition')
                ->where('course.outcomes', [])
                ->where('course.prerequisites', [])
                ->where('course.offerings', [])
                ->where('structure', [])
                ->where('policy', null)
                ->where('routes.revision', null)
                ->where('routes.curriculum', null));

        $this->as($this->administrator())->get('/admin/course?course=not-a-uuid')
            ->assertSessionHasErrors('course');
    }
}
