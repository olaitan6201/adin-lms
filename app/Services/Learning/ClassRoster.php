<?php

namespace App\Services\Learning;

use App\Enums\EnrolmentStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Offering;

/**
 * The learners an attendance register may hold marks for: registered students with a linked account.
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
