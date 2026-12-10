<?php

namespace App\Http\Requests\Admin;

/**
 * The narrowing the course catalogue is read with. The facets, their institutional revalidation and the
 * page reader are inherited from {@see DeliveryRegisterRequest()} rather than restated here, so the
 * catalogue can never accept a reference the delivery register would refuse. Only the gate differs: the
 * catalogue is an institutional-record read, not a delivery write.
 */
final class OfferingCatalogueRequest extends DeliveryRegisterRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-academic-core') === true;
    }
}
