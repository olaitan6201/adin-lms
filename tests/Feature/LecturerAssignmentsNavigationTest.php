<?php

namespace Tests\Feature;

use App\Services\Academics\AcademicNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsLecturerClassroom;
use Tests\TestCase;

final class LecturerAssignmentsNavigationTest extends TestCase
{
    use BuildsLecturerClassroom;
    use RefreshDatabase;

    public function test_academic_navigation_opens_the_assignment_desk_through_the_offering_picker(): void
    {
        $fixture = $this->classroomFixture();
        $links = app(AcademicNavigation::class)->forUser($fixture['user']->fresh());
        $assignments = collect($links)->firstWhere('label', 'Assignments and marking');

        $this->assertSame('/lecturer/assignments', $assignments['href']);
        $this->assertSame('clipboard', $assignments['icon']);
        $this->assertSame([
            'param' => 'offering',
            'lookup' => '/lecturer/classroom/offerings',
            'template' => '/lecturer/courses/{offering}/assignments',
        ], $assignments['picker']);
    }
}
