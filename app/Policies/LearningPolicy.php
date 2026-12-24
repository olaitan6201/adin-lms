<?php

namespace App\Policies;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingStatus;
use App\Models\Enrolment;
use App\Models\LearningMaterial;
use App\Models\Module;
use App\Models\Offering;
use App\Models\TeachingAllocation;
use App\Models\User;
use App\Services\Learning\TimedRelease;

final class LearningPolicy
{
    public function enrolment(string $user, Offering $offering): ?Enrolment
    {
        return Enrolment::where('offering_id', $offering->id)
            ->where('status', EnrolmentStatus::Registered)
            ->whereHas('student', fn ($q) => $q->where('user_id', $user))
            ->first();
    }

    public function allocated(string $user, Offering $offering): bool
    {
        return TeachingAllocation::where('offering_id', $offering->id)
            ->whereHas('lecturer', fn ($q) => $q->where('user_id', $user))
            ->exists();
    }

    public function audience(User $user, Offering $offering): bool
    {
        $staff = $this->allocated($user->id, $offering);
        abort_unless(
            $staff || ($this->published($offering) && $this->enrolment($user->id, $offering)),
            404,
        );

        return $staff;
    }

    public function published(Offering $offering): bool
    {
        return $offering->status === OfferingStatus::Published;
    }

    /**
     * The release rule, asked of a record the caller already holds. The same rule is applied inside the
     * reads that list material, so a screen cannot show a door this test would later refuse.
     */
    public function released(Module|LearningMaterial $item): bool
    {
        return TimedRelease::holds($item);
    }
}
