<?php

namespace App\Http\Controllers\Operations;

use App\Enums\PermissionCode;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;
use App\Services\Operations\PrivacyCases;
use App\Services\Operations\PrivacyReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PrivacyApprovalOptionsController extends Controller
{
    public function __invoke(
        Request $request,
        User $subject,
        ScopedAuthority $authority,
        PrivacyCases $cases,
        PrivacyReferenceOptions $options,
    ): JsonResponse {
        abort_unless($authority->institutionAllows($request->user(), PermissionCode::PrivacyManage), 403);
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));
        $receipts = mb_strlen($query) < 2 ? collect() : $cases->executableApprovals($request->user(), $subject);

        return response()
            ->json(['options' => $options->approvals($receipts, $query)])
            ->header('Cache-Control', 'private, no-store');
    }
}
