<?php

namespace App\Services\Academics;

use App\Enums\OfferingAuditAction;
use App\Http\Requests\Admin\CopyOfferingStructureRequest;
use App\Models\AuditLog;
use App\Models\Offering;
use Illuminate\Support\Facades\DB;

/**
 * Carries a previous term's teaching structure into an empty offering through the delivery
 * lifecycle, which copies modules, resources and activities but never grades, submissions
 * or registrations. The destination is the route-bound offering the request was authorised
 * against; the source is the offering the copy lookup offered the operator.
 */
final class DeliveryStructureCopy
{
    public function __construct(private OfferingLifecycle $lifecycle) {}

    public function copy(CopyOfferingStructureRequest $request, Offering $offering, Offering $source): Offering
    {
        DB::transaction(function () use ($request, $offering, $source): void {
            $this->lifecycle->change($offering, 'copy', $request->payload(), $request->user());
            AuditLog::forceCreate([
                'actor_id' => $request->user()->id,
                'subject_key' => $offering->getTable().':'.$offering->id,
                'action' => OfferingAuditAction::StructureCopied->value,
                'occurred_at' => now(),
                'details' => [
                    'source_offering_id' => $source->id,
                    'source_reference' => $source->external_offering_id,
                    'copied_from' => $offering->fresh()?->copied_from,
                ],
            ]);
        }, 3);

        return $offering->refresh();
    }
}
