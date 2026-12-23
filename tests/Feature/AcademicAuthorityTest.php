<?php

namespace Tests\Feature;

use App\Models\Curriculum;
use App\Models\Department;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

class AcademicAuthorityTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public static function roles(): array
    {
        return [
            ['institutional_admin', ['Dashboard', 'Academic structure', 'People and roles', 'Curriculum catalogue', 'Course delivery', 'Course catalogue', 'Upload policy', 'Content library', 'Course overview', 'Live classroom', 'Assignments', 'CBT examinations', 'Gradebook', 'Grade boundaries', 'Attendance', 'Communication', 'Calendar', 'Reports and analytics', 'Notification settings'], true],
            // Sign-in history is the one rail row super_admin holds alone (RoleCatalogue::permissions), so it is
            // the row that separates the two administrator accounts.
            ['super_admin', ['Dashboard', 'Academic structure', 'People and roles', 'Curriculum catalogue', 'Course delivery', 'Course catalogue', 'Upload policy', 'Content library', 'Course overview', 'Live classroom', 'Assignments', 'CBT examinations', 'Gradebook', 'Grade boundaries', 'Attendance', 'Communication', 'Calendar', 'Reports and analytics', 'QA and compliance', 'Sign-in history', 'Administration', 'Notification settings'], true],
            ['quality_assurance_officer', ['Curriculum catalogue', 'Course catalogue', 'QA and compliance', 'Notification settings'], false],
            ['dean', ['Organisation', 'Calendar', 'Notification settings'], false],
            ['head_of_department', ['Organisation', 'Calendar', 'Notification settings'], false],
            ['student', ['Calendar', 'Notification settings'], false],
            ['registrar', ['Student placements', 'Notification settings'], false],
        ];
    }

    #[DataProvider('roles')]
    public function test_seeded_role_controls_navigation_and_matching_endpoints(
        string $role,
        array $labels,
        bool $manage,
    ): void {
        $department = Department::factory()->create();
        $scope = match ($role) {
            'dean' => 'faculty:'.$department->faculty_id,
            'head_of_department' => 'department:'.$department->id,
            default => 'institution',
        };
        $this->academicUser($role, $scope);
        $this->get('/dashboard')->assertInertia(
            fn (AssertableInertia $p) => $p->where(
                'academicLinks',
                function ($links) use ($labels, $manage): bool {
                    if ($links->pluck('label')->all() !== $labels) {
                        return false;
                    }

                    return ! $manage || $links->firstWhere('label', 'Academic structure')['href'] === '/admin/structure';
                },
            ),
        );
        $this->get('/admin/structure')->assertStatus($manage ? 200 : 403);
        $this->get('/academics')->assertStatus($manage || in_array('Organisation', $labels, true) ? 200 : 403);
        $core = in_array($role, ['institutional_admin', 'super_admin', 'quality_assurance_officer'], true);
        foreach (
            [
                'Curriculum' => ['/academics/curriculum', $core],
                'Curriculum catalogue' => ['/admin/curriculum', $core],
                'Course catalogue' => ['/admin/courses', $core],
                'Delivery' => ['/academics/delivery', $manage],
                'Delivery links' => ['/admin/delivery-links', $manage],
                'People and roles' => ['/admin/people', $manage],
                'Student placements' => ['/admin/placements', $role === 'registrar'],
            ] as [$url, $allowed]
        ) {
            $this->get($url)->assertStatus($allowed ? 200 : 403);
        }

        // A rail row and its door agree: Sign-in history is linked for exactly the roles the endpoint answers,
        // so the list above cannot drift into promising a link that 403s.
        $this->get('/security/login-events')
            ->assertStatus(in_array('Sign-in history', $labels, true) ? 200 : 403);

        // The older URL still serves the same register for the roles the rail links, so existing
        // desk-to-desk redirects keep working without becoming a navigation entry.
        $this->get('/admin/academic-core')->assertStatus($core ? 200 : 403);

        $version = Curriculum::factory()->create(['status' => 'reviewed']);
        $this->post('/academics/organisation/levels', ['label' => '200'])->assertStatus($manage ? 302 : 403);

        // Course content and curriculum versions belong to the platform that owns them, so the
        // catalogue is read-only here and its former authoring door answers the method rather than a form.
        $this->post('/academics/curriculum', [
            'programme_id' => $version->programme_id,
            'framework_revision' => '2026',
        ])->assertMethodNotAllowed();

        // Reviewing and approving a version became a real decision in a2909d5a, so the door answers instead of
        // being absent. LMS-01-03's denial here is deliberately 403 rather than 404: the register publishes the
        // action, it is simply not this actor's to perform, and a 404 would tell an operator approvals are missing
        // when they are only withheld. One role holds it (RoleCatalogue::permissions), and even that holder is
        // refused the decision on a version with nothing assigned — no role moves this record either way.
        $approve = "/academics/curriculum/$version->id/approve";
        if ($role === 'super_admin') {
            $this->post($approve, ['status' => 'reviewed'])
                ->assertRedirect()
                ->assertSessionHasErrors('status');
        } else {
            $this->post($approve, ['status' => 'reviewed'])->assertForbidden();
        }
        $this->assertSame('reviewed', $version->refresh()->status->value);
    }

    public function test_the_rail_opens_a_picker_for_the_record_a_desk_needs(): void
    {
        $this->academicUser('super_admin');

        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page->where(
            'academicLinks',
            fn ($links): bool => $this->pickered($links, 'Content library', 'offering', '/admin/content', '/admin/content/{offering}', '/admin/offerings')
                && $this->pickered($links, 'Course overview', 'course', '/admin/course', '/admin/course/{course}', '/admin/course/options')
                && $this->pickered($links, 'Live classroom', 'offering', '/admin/classroom', '/admin/classroom/{offering}', '/admin/offerings')
                && $this->pickered($links, 'Attendance', 'session', '/admin/attendance', '/admin/attendance/{session}/register', '/admin/attendance/sessions')
                && $links->firstWhere('label', 'Upload policy')['href'] === '/admin/uploads'
                && ! array_key_exists('picker', $links->firstWhere('label', 'Upload policy')),
        ));

        $this->academicUser('institutional_admin');
        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page->where(
            'academicLinks',
            fn ($links): bool => $this->pickered($links, 'Live classroom', 'offering', '/admin/classroom', '/admin/classroom/{offering}', '/admin/offerings')
                && $this->pickered($links, 'Attendance', 'session', '/admin/attendance', '/admin/attendance/{session}/register', '/admin/attendance/sessions'),
        ));

        $this->academicUser('examination_officer');
        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page->where(
            'academicLinks',
            fn ($links): bool => $this->pickered($links, 'Attendance', 'session', '/admin/attendance', '/admin/attendance/{session}/register', '/admin/attendance/sessions'),
        ));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $links
     */
    private function pickered(
        $links,
        string $label,
        string $param,
        string $href,
        string $template,
        string $lookup,
    ): bool {
        $link = $links->firstWhere('label', $label);

        return $link !== null
            && $link['href'] === $href
            && $link['picker'] === ['param' => $param, 'lookup' => $lookup, 'template' => $template];
    }
}
