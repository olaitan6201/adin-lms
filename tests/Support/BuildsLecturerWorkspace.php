<?php

namespace Tests\Support;

use App\Enums\Learning\AttendanceMethod;
use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\LearningMaterial;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\Offering;
use App\Models\User;

/**
 * The CRS101 offering with two modules, one resource, one assignment, four learners and a held
 * session, as the course workspace reads them.
 */
trait BuildsLecturerWorkspace
{
    use BuildsLecturerCourses;

    /** @return array{user: User, stranger: User, offering: Offering} */
    private function workspaceFixture(): array
    {
        $fixture = $this->coursesFixture();
        $offering = Offering::query()
            ->whereHas('curriculumCourse.course', fn ($query) => $query->where('code', 'CRS101'))
            ->firstOrFail();
        $published = Module::forceCreate([
            'offering_id' => $offering->id,
            'position' => 1,
            'title' => 'Week 1 foundations',
            'kind' => 'weekly',
            'opens_at' => now()->subWeek(),
        ]);
        Module::forceCreate([
            'offering_id' => $offering->id,
            'position' => 2,
            'title' => 'Week 2 practice',
            'kind' => 'draft:weekly',
        ]);
        LearningMaterial::forceCreate([
            'module_id' => $published->id,
            'title' => 'Course notes',
            'download_allowed' => true,
        ]);
        $enrolments = Enrolment::where('offering_id', $offering->id)->where('status', 'registered')->get();
        LessonProgress::forceCreate([
            'enrolment_id' => $enrolments->first()->id,
            'module_id' => $published->id,
            'last_seen' => now(),
            'completed_at' => now(),
        ]);
        $held = ClassSession::forceCreate([
            'offering_id' => $offering->id,
            'title' => 'Week 1 seminar',
            'status' => ClassStatus::Held->value,
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDays(2)->addHour(),
        ]);
        $this->recordAttendance($held, $enrolments[0], AttendanceStatus::Present);
        $this->recordAttendance($held, $enrolments[1], AttendanceStatus::Absent);
        $this->recordAttendance($held, $enrolments[2], AttendanceStatus::Present);
        $this->recordAttendance($held, $enrolments[3], AttendanceStatus::Absent);

        return ['user' => $fixture['user'], 'stranger' => $fixture['stranger'], 'offering' => $offering];
    }

    private function recordAttendance(ClassSession $session, Enrolment $enrolment, AttendanceStatus $status): void
    {
        Attendance::forceCreate([
            'class_id' => $session->id,
            'user_id' => $enrolment->student()->value('user_id'),
            'status' => $status->value,
            'method' => AttendanceMethod::Manual->value,
            'recorded_at' => now(),
        ]);
    }

    /** @param array{user: User, offering: Offering} $fixture */
    private function openWorkspace(array $fixture): array
    {
        $page = $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh())
            ->get('/lecturer/courses/'.$fixture['offering']->id);
        $page->assertOk();

        return $page->inertiaProps('workspace');
    }
}
