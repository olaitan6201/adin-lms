<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Services\Insights\InsightScope;
use App\Services\Insights\ReportAudience;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The offerings a lecturer may open an attendance desk for, narrowed to the allocations they
 * hold so the self-open search cannot name another lecturer's course.
 */
final class AttendanceLookupController extends Controller
{
    public function __invoke(Request $request, ReferenceOptions $options, InsightScope $scope): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $ids = $scope->offerings($request->user(), ReportAudience::Lecturer)->pluck('o.id')->all();

        return response()
            ->json(['options' => $options->offerings(trim((string) $request->input('q', '')), $ids)])
            ->header('Cache-Control', 'private, no-store');
    }
}
