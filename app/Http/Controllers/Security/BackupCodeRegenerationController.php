<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Services\Security\BackupCodeHandoff;
use App\Services\Security\BackupCodes;
use App\Services\Security\TotpEnrollment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BackupCodeRegenerationController extends Controller
{
    public function __invoke(
        Request $request,
        TotpEnrollment $enrollment,
        BackupCodes $backups,
        BackupCodeHandoff $handoff,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless(
            $enrollment->isActive($user) && $request->session()->get('security.mfa_user') === $user->id,
            403,
        );
        $codes = $backups->replaceActive($user);
        $handoff->putRegenerated($request, $user, $codes);

        return to_route('profile.edit');
    }
}
