<?php

namespace App\Services\Learning;

use App\Enums\Learning\AttendanceMethod;
use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\User;
use App\Policies\LearningPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Redeems the code a lecturer shares for a class that is running now.
 */
final class ClassCheckIn
{
    public function __construct(
        private LearningPolicy $policy,
        private ClassRegister $register,
    ) {}

    /** @return list<ClassSession> */
    public function openFor(User $learner): array
    {
        return $this->live()->get()
            ->filter(fn (ClassSession $session) => $this->policy->enrolment($learner->id, $session->offering))
            ->values()
            ->all();
    }

    /**
     * An unknown code, a class the learner is not registered for and a class outside its window all
     * refuse with the same sentence, so a guess cannot confirm another class's code.
     */
    public function redeem(User $learner, string $code): ClassSession
    {
        $session = $this->live()->get()->first(
            fn (ClassSession $candidate) => hash_equals((string) $candidate->session_code, $code),
        );

        if ($session === null || ! $this->policy->enrolment($learner->id, $session->offering)) {
            throw ValidationException::withMessages([
                'code' => 'That code does not open one of your classes right now. Check it with your lecturer.',
            ]);
        }

        $this->refuseSecondMark($session, $learner);
        $this->register->record(
            $session->offering,
            $session,
            $learner,
            $learner->id,
            AttendanceStatus::Present,
            AttendanceMethod::CheckIn,
            null,
        );

        return $session;
    }

    /**
     * A learner who already has a mark keeps the record the staff made: correcting attendance stays
     * their authority, so the desk never overwrites it from a code typed on the learner's device.
     */
    private function refuseSecondMark(ClassSession $session, User $learner): void
    {
        $existing = Attendance::where('class_id', $session->id)->where('user_id', $learner->id)->first();

        if ($existing === null) {
            return;
        }

        throw ValidationException::withMessages([
            'code' => "You are already marked {$existing->status->value} for this class. Ask your lecturer to correct it.",
        ]);
    }

    /** @return Builder<ClassSession> */
    private function live(): Builder
    {
        $now = CarbonImmutable::now();

        return ClassSession::query()
            ->with(['offering.curriculumCourse.course:id,code'])
            ->whereNotNull('session_code')
            ->where('status', '!=', ClassStatus::Cancelled)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->orderByDesc('starts_at');
    }
}
