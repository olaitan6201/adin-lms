<?php

namespace App\Services\Admin;

use App\Models\Offering;
use Illuminate\Http\Request;

/**
 * Admin course delivery desk payload: the filtered offering register, the pipeline counts and the
 * roster for the offering the operator picked from the server lookup. The receipt is the outcome of
 * the last intake write, the transfer endpoints are the register download and the roster feed the desk
 * accepts, and the intake choices travel with the page so the hand-intake panel never depends on a
 * second request to answer.
 *
 * The register rows, the cards and the page links come from {@see OfferingRegisterView()}, which the
 * read-only course catalogue shares so both desks narrow the same rows the same way. What is added here
 * is the write half of the desk: the picked roster, the allocation queue and the intake endpoints.
 */
final class DeliveryDeskPage
{
    public function __construct(
        private OfferingRegisterView $register,
        private DeliveryRoster $roster,
        private AllocationRequestQueue $allocationRequests,
    ) {}

    /**
     * @param  array<string, string>  $filters  the register facets the request applied, blanks dropped
     * @return array<string, mixed>
     */
    public function read(
        Request $request,
        ?Offering $selected = null,
        int $page = 1,
        array $filters = [],
    ): array {
        return $this->register->read($request, 'admin.delivery', $page, $filters) + [
            'roster' => $selected === null ? null : $this->roster->read($selected),
            'allocationRequests' => $this->allocationRequests->latest(),
            'receipt' => session('delivery_receipt'),
            'transfer' => [
                'export' => route('admin.delivery.export', $this->register->facets($filters), absolute: false),
                'template' => route('admin.delivery.roster.template', absolute: false),
            ],
            'choices' => $this->register->choices(),
            'routes' => [
                'page' => route('admin.delivery', absolute: false),
                'offerings' => route('admin.delivery.offerings', absolute: false),
                'courses' => route('admin.delivery.intake.courses', absolute: false),
                'lecturers' => route('admin.delivery.lecturers', absolute: false),
                'intake' => route('admin.delivery.intake', absolute: false),
                'roster' => route('admin.delivery.roster', absolute: false),
            ],
        ];
    }
}
