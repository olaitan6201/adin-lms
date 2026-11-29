<?php

namespace App\Services\Admin;

use App\Models\Offering;

/**
 * Admin course delivery desk payload: the offering register, the pipeline counts
 * and the roster for the offering the operator picked from the server lookup.
 */
final class DeliveryDeskPage
{
    public function __construct(
        private DeliveryOfferingRows $rows,
        private DeliveryRoster $roster,
    ) {}

    /** @return array<string, mixed> */
    public function read(?Offering $selected = null): array
    {
        return [
            'pipeline' => $this->rows->pipeline(),
            'offerings' => $this->rows->rows(),
            'total' => Offering::count(),
            'roster' => $selected === null ? null : $this->roster->read($selected),
            'routes' => [
                'page' => route('admin.delivery', absolute: false),
                'offerings' => route('admin.delivery.offerings', absolute: false),
            ],
        ];
    }
}
