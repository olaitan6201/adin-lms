<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lecturer\RequestAllocationRequest;
use App\Services\Insights\InsightScope;
use App\Services\Insights\ReportAudience;
use App\Services\Lecturer\AllocationRequestWriter;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A lecturer asking the academic office for an additional teaching allocation. The scope lookup
 * offers offerings the lecturer does not already teach, keyed by the record uuid the write stores,
 * and the request itself is validated again on submit by {@see RequestAllocationRequest()}.
 */
final class AllocationRequestController extends Controller
{
    public function __construct(private readonly AllocationRequestWriter $writer) {}

    public function options(Request $request, ReferenceOptions $options, InsightScope $scope): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        if (mb_strlen($query) < 2) {
            return $this->json([]);
        }

        $allocated = $scope->offerings($request->user(), ReportAudience::Lecturer)->pluck('o.id')->all();
        $choices = array_filter(
            $options->offerings($query),
            fn (array $choice): bool => ! in_array($choice['record'], $allocated, true),
        );

        return $this->json(array_map(
            fn (array $choice): array => [
                'value' => $choice['record'],
                'label' => $choice['label'],
                'description' => $choice['description'],
            ],
            array_values($choices),
        ));
    }

    public function store(RequestAllocationRequest $request): RedirectResponse
    {
        $this->writer->file($request->user(), $request->offeringId(), $request->note());

        return to_route('lecturer.courses')->with('status', 'Your allocation request was sent to the academic office.');
    }

    /** @param  list<array<string, mixed>>  $choices */
    private function json(array $choices): JsonResponse
    {
        return response()
            ->json(['options' => $choices])
            ->header('Cache-Control', 'private, no-store');
    }
}
