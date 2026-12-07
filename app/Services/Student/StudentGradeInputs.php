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
 * The learner's published grades and the frozen inputs behind each score column.
 *
 * Both learner surfaces — the dashboard card and the results screen — read their numbers through
 * this one class, so the same course cannot come out with two different figures on two screens.
 *
 * @phpstan-type ScopeShape array{
 *     codes: array<string, string>, enrolments: array<string, string>,
 *     enrolmentIds: list<string>, titles: array<string, string>
 * }
 * @phpstan-type RowShape array{id: string, code: string, title: string, ca: string|null,
 *     mid: string|null, final: string|null, total: string, grade: string}
 */
final class StudentGradeInputs
{
    /**
     * The kinds behind each column. The examination is scored separately and feeds only the final arm.
     */
    private const CONTINUOUS = [ItemKind::Assignment->value, ItemKind::Attendance->value, ItemKind::Continuous->value];

    /**
     * One released row per course with a published grade, newest release first.
     *
     * @param  ScopeShape  $scope
     * @return list<RowShape>
     */
    public function rows(array $scope, ?int $limit = null): array
    {
        $published = $this->published($scope, $limit);

        if ($published->isEmpty()) {
            return [];
        }

        $columns = $this->columns($published->pluck('id')->all());

        return $published->map(function (object $grade) use ($scope, $columns): array {
            $offering = array_search($grade->enrolment_id, $scope['enrolments'], true) ?: '';

            return [
                'id' => (string) $grade->id,
                'code' => $scope['codes'][$offering] ?? 'Course',
                'title' => $scope['titles'][$offering] ?? 'Course title pending',
                'ca' => $columns[$grade->id]['ca'] ?? null,
                'mid' => $columns[$grade->id]['mid'] ?? null,
                'final' => $columns[$grade->id]['final'] ?? null,
                'total' => DeskPoints::show((string) $grade->total_percent),
                'grade' => (string) $grade->grade,
            ];
        })->values()->all();
    }

    /**
     * The frozen inputs behind each published revision, grouped by the column they feed.
     *
     * @param  list<string>  $gradeIds
     * @return array<string, array{ca: string|null, mid: string|null, final: string|null}>
     */
    public function columns(array $gradeIds): array
    {
        $sums = $this->sums($gradeIds);

        return array_map(
            fn (array $parts): array => [
                'ca' => $this->shown($parts['ca'] ?? null),
                'mid' => $this->shown($parts['mid'] ?? null),
                'final' => $this->shown($parts['final'] ?? null),
            ],
            $sums,
        );
    }

    /**
     * The newest published revision for each of this learner's enrolments, newest release first.
     *
     * @param  ScopeShape  $scope
     */
    private function published(array $scope, ?int $limit): Collection
    {
        if ($scope['enrolmentIds'] === []) {
            return collect();
        }

        $latest = ReportRelease::grade(DB::table('grades as g')
            ->selectRaw('max(g.revision) as revision, g.enrolment_id')
            ->whereIn('g.enrolment_id', $scope['enrolmentIds'])
            ->groupBy('g.enrolment_id'));

        return ReportRelease::grade(DB::table('grades as g')
            ->joinSub($latest, 'newest', fn ($join) => $join->on('newest.enrolment_id', '=', 'g.enrolment_id')
                ->on('newest.revision', '=', 'g.revision'))
            ->whereIn('g.enrolment_id', $scope['enrolmentIds']))
            ->orderByDesc('g.published_at')
            ->orderBy('g.id')
            ->when($limit !== null, fn ($query) => $query->limit($limit))
            ->get(['g.id', 'g.enrolment_id', 'g.total_percent', 'g.grade']);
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
            $column = $this->column((string) $input->kind);
            $contribution = $column === null ? null : $this->contribution($input);

            if ($contribution !== null) {
                $sums[$input->grade_id][$column] = ($sums[$input->grade_id][$column] ?? BigRational::zero())->plus($contribution);
            }
        }

        return $sums;
    }

    /** The column an item kind feeds; the examination is the final, nothing else is its own column. */
    private function column(string $kind): ?string
    {
        if ($kind === ItemKind::Manual->value) {
            return 'mid';
        }

        if ($kind === ItemKind::Exam->value) {
            return 'final';
        }

        return in_array($kind, self::CONTINUOUS, true) ? 'ca' : null;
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
