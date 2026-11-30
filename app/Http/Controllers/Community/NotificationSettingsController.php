<?php

namespace App\Http\Controllers\Community;

use App\Enums\PermissionCode;
use App\Services\Authority\ScopedAuthority;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

final class NotificationSettingsController
{
    public function __invoke(Request $request, ScopedAuthority $authority): Response
    {
        $user = $request->user();
        $desk = Route::has('admin.settings.notifications.index') && $authority->canAccessAdminWorkspace($user);

        return Inertia::render('Community/NotificationSettings', [
            'email' => $user->email,
            'profileUrl' => route('profile.edit', [], false),
            'deskUrl' => $desk ? route('admin.settings.notifications.index', [], false) : null,
            'sessionsUrl' => $authority->institutionAllows($user, PermissionCode::OperationsManage)
                ? route('security.sessions', [], false) : null,
        ]);
    }
}
