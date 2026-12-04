<?php

namespace Tests\Feature;

use App\Services\Academics\AcademicNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsLecturerClassroom;
use Tests\TestCase;

final class LecturerAttendanceNavigationTest extends TestCase
{
    use BuildsLecturerClassroom;
    use RefreshDatabase;

    public function test_academic_navigation_opens_attendance_through_the_offering_picker(): void
    {
        $fixture = $this->classroomFixture();
        $links = app(AcademicNavigation::class)->forUser($fixture['user']->fresh());
        $attendance = collect($links)->firstWhere('label', 'Attendance');

        $this->assertSame('/lecturer/attendance', $attendance['href']);
        $this->assertSame('calendar-check', $attendance['icon']);
        $this->assertSame([
            'param' => 'offering',
            'lookup' => '/lecturer/attendance/offerings',
            'template' => '/lecturer/attendance/{offering}',
        ], $attendance['picker']);
    }
}
