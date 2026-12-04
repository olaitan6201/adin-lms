<?php

namespace App\Services\Lecturer;

use App\Models\Offering;
use App\Services\Lookups\OfferingLabels;

/**
 * The lecturer Attendance desk for one offering: its class registers, the attendance band
 * distribution and the per-student history.
 */
final class LecturerAttendance
{
    public function __construct(
        private readonly AttendanceRegisters $registers,
        private readonly AttendanceCohort $cohort,
    ) {}

    /** @return array<string, mixed> */
    public function build(Offering $offering): array
    {
        $registers = $this->registers->read($offering);

        return [
            'offering' => [
                'id' => (string) $offering->id,
                'label' => OfferingLabels::label($offering),
            ],
            'registers' => $registers['rows'],
            'weekCount' => $registers['weekCount'],
            'openSessionId' => $registers['openSessionId'],
            ...$this->cohort->read($offering),
            'report' => route('lecturer.attendance.report', ['offering' => $offering->id], absolute: false),
        ];
    }
}
