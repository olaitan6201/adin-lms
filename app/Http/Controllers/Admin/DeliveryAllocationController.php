<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\UpdateOfferingAllocationRequest;
use App\Models\Offering;
use App\Services\Academics\OfferingAllocation;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Instructor allocation for one offering, edited from the delivery desk drawer: the lecturer lookup
 * the pickers search and the write that names the team. Authority and validation live in the form
 * request and the record rules in OfferingAllocation, which also audits the change it made.
 */
final class DeliveryAllocationController
{
    public function __construct(private readonly OfferingAllocation $allocation) {}

    /** Lecturer lookup for the allocation pickers: the uuid is stored, the name is what the operator reads. */
    public function options(Request $request, ReferenceOptions $options): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $options->lecturerChoices($query)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(UpdateOfferingAllocationRequest $request, Offering $offering): RedirectResponse
    {
        $this->allocation->assign($offering, $request->leadId(), $request->assistantIds(), $request->user());

        return to_route('admin.delivery')->with('delivery_receipt', $this->receipt($offering));
    }

    private function receipt(Offering $offering): string
    {
        $lead = $offering->lead_lecturer_id !== null;
        $assistants = max($offering->allocations()->count() - ($lead ? 1 : 0), 0);

        return sprintf(
            '%s teaching team is saved: %s as lead, %d teaching assistant%s.',
            $offering->external_offering_id ?? 'This offering',
            $lead ? ($offering->leadLecturer?->user?->full_name ?? 'the chosen lecturer') : 'nobody',
            $assistants,
            $assistants === 1 ? '' : 's',
        );
    }
}
