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
    public function __construct(private ScopedAuthority $authority) {}

    /** @return list<array{label:string, href:string}> */
    public function forUser(?User $user): array
    {
        if (! $user || $user->status !== AccountStatus::Active) {
            return [];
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

        /** @var bool $calendar */
        $calendar = $student || $oversight || $institution->intersect([
            'courses.read_own', 'roster.read', 'academics.manage', 'offerings.manage',
            'examinations.manage', 'curriculum.edit', 'curriculum.approve', 'compliance.read', 'operations.manage',
        ])->isNotEmpty() || $user->lecturer()->exists();

        $managesStructure = $institution->contains('academics.manage');
        $readsCurriculum = $institution->intersect(['curriculum.edit', 'curriculum.approve', 'compliance.read'])->isNotEmpty();
        $admin = $this->authority->canAccessAdminWorkspace($user);
        $adminDesk = fn (string $label, string $route, bool $allowed): ?array => $admin
            ? $this->link($label, $route, $allowed)
            : null;
        $adminCalendar = $admin && $user->can('view-admin-calendar');

        return array_values(
            array_filter([
                $institution->contains('examinations.manage')
                    ? ['label' => 'Examinations office', 'href' => route('assessment.office', [], false)]
                    : null,
                $oversight || $managesStructure
                    ? [
                        'label' => $managesStructure ? 'Academic structure' : 'Organisation',
                        'href' => route($managesStructure ? 'admin.structure' : 'academics.index', [], false),
                    ]
                    : null,
                $adminDesk('Curriculum catalogue', 'admin.curriculum', $readsCurriculum),
                $this->link('Student placements', 'admin.placements.index', $user->can('review-placements')),
                $this->link('Curriculum', 'academics.curriculum.show', $readsCurriculum),
                $institution->contains('offerings.manage')
                    ? ['label' => 'Delivery', 'href' => route('academics.delivery', [], false)]
                    : null,
                $adminDesk('Course delivery', 'admin.delivery', $user->can('manage-delivery-links')),
                $this->link('Delivery links', 'admin.delivery-links.index', $user->can('manage-delivery-links')),
                $adminDesk('Content library', 'admin.content', $user->can('view-admin-content')),
                $adminDesk('Course overview', 'admin.course', $user->can('view-admin-content')),
                $adminDesk('Live classroom', 'admin.classroom', $user->can('manage-delivery-links')),
                $this->link('Assignments', 'admin.assignments', $user->can('view-admin-assessments')),
                $this->link('CBT examinations', 'admin.cbt', $user->can('view-admin-assessments')),
                $this->link('Gradebook', 'admin.gradebook', $user->can('view-admin-assessments')),
                $this->link('Attendance', 'admin.attendance', $user->can('view-admin-assessments')),
                $adminDesk('Communication', 'admin.communication', $user->can('view-admin-communication')),
                $adminCalendar
                    ? ['label' => 'Calendar', 'href' => route('admin.calendar', [], false)]
                    : $this->link('Calendar', 'insights.calendar', $calendar),
                $adminDesk('Reports and analytics', 'admin.reports', $institution->contains('roster.read')),
                $this->link('Quality review', 'quality.index', $institution->contains('compliance.read')),
                $adminDesk('Administration', 'admin.administration.index', $institution->contains('operations.manage')),
                $adminDesk('System operations', 'operations.index', $institution->contains('operations.manage')),
                $this->link('People and roles', 'accounts.index', $institution->contains('accounts.manage')),
                $this->link('Student directory', 'students.index', $institution->contains('roster.read')),
                $this->link('Staff directory', 'staff.index', $institution->contains('staff.manage')),
                $this->link('Guardian progress', 'guardian.index', $institution->contains('progress.read_approved')),
                $this->link('Check in to class', 'student.check-in.index', $student),
                $this->link('Downloads', 'student.downloads', $student),
                $adminDesk('Notification settings', 'admin.settings.notifications.index', true)
                    ?? $this->link('Notification settings', 'community.notifications.settings'),
            ]),
        );
    }

    /** @return array{label:string, href:string}|null */
    private function link(string $label, string $route, bool $allowed = true): ?array
    {
        return $allowed && Route::has($route) ? ['label' => $label, 'href' => route($route, absolute: false)] : null;
    }
}
