<?php

namespace App\Services\Lecturer;

use App\Enums\EnrolmentStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class LecturerCoursesStudents
{
    /** @var list<array{key: string, label: string, floor: int, color: string}> */
    private const BANDS = [
        ['key' => 'strong', 'label' => 'Strong (80%+)', 'floor' => 80, 'color' => '#10B981'],
        ['key' => 'steady', 'label' => 'Steady (60-79%)', 'floor' => 60, 'color' => '#3B82F6'],
        ['key' => 'borderline', 'label' => 'Borderline (50-59%)', 'floor' => 50, 'color' => '#F59E0B'],
        ['key' => 'risk', 'label' => 'At risk (<50%)', 'floor' => 0, 'color' => '#F43F5E'],
    ];

    /**
     * @param  list<string>  $offeringIds
     * @return ?array<string, mixed>
     */
    public function build(array $offeringIds, int $total): ?array
    {
        if ($total === 0) {
            return null;
        }

        $released = $this->released($offeringIds)
            ->get(['grades.total_percent'])
            ->map(fn (object $grade): float => (float) $grade->total_percent);
        $bands = $this->bands($released);
        $unbanded = max(0, $total - (int) array_sum(array_column($bands, 'count')));

        return [
            'total' => $total,
            'bands' => $bands,
            'unbanded' => $unbanded,
            'subtitle' => 'Where your students stand on released results',
            'basis' => "Bands use each registered student's latest approved result published to students. "
                .$unbanded.' of '.$total.' have no released result yet.',
        ];
    }

    /**
     * Each registered enrolment's latest approved result already published to students,
     * the same measure as the lecturer overview's released performance.
     *
     * @param  list<string>  $offeringIds
     */
    private function released(array $offeringIds): Builder
    {
        return DB::table('grades')
            ->join('enrolments', 'enrolments.id', '=', 'grades.enrolment_id')
            ->whereIn('enrolments.offering_id', $offeringIds)
            ->where('enrolments.status', EnrolmentStatus::Registered->value)
            ->whereNotNull('grades.approved_at')
            ->where('grades.published_at', '<=', now())
            ->whereNotExists(function (Builder $later): void {
                $later->selectRaw('1')
                    ->from('grades as later_grades')
                    ->whereColumn('later_grades.enrolment_id', 'grades.enrolment_id')
                    ->whereColumn('later_grades.revision', '>', 'grades.revision')
                    ->whereNotNull('later_grades.approved_at')
                    ->where('later_grades.published_at', '<=', now());
            });
    }

    /**
     * @param  Collection<int, float>  $released
     * @return list<array{key: string, label: string, count: int, color: string}>
     */
    private function bands(Collection $released): array
    {
        $counts = array_fill_keys(array_column(self::BANDS, 'key'), 0);
        foreach ($released as $percent) {
            foreach (self::BANDS as $band) {
                if ($percent >= $band['floor']) {
                    $counts[$band['key']]++;
                    break;
                }
            }
        }

        return array_map(fn (array $band): array => [
            'key' => $band['key'],
            'label' => $band['label'],
            'count' => $counts[$band['key']],
            'color' => $band['color'],
        ], self::BANDS);
    }
}
