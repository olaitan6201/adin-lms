<?php

namespace App\Services\Admin;

use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Per-student standing and distribution measured from the registers saved for classes that ran.
 */
final class AttendanceStanding
{
    /** @var list<array{label: string, color: string, key: string, upperExclusive: int|null}> */
    private const BANDS = [
        ['label' => '90% and above', 'color' => 'bg-emerald-500', 'key' => 'high', 'upperExclusive' => null],
        ['label' => '70 to 89%', 'color' => 'bg-blue-500', 'key' => 'good', 'upperExclusive' => 90],
        ['label' => '50 to 69%', 'color' => 'bg-amber-500', 'key' => 'watch', 'upperExclusive' => 70],
        ['label' => 'Below 50%', 'color' => 'bg-rose-500', 'key' => 'low', 'upperExclusive' => 50],
    ];

    private const DISPLAY_LIMIT = 50;

    /** @return array{learners: list<array<string, mixed>>, bands: list<array<string, mixed>>, sessionCount: int} */
    public function read(CarbonImmutable $since): array
    {
        $ran = $this->ran($since)->count();

        // PostgreSQL rejects an output alias inside an ORDER BY expression, so the aggregates are
        // read back from a derived table where counted and absent are real columns.
        $rows = DB::query()
            ->fromSub($this->perStudent($since, withNames: true), 'learner')
            ->orderByRaw('case when counted + absent = 0 then 0 else 100.0 * counted / (counted + absent) end')
            ->limit(self::DISPLAY_LIMIT)
            ->get();

        return [
            'learners' => $rows->map(fn ($row): array => $this->learner($row))->values()->all(),
            'bands' => $this->bands($since),
            'sessionCount' => $ran,
        ];
    }

    /** @return Builder<ClassSession> */
    private function ran(CarbonImmutable $since): Builder
    {
        return ClassSession::query()
            ->where('starts_at', '>=', $since)
            ->where('status', ClassStatus::Held->value);
    }

    /** @return Builder<Attendance> */
    private function perStudent(CarbonImmutable $since, bool $withNames): Builder
    {
        $query = Attendance::query()
            ->learners()
            ->join('classes', 'classes.id', '=', 'attendance.class_id')
            ->where('classes.starts_at', '>=', $since)
            ->where('classes.status', ClassStatus::Held->value)
            ->groupBy('attendance.user_id')
            ->selectRaw('attendance.user_id as value')
            ->selectRaw('sum(case when attendance.status = ? then 1 else 0 end) as counted', [AttendanceStatus::Present->value])
            ->selectRaw('sum(case when attendance.status = ? then 1 else 0 end) as absent', [AttendanceStatus::Absent->value]);

        if ($withNames) {
            $query->join('users', 'users.id', '=', 'attendance.user_id')
                ->leftJoin('students', 'students.user_id', '=', 'attendance.user_id')
                ->groupBy('users.full_name', 'students.matric_number')
                ->selectRaw('users.full_name as name')
                ->selectRaw('coalesce(students.matric_number, ?) as matric', ['No matric number']);
        }

        return $query;
    }

    /** @return list<array<string, mixed>> */
    private function bands(CarbonImmutable $since): array
    {
        $percent = '(100.0 * counted / (counted + absent))';
        $band = "case when counted + absent = 0 then 'skipped'".
            " when {$percent} >= 90 then 'high' when {$percent} >= 70 then 'good'".
            " when {$percent} >= 50 then 'watch' else 'low' end";
        $counts = DB::query()
            ->fromSub($this->perStudent($since, withNames: false), 'learner')
            ->selectRaw('count(*) as learners')
            // The expression is named twice on purpose: MySQL and SQLite let you group by the select alias,
            // PostgreSQL reports "column \"band\" does not exist".
            ->selectRaw("{$band} as band")
            ->groupBy(DB::raw($band))
            ->pluck('learners', 'band');

        return collect(self::BANDS)
            ->map(fn (array $band): array => [
                'label' => $band['label'],
                'count' => (int) $counts->get($band['key'], 0),
                'color' => $band['color'],
                'upperExclusive' => $band['upperExclusive'],
            ])
            ->all();
    }

    /** @param  object{value: string, counted: int|string, absent: int|string, name: string, matric: string}  $row */
    private function learner($row): array
    {
        $counted = (int) $row->counted;
        $total = $counted + (int) $row->absent;
        $percent = $total === 0 ? 0 : (int) round((100 * $counted) / $total);

        return [
            'value' => $row->value,
            'name' => (string) $row->name,
            'matric' => $row->matric,
            'percent' => $percent,
            'counted' => $counted,
            'total' => $total,
        ];
    }
}
