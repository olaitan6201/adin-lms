<?php

namespace App\Services\Lecturer;

use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Offering;

/**
 * Scheduled classes for one offering with the marks recorded against each register.
 */
final class WorkspaceAttendance
{
    /** @return array{percentage: float|null, rows: list<array<string, mixed>>} */
    public function build(Offering $offering): array
    {
        $sessions = ClassSession::query()
            ->where('offering_id', $offering->id)
            ->orderBy('starts_at')
            ->get(['id', 'title', 'status', 'starts_at']);

        $marks = Attendance::query()
            ->learners()
            ->whereIn('class_id', $sessions->modelKeys())
            ->whereIn('status', [AttendanceStatus::Present->value, AttendanceStatus::Absent->value])
            ->get(['class_id', 'status'])
            ->groupBy('class_id');

        $present = 0;
        $marked = 0;
        $rows = $sessions->map(function (ClassSession $session) use ($marks, &$present, &$marked): array {
            $class = $marks->get($session->id, collect());
            $sessionPresent = $class->where('status', AttendanceStatus::Present)->count();
            $sessionMarked = $class->count();
            $present += $sessionPresent;
            $marked += $sessionMarked;

            return [
                'id' => $session->id,
                'title' => $session->title,
                'date' => $session->starts_at->timezone(config('app.timezone'))->format('j M Y, H:i'),
                'status' => $session->status->value,
                'statusLabel' => $this->label($session->status),
                'marked' => $sessionMarked,
                'present' => $sessionPresent,
                'percentage' => $sessionMarked === 0 ? null : (int) round(100 * $sessionPresent / $sessionMarked),
            ];
        })->all();

        return [
            'percentage' => $marked === 0 ? null : round(100 * $present / $marked, 2),
            'rows' => $rows,
        ];
    }

    /** Registered learners whose held-session attendance is below the floor. */
    public function below(Offering $offering, int $floor): int
    {
        $held = ClassSession::query()
            ->where('offering_id', $offering->id)
            ->where('status', ClassStatus::Held->value)
            ->select('id');

        return Attendance::query()
            ->learners()
            ->whereIn('class_id', $held)
            ->whereIn('status', [AttendanceStatus::Present->value, AttendanceStatus::Absent->value])
            ->get(['user_id', 'status'])
            ->groupBy('user_id')
            ->filter(function ($marks) use ($floor): bool {
                $present = $marks->where('status', AttendanceStatus::Present)->count();

                return (100 * $present / $marks->count()) < $floor;
            })
            ->count();
    }

    private function label(ClassStatus $status): string
    {
        return match ($status) {
            ClassStatus::Scheduled => 'Scheduled',
            ClassStatus::Held => 'Held',
            ClassStatus::Cancelled => 'Cancelled',
        };
    }
}
