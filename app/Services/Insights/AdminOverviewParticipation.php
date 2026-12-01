<?php

namespace App\Services\Insights;

use App\Enums\EnrolmentStatus;
use Illuminate\Database\Query\Builder;

/**
 * Completion by faculty: the share of current registrations whose student has
 * completed at least one published lesson.
 */
final class AdminOverviewParticipation
{
    private const COLORS = ['#10B981', '#3B82F6', '#F59E0B', '#33475F'];

    /** @return array{metrics: list<array{id: string, label: string, value: int, color: string}>, summary: string, note: string|null} */
    public function metrics(Builder $offerings): array
    {
        $rows = $offerings
            ->reorder()
            ->join('enrolments as e', 'e.offering_id', '=', 'o.id')
            ->where('e.status', EnrolmentStatus::Registered)
            ->join('faculties as f', 'f.id', '=', 'd.faculty_id')
            ->leftJoin('lesson_progress as lp', function ($join): void {
                $join->on('lp.enrolment_id', '=', 'e.id')->whereNotNull('lp.completed_at');
            })
            ->groupBy('f.id', 'f.name')
            ->select('f.id', 'f.name')
            ->selectRaw('count(distinct e.id) as registrations, count(distinct lp.enrolment_id) as completed')
            ->orderBy('f.name')
            ->orderBy('f.id')
            ->get();

        $metrics = $rows->values()
            ->map(fn (object $faculty, int $index): array => [
                'id' => $faculty->id,
                'label' => $faculty->name,
                'value' => $this->share((int) $faculty->completed, (int) $faculty->registrations),
                'color' => self::COLORS[$index % count(self::COLORS)],
            ])
            ->all();

        return [
            'metrics' => $metrics,
            'summary' => 'Share of enrolled students who have completed at least one published lesson.',
            'note' => $this->note($metrics),
        ];
    }

    /** @param list<array{label: string, value: int}> $metrics */
    private function note(array $metrics): ?string
    {
        if (count($metrics) < 2) {
            return null;
        }

        $weakest = collect($metrics)->sortBy('value')->first();
        $institution = (int) round(collect($metrics)->avg('value'));
        $gap = $institution - $weakest['value'];

        return "{$weakest['label']} trails the faculty average by {$gap} points on lesson completion.";
    }

    private function share(int $completed, int $registrations): int
    {
        return $registrations === 0 ? 0 : (int) round(100 * $completed / $registrations);
    }
}
