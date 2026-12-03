<?php

namespace App\Policies;

use App\Enums\AccountStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Models\User;

final class ClassQuestionPolicy
{
    public function __construct(private LearningPolicy $learning) {}

    /** Authorize the audience and return whether this actor may answer questions. */
    public function audience(User $actor, Offering $offering, ClassSession $session): bool
    {
        abort_unless($session->offering_id === $offering->id, 404);
        abort_unless($actor->status === AccountStatus::Active, 403);
        if ($actor->can('manage-delivery-links')) {
            return true;
        }

        return $this->learning->audience($actor, $offering);
    }

    public function write(User $actor, Offering $offering, ClassSession $session, bool $answer = false): bool
    {
        $staff = $this->audience($actor, $offering, $session);

        return $session->status !== ClassStatus::Cancelled && (! $answer || $staff);
    }
}
