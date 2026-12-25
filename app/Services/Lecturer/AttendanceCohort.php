<?php

namespace App\Services\Lecturer;

use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Services\Learning\ClassRoster;
use Illuminate\Support\Collection;

/**
 * Per-student attendance across the registers saved for one offering this semester.
 */
final class AttendanceCohort
{
    private const DISPLAY_LIMIT = 50;

    /** @var list<array{key: string, label: string, color: string}> */
    private const BANDS = [
        ['key' => 'high', 'label' => '90% and above', 'color' => '#10B981'],
        ['key' => 'good', 'label' => '70 to 89%', 'color' => '#3B82F6'],
        ['key' => 'watch', 'label' => '50 to 69%', 'color' => '#F59E0B'],
        ['key' => 'low', 'label' => 'Below 50%', 'color' => '#F43F5E'],
    ];

    public function __construct(private ClassRoster $roster) {}

    /** @return array{bands: list<array<string, mixed>>, learners: list<array<string, mixed>>, below: int, sessionCount: int} */
    public function read(Offering $offering): array
    {
        $sessions = ClassSession::query()
            ->where('offering_id', $offering->id)
            ->where('status', '!=', ClassStatus::Cancelled->value)
            ->select('id');
        $marks = Attendance::query()
            ->learners()
            ->whereIn('class_id', $sessions)
            ->whereIn('status', [AttendanceStatus::Present->value, AttendanceStatus::Absent->value])
            ->get(['class_id', 'user_id', 'status'])
            ->groupBy('user_id');
        $cohort = collect($this->roster->participants($offering))
            ->map(fn (array $learner): array => $this->learner($learner, $marks->get($learner['value'], collect())))
            ->filter(fn (array $learner): bool => $learner['total'] > 0);
        $counts = ['high' => 0, 'good' => 0, 'watch' => 0, 'low' => 0];

        foreach ($cohort as $learner) {
            $counts[$this->band($learner['percent'])]++;
        }

        return [
            'bands' => array_map(fn (array $band): array => [
                'label' => $band['label'],
                'count' => $counts[$band['key']],
                'color' => $band['color'],
            ], self::BANDS),
            'learners' => $cohort
                ->sortBy('percent')
                ->take(self::DISPLAY_LIMIT)
                ->values()
                ->all(),
            'below' => $counts['low'],
            'sessionCount' => $marks->flatten(1)->pluck('class_id')->unique()->count(),
        ];
    }

    /**
     * @param  array{value: string, name: string, matric: string}  $participant
     * @param  Collection<int, Attendance>  $marks
     * @return array<string, mixed>
     */
    private function learner(array $participant, $marks): array
    {
        $present = $marks->where('status', AttendanceStatus::Present)->count();
        $absent = $marks->where('status', AttendanceStatus::Absent)->count();
        $total = $present + $absent;

        return [
            'value' => $participant['value'],
            'name' => $participant['name'],
            'matric' => $participant['matric'],
            'percent' => $total === 0 ? 0 : (int) round((100 * $present) / $total),
            'counted' => $present,
            'total' => $total,
        ];
    }

    private function band(int $percent): string
    {
        return match (true) {
            $percent >= 90 => 'high',
            $percent >= 70 => 'good',
            $percent >= 50 => 'watch',
            default => 'low',
        };
    }
}
