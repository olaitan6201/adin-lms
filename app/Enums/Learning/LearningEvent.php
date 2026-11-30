<?php

namespace App\Enums\Learning;

enum LearningEvent: string
{
    case AttendanceRecorded = 'attendance.recorded';
    case CheckInCodeRotated = 'attendance.code_rotated';
}
