<?php

namespace App\Services\Academics;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\Authority\RoleCatalogue;
use App\Services\Authority\ScopedAuthority;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class AcademicNavigation
{
    public function __construct(
        private ScopedAuthority $authority,
        private AdminNavigation $adminNavigation,
    ) {}

    /** @return list<array<string, mixed>> */
    public function forUser(?User $user): array
    {
        if (! $user || $user->status !== AccountStatus::Active) {
            return [];
        }

        if ($this->authority->canAccessAdminWorkspace($user)) {
            return $this->adminNavigation->flat($user);
        }

        $permissions = DB::table('role_grants')
            ->where('user_id', $user->id)
            ->join('roles', 'roles.id', '=', 'role_grants.role_id')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->join('access_scopes', 'access_scopes.id', '=', 'role_grants.scope_id')
            ->get(['roles.code as role', 'permissions.code as ability', 'access_scopes.scope_key']);

        $institution = $permissions
            ->filter(
                fn ($grant) => $grant->scope_key === 'institution' &&
                    RoleCatalogue::scopeType($grant->role) === 'institution',
            )
            ->pluck('ability');

        $oversight = $permissions->contains(
            fn ($grant) => $grant->ability === 'roster.read' &&
                match ($grant->role) {
                    'dean' => str_starts_with($grant->scope_key, 'faculty:'),
                    'head_of_department' => str_starts_with($grant->scope_key, 'department:'),
                    default => false,
                },
        );

        /** @var bool $student */
        $student = $user->student()->exists();
        $guardian = $permissions->contains(fn ($grant) => $grant->role === 'guardian');
        $isLecturer = $user->lecturer()->exists();

        /** @var bool $calendar */
        $calendar = $student || $oversight || $institution->intersect([
            'courses.read_own', 'roster.read', 'academics.manage', 'offerings.manage',
            'examinations.manage', 'curriculum.edit', 'curriculum.approve', 'compliance.read', 'operations.manage',
        ])->isNotEmpty() || $isLecturer;

        $managesStructure = $institution->contains('academics.manage');
        $readsCurriculum = $institution->intersect(['curriculum.edit', 'curriculum.approve', 'compliance.read'])->isNotEmpty();

        return array_values(
            array_filter([
                $this->link('Dashboard', 'lecturer.overview', $isLecturer),
                $this->link('Dashboard', 'student.overview', $student),
                $this->link('My courses', 'student.courses', $student),
                $this->link('Assignments', 'student.assignments', $student),
                $this->link('Exam hall', 'student.exams', $student),
                $this->link('Results', 'student.results', $student),
                $this->link('My courses', 'lecturer.courses', $isLecturer),
                $this->adminNavigation->pickerLink(
                    'Live classroom',
                    'lecturer.classroom',
                    'video',
                    'offering',
                    'lecturer.classroom.offerings',
                    $isLecturer,
                ),
                $this->adminNavigation->pickerLink(
                    'Assignments and marking', 'lecturer.courses.assignments.index',
                    'clipboard', 'offering', 'lecturer.classroom.offerings',
                    $isLecturer, 'lecturer.assignments.pick',
                ),
                $this->link('CBT examinations', 'lecturer.cbt', $isLecturer),
                $this->link('My availability', 'lecturer.availability.index', $isLecturer),
                $this->adminNavigation->pickerLink(
                    'Attendance',
                    'lecturer.attendance.show',
                    'calendar-check',
                    'offering',
                    'lecturer.attendance.offerings',
                    $isLecturer,
                ),
                $this->adminNavigation->pickerLink(
                    'Gradebook',
                    'lecturer.gradebook.show',
                    'chart',
                    'offering',
                    'lecturer.gradebook.offerings',
                    $isLecturer,
                ),
                $oversight || $managesStructure
                    ? [
                        'label' => $managesStructure ? 'Academic structure' : 'Organisation',
                        'href' => route($managesStructure ? 'admin.structure' : 'academics.index', [], false),
                    ]
                    : null,
                $this->link('Student placements', 'admin.placements.index', $user->can('review-placements')),
                $this->link('Curriculum', 'academics.curriculum.show', $readsCurriculum),
                $institution->contains('offerings.manage')
                    ? ['label' => 'Delivery', 'href' => route('academics.delivery', [], false)]
                    : null,
                $this->link('Delivery links', 'admin.delivery-links.index', $user->can('manage-delivery-links')),
                $this->link('Assignments', 'admin.assignments', $user->can('view-admin-assessments')),
                $this->link('CBT examinations', 'admin.cbt', $user->can('view-admin-assessments')),
                $this->link('Gradebook', 'admin.gradebook', $user->can('view-admin-assessments')),
                $this->link('Grade boundaries', 'admin.grade-boundaries', $user->can('view-admin-assessments')),
                $this->adminNavigation->pickerLink(
                    'Attendance',
                    'admin.attendance.register',
                    'calendar-check',
                    'session',
                    'admin.attendance.sessions',
                    $user->can('view-admin-assessments'),
                ),
                $this->link('Calendar', 'insights.calendar', $calendar),
                $this->link('Quality review', 'quality.index', $institution->contains('compliance.read')),
                $this->link('People and roles', 'accounts.index', $institution->contains('accounts.manage')),
                $this->link('Student directory', 'students.index', $institution->contains('roster.read')),
                $this->link('Staff directory', 'staff.index', $institution->contains('staff.manage')),
                $this->link('Guardian progress', 'guardian.index', $institution->contains('progress.read_approved')),
                $this->link('Downloads', 'student.downloads', $student),
                $this->link('Communication', 'student.communication', $student),
                $this->link('Book a lecturer', 'student.bookings.index', $student),
                $this->link(
                    'Notification settings',
                    $guardian ? 'guardian.settings.notifications.index' : 'community.notifications.settings',
                    true,
                ),
            ]),
        );
    }

    /**
     * A rail row, or nothing when the person may not reach it. Every caller states its flag so a row
     * cannot become public by forgetting one.
     *
     * @return array{label:string, href:string}|null
     */
    private function link(string $label, string $route, bool $allowed): ?array
    {
        return $allowed && Route::has($route) ? ['label' => $label, 'href' => route($route, absolute: false)] : null;
    }
}
