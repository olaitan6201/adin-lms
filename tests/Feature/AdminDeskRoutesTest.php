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

    /**
     * The classroom and attendance desks name a record in the path, so their routes are covered by
     * AdminClassroomDeskTest and AdminAttendanceDeskTest rather than by this path-only provider.
     *
     * @return array<string, array{string, string}>
     */
    public static function desks(): array
    {
        return [
            'delivery' => ['/admin/delivery', 'Admin/Delivery'],
            'courses' => ['/admin/courses', 'Admin/Courses'],
            'communication' => ['/admin/communication', 'Admin/Communication'],
            'calendar' => ['/admin/calendar', 'Admin/Calendar'],
        ];
    }

    /** @return array<string, array{string, string}> */
    public static function assessments(): array
    {
        return [
            'assignments' => ['/admin/assignments', 'Admin/Assignments'],
            'cbt' => ['/admin/cbt', 'Admin/Cbt'],
            'gradebook' => ['/admin/gradebook', 'Admin/Gradebook'],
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

    #[DataProvider('assessments')]
    public function test_institution_administrator_reaches_each_assessment_desk(string $path, string $component): void
    {
        $this->academicUser('institutional_admin');

        $this->get($path)->assertInertia(fn (AssertableInertia $page) => $page->component($component));
    }

    public function test_institution_administrator_inherits_the_grade_boundary_desk(): void
    {
        $this->academicUser('institutional_admin');

        $this->get('/admin/grade-boundaries')->assertInertia(fn (AssertableInertia $page) => $page->component('Admin/GradeBoundaries'));
    }

    public function test_institution_administrator_keeps_out_of_operations_and_privacy(): void
    {
        $this->academicUser('institutional_admin');

        $this->get('/operations')->assertForbidden();
        $this->get('/operations/privacy')->assertForbidden();
    }

    public function test_curriculum_url_is_a_screen_rather_than_a_forward(): void
    {
        $this->academicUser('institutional_admin');

        $this->get('/admin/curriculum')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/AcademicCore')
            ->where('links.workspace', '/admin/curriculum')
            ->has('courses')
            ->has('curricula')
            ->has('course_pagination'));
        $this->get('/admin/academic-core')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/AcademicCore')
            ->where('links.workspace', '/admin/academic-core'));
    }

    public function test_administrative_urls_forward_to_the_desk_that_serves_the_job(): void
    {
        $this->get('/admin/reports')->assertRedirect('/login');

        $this->academicUser('super_admin');

        $this->get('/admin/reports')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Insights/Reports')
            ->where('scope', 'institution'));
        $this->get('/admin/settings/notifications')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Settings/Notifications')
            ->has('categories')
            ->has('quietHours')
            ->has('devices'));

        $this->get('/admin/administration')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Administration'));

        $this->get('/reports')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Insights/Reports')
            ->where('audience', 'Institution')
            ->where('scope', 'institution')
            ->has('scopes', 3)
            ->has('withheldScopes', 1));
        $this->get('/community/notification-settings')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Community/NotificationSettings')
            ->where('sessionsUrl', '/profile'));
    }

    public function test_navigation_links_the_administrator_to_each_desk(): void
    {
        $this->academicUser('institutional_admin');

        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('academicLinks', fn ($links): bool => $links->firstWhere('label', 'Curriculum catalogue')['href'] === '/admin/curriculum'
            && $links->firstWhere('label', 'Course catalogue')['href'] === '/admin/courses'
            && $links->firstWhere('label', 'Reports and analytics')['href'] === '/admin/reports'
            && $links->firstWhere('href', '/admin/academic-core') === null
            && $links->firstWhere('href', '/admin/administration') === null));
    }
}
