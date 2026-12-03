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

    public function test_the_desk_writes_nothing_and_delegates_edits_to_the_academic_core(): void
    {
        $listing = $this->offering->curriculumCourse;
        $admin = $this->administrator();

        $this->as($admin)->post('/admin/course/'.$listing->course_id, ['title' => 'Renamed'])->assertMethodNotAllowed();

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
