<?php

namespace App\Services\Learning;

use App\Enums\EnrolmentStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Lecturer;
use App\Models\Offering;

/**
 * The people an attendance register may hold marks for: registered students with a linked account, and the
 * lecturers allocated to teach them.
 */
final class ClassRoster
{
    /** @return list<array{value: string, name: string, matric: string}> */
    public function participants(Offering $offering): array
    {
        return Enrolment::query()
            ->where('offering_id', $offering->id)
            ->where('status', EnrolmentStatus::Registered)
            ->whereHas('student.user')
            ->with(['student.user:id,full_name', 'student:id,user_id,matric_number,source_name'])
            ->orderBy('student_id')
            ->get()
            ->map(fn (Enrolment $enrolment): array => [
                'value' => (string) $enrolment->student?->user_id,
                'name' => $this->name($enrolment),
                'matric' => $enrolment->student?->matric_number ?? 'No matric number',
            ])
            ->values()
            ->all();
    }

    /**
     * Staff allocated to teach the offering. Their presence is kept on the same table as a learner's, so the
     * desk lists them apart and Attendance::learners() leaves their rows out of the learner measures. A person
     * who both studies and teaches here is one row per class, so the desk must offer one editor for them.
     *
     * @return list<array{value: string, name: string, matric: string}>
     */
    public function staff(Offering $offering): array
    {
        $learners = array_column($this->participants($offering), 'value');
        $allocated = Lecturer::query()
            ->whereNotNull('user_id')
            ->whereHas('allocations', fn ($query) => $query->where('offering_id', $offering->id))
            ->with('user:id,full_name')
            ->orderBy('staff_number')
            ->get(['id', 'user_id', 'staff_number']);

        return $allocated
            ->reject(fn (Lecturer $lecturer): bool => in_array((string) $lecturer->user_id, $learners, true))
            ->map(fn (Lecturer $lecturer): array => [
                'value' => (string) $lecturer->user_id,
                'name' => $lecturer->user?->full_name ?? 'Lecturer without profile name',
                'matric' => $lecturer->staff_number,
            ])
            ->values()
            ->all();
    }

    /** @return array<string, string> user id => persisted attendance status */
    public function marks(ClassSession $session): array
    {
        return Attendance::query()
            ->where('class_id', $session->id)
            ->get(['user_id', 'status'])
            ->mapWithKeys(fn (Attendance $mark): array => [$mark->user_id => $mark->status->value])
            ->all();
    }

    private function name(Enrolment $enrolment): string
    {
        return $enrolment->student?->user?->full_name
            ?? $enrolment->student?->source_name
            ?? 'Student without profile name';
    }
}
