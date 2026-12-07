<?php

namespace App\Services\Assessment;

use App\Models\Gradebook;
use App\Models\Offering;
use App\Models\User;
use App\Policies\AssessmentItemPolicy;

final class GradebookPolicyAccess
{
    public function __construct(private AssessmentItemPolicy $access) {}

    /**
     * The gradebook policy is written once, by the lecturer who teaches the course, before the course has
     * a gradebook. An activated gradebook keeps its policy, so nobody — the examination officer included —
     * opens the door a second time.
     */
    public function allows(?User $user, Offering $offering, ?Gradebook $book): bool
    {
        return $user !== null && $book === null && $this->access->teaches($user, $offering);
    }

    public function assertAllows(?User $user, Offering $offering, ?Gradebook $book): void
    {
        abort_unless($this->allows($user, $offering, $book), 403);
    }
}
