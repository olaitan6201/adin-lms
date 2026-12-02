<?php

namespace App\Services\Admin;

use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\Student;
use App\Models\StudentSession;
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
        $programmes = $this->programmes($enrolments);

        return [
            'offering' => [
                'id' => $offering->id,
                'external' => $offering->external_offering_id,
                'course' => OfferingLabels::label($offering),
            ],
            'metrics' => $this->metrics($enrolments),
            'rows' => $enrolments->map(fn (Enrolment $enrolment): array => $this->row($enrolment, $programmes))->all(),
        ];
    }

    /**
     * The enrolments this offering already holds in the shape the desk's roster feed import parses, so
     * the file a registrar works from carries the identifiers the desk was given rather than asking
     * anyone to retype them. A row re-uploaded unchanged reports no change because it keeps its
     * revision; raising a row's revision is what makes an edited status take effect.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public function worksheet(Offering $offering): array
    {
        return Enrolment::query()
            ->with('student:id,external_student_id')
            ->where('offering_id', $offering->id)
            ->orderBy('id')
            ->get()
            ->map(fn (Enrolment $enrolment): ?array => $enrolment->student?->external_student_id === null
                ? null
                : [$enrolment->student->external_student_id, $enrolment->status->value, (string) $enrolment->source_revision])
            ->filter()
            ->values()
            ->all();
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
    private function row(Enrolment $enrolment, Collection $programmes): array
    {
        $student = $enrolment->student;

        return [
            'matric' => $student?->matric_number,
            'name' => $this->name($student),
            'programme' => $student === null ? null : $programmes->get($student->id),
            'status' => $enrolment->status->value,
            'enrolledAt' => ($enrolment->enrolled_at ?? $enrolment->created_at)?->toDateString(),
        ];
    }

    /**
     * The programme each enrolled student currently sits on, read from their most recent
     * academic session. A student without a recorded placement keeps a null programme.
     *
     * @param  Collection<int, Enrolment>  $enrolments
     * @return Collection<string, string|null>
     */
    private function programmes(Collection $enrolments): Collection
    {
        $students = $enrolments
            ->map(fn (Enrolment $enrolment): ?string => $enrolment->student?->id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($students === []) {
            return collect();
        }

        return StudentSession::query()
            ->join('academic_sessions', 'academic_sessions.id', '=', 'student_sessions.session_id')
            ->join('programmes', 'programmes.id', '=', 'student_sessions.programme_id')
            ->whereIn('student_sessions.student_id', $students)
            ->orderByDesc('academic_sessions.starts_on')
            ->get(['student_sessions.student_id', 'programmes.name as programme'])
            ->groupBy('student_id')
            ->map(fn (Collection $sessions): ?string => $sessions->first()->programme);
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
