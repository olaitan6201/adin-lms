<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

class AdminDeskRoutesTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function desks(): array
    {
        return [
            'delivery' => ['/admin/delivery', 'Admin/Delivery'],
            'content' => ['/admin/content', 'Admin/Content'],
            'course' => ['/admin/course', 'Admin/Course'],
            'classroom' => ['/admin/classroom', 'Admin/Classroom'],
            'communication' => ['/admin/communication', 'Admin/Communication'],
            'calendar' => ['/admin/calendar', 'Admin/Calendar'],
            'reports' => ['/admin/reports', 'Admin/Reports'],
            'administration' => ['/admin/administration', 'Admin/Administration'],
            'notification settings' => ['/admin/settings/notifications', 'Admin/Settings/Notifications'],
        ];
    }

    /** @return array<string, array{string, string}> */
    public static function assessments(): array
    {
        return [
            'assignments' => ['/admin/assignments', 'Admin/Assignments'],
            'cbt' => ['/admin/cbt', 'Admin/Cbt'],
            'gradebook' => ['/admin/gradebook', 'Admin/Gradebook'],
            'attendance' => ['/admin/attendance', 'Admin/Attendance'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function deskPaths(): array
    {
        return array_map(fn (array $desk): array => [$desk[0]], self::desks());
    }

    /** @return array<string, array{string}> */
    public static function assessmentPaths(): array
    {
        return array_map(fn (array $desk): array => [$desk[0]], self::assessments());
    }

    /** @return array<string, array{string}> */
    public static function paths(): array
    {
        return self::deskPaths() + self::assessmentPaths();
    }

    #[DataProvider('paths')]
    public function test_guest_is_redirected_to_sign_in(string $path): void
    {
        $this->get($path)->assertRedirect('/login');
    }

    #[DataProvider('desks')]
    public function test_institution_administrator_reaches_each_admin_desk(string $path, string $component): void
    {
        $this->academicUser('institutional_admin');

        $this->get($path)->assertInertia(fn (AssertableInertia $page) => $page->component($component));
    }

    #[DataProvider('deskPaths')]
    public function test_examination_officer_is_denied_the_admin_desks(string $path): void
    {
        $this->academicUser('examination_officer');

        $this->get($path)->assertForbidden();
    }

    #[DataProvider('assessments')]
    public function test_examination_officer_reaches_each_assessment_desk(string $path, string $component): void
    {
        $this->academicUser('examination_officer');

        $this->get($path)->assertInertia(fn (AssertableInertia $page) => $page->component($component));
    }

    #[DataProvider('assessmentPaths')]
    public function test_institution_administrator_is_denied_the_assessment_desks(string $path): void
    {
        $this->academicUser('institutional_admin');

        $this->get($path)->assertForbidden();
    }

    public function test_curriculum_url_forwards_to_the_academic_core_register(): void
    {
        $this->academicUser('institutional_admin');

        $this->get('/admin/curriculum')->assertRedirect('/admin/academic-core');
        $this->get('/admin/academic-core')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/AcademicCore'));
    }

    public function test_navigation_links_the_administrator_to_each_desk(): void
    {
        $this->academicUser('institutional_admin');

        $this->get('/courses')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('academicLinks', fn ($links): bool => $links->firstWhere('label', 'Academic core') === [
                'label' => 'Academic core',
                'href' => '/admin/academic-core',
            ] && $links->firstWhere('label', 'Reports and analytics') === [
                'label' => 'Reports and analytics',
                'href' => '/admin/reports',
            ]));
    }
}
