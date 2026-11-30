<?php

namespace App\Services\Academics;

use App\Enums\PermissionCode;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;
use Illuminate\Support\Facades\Route;

/**
 * The module tree a privileged administrator sees, mirroring the prototype's
 * seven groups. Each entry is shown only when its destination is authorised,
 * so the rail never offers a link that answers with a 403.
 */
final class AdminNavigation
{
    public function __construct(private ScopedAuthority $authority) {}

    /** @return list<array{label: string, links: list<array{label: string, href: string, icon: string}>}> */
    public function forUser(User $user): array
    {
        if (! $this->authority->canAccessAdminWorkspace($user)) {
            return [];
        }

        $groups = [
            ['label' => 'Overview', 'links' => [
                $this->link('Dashboard', 'admin.overview', 'dashboard', $user->can('view-admin-overview')),
            ]],
            ['label' => 'Academic', 'links' => [
                $this->link('Academic structure', 'admin.structure', 'hierarchy', $user->can('manage-academic-structure')),
                $this->link('People and roles', 'accounts.index', 'users', $this->authority->institutionAllows($user, PermissionCode::AccountsManage)),
                $this->link('Curriculum catalogue', 'admin.curriculum', 'layers', $user->can('view-academic-core')),
                $this->link('Course delivery', 'admin.delivery', 'book', $user->can('manage-delivery-links')),
            ]],
            ['label' => 'Content', 'links' => [
                $this->link('Content library', 'admin.content', 'document', $user->can('view-admin-content')),
                $this->link('Course overview', 'admin.course', 'graduation', $user->can('view-admin-content')),
                $this->link('Live classroom', 'admin.classroom', 'video', $user->can('manage-delivery-links')),
            ]],
            ['label' => 'Assessment', 'links' => [
                $this->link('Assignments', 'admin.assignments', 'clipboard', $user->can('view-admin-assessments')),
                $this->link('CBT examinations', 'admin.cbt', 'timer', $user->can('view-admin-assessments')),
                $this->link('Gradebook', 'admin.gradebook', 'chart', $user->can('view-admin-assessments')),
                $this->link('Attendance', 'admin.attendance', 'calendar-check', $user->can('view-admin-assessments')),
            ]],
            ['label' => 'Engagement', 'links' => [
                $this->link('Communication', 'admin.communication', 'chat', $user->can('view-admin-communication')),
                $this->link('Calendar', 'admin.calendar', 'calendar', $user->can('view-admin-calendar')),
                $this->link('Reports and analytics', 'admin.reports', 'trend', $this->authority->institutionAllows($user, PermissionCode::RosterRead)),
            ]],
            ['label' => 'System', 'links' => [
                $this->link('QA and compliance', 'quality.index', 'target', $user->can('view-quality-assurance')),
                $this->link('Administration', 'admin.administration.index', 'settings', $this->authority->institutionAllows($user, PermissionCode::OperationsManage)),
            ]],
            ['label' => 'Personal', 'links' => [
                $this->link('Notification settings', 'admin.settings.notifications.index', 'bell', true),
            ]],
        ];

        return array_values(array_filter(array_map(
            fn (array $group): array => [
                'label' => $group['label'],
                'links' => array_values(array_filter($group['links'])),
            ],
            $groups,
        ), fn (array $group): bool => $group['links'] !== []));
    }

    /** @return list<array{label: string, href: string}> */
    public function flat(User $user): array
    {
        return collect($this->forUser($user))
            ->flatMap(fn (array $group): array => $group['links'])
            ->map(fn (array $link): array => ['label' => $link['label'], 'href' => $link['href']])
            ->values()
            ->all();
    }

    /** @return array{label: string, href: string, icon: string}|null */
    private function link(string $label, string $route, string $icon, bool $allowed): ?array
    {
        if (! $allowed || ! Route::has($route)) {
            return null;
        }

        return ['label' => $label, 'href' => route($route, absolute: false), 'icon' => $icon];
    }
}
