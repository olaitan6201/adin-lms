<?php

namespace Tests\Feature;

use App\Enums\Learning\AttendanceMethod;
use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class AdminAttendanceDeskTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    private Offering $offering;

    private Offering $labOffering;

    private User $ada;

    private User $tunde;

    private ?User $officer = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
        $this->offering = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
        $this->labOffering = Offering::whereExternalOfferingId('DEMO-CSC102-2026-1')->firstOrFail();
        $this->ada = Student::whereExternalStudentId('DEMO-ADA')->firstOrFail()->user;
        $this->tunde = Student::whereExternalStudentId('DEMO-TUNDE')->firstOrFail()->user;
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

    public function test_an_officer_saves_a_register_and_the_desk_audits_each_mark(): void
    {
        $this->officer();
        $class = $this->lesson($this->offering, 'Week 5 seminar');

        $this->post($this->registerUrl($class), [
            'marks' => [
                $this->ada->id => ['status' => 'present', 'reason' => null],
                $this->tunde->id => ['status' => 'excused', 'reason' => 'Approved medical leave'],
            ],
        ])->assertRedirect('/admin/attendance')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('attendance', [
            'class_id' => $class->id,
            'user_id' => $this->ada->id,
            'status' => 'present',
            'method' => 'manual',
            'recorded_by' => $this->officer->id,
        ]);
        $this->assertDatabaseHas('attendance', [
            'class_id' => $class->id,
            'user_id' => $this->tunde->id,
            'status' => 'excused',
        ]);
        $this->assertSame(2, AuditLog::where('action', 'attendance.recorded')->count());
        $this->get('/admin/attendance')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('attendanceSessions.0.present', 1)
            ->where('attendanceSessions.0.excused', 1)
            ->where('learners.0.percent', 0)
            ->where('learners.0.total', 0)
            ->where('learners.1.percent', 100)
            ->where('sessionCount', 1));
    }

    public function test_correcting_a_saved_mark_without_a_reason_is_rejected(): void
    {
        $this->officer();
        $class = $this->lesson($this->offering, 'Week 5 seminar');
        $this->mark($class, $this->ada, AttendanceStatus::Present);

        $this->post($this->registerUrl($class), [
            'marks' => [$this->ada->id => ['status' => 'absent', 'reason' => null]],
        ])->assertSessionHasErrors("marks.{$this->ada->id}.reason");
        $this->assertSame('present', Attendance::sole()->status->value);

        $this->post($this->registerUrl($class), [
            'marks' => [$this->ada->id => ['status' => 'absent', 'reason' => 'Left before the break']],
        ])->assertRedirect('/admin/attendance')->assertSessionHasNoErrors();
        $this->assertSame('absent', Attendance::sole()->status->value);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'attendance.recorded',
            'subject_key' => 'attendance:'.Attendance::sole()->id,
        ]);
    }

    public function test_a_learner_not_registered_on_the_offering_cannot_be_marked(): void
    {
        $this->officer();
        $class = $this->lesson($this->offering, 'Week 5 seminar');
        $stranger = User::factory()->create();

        $this->post($this->registerUrl($class), [
            'marks' => [
                $stranger->id => ['status' => 'present', 'reason' => null],
                $this->tunde->id => ['status' => 'present', 'reason' => null],
            ],
        ])->assertSessionHasErrors("marks.{$stranger->id}.user_id");

        $this->assertDatabaseCount('attendance', 0);
    }

    public function test_a_cancelled_class_keeps_its_register_closed(): void
    {
        $this->officer();
        $class = $this->lesson($this->offering, 'Guest lecture', status: ClassStatus::Cancelled);

        $this->post($this->registerUrl($class), [
            'marks' => [$this->ada->id => ['status' => 'present', 'reason' => null]],
        ])->assertSessionHasErrors('marks');

        $this->assertDatabaseCount('attendance', 0);
        $this->get('/admin/attendance')->assertInertia(
            fn (AssertableInertia $page) => $page->where('attendanceSessions.0.state', 'cancelled'),
        );
    }

    public function test_a_person_without_assessment_authority_cannot_write_a_register(): void
    {
        $this->academicUser();
        $class = $this->lesson($this->offering, 'Week 5 seminar');

        $this->post($this->registerUrl($class), [
            'marks' => [$this->ada->id => ['status' => 'present', 'reason' => null]],
        ])->assertForbidden();
        $this->get($this->registerUrl($class))->assertForbidden();

        $this->assertDatabaseCount('attendance', 0);
    }

    private function officer(): User
    {
        return $this->officer ??= $this->academicUser('examination_officer');
    }

    private function lesson(
        Offering $offering,
        string $title,
        int $daysAgo = 1,
        ClassStatus $status = ClassStatus::Held,
    ): ClassSession {
        $starts = now()->subDays($daysAgo)->setTime(9, 0);

        return ClassSession::forceCreate([
            'offering_id' => $offering->id,
            'title' => $title,
            'status' => $status,
            'starts_at' => $starts,
            'ends_at' => $starts->copy()->addHour(),
        ]);
    }

    private function mark(ClassSession $class, User $learner, AttendanceStatus $status): void
    {
        Attendance::forceCreate([
            'class_id' => $class->id,
            'user_id' => $learner->id,
            'status' => $status,
            'method' => AttendanceMethod::Manual,
            'recorded_by' => $this->officer()->id,
            'recorded_at' => $class->ends_at,
        ]);
    }

    private function registerUrl(ClassSession $class): string
    {
        return "/admin/attendance/{$class->id}/register";
    }
}
