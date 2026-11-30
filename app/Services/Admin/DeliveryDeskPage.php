<?php

namespace App\Services\Admin;

use App\Models\Offering;
use App\Models\User;
use App\Services\Academics\DeliveryPortabilityRegister;

/**
 * Admin course delivery desk payload: the offering register, the pipeline counts and the roster
 * for the offering the operator picked from the server lookup. The receipt is the outcome of the
 * last intake write, and the portability rows state which record formats this build can actually
 * move, so the desk never offers a transfer it cannot perform.
 */
final class DeliveryDeskPage
{
    public function __construct(
        private DeliveryOfferingRows $rows,
        private DeliveryRoster $roster,
        private DeliveryPortabilityRegister $portability,
    ) {}

    /** @return array<string, mixed> */
    public function read(User $actor, ?Offering $selected = null): array
    {
        return [
            'pipeline' => $this->rows->pipeline(),
            'offerings' => $this->rows->rows(),
            'total' => Offering::count(),
            'roster' => $selected === null ? null : $this->roster->read($selected),
            'receipt' => session('delivery_receipt'),
            'portability' => $this->portability->rows($selected, $actor),
            'routes' => [
                'page' => route('admin.delivery', absolute: false),
                'offerings' => route('admin.delivery.offerings', absolute: false),
                'options' => route('admin.delivery.intake.options', absolute: false),
                'courses' => route('admin.delivery.intake.courses', absolute: false),
                'intake' => route('admin.delivery.intake', absolute: false),
                'roster' => route('admin.delivery.roster', absolute: false),
            ],
        ];
    }
}
