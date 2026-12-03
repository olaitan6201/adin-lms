<?php

namespace Tests\Feature;

use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class HoldClassesTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    private Offering $offering;

    private User $ada;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
        $this->offering = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
        $this->ada = Student::whereExternalStudentId('DEMO-ADA')->firstOrFail()->user;
    }

    public function test_ended_scheduled_classes_are_held_and_other_classes_are_untouched(): void
    {
        $ended = $this->lesson('Week 5 seminar', daysAgo: 1);
        $future = $this->lesson('Week 6 seminar', daysAgo: -2, status: ClassStatus::Scheduled);
        $cancelled = $this->lesson('Guest lecture', daysAgo: 1, status: ClassStatus::Cancelled);

        $this->artisan('learning:hold-classes')->assertExitCode(0);

        $this->assertSame(ClassStatus::Held, $ended->fresh()->status);
        $this->assertSame(ClassStatus::Scheduled, $future->fresh()->status);
        $this->assertSame(ClassStatus::Cancelled, $cancelled->fresh()->status);

        $this->artisan('learning:hold-classes')->assertExitCode(0);
        $this->assertSame(ClassStatus::Held, $ended->fresh()->status);
    }

    public function test_a_register_saved_before_the_class_closed_counts_once_it_is_held(): void
    {
        $class = $this->lesson('Week 5 seminar', daysAgo: 1);
        Attendance::forceCreate([
            'class_id' => $class->id,
            'user_id' => $this->ada->id,
            'status' => AttendanceStatus::Present,
            'method' => 'manual',
            'recorded_by' => $this->ada->id,
            'recorded_at' => $class->ends_at,
        ]);

        $this->actingAs($this->academicUser('examination_officer'));
        $this->get($this->registerUrl($class))->assertInertia(
            fn (AssertableInertia $page) => $page->where('sessionCount', 0),
        );

        $this->artisan('learning:hold-classes')->assertExitCode(0);

        $this->get($this->registerUrl($class))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('session.state', 'closed')
            ->where('sessionCount', 1)
            ->where('learners.0.percent', 100));
    }

    private function registerUrl(ClassSession $class): string
    {
        return "/admin/attendance/{$class->id}/register";
    }

    private function lesson(string $title, int $daysAgo, ClassStatus $status = ClassStatus::Scheduled): ClassSession
    {
        $starts = now()->subDays($daysAgo)->setTime(9, 0);

        return ClassSession::forceCreate([
            'offering_id' => $this->offering->id,
            'title' => $title,
            'status' => $status,
            'starts_at' => $starts,
            'ends_at' => $starts->copy()->addHour(),
        ]);
    }
}
