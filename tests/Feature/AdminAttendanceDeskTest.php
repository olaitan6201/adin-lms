<?php

namespace Tests\Feature;

use App\Enums\Learning\AttendanceStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsAttendanceDesk;
use Tests\TestCase;

final class AdminAttendanceDeskTest extends TestCase
{
    use AcademicAccess, BuildsAttendanceDesk, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAttendanceDesk();
    }

    public function test_the_desk_reads_registers_and_standing_from_saved_marks(): void
    {
        $this->officer();
        $earlier = $this->lesson($this->offering, 'Algorithms in everyday life', daysAgo: 2);
        $later = $this->lesson($this->offering, 'Week 5 seminar', daysAgo: 1);
        $this->mark($earlier, $this->ada, AttendanceStatus::Present);
        $this->mark($earlier, $this->tunde, AttendanceStatus::Absent);
        $this->mark($later, $this->ada, AttendanceStatus::Absent);
        $this->mark($later, $this->tunde, AttendanceStatus::Absent);

        $this->get('/admin/attendance')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Attendance')
            ->has('attendanceSessions', 2)
            ->where('attendanceSessions.0.title', 'Week 5 seminar')
            ->where('attendanceSessions.0.course', 'DEMO-CSC101')
            ->where('attendanceSessions.0.state', 'closed')
            ->where('attendanceSessions.0.method', 'Manual')
            ->where('attendanceSessions.0.absent', 2)
            ->where('attendanceSessions.0.present', 0)
            ->where('attendanceSessions.1.excused', 0)
            ->where('register', null)
            ->where('base', '/admin/attendance')
            ->where('sessionCount', 2)
            ->has('learners', 2)
            ->where('learners.0.name', 'Tunde Demo')
            ->where('learners.0.percent', 0)
            ->where('learners.0.total', 2)
            ->where('learners.1.matric', 'DEMO/26/ADA')
            ->where('learners.1.percent', 50)
            ->where('bands.2.count', 1)
            ->where('bands.3.count', 1));
    }

    public function test_the_register_lists_only_learners_registered_on_the_offering(): void
    {
        $this->officer();
        $class = $this->lesson($this->labOffering, 'Programming lab');
        $this->mark($class, $this->ada, AttendanceStatus::Excused);

        $this->get($this->registerUrl($class))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Attendance')
            ->where('register.store', "/admin/attendance/{$class->id}/register")
            ->where('register.close', '/admin/attendance')
            ->where('register.session.title', 'Programming lab')
            ->has('register.participants', 1)
            ->where('register.participants.0.value', $this->ada->id)
            ->where('register.participants.0.name', 'Ada Demo')
            ->where('register.participants.0.matric', 'DEMO/26/ADA')
            ->where('register.participants.0.mark', 'excused'));
    }
}
