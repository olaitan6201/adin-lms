<?php

namespace Tests\Feature;

use App\Enums\Learning\AttendanceStatus;
use App\Models\Enrolment;
use App\Models\Student;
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

    public function test_the_register_page_reads_its_class_and_institution_standing(): void
    {
        $this->officer();
        $earlier = $this->lesson($this->offering, 'Algorithms in everyday life', daysAgo: 2);
        $later = $this->lesson($this->offering, 'Week 5 seminar', daysAgo: 1);
        $this->mark($earlier, $this->ada, AttendanceStatus::Present);
        $this->mark($earlier, $this->tunde, AttendanceStatus::Absent);
        $this->mark($later, $this->ada, AttendanceStatus::Absent);
        $this->mark($later, $this->tunde, AttendanceStatus::Absent);

        $this->get($this->registerUrl($later))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Attendance')
            ->where('session.id', $later->id)
            ->where('session.title', 'Week 5 seminar')
            ->where('session.course', 'DEMO-CSC101')
            ->where('session.state', 'closed')
            ->where('session.method', 'Manual')
            ->where('session.absent', 2)
            ->where('session.present', 0)
            ->where('session.excused', 0)
            ->missing('attendanceSessions')
            ->missing('base')
            ->missing('register')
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

    public function test_the_register_data_endpoint_returns_the_editor_payload_for_the_offering(): void
    {
        $this->officer();
        $class = $this->lesson($this->labOffering, 'Programming lab');
        $this->mark($class, $this->ada, AttendanceStatus::Excused);

        $response = $this->getJson("/admin/attendance/{$class->id}/register-data")->assertOk();

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertJsonPath('session.title', 'Programming lab')
            ->assertJsonPath('session.state', 'closed')
            ->assertJsonPath('store', "/admin/attendance/{$class->id}/register")
            ->assertJsonMissingPath('code')
            ->assertJsonMissingPath('close')
            ->assertJsonCount(1, 'participants')
            ->assertJsonPath('participants.0.value', $this->ada->id)
            ->assertJsonPath('participants.0.name', 'Ada Demo')
            ->assertJsonPath('participants.0.matric', 'DEMO/26/ADA')
            ->assertJsonPath('participants.0.mark', 'excused')
            ->assertJsonCount(1, 'staff')
            ->assertJsonPath('staff.0.value', $this->mentor()->id)
            ->assertJsonPath('staff.0.name', 'Demo Lecturer')
            ->assertJsonPath('staff.0.matric', 'DEMO-L1')
            ->assertJsonPath('staff.0.mark', '');
    }

    public function test_a_person_enrolled_and_allocated_is_offered_only_once(): void
    {
        $this->officer();
        $class = $this->lesson($this->labOffering, 'Programming lab');
        Enrolment::factory()->create([
            'offering_id' => $this->labOffering->id,
            'student_id' => Student::factory()->create(['user_id' => $this->mentor()->id])->id,
        ]);

        $this->getJson("/admin/attendance/{$class->id}/register-data")
            ->assertJsonCount(2, 'participants')
            ->assertJsonPath('participants.1.name', 'Demo Lecturer')
            ->assertJsonCount(0, 'staff');
    }

    public function test_a_bare_attendance_url_and_an_unknown_class_are_not_found(): void
    {
        $this->officer();

        $this->get('/admin/attendance')->assertNotFound();
        $this->get('/admin/attendance/00000000-0000-7000-8000-000000000000/register')->assertNotFound();
        $this->getJson('/admin/attendance/00000000-0000-7000-8000-000000000000/register-data')->assertNotFound();
    }

    public function test_a_person_without_assessment_authority_cannot_read_the_register_data(): void
    {
        $this->academicUser('registrar');
        $class = $this->lesson($this->offering, 'Week 5 seminar');

        $this->getJson("/admin/attendance/{$class->id}/register-data")->assertForbidden();
        $this->get($this->registerUrl($class))->assertForbidden();
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $class = $this->lesson($this->offering, 'Week 5 seminar');

        auth()->logout();
        $this->get($this->registerUrl($class))->assertRedirect(route('login'));
        $this->getJson("/admin/attendance/{$class->id}/register-data")->assertUnauthorized();
    }
}
