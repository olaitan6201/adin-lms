<?php

namespace App\Policies;

use App\Enums\EnrolmentStatus;
use App\Enums\QuestionBankAccess;
use App\Models\AssessmentItem;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\QuestionBank;
use App\Models\RoleGrant;
use App\Models\TeachingAllocation;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;
use Illuminate\Database\Eloquent\Builder;

class AssessmentItemPolicy
{
    public function __construct(private ScopedAuthority $authority) {}

    public function examOfficer(User $user): bool
    {
        return $this->authority->institutionAllows($user, 'examinations.manage');
    }

    /**
     * Whether this reader may see the questions inside a bank. Teaching the course is not enough on its own:
     * a bank its author marked officers-only keeps its question text and accepted answers away from a lecturer
     * who has no examination permission, on every surface that reads it, not just the CBT desk.
     */
    public function readsBank(User $user, QuestionBank $bank): bool
    {
        return $bank->access !== QuestionBankAccess::Restricted || $this->examOfficer($user);
    }

    public function mark(User $user, AssessmentItem $item): bool
    {
        return $this->teaches($user, $item->gradebook->offering);
    }

    /**
     * The authority a desk write acts under: the institution-scoped examination permission, which reaches
     * any item, or the teaching ownership of the offering the item belongs to. The examination permission
     * is matched on the institution scope only, so a faculty or department scoped grant qualifies for
     * neither and is answered at the route gate before this method runs.
     */
    public function administers(User $user, AssessmentItem $item): bool
    {
        return $this->examOfficer($user) || $this->mark($user, $item);
    }

    public function teaches(User $user, Offering $offering): bool
    {
        return TeachingAllocation::where('offering_id', $offering->id)->whereHas(
            'lecturer',
            fn (Builder $q) => $q->where('user_id', $user->id),
        )->exists()
            && RoleGrant::where('user_id', $user->id)
                ->whereHas('role', fn (Builder $q) => $q
                    ->where('code', 'lecturer'))
                ->whereHas(
                    'accessScope',
                    fn (Builder $q) => $q->where('scope_key', 'offering:'.$offering->id),
                )->exists();
    }

    public function learner(User $user, string $offering): Builder
    {
        return Enrolment::where('offering_id', $offering)->where('status', EnrolmentStatus::Registered)->whereHas(
            'student',
            fn (Builder $q) => $q->where('user_id', $user->id),
        );
    }
}
