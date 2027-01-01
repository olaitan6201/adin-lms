<?php

use App\Http\Middleware\ClearHistoryAtSessionBoundary;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureAdminAccess;
use App\Http\Middleware\EnsureLecturerAccess;
use App\Http\Middleware\EnsurePortalEligibility;
use App\Http\Middleware\EnsureSebSession;
use App\Http\Middleware\EnsureSessionSecurity;
use App\Http\Middleware\EnsureStudentAccess;
use App\Http\Responses\PortalAccessError;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [
            __DIR__.'/../routes/web.php',
            __DIR__.'/../routes/web/admin.php',
            __DIR__.'/../routes/web/admin-calendar.php',
            __DIR__.'/../routes/web/admin-delivery.php',
            __DIR__.'/../routes/web/admin-settings.php',
            __DIR__.'/../routes/web/administration.php',
            __DIR__.'/../routes/web/assessments.php',
            __DIR__.'/../routes/web/bookings.php',
            __DIR__.'/../routes/web/community.php',
            __DIR__.'/../routes/web/guardian.php',
            __DIR__.'/../routes/web/identity.php',
            __DIR__.'/../routes/web/insights.php',
            __DIR__.'/../routes/web/integrations.php',
            __DIR__.'/../routes/web/learning.php',
            __DIR__.'/../routes/web/lecturer.php',
            __DIR__.'/../routes/web/lecturer-cbt.php',
            __DIR__.'/../routes/web/operations.php',
            __DIR__.'/../routes/web/originality.php',
            __DIR__.'/../routes/web/peer-review.php',
            __DIR__.'/../routes/web/people.php',
            __DIR__.'/../routes/web/student.php',
        ],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => EnsureAdminAccess::class,
            'lecturer' => EnsureLecturerAccess::class,
            'seb' => EnsureSebSession::class,
            'student' => EnsureStudentAccess::class,
        ]);
        $middleware->web(append: [
            ClearHistoryAtSessionBoundary::class,
            EnsureActiveAccount::class,
            EnsurePortalEligibility::class,
            EnsureSessionSecurity::class,
            Inertia\Middleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->respond(new PortalAccessError);
    })->create();
