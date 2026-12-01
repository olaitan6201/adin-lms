<?php

namespace App\Services\Admin;

use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Student tab figures on the people desk: the latest roster feed reconciliation, the
 * learners provisioned without a portal account, and attendance standing measured from
 * the registers saved for classes that ran in the attendance desk window.
 */
final class StudentDeskStats
{
    private const WINDOW_DAYS = 30;

    /**
     * Attendance percentage per portal user over the attendance desk window; learners
     * without attendance rows are absent from the result.
     *
     * @param  list<string>  $userIds
     * @return array<string, int>
     */
    public function attendancePercent(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $since = CarbonImmutable::now()->subDays(self::WINDOW_DAYS);

        return Attendance::query()
            ->join('classes', 'classes.id', '=', 'attendance.class_id')
            ->whereIn('attendance.user_id', $userIds)
            ->where('classes.starts_at', '>=', $since)
            ->where('classes.status', ClassStatus::Held->value)
            ->groupBy('attendance.user_id')
            ->selectRaw('attendance.user_id as user_id')
            ->selectRaw('sum(case when attendance.status = ? then 1 else 0 end) as counted', [AttendanceStatus::Present->value])
            ->selectRaw('sum(case when attendance.status = ? then 1 else 0 end) as absent', [AttendanceStatus::Absent->value])
            ->get()
            ->mapWithKeys(function (object $row): array {
                $counted = (int) $row->counted;
                $total = $counted + (int) $row->absent;

                return [$row->user_id => $total === 0 ? 0 : (int) round((100 * $counted) / $total)];
            })
            ->all();
    }

    /** @return array{import: array{when: string, detail: string}|null, unlinked: int, alerts: int} */
    public function summary(): array
    {
        $import = AuditLog::where('action', 'feed.reconciled')
            ->whereIn('subject_key', ['feed:registrations', 'feed:profiles'])
            ->orderByDesc('occurred_at')
            ->first();

        return [
            'import' => $import === null ? null : [
                'when' => $import->occurred_at?->format('j M Y, H:i') ?? '',
                'detail' => $this->importDetail($import),
            ],
            'unlinked' => Student::whereNull('user_id')->count(),
            'alerts' => $this->attendanceAlerts(),
        ];
    }

    /** @param object{subject_key: string, details: array|null, occurred_at: CarbonImmutable|null} $import */
    private function importDetail(object $import): string
    {
        $count = (int) ($import->details['count'] ?? 0);

        return $import->subject_key === 'feed:profiles'
            ? "$count profile rows processed."
            : "$count registration changes applied.";
    }

    private function attendanceAlerts(): int
    {
        $since = CarbonImmutable::now()->subDays(self::WINDOW_DAYS);

        return (int) DB::query()
            ->fromSub($this->perStudent($since), 'learner')
            ->whereRaw('counted + absent > 0 and 100.0 * counted / (counted + absent) < 50')
            ->count();
    }

    /** @return Builder */
    private function perStudent(CarbonImmutable $since)
    {
        return Attendance::query()
            ->join('classes', 'classes.id', '=', 'attendance.class_id')
            ->where('classes.starts_at', '>=', $since)
            ->where('classes.status', ClassStatus::Held->value)
            ->groupBy('attendance.user_id')
            ->selectRaw('attendance.user_id as user_id')
            ->selectRaw('sum(case when attendance.status = ? then 1 else 0 end) as counted', [AttendanceStatus::Present->value])
            ->selectRaw('sum(case when attendance.status = ? then 1 else 0 end) as absent', [AttendanceStatus::Absent->value])
            ->toBase();
    }
}
