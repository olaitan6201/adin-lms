<?php

namespace App\Services\Lecturer;

use App\Models\Offering;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The attendance report a lecturer downloads for one offering: the standing the screen shows,
 * written out for a head of department or an external record.
 */
final class AttendanceReport
{
    public function __construct(private AttendanceCohort $cohort) {}

    /** @return list<string> */
    public function headings(): array
    {
        return ['Course', 'Student', 'Matric', 'Present', 'Absent', 'Total', 'Percentage', 'Standing'];
    }

    /** @return list<list<string|int>> */
    public function rows(Offering $offering): array
    {
        $course = $this->course($offering);

        return array_map(fn (array $learner): array => [
            $course,
            $learner['name'],
            $learner['matric'],
            $learner['counted'],
            $learner['total'] - $learner['counted'],
            $learner['total'],
            $learner['percent'].'%',
            $this->standing($learner['percent']),
        ], $this->cohort->read($offering)['learners']);
    }

    public function filename(Offering $offering): string
    {
        return 'attendance-'.Str::slug($this->course($offering) ?: 'offering')
            .'-'.CarbonImmutable::now()->format('Ymd').'.csv';
    }

    private function standing(int $percent): string
    {
        return match (true) {
            $percent < 50 => 'Below threshold',
            $percent < 75 => 'Watch',
            default => 'Good',
        };
    }

    private function course(Offering $offering): string
    {
        $offering->loadMissing('curriculumCourse.course:id,code');

        return $offering->curriculumCourse?->course?->code
            ?? (string) $offering->external_offering_id;
    }
}
