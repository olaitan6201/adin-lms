<?php

namespace App\Services\Admin;

use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\Student;
use App\Services\Lookups\OfferingLabels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Roster ingestion read: the enrolment feed rows for one offering and metrics computed from them.
 */
final class DeliveryRoster
{
    /** @return array<string, mixed> */
    public function read(Offering $offering): array
    {
        $offering->loadMissing(['curriculumCourse.course:id,code', 'curriculumCourse:id,title,course_id']);
        $enrolments = $this->enrolments($offering);

        return [
            'offering' => [
                'id' => $offering->id,
                'external' => $offering->external_offering_id,
                'course' => OfferingLabels::label($offering),
            ],
            'metrics' => $this->metrics($enrolments),
            'rows' => $enrolments->map($this->row(...))->all(),
        ];
    }

    /** @return Collection<int, Enrolment> */
    private function enrolments(Offering $offering): Collection
    {
        return Enrolment::query()
            ->with(['student:id,matric_number,source_name,user_id', 'student.user:id,full_name'])
            ->where('offering_id', $offering->id)
            ->orderBy('id')
            ->get();
    }

    /** @return array<string, mixed> */
    private function row(Enrolment $enrolment): array
    {
        $student = $enrolment->student;

        return [
            'matric' => $student?->matric_number,
            'name' => $this->name($student),
            'status' => $enrolment->status->value,
            'enrolledAt' => ($enrolment->enrolled_at ?? $enrolment->created_at)?->toDateString(),
        ];
    }

    /** @return list<array{0: string, 1: string, 2: string|null}> */
    private function metrics(Collection $enrolments): array
    {
        $registered = $enrolments->where('status', EnrolmentStatus::Registered)->count();
        $withdrawn = $enrolments->where('status', EnrolmentStatus::Withdrawn)->count();
        $latest = $enrolments
            ->map(fn (Enrolment $enrolment): ?Carbon => $enrolment->updated_at)
            ->filter()
            ->max();

        return [
            ['Registered', (string) $registered, 'Learners on the current feed state'],
            ['Withdrawn', (string) $withdrawn, 'Feed records marked withdrawn'],
            ['Last recorded', $latest?->timezone(config('app.timezone'))->format('j M Y') ?? 'No records', 'Most recent enrolment change'],
        ];
    }

    private function name(?Student $student): string
    {
        return $student?->source_name
            ?? $student?->user?->full_name
            ?? $student?->matric_number
            ?? 'Student without profile name';
    }
}
