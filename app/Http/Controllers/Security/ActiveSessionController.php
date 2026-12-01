<?php

namespace App\Http\Controllers\Security;

use App\Enums\AuthenticationOutcome;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\AuthSession;
use App\Services\Authority\ScopedAuthority;
use App\Services\Security\AuthEvents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ActiveSessionController extends Controller
{
    public function destroy(Request $request, string $session, ScopedAuthority $authority): RedirectResponse
    {
        abort_unless($authority->institutionAllows($request->user(), 'operations.manage'), 403);
        DB::transaction(function () use ($session, $request): void {
            $row = AuthSession::whereNull('revoked_at')->where('expires_at', '>', now())->lockForUpdate()->findOrFail($session);
            $row->forceFill(['revoked_at' => now()])->save();
            AuthEvents::record($row->user, AuthenticationOutcome::SessionRevoked);
            AuditLog::forceCreate(['actor_id' => $request->user()->id, 'subject_key' => AuditLog::subject($row),
                'action' => AuthenticationOutcome::SessionRevoked->value, 'occurred_at' => now()]);
        });

        // Revoke starts from the profile register or a people-desk drawer, so return to where
        // the request came from instead of always routing to the profile.
        return back(fallback: route('profile.edit'));
    }
}
