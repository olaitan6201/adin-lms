<?php

namespace App\Http\Controllers\Admin;

use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ClassroomOfferingOptions
{
    public function __invoke(Request $request, ReferenceOptions $options): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $options->offerings($query)])
            ->header('Cache-Control', 'private, no-store');
    }
}
