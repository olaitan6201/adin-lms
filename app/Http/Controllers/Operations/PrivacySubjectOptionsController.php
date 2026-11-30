<?php

namespace App\Http\Controllers\Operations;

use App\Enums\PermissionCode;
use App\Http\Controllers\Controller;
use App\Services\Authority\ScopedAuthority;
use App\Services\Operations\PrivacyReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PrivacySubjectOptionsController extends Controller
{
    public function __invoke(
        Request $request,
        ScopedAuthority $authority,
        PrivacyReferenceOptions $options,
    ): JsonResponse {
        abort_unless($authority->institutionAllows($request->user(), PermissionCode::PrivacyManage), 403);
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $options->subjects($request->user(), $query)])
            ->header('Cache-Control', 'private, no-store');
    }
}
