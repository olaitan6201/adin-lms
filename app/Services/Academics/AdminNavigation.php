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
 *
 * A picker entry names a record the destination needs. Its href stays the
 * shared prefix the rail marks active, and the client opens the lookup instead
 * of visiting straight away.
 */
final class AdminNavigation
{
    private const SENTINEL = '__ID__';

    public function __construct(private ScopedAuthority $authority) {}

    /** @return list<array{label: string, links: list<array<string, mixed>>}> */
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
                $this->link('Course catalogue', 'admin.courses', 'library', $user->can('view-academic-core')),
            ]],
            ['label' => 'Content', 'links' => [
                $this->link('Upload policy', 'admin.uploads', 'upload', $user->can('view-admin-content')),
                $this->pickerLink('Content library', 'admin.content', 'layers', 'offering', 'admin.offerings', $user->can('view-admin-content')),
                $this->pickerLink('Course overview', 'admin.course', 'book', 'course', 'admin.course.options', $user->can('view-admin-content')),
                $this->pickerLink('Live classroom', 'admin.classroom', 'video', 'offering', 'admin.offerings', $user->can('manage-delivery-links')),
            ]],
            ['label' => 'Assessment', 'links' => [
                $this->link('Assignments', 'admin.assignments', 'clipboard', $user->can('view-admin-assessments')),
                $this->link('CBT examinations', 'admin.cbt', 'timer', $user->can('view-admin-assessments')),
                $this->link('Gradebook', 'admin.gradebook', 'chart', $user->can('view-admin-assessments')),
                $this->link('Grade boundaries', 'admin.grade-boundaries', 'scale', $user->can('view-admin-assessments')),
                $this->pickerLink('Attendance', 'admin.attendance.register', 'calendar-check', 'session', 'admin.attendance.sessions', $user->can('view-admin-assessments')),
            ]],
            ['label' => 'Engagement', 'links' => [
                $this->link('Communication', 'admin.communication', 'chat', $user->can('view-admin-communication')),
                $this->link('Calendar', 'admin.calendar', 'calendar', $user->can('view-admin-calendar')),
                $this->link('Reports and analytics', 'admin.reports', 'trend', $this->authority->institutionAllows($user, PermissionCode::RosterRead)),
            ]],
            ['label' => 'System', 'links' => [
                $this->link('QA and compliance', 'quality.index', 'target', $user->can('view-quality-assurance')),
                $this->link('Sign-in history', 'security.events', 'shield', $this->authority->institutionAllows($user, PermissionCode::LoginEventsRead)),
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

    /** @return list<array<string, mixed>> */
    public function flat(User $user): array
    {
        return collect($this->forUser($user))
            ->flatMap(fn (array $group): array => $group['links'])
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

    /**
     * route() refuses a brace placeholder, so the destination is generated once with a sentinel the
     * client substitutes with the chosen record uuid. A destination whose derived prefix is already a
     * rail entry names $hrefRoute instead, so the rail opens that page directly.
     *
     * @return array{label: string, href: string, icon: string, picker: array{param: string, lookup: string, template: string}}|null
     */
    public function pickerLink(
        string $label,
        string $route,
        string $icon,
        string $param,
        string $lookupRoute,
        bool $allowed,
        ?string $hrefRoute = null,
    ): ?array {
        if (! $allowed || ! Route::has($route) || ! Route::has($lookupRoute)) {
            return null;
        }

        if ($hrefRoute !== null && ! Route::has($hrefRoute)) {
            return null;
        }

        $generated = route($route, [$param => self::SENTINEL], absolute: false);

        return [
            'label' => $label,
            'href' => $hrefRoute !== null
                ? route($hrefRoute, absolute: false)
                : (string) strstr($generated, '/'.self::SENTINEL, true),
            'icon' => $icon,
            'picker' => [
                'param' => $param,
                'lookup' => route($lookupRoute, absolute: false),
                'template' => str_replace(self::SENTINEL, '{'.$param.'}', $generated),
            ],
        ];
    }
}
