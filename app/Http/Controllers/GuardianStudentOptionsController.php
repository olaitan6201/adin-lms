<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Services\Authority\ScopedAuthority;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GuardianStudentOptionsController extends Controller
{
    public function __invoke(
        Request $request,
        ScopedAuthority $authority,
        ReferenceOptions $options,
    ): JsonResponse {
        abort_unless($authority->institutionAllows($request->user(), PermissionCode::GrantsManage), 403);
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $options->students($query)])
            ->header('Cache-Control', 'private, no-store');
    }
}
