<?php

namespace App\Services\Insights;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingStatus;
use App\Services\Academics\AcademicPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

final class AdminOverviewAcademics
{
    public function __construct(
        private AcademicPeriod $calendar,
        private AdminOverviewParticipation $participation,
        private AdminOverviewComparisons $comparisons,
    ) {}

    /**
     * @param  array{session?: string, term?: string}  $filters
     * @return array{label: string, session: string, semester: string|null, session_id: string|null, starts_on: string|null}
     */
    public function selectPeriod(Builder $offerings, array $filters): array
    {
        if (isset($filters['session'])) {
            $session = DB::table('academic_sessions')
                ->where('id', $filters['session'])
                ->firstOrFail(['id', 'label', 'starts_on']);
            $offerings->where('s.id', $session->id);

            if (! isset($filters['term'])) {
                return $this->describe($session->id, $session->label, $session->starts_on, null);
            }
        }

        if (isset($filters['term'])) {
            $term = DB::table('semesters as t')
                ->join('academic_sessions as s', 's.id', '=', 't.session_id')
                ->where('t.id', $filters['term'])
                ->when($filters['session'] ?? null, function (Builder $query, string $id): void {
                    $query->where('s.id', $id);
                })
                ->firstOrFail(['t.id', 's.label', 's.starts_on', 't.position']);
            $offerings->where('t.id', $term->id);

            return $this->describe($term->id, $term->label, $term->starts_on, (int) $term->position);
        }

        $current = $this->calendar->current();
        if ($current === null) {
            return $this->describe(null, 'All academic sessions', null, null);
        }

        $offerings->where('s.id', $current['session_id']);
        $startsOn = DB::table('academic_sessions')->where('id', $current['session_id'])->value('starts_on');

        return $this->describe($current['session_id'], $current['year'], $startsOn, $current['position']);
    }

    /**
     * @param  array{labels: list<string>, enrolment: list<int>, delivery: list<int>, lecturers: list<int>, material: list<int>}  $trends
     * @param  array{starts_on: string|null}  $period
     */
    public function snapshot(Builder $offerings, array $trends, array $period): array
    {
        $students = (clone $offerings)
            ->join('enrolments as e', 'e.offering_id', '=', 'o.id')
            ->where('e.status', EnrolmentStatus::Registered)
            ->distinct()
            ->count('e.student_id');

        $published = (clone $offerings)->where('o.status', OfferingStatus::Published);
        $offeringCount = (clone $published)->count();
        $lecturerCount = (clone $published)
            ->join('teaching_allocations as ta', 'ta.offering_id', '=', 'o.id')
            ->distinct()
            ->count('ta.lecturer_id');

        $material = $trends['material'];
        $coverage = $material === [] ? null : (int) end($material);
        $previous = $period['starts_on'] === null ? null : $this->comparisons->previous($period['starts_on']);
        $deltaLabel = $previous === null ? 'No prior session recorded' : 'vs last session';

        return [
            'tiles' => [
                $this->tile('Registered students', Number::format($students), $this->percent($students, $previous['students'] ?? null), $deltaLabel, 'users', '#10B981', $trends['enrolment']),
                $this->tile('Active course offerings', Number::format($offeringCount), $this->count($offeringCount, $previous['offerings'] ?? null), $deltaLabel, 'book', '#33475F', $trends['delivery']),
                $this->tile('Active lecturers', Number::format($lecturerCount), $this->count($lecturerCount, $previous['lecturers'] ?? null), $deltaLabel, 'graduation', '#3B82F6', $trends['lecturers']),
                $this->tile('Material completed', $coverage === null ? null : "{$coverage}%", $this->points($coverage, $previous['material'] ?? null), $deltaLabel, 'layers', '#F59E0B', $trends['material']),
            ],
            'participation' => $this->participation->metrics(clone $offerings),
        ];
    }

    /** @return array{label: string, session: string, semester: string|null, session_id: string|null, starts_on: string|null} */
    private function describe(?string $id, string $label, ?string $startsOn, ?int $position): array
    {
        return [
            'label' => $position === null ? $label : "{$label} · Semester {$position}",
            'session' => Str::replace(' (demo)', '', $label),
            'semester' => $position === null ? null : $this->calendar->name($position),
            'session_id' => $id,
            'starts_on' => $startsOn,
        ];
    }

    /**
     * @param  list<int>  $spark
     * @return array{label: string, value: string|null, delta: string|null, deltaLabel: string, icon: string, spark: array{color: string, values: list<int>}}
     */
    private function tile(string $label, ?string $value, ?string $delta, string $deltaLabel, string $icon, string $color, array $spark): array
    {
        return [
            'label' => $label,
            'value' => $value,
            'delta' => $delta,
            'deltaLabel' => $deltaLabel,
            'icon' => $icon,
            'spark' => ['color' => $color, 'values' => $spark],
        ];
    }

    private function percent(int $current, ?int $previous): ?string
    {
        if ($previous === null || $previous === 0) {
            return null;
        }

        $change = ($current - $previous) / $previous * 100;

        return ($change >= 0 ? '+' : '-').number_format(abs($change), 1).'%';
    }

    private function count(int $current, ?int $previous): ?string
    {
        if ($previous === null) {
            return null;
        }

        return $this->signed($current - $previous);
    }

    private function points(?int $current, ?int $previous): ?string
    {
        if ($current === null || $previous === null) {
            return null;
        }

        return $this->signed($current - $previous).' pts';
    }

    private function signed(int $change): string
    {
        return $change === 0 ? '0' : ($change > 0 ? '+' : '-').abs($change);
    }
}
