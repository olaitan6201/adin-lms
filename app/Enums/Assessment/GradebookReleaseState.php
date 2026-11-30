<?php

namespace App\Enums\Assessment;

/**
 * Closed release states of a gradebook sheet, derived from the same latest-result and
 * Grade::published() conditions the desk rows use. The desk never sends a publish the state
 * forbids; the publish service re-checks the same classification under the row locks.
 */
enum GradebookReleaseState: string
{
    case NoLearners = 'no_learners';
    case AwaitingApproval = 'awaiting_approval';
    case Ready = 'ready';
    case Released = 'released';

    public function allowsPublish(): bool
    {
        return $this === self::Ready;
    }
}
