<?php

namespace App\Services\Student;

use Illuminate\Support\Str;

/**
 * The four headline figures. Every sentence here is a count another service already read from the
 * learner's own rows, so a tile states absence instead of inventing a trend.
 */
final class StudentOverviewTiles
{
    /** @return list<array<string, mixed>> */
    public function build(
        int $courses,
        string $units,
        int $lessons,
        int $lessonsThisWeek,
        int $pending,
        string $pendingNote,
        ?string $attendance,
        ?string $attendanceChange,
        ?string $attendanceTone,
        string $attendanceNote,
    ): array {
        return [
            [
                'id' => 'courses',
                'label' => 'Registered courses',
                'value' => (string) $courses,
                'change' => null,
                'changeTone' => null,
                'changeLabel' => $units.' '.Str::plural('unit', (int) round((float) $units)),
                'icon' => 'book',
            ],
            [
                'id' => 'lessons',
                'label' => 'Lessons completed',
                'value' => (string) $lessons,
                'change' => $lessonsThisWeek > 0 ? '+'.$lessonsThisWeek : null,
                'changeTone' => $lessonsThisWeek > 0 ? 'up' : null,
                'changeLabel' => $lessonsThisWeek > 0 ? 'this week' : 'none this week',
                'icon' => 'check',
            ],
            [
                'id' => 'pending',
                'label' => 'Assignments pending',
                'value' => (string) $pending,
                'change' => null,
                'changeTone' => null,
                'changeLabel' => $pendingNote,
                'icon' => 'clipboard',
            ],
            [
                'id' => 'attendance',
                'label' => 'Attendance',
                'value' => $attendance,
                'change' => $attendanceChange,
                'changeTone' => $attendanceTone,
                'changeLabel' => $attendanceNote,
                'icon' => 'calendarCheck',
            ],
        ];
    }
}
