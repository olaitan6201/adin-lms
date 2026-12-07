<?php

use App\Http\Controllers\Assessment\AssessmentSetupController;
use App\Http\Controllers\Lecturer\AllocationRequestController;
use App\Http\Controllers\Lecturer\AttendanceController;
use App\Http\Controllers\Lecturer\AttendanceLookupController;
use App\Http\Controllers\Lecturer\AttendanceRegisterController;
use App\Http\Controllers\Lecturer\AttendanceReportController;
use App\Http\Controllers\Lecturer\ClassroomAttendanceController;
use App\Http\Controllers\Lecturer\ClassroomController;
use App\Http\Controllers\Lecturer\ClassroomLookupController;
use App\Http\Controllers\Lecturer\CourseAssignmentsController;
use App\Http\Controllers\Lecturer\CourseContentController;
use App\Http\Controllers\Lecturer\CourseRosterController;
use App\Http\Controllers\Lecturer\CoursesController;
use App\Http\Controllers\Lecturer\CourseWorkspaceController;
use App\Http\Controllers\Lecturer\GradebookController;
use App\Http\Controllers\Lecturer\GradebookLookupController;
use App\Http\Controllers\Lecturer\OverviewController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'lecturer'])->prefix('lecturer')->name('lecturer.')->group(function (): void {
    Route::get('overview', OverviewController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('overview');
    Route::get('courses', CoursesController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('courses');
    Route::get('courses/{offering}', CourseWorkspaceController::class)
        ->whereUuid('offering')
        ->middleware('cache.headers:private;no_store')
        ->name('courses.show');
    Route::get('courses/{offering}/roster', CourseRosterController::class)
        ->whereUuid('offering')
        ->middleware('cache.headers:private;no_store')
        ->name('courses.roster');
    // The assignment desk opens from a course, never from a bare landing.
    Route::redirect('assignments', '/lecturer/courses')
        ->middleware('cache.headers:private;no_store')
        ->name('assignments.pick');

    Route::prefix('courses/{offering}/assignments')
        ->name('courses.assignments.')
        ->controller(CourseAssignmentsController::class)
        ->group(function (): void {
            Route::get('/', 'index')
                ->whereUuid('offering')
                ->middleware('cache.headers:private;no_store')
                ->name('index');
            Route::get('items', 'items')
                ->whereUuid('offering')
                ->middleware('throttle:60,1')
                ->name('items');
            Route::post('items', 'storeItem')
                ->whereUuid('offering')
                ->middleware('throttle:30,1')
                ->name('items.store');
            Route::get('options', 'options')
                ->whereUuid('offering')
                ->middleware('throttle:60,1')
                ->name('options');
            Route::post('/', 'store')
                ->whereUuid('offering')
                ->middleware('throttle:30,1')
                ->name('store');
            Route::match(['put', 'patch'], '{assignment}', 'update')
                ->whereUuid(['offering', 'assignment'])
                ->middleware('throttle:30,1')
                ->name('update');
            Route::post('marks/{version}', 'mark')
                ->whereUuid(['offering', 'version'])
                ->middleware('throttle:30,1')
                ->name('mark');
        });

    Route::prefix('courses/{offering}')->name('courses.')->controller(CourseContentController::class)->group(function (): void {
        Route::get('lessons/{lesson}', 'lesson')
            ->whereUuid(['offering', 'lesson'])
            ->middleware('throttle:60,1')
            ->name('lessons.show');
        Route::post('lessons/{lesson?}', 'saveLesson')
            ->whereUuid(['offering', 'lesson'])
            ->middleware('throttle:30,1')
            ->name('lessons.save');
        Route::post('{lesson}/materials/{material?}', 'storeMaterial')
            ->whereUuid(['offering', 'lesson', 'material'])
            ->middleware('throttle:30,1')
            ->name('materials.store');
        Route::post('{lesson}/materials/{material}/versions/{version}/restore', 'restoreMaterial')
            ->whereUuid(['offering', 'lesson', 'material', 'version'])
            ->middleware('throttle:30,1')
            ->name('materials.restore');
        Route::patch('materials/{material}/access', 'updateAccess')
            ->whereUuid(['offering', 'material'])
            ->middleware('throttle:30,1')
            ->name('materials.access');
        Route::get('resources/{material}', 'resource')
            ->whereUuid(['offering', 'material'])
            ->middleware('throttle:60,1')
            ->name('resources.show');
    });
    Route::get('classroom/{offering}', [ClassroomController::class, 'index'])
        ->whereUuid('offering')
        ->middleware('cache.headers:private;no_store')
        ->name('classroom');

    Route::prefix('classroom')->name('classroom.')->group(function (): void {
        Route::get('offerings', [ClassroomLookupController::class, 'offerings'])
            ->middleware('throttle:60,1')
            ->name('offerings');
        Route::get('offerings/{offering}/recordings', [ClassroomLookupController::class, 'recordings'])
            ->whereUuid('offering')
            ->middleware('throttle:60,1')
            ->name('recordings');
        Route::get('sessions/{session}/register-data', [ClassroomAttendanceController::class, 'data'])
            ->whereUuid('session')
            ->middleware('throttle:60,1')
            ->name('register.data');
        Route::post('sessions/{session}/register', [ClassroomAttendanceController::class, 'store'])
            ->whereUuid('session')
            ->middleware('throttle:30,1')
            ->name('register.store');
        Route::post('sessions/{session}/register/code', [ClassroomAttendanceController::class, 'code'])
            ->whereUuid('session')
            ->middleware('throttle:30,1')
            ->name('register.code');
        Route::post('{offering}/{session?}', [ClassroomController::class, 'store'])
            ->whereUuid(['offering', 'session'])
            ->middleware('throttle:30,1')
            ->name('store');
    });

    Route::prefix('attendance')->name('attendance.')->group(function (): void {
        // Attendance opens from a course, never from a bare landing.
        Route::redirect('/', '/lecturer/courses')
            ->middleware('cache.headers:private;no_store')
            ->name('index');
        Route::get('offerings', AttendanceLookupController::class)
            ->middleware('throttle:60,1')
            ->name('offerings');
        Route::get('{offering}', [AttendanceController::class, 'show'])
            ->whereUuid('offering')
            ->middleware('cache.headers:private;no_store')
            ->name('show');
        Route::get('{offering}/report', AttendanceReportController::class)
            ->whereUuid('offering')
            ->middleware('throttle:10,1')
            ->name('report');
        Route::prefix('sessions/{session}')->name('register.')->controller(AttendanceRegisterController::class)->group(function (): void {
            Route::get('data', 'data')
                ->whereUuid('session')
                ->middleware('throttle:60,1')
                ->name('data');
            Route::post('/', 'store')
                ->whereUuid('session')
                ->middleware('throttle:30,1')
                ->name('store');
            Route::post('code', 'code')
                ->whereUuid('session')
                ->middleware('throttle:30,1')
                ->name('code');
        });
    });

    Route::prefix('gradebook')->name('gradebook.')->group(function (): void {
        // The gradebook opens from a course, never from a bare landing.
        Route::redirect('/', '/lecturer/courses')
            ->middleware('cache.headers:private;no_store')
            ->name('index');
        Route::get('offerings', [GradebookLookupController::class, 'offerings'])
            ->middleware('throttle:60,1')
            ->name('offerings');
        Route::get('{offering}', [GradebookController::class, 'show'])
            ->whereUuid('offering')
            ->middleware('cache.headers:private;no_store')
            ->name('show');
        // The component percentages are set once, here, before the gradebook exists.
        Route::post('{offering}/setup', [AssessmentSetupController::class, 'book'])
            ->whereUuid('offering')
            ->middleware('throttle:10,1')
            ->name('setup');
        Route::post('{offering}/items/{item}/score', [GradebookController::class, 'score'])
            ->whereUuid(['offering', 'item'])
            ->middleware('throttle:60,1')
            ->name('score');
        Route::post('{offering}/save', [GradebookController::class, 'save'])
            ->whereUuid('offering')
            ->middleware('throttle:10,1')
            ->name('save');
        Route::post('{offering}/publish', [GradebookController::class, 'publish'])
            ->whereUuid('offering')
            ->middleware('throttle:10,1')
            ->name('publish');
        Route::post('{offering}/import', [GradebookController::class, 'import'])
            ->whereUuid('offering')
            ->middleware('throttle:10,1')
            ->name('import');
    });

    Route::prefix('allocations')->name('allocations.')->group(function (): void {
        Route::get('offerings', [AllocationRequestController::class, 'options'])
            ->middleware('throttle:60,1')
            ->name('offerings');
        Route::post('requests', [AllocationRequestController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('store');
    });
});
