<?php

namespace App\Services\Community;

use App\Enums\AccountStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\RoleCode;
use App\Enums\ScopeType;
use App\Models\Enrolment;
use App\Models\Forum;
use App\Models\GroupMember;
use App\Models\GuardianAccess;
use App\Models\Module;
use App\Models\RoleGrant;
use App\Models\Student;
use App\Models\User;
use App\Services\Learning\LessonAccess;
use App\Services\Roster\RegistrationInterval;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class CommunityAudience
{
    public function materialLearners(Module $lesson): Builder
    {
        return $this->forMaterialRelease($lesson->offering_id, $lesson->prerequisite_id, null);
    }

    public function forMaterialRelease(string $offering, ?string $prerequisite, ?CarbonImmutable $releaseAt): Builder
    {
        return $this->learners($offering, registeredBy: $releaseAt)
            ->when($prerequisite, fn ($q) => $q->whereIn('id', LessonAccess::completers($offering, $prerequisite, $releaseAt)));
    }

    /** @return Builder<User> */
    public function learners(string $offering, ?string $group = null, ?CarbonImmutable $registeredBy = null): Builder
    {
        $registrations = Enrolment::where('offering_id', $offering)->where('status', EnrolmentStatus::Registered);
        if ($registeredBy !== null) {
            RegistrationInterval::startedBy($registrations, $registeredBy);
        }
        if ($group !== null) {
            $groupMembers = GroupMember::where('group_id', $group)
                ->whereHas('group', fn (Builder $groups) => $groups->where('offering_id', $offering));
            $registrations->whereIn('id', $groupMembers->select('enrolment_id'));
        }

        $students = Student::whereIn('id', $registrations->select('student_id'));

        return User::where('status', AccountStatus::Active)->whereIn('id', $students->select('user_id'));
    }

    /**
     * Guardians holding an active approved-access record for a registered student
     * in the offering. Consent to a notice family is applied by the caller.
     *
     * @return Builder<User>
     */
    public function guardians(string $offering): Builder
    {
        $students = Enrolment::where('offering_id', $offering)
            ->where('status', EnrolmentStatus::Registered)
            ->select('student_id');
        $guardians = GuardianAccess::whereNull('revoked_at')
            ->whereIn('student_id', $students)
            ->select('guardian_id');

        return User::where('status', AccountStatus::Active)->whereIn('id', $guardians);
    }

    /** @return Builder<User> */
    public function teachers(string $offering): Builder
    {
        $grants = RoleGrant::whereHas('role', fn (Builder $roles) => $roles->where('code', RoleCode::Lecturer))
            ->whereHas('accessScope', fn (Builder $scopes) => $scopes->where('scope_key', ScopeType::Offering->key($offering)));

        return User::where('status', AccountStatus::Active)
            ->whereIn('id', $grants->select('user_id'))
            ->whereHas('lecturer.allocations', fn (Builder $allocations) => $allocations->where('offering_id', $offering));
    }

    /** @return Builder<User> */
    public function members(string $offering): Builder
    {
        $learners = $this->learners($offering)->select('id');
        $teachers = $this->teachers($offering)->select('id');

        return User::whereIn('id', $learners->union($teachers));
    }

    /**
     * The forums one account may open, decided in the read that lists them. The rule is the forum
     * policy's and is written here once: a lecturer allocated to the offering reads every forum in it,
     * and a learner registered in the offering reads the course-wide forum or the forum of a team they
     * belong to. The team test is correlated to the forum's own offering rather than to a set of the
     * account's teams, because a forum bound to a team of another course is not this learner's.
     *
     * @param  Builder<Forum>  $forums
     * @return Builder<Forum>
     */
    public function visibleForums(Builder $forums, string $userId): Builder
    {
        return $forums->where(function (Builder $door) use ($userId): void {
            $door->whereExists(fn (QueryBuilder $see) => $this->teaches($see, $userId));

            $door->orWhere(function (Builder $learner) use ($userId): void {
                $learner->whereExists(fn (QueryBuilder $see) => $this->registeredLearner($see, $userId));

                $learner->where(function (Builder $team) use ($userId): void {
                    $team->whereNull('forums.group_id');
                    $team->orWhereExists(fn (QueryBuilder $see) => $this->holdsTeamSeat($see, $userId));
                });
            });
        });
    }

    /**
     * An active account holding a lecturer grant over the forum's offering and allocated to teach it.
     */
    private function teaches(QueryBuilder $see, string $userId): void
    {
        $see->selectRaw('1')
            ->from('role_grants as g')
            ->join('roles as r', 'r.id', '=', 'g.role_id')
            ->join('access_scopes as a', 'a.id', '=', 'g.scope_id')
            ->join('lecturers as l', 'l.user_id', '=', 'g.user_id')
            ->join('teaching_allocations as ta', 'ta.lecturer_id', '=', 'l.id')
            ->join('users as teacher', 'teacher.id', '=', 'g.user_id')
            ->where('g.user_id', $userId)
            ->where('r.code', RoleCode::Lecturer)
            ->where('teacher.status', AccountStatus::Active)
            ->whereColumn('a.offering_id', 'forums.offering_id')
            ->whereColumn('ta.offering_id', 'forums.offering_id');
    }

    /**
     * An active account with a registered enrolment in the forum's offering.
     */
    private function registeredLearner(QueryBuilder $see, string $userId): void
    {
        $see->selectRaw('1')
            ->from('enrolments as reg')
            ->join('students as person', 'person.id', '=', 'reg.student_id')
            ->join('users as learner', 'learner.id', '=', 'person.user_id')
            ->where('person.user_id', $userId)
            ->where('reg.status', EnrolmentStatus::Registered)
            ->where('learner.status', AccountStatus::Active)
            ->whereColumn('reg.offering_id', 'forums.offering_id');
    }

    /**
     * The same account holding a seat in the very team the forum is bound to, with that team and that
     * seat inside the forum's offering.
     */
    private function holdsTeamSeat(QueryBuilder $see, string $userId): void
    {
        $see->selectRaw('1')
            ->from('group_members as seat')
            ->join('study_groups as team', 'team.id', '=', 'seat.group_id')
            ->join('enrolments as reg', 'reg.id', '=', 'seat.enrolment_id')
            ->join('students as person', 'person.id', '=', 'reg.student_id')
            ->join('users as learner', 'learner.id', '=', 'person.user_id')
            ->where('person.user_id', $userId)
            ->where('reg.status', EnrolmentStatus::Registered)
            ->where('learner.status', AccountStatus::Active)
            ->whereColumn('seat.group_id', 'forums.group_id')
            ->whereColumn('team.offering_id', 'forums.offering_id')
            ->whereColumn('reg.offering_id', 'forums.offering_id');
    }
}
