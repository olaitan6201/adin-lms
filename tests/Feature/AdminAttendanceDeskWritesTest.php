<?php

namespace Tests\Feature;

use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsAttendanceDesk;
use Tests\TestCase;

final class AdminAttendanceDeskWritesTest extends TestCase
{
    use AcademicAccess, BuildsAttendanceDesk, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAttendanceDesk();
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
        ])->assertRedirect($this->registerUrl($class))->assertSessionHasNoErrors();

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
        $this->get($this->registerUrl($class))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('session.present', 1)
            ->where('session.excused', 1)
            ->where('learners.0.percent', 0)
            ->where('learners.0.total', 0)
            ->where('learners.1.percent', 100)
            ->where('sessionCount', 1));
    }

    public function test_a_save_returns_to_the_classroom_only_when_the_actor_can_open_it(): void
    {
        $this->academicUser('super_admin');
        $class = $this->lesson($this->offering, 'Week 5 seminar');

        $this->post($this->registerUrl($class), [
            'marks' => [$this->ada->id => ['status' => 'present', 'reason' => null]],
        ])->assertRedirect($this->classroomUrl($class))->assertSessionHasNoErrors();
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
        ])->assertRedirect($this->registerUrl($class))->assertSessionHasNoErrors();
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

    public function test_an_officer_records_the_allocated_lecturers_own_presence(): void
    {
        $this->officer();
        $class = $this->lesson($this->offering, 'Week 5 seminar');
        $mentor = $this->mentor();

        $this->post($this->registerUrl($class), [
            'marks' => [
                $this->ada->id => ['status' => 'present', 'reason' => null],
                $mentor->id => ['status' => 'excused', 'reason' => 'Representing the department'],
            ],
        ])->assertRedirect($this->registerUrl($class))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('attendance', [
            'class_id' => $class->id,
            'user_id' => $mentor->id,
            'status' => 'excused',
            'method' => 'manual',
            'recorded_by' => $this->officer->id,
        ]);
        $this->getJson("/admin/attendance/{$class->id}/register-data")
            ->assertJsonPath('staff.0.mark', 'excused');
        $this->get($this->registerUrl($class))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('session.present', 1)
            ->where('session.excused', 0));

        $this->post($this->registerUrl($class), [
            'marks' => [$mentor->id => ['status' => 'absent', 'reason' => null]],
        ])->assertSessionHasErrors("marks.{$mentor->id}.reason");
    }

    public function test_a_cancelled_class_keeps_its_register_closed(): void
    {
        $this->officer();
        $class = $this->lesson($this->offering, 'Guest lecture', status: ClassStatus::Cancelled);

        $this->post($this->registerUrl($class), [
            'marks' => [$this->ada->id => ['status' => 'present', 'reason' => null]],
        ])->assertSessionHasErrors('marks');

        $this->assertDatabaseCount('attendance', 0);
        $this->get($this->registerUrl($class))->assertInertia(
            fn (AssertableInertia $page) => $page->where('session.state', 'cancelled'),
        );
    }

    public function test_a_person_without_assessment_authority_cannot_write_a_register(): void
    {
        $this->academicUser('registrar');
        $class = $this->lesson($this->offering, 'Week 5 seminar');

        $this->post($this->registerUrl($class), [
            'marks' => [$this->ada->id => ['status' => 'present', 'reason' => null]],
        ])->assertForbidden();
        $this->get($this->registerUrl($class))->assertForbidden();

        $this->assertDatabaseCount('attendance', 0);
    }
}
