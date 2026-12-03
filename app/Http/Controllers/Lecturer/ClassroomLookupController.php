<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Models\Offering;
use App\Models\User;
use App\Policies\LearningPolicy;
use App\Services\Insights\InsightScope;
use App\Services\Insights\ReportAudience;
use App\Services\Learning\ClassroomRecordings;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ClassroomLookupController extends Controller
{
    public function offerings(Request $request, ReferenceOptions $options, InsightScope $scope): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $ids = $scope->offerings($request->user(), ReportAudience::Lecturer)->pluck('o.id')->all();

        return $this->json(['options' => $options->offerings(trim((string) $request->input('q', '')), $ids)]);
    }

    public function recordings(
        Request $request,
        Offering $offering,
        ClassroomRecordings $recordings,
    ): JsonResponse {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $this->authoriseAllocation($request->user(), $offering);

        return $this->json([
            'options' => $recordings->options($request->user(), $offering, trim((string) $request->input('q', ''))),
        ]);
    }

    private function authoriseAllocation(User $user, Offering $offering): void
    {
        abort_unless(app(LearningPolicy::class)->allocated($user->id, $offering), 403);
    }

    /** @param  array<string, mixed>  $payload */
    private function json(array $payload): JsonResponse
    {
        return response()->json($payload)->header('Cache-Control', 'private, no-store');
    }
}
