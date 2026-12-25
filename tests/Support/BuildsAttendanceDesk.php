<?php

namespace Tests\Support;

use App\Enums\Learning\AttendanceMethod;
use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DemoCampusSeeder;

/**
 * The demo campus learners and allocated lecturer plus the class, mark and register-url pieces the admin
 * attendance desk reads and writes. Use inside a class that also uses
 * Tests\Support\AcademicAccess, which supplies academicUser().
 */
trait BuildsAttendanceDesk
{
    private Offering $offering;

    private Offering $labOffering;

    private User $ada;

    private User $tunde;

    private ?User $officer = null;

    private ?User $mentor = null;

    protected function seedAttendanceDesk(): void
    {
        $this->seed(DemoCampusSeeder::class);
        $this->offering = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
        $this->labOffering = Offering::whereExternalOfferingId('DEMO-CSC102-2026-1')->firstOrFail();
        $this->ada = Student::whereExternalStudentId('DEMO-ADA')->firstOrFail()->user;
        $this->tunde = Student::whereExternalStudentId('DEMO-TUNDE')->firstOrFail()->user;
    }

    private function officer(): User
    {
        return $this->officer ??= $this->academicUser('examination_officer');
    }

    /** The lecturer allocated to teach the demo offering, found by the staff number the register lists. */
    private function mentor(): User
    {
        return $this->mentor ??= Lecturer::whereStaffNumber('DEMO-L1')->firstOrFail()->user;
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

    private function mark(ClassSession $class, User $person, AttendanceStatus $status): void
    {
        Attendance::forceCreate([
            'class_id' => $class->id,
            'user_id' => $person->id,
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

    /** Where a saved register returns the officer: the classroom of the class's offering. */
    private function classroomUrl(ClassSession $class): string
    {
        return "/admin/classroom/{$class->offering_id}";
    }
}
