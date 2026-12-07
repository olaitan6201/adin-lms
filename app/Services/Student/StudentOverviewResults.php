<?php

namespace App\Services\Student;

use App\Enums\Assessment\ItemKind;
use App\Services\Assessment\DeskPoints;
use App\Services\Insights\ReportRelease;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Published grade rows only, split into the continuous-assessment and mid-term columns the page shows.
 *
 * @phpstan-type ScopeShape array{
 *     codes: array<string, string>, enrolments: array<string, string>,
 *     enrolmentIds: list<string>, titles: array<string, string>
 * }
 */
final class StudentOverviewResults
{
    private const SHOW = 6;

    /**
     * The kinds behind each column. The examination is scored separately and belongs to neither.
     */
    private const CONTINUOUS = [ItemKind::Assignment->value, ItemKind::Attendance->value, ItemKind::Continuous->value];

    /**
     * @param  ScopeShape  $courses
     * @return list<array<string, mixed>>
     */
    public function build(array $courses): array
    {
        $grades = $this->published($courses);

        if ($grades->isEmpty()) {
            return [];
        }

        $inputs = $this->inputs($grades->pluck('id')->all());

        return $grades->map(function (object $grade) use ($courses, $inputs): array {
            $offering = array_search($grade->enrolment_id, $courses['enrolments'], true) ?: '';

            return [
                'id' => (string) $grade->id,
                'code' => $courses['codes'][$offering] ?? 'Course',
                'title' => $courses['titles'][$offering] ?? 'Course title pending',
                'ca' => $inputs[$grade->id]['ca'] ?? null,
                'mid' => $inputs[$grade->id]['mid'] ?? null,
                'total' => DeskPoints::show((string) $grade->total_percent),
                'grade' => (string) $grade->grade,
            ];
        })->values()->all();
    }

    /**
     * The newest published revision for each of this learner's enrolments.
     *
     * @param  ScopeShape  $courses
     */
    private function published(array $courses): Collection
    {
        $latest = ReportRelease::grade(DB::table('grades as g')
            ->selectRaw('max(g.revision) as revision, g.enrolment_id')
            ->whereIn('g.enrolment_id', $courses['enrolmentIds'])
            ->groupBy('g.enrolment_id'));

        return ReportRelease::grade(DB::table('grades as g')
            ->joinSub($latest, 'newest', fn ($join) => $join->on('newest.enrolment_id', '=', 'g.enrolment_id')
                ->on('newest.revision', '=', 'g.revision'))
            ->whereIn('g.enrolment_id', $courses['enrolmentIds']))
            ->orderByDesc('g.published_at')
            ->orderBy('g.id')
            ->limit(self::SHOW)
            ->get(['g.id', 'g.enrolment_id', 'g.total_percent', 'g.grade']);
    }

    /**
     * The frozen inputs behind each published revision, grouped by the column they feed.
     *
     * @param  list<string>  $gradeIds
     * @return array<string, array{ca: string|null, mid: string|null}>
     */
    private function inputs(array $gradeIds): array
    {
        $rows = $this->sums($gradeIds);

        return array_map(
            fn (array $parts): array => ['ca' => $this->shown($parts['ca'] ?? null), 'mid' => $this->shown($parts['mid'] ?? null)],
            $rows,
        );
    }

    /**
     * @param  list<string>  $gradeIds
     * @return array<string, array<string, BigRational>>
     */
    private function sums(array $gradeIds): array
    {
        $found = $this->scored($gradeIds);
        $sums = [];

        foreach ($found as $input) {
            $column = match ((string) $input->kind) {
                ItemKind::Manual->value => 'mid',
                default => in_array((string) $input->kind, self::CONTINUOUS, true) ? 'ca' : null,
            };
            $contribution = $column === null ? null : $this->contribution($input);

            if ($contribution !== null) {
                $sums[$input->grade_id][$column] = ($sums[$input->grade_id][$column] ?? BigRational::zero())->plus($contribution);
            }
        }

        return $sums;
    }

    /**
     * @param  list<string>  $gradeIds
     */
    private function scored(array $gradeIds): Collection
    {
        if ($gradeIds === []) {
            return collect();
        }

        return DB::table('grade_inputs as gi')
            ->join('assessment_scores as sc', 'sc.id', '=', 'gi.score_id')
            ->join('assessment_items as i', 'i.id', '=', 'sc.item_id')
            ->whereIn('gi.grade_id', $gradeIds)
            ->get(['gi.grade_id', 'gi.applied_weight', 'gi.maximum_score', 'sc.points', 'i.kind']);
    }

    /**
     * Points scaled by the weight that was in force when the grade was frozen.
     */
    private function contribution(object $input): ?BigRational
    {
        if ($input->points === null || $input->maximum_score === null || (float) $input->maximum_score === 0.0) {
            return null;
        }

        return BigRational::of((string) $input->points)
            ->multipliedBy((string) $input->applied_weight)
            ->dividedBy((string) $input->maximum_score);
    }

    private function shown(?BigRational $total): ?string
    {
        return $total === null ? null : DeskPoints::show((string) $total->toScale(2, RoundingMode::HalfUp));
    }
}
