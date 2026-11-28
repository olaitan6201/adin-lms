<?php

namespace App\Http\Controllers;

use App\Services\Authority\ScopedAuthority;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StaffDepartmentOptionsController extends Controller
{
    public function __invoke(
        Request $request,
        ScopedAuthority $authority,
        ReferenceOptions $options,
    ): JsonResponse {
        abort_unless($authority->institutionAllows($request->user(), 'staff.manage'), 403);
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $options->departmentChoices($query)])
            ->header('Cache-Control', 'private, no-store');
    }
}
