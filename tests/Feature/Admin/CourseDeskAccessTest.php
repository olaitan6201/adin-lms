<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\CourseRevision;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCourseRecord;

class CourseDeskAccessTest extends AssessmentCase
{
    use BuildsCourseRecord;

    public function test_the_course_lookup_serves_the_picker_and_the_authority_floor(): void
    {
        $listing = $this->record();
        $code = $listing->course->code;

        $this->as($this->administrator())->getJson('/admin/course/courses?q='.$code)
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $listing->course_id)
            ->assertJsonPath('options.0.label', $code.' · Financial Accounting III')
            ->assertJsonPath('options.0.description', $code);
        $lookup = $this->as($this->administrator())->getJson('/admin/course/courses?q='.$code);
        $this->assertStringContainsString('no-store', (string) $lookup->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $lookup->headers->get('Cache-Control'));
        $this->as($this->administrator())->getJson('/admin/course/courses?q='.urlencode('Financial Accounting III'))
            ->assertOk()
            ->assertJsonPath('options.0.value', $listing->course_id);
        $this->as($this->administrator())->getJson('/admin/course/courses?q='.mb_substr($code, 0, 1))
            ->assertOk()
            ->assertJsonCount(0, 'options');
        $this->as($this->administrator())->getJson('/admin/course/courses')
            ->assertOk()
            ->assertJsonCount(0, 'options');
        $this->as($this->officer)->getJson('/admin/course/courses?q='.$code)->assertForbidden();
        $this->as($this->member->student->user)->getJson('/admin/course/courses?q='.$code)->assertForbidden();
    }

    public function test_the_desk_writes_nothing_and_delegates_edits_to_the_academic_core(): void
    {
        $listing = $this->offering->curriculumCourse;
        $admin = $this->administrator();

        $this->as($admin)->post('/admin/course', ['title' => 'Renamed'])->assertMethodNotAllowed();

        $this->as($admin)->get('/admin/academic-core?course='.$listing->course_id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/AcademicCore'));

        $this->as($admin)->post('/admin/academic-core/courses/'.$listing->course_id.'/revisions', [
            'title' => 'Financial Accounting III',
            'description' => 'Group reporting from ledger to consolidated statements.',
            'standard_units' => '3.5',
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/academic-core?course='.$listing->course_id);

        $revision = CourseRevision::sole();
        $this->assertSame($listing->course_id, $revision->course_id);
        $this->assertSame(1, (int) $revision->revision_number);
        $this->assertSame('draft', $revision->status->value);
        $this->assertSame('3.50000000', (string) $revision->standard_units);
        $audit = AuditLog::where('action', 'course_revision.drafted')->sole();
        $this->assertSame('course_revisions:'.$revision->id, $audit->subject_key);
        $this->assertSame($admin->id, $audit->actor_id);
        $this->as($this->marker)->post('/admin/academic-core/courses/'.$listing->course_id.'/revisions', [
            'title' => 'Financial Accounting III',
            'description' => 'Group reporting.',
            'standard_units' => '3.5',
        ])->assertForbidden();
    }
}
