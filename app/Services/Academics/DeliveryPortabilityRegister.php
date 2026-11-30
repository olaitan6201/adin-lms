<?php

namespace App\Services\Academics;

use App\Enums\DeliveryPortabilityFormat;
use App\Enums\PermissionCode;
use App\Models\Offering;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;

/**
 * The delivery desk capability register: each format is reported at the support level this build
 * actually implements, and an export link only appears when the operator holds the exchange
 * permission and an offering is selected.
 */
final class DeliveryPortabilityRegister
{
    public function __construct(private ScopedAuthority $authority) {}

    /** @return list<array{format: string, label: string, support: string, state: string, verification: string, operation: string|null, href: string|null}> */
    public function rows(?Offering $offering, User $actor): array
    {
        $exports = $offering !== null && $this->authority->institutionAllows($actor, PermissionCode::PortabilityManage);

        return array_map(
            fn (DeliveryPortabilityFormat $format): array => [
                'format' => $format->value,
                'label' => $format->label(),
                'support' => $format->support()->value,
                'state' => $format->support()->label(),
                'verification' => $format->verification(),
                'operation' => $format->operation(),
                'href' => $exports && $format->operation() === 'export' ? $this->export($offering, $format) : null,
            ],
            DeliveryPortabilityFormat::cases(),
        );
    }

    private function export(Offering $offering, DeliveryPortabilityFormat $format): string
    {
        return route('operations.export', ['offering' => $offering->id, 'format' => $format->value], absolute: false);
    }
}
