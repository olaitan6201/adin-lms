<?php

namespace App\Services\Quality;

use App\Enums\QualityFindingState;
use App\Models\QualityFinding;
use App\Models\User;
use RuntimeException;

/**
 * Moves one compliance finding to the next recorded state and writes the decision to the audit
 * log with the actor and the reason the reviewer gave. A finding already closed is never moved,
 * and the policy has already refused a closure the reviewer who raised it did not make.
 */
final class RecordFindingDecision
{
    public function __construct(private readonly QualityAuditTrail $audit) {}

    public function execute(User $actor, QualityFinding $finding, string $reason): QualityFinding
    {
        $from = $finding->state;
        $to = $this->target($from);
        $closing = $to === QualityFindingState::Resolved;

        $finding->forceFill([
            'state' => $to,
            'resolved_at' => $closing ? now() : $finding->resolved_at,
            'resolved_by' => $closing ? $actor->id : $finding->resolved_by,
        ])->save();

        $this->audit->decision($actor, $finding, $from, $reason);

        return $finding;
    }

    private function target(QualityFindingState $from): QualityFindingState
    {
        $to = $from->next();

        if ($to === null) {
            throw new RuntimeException('This compliance finding is already closed.');
        }

        return $to;
    }
}
