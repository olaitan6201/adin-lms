<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReferenceKind;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AccountGrantReferenceController extends Controller
{
    public function __invoke(
        Request $request,
        string $kind,
        ReferenceOptions $options,
    ): JsonResponse {
        return $this->search($request, $kind, $options);
    }

    public function forAccount(
        Request $request,
        User $account,
        string $kind,
        ReferenceOptions $options,
    ): JsonResponse {
        return $this->search($request, $kind, $options);
    }

    private function search(
        Request $request,
        string $kind,
        ReferenceOptions $options,
    ): JsonResponse {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));
        $results = mb_strlen($query) < 2 ? [] : match (ReferenceKind::from($kind)) {
            ReferenceKind::Faculty => $options->faculties($query),
            ReferenceKind::Department => $options->departments($query),
            ReferenceKind::Offering => $options->offerings($query),
        };

        return response()
            ->json(['options' => $results])
            ->header('Cache-Control', 'private, no-store');
    }
}
