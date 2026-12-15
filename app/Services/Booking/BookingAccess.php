<?php

namespace App\Services\Booking;

use App\Enums\EnrolmentStatus;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who may reach whom. A learner is entitled to a member of staff through the courses they are
 * registered on: the lecturer leads one of them or holds a teaching allocation on one of them.
 *
 * The same two sets scope the board, the typeahead and the policy, so a slot can never be listed to
 * a learner whose request the write path would refuse.
 */
final class BookingAccess
{
    private ?array $studentFor = [];

    private ?array $enrolledOfferings = [];

    private ?array $reachableLecturers = [];

    public function studentFor(User $actor): ?Student
    {
        return $this->studentFor[$actor->id] ??= Student::where('user_id', $actor->id)->first();
    }

    public function lecturerId(User $actor): ?string
    {
        return $actor->lecturer?->id;
    }

    /**
     * Offering ids the learner is registered on, read straight from the index the roster maintains.
     *
     * @return list<string>
     */
    public function enrolledOfferingIds(string $studentId): array
    {
        return $this->enrolledOfferings[$studentId] ??= DB::table('enrolments')
            ->where('student_id', $studentId)
            ->where('status', EnrolmentStatus::Registered->value)
            ->pluck('offering_id')
            ->all();
    }

    /**
     * The staff a learner may book: whoever teaches a course they are registered on.
     *
     * @return list<string>
     */
    public function reachableLecturerIds(string $studentId): array
    {
        if (array_key_exists($studentId, $this->reachableLecturers)) {
            return $this->reachableLecturers[$studentId];
        }

        $offerings = $this->enrolledOfferingIds($studentId);

        if ($offerings === []) {
            return $this->reachableLecturers[$studentId] = [];
        }

        $allocated = DB::table('teaching_allocations')->whereIn('offering_id', $offerings)->pluck('lecturer_id');
        $leads = DB::table('offerings')->whereIn('id', $offerings)->whereNotNull('lead_lecturer_id')->pluck('lead_lecturer_id');

        return $this->reachableLecturers[$studentId] = $allocated->merge($leads)->unique()->values()->all();
    }

    /** A slot scoped to a course is only offered to learners registered on that course. */
    public function enrolledOn(string $studentId, ?string $offeringId): bool
    {
        return $offeringId === null || in_array($offeringId, $this->enrolledOfferingIds($studentId), true);
    }
}
