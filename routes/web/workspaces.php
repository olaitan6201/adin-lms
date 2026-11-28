<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

$screens = [
    'admin' => [
        'curriculum', 'delivery', 'content', 'course', 'classroom',
        'assignments', 'cbt', 'gradebook', 'attendance', 'communication', 'calendar', 'reports', 'qa',
        'administration', 'settings/notifications',
    ],
    'lecturer' => [
        'overview', 'courses', 'course', 'classroom', 'assignments', 'cbt', 'gradebook', 'attendance',
        'communication', 'calendar', 'reports', 'settings/notifications',
    ],
    'student' => [
        'overview', 'courses', 'course', 'assignments', 'exam', 'results', 'downloads',
        'communication', 'calendar', 'settings/notifications',
    ],
    'guardian' => ['progress', 'settings/notifications'],
];

foreach ($screens as $role => $pages) {
    $prefix = $role === 'admin' ? 'demo/admin' : $role;
    Route::prefix($prefix)->name("workspace.$role.")->group(function () use ($role, $pages): void {
        foreach ($pages as $page) {
            $screen = "$role/$page";
            $path = match ($screen) {
                'admin/qa' => 'qa-review',
                'student/downloads' => 'offline-downloads',
                default => $page,
            };
            $component = match ($screen) {
                'admin/calendar' => 'Demo/Admin/Calendar',
                'admin/classroom' => 'Demo/Admin/Classroom',
                'admin/communication' => 'Demo/Admin/Communication',
                default => collect(explode('/', $screen))->map(fn (string $segment) => Str::studly($segment))->implode('/'),
            };
            Route::inertia($path, $screen === 'guardian/progress' ? 'Guardian/ApprovedProgress' : $component, [
                'screenKey' => $screen,
                'branding' => null,
                'portalIdentity' => null,
                'signedIn' => false,
                'academicLinks' => [],
            ])->name(str_replace('/', '.', $page));
        }
    });
}
