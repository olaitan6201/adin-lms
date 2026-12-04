<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Services\Insights\InsightScope;
use App\Services\Insights\ReportAudience;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GradebookLookupController extends Controller
{
    public function offerings(Request $request, ReferenceOptions $options, InsightScope $scope): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $ids = $scope->offerings($request->user(), ReportAudience::Lecturer)->pluck('o.id')->all();
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => $options->offerings($query, $ids)])
            ->header('Cache-Control', 'private, no-store');
    }
}
