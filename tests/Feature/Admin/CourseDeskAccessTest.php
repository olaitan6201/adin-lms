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

    public function test_the_desk_writes_nothing_and_the_academic_core_stays_read_only(): void
    {
        $listing = $this->offering->curriculumCourse;
        $admin = $this->administrator();
        $revisions = CourseRevision::query()->count();

        $this->as($admin)->post('/admin/course/'.$listing->course_id, ['title' => 'Renamed'])->assertMethodNotAllowed();

        $this->as($admin)->get('/admin/academic-core?course='.$listing->course_id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/AcademicCore'));

        $this->as($admin)->post('/admin/academic-core')->assertMethodNotAllowed();

        $this->assertSame($revisions, CourseRevision::query()->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'course_revision.drafted')->count());

        $this->as($this->marker)->get('/admin/academic-core')->assertForbidden();
    }
}
