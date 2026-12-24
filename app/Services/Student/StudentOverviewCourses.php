<?php

namespace App\Services\Student;

use App\Enums\EnrolmentStatus;
use App\Models\User;
use App\Services\Assessment\DeskPoints;
use App\Services\Insights\InsightScope;
use App\Services\Insights\ReportAudience;
use App\Services\Insights\ReportRelease;
use App\Services\Learning\LessonAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The learner's registered offerings and the lesson counts every other card reads.
 *
 * @phpstan-type Scope array{
 *     ids: list<string>,
 *     codes: array<string, string>,
 *     enrolments: array<string, string>,
 *     enrolmentIds: list<string>,
 *     units: string,
 *     completed: int,
 *     lessonsTotal: int,
 *     thisWeek: int,
 *     titles: array<string, string>,
 *     rows: list<array<string, mixed>>
 * }
 */
final class StudentOverviewCourses
{
    public function __construct(private readonly InsightScope $scope) {}

    /**
     * The live register: the published courses this learner is on, which is what every learner desk lists.
     *
     * @phpstan-return Scope
     */
    public function build(User $user): array
    {
        return $this->shape($user, $this->scope->offerings($user, ReportAudience::Student));
    }

    /**
     * The academic record: every course this learner was registered for, including one the institution has
     * since withdrawn. Released results are read from here, because a withdrawn course cannot un-earn a
     * result that was published while it was open.
     *
     * @phpstan-return Scope
     */
    public function record(User $user): array
    {
        return $this->shape($user, $this->scope->enrolledRecord($user));
    }

    /**
     * @phpstan-return Scope
     */
    private function shape(User $user, Builder $query): array
    {
        $offerings = $query->addSelect('cc.credits', 'c.code as course_code')->get();
        $ids = $offerings->pluck('id')->all();
        $enrolments = $this->enrolments($user, $ids);
        $enrolmentIds = array_values($enrolments);
        $totals = $this->totals($user, $ids);
        $completed = $this->completed($user, $ids, $enrolmentIds);
        $rows = [];
        $codes = [];

        foreach ($offerings as $offering) {
            $code = $offering->course_code ?: ($offering->external_offering_id ?: $offering->id);
            $total = (int) ($totals[$offering->id] ?? 0);
            $done = (int) ($completed[$offering->id] ?? 0);
            $codes[$offering->id] = $code;
            $rows[] = [
                'id' => $offering->id,
                'code' => $code,
                'title' => $offering->title ?: 'Course title pending',
                'progress' => $total === 0 ? 0 : min(100, (int) round(100 * $done / $total)),
                'lessonsCompleted' => $done,
                'lessonsTotal' => $total,
                'href' => route('student.courses.play', $offering->id, false),
            ];
        }

        $credits = $offerings->pluck('credits')->filter(fn ($credit): bool => $credit !== null)
            ->map(fn ($credit): string => (string) $credit)->all();

        return [
            'ids' => $ids,
            'codes' => $codes,
            'enrolments' => $enrolments,
            'enrolmentIds' => $enrolmentIds,
            'units' => DeskPoints::total($credits),
            'completed' => array_sum(array_column($rows, 'lessonsCompleted')),
            'lessonsTotal' => array_sum(array_column($rows, 'lessonsTotal')),
            'thisWeek' => array_sum($this->completed($user, $ids, $enrolmentIds, now()->subDays(7))),
            'titles' => array_column($rows, 'title', 'id'),
            'rows' => $rows,
        ];
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private function enrolments(User $user, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('enrolments as e')
            ->join('students as st', 'st.id', '=', 'e.student_id')
            ->where('st.user_id', $user->id)
            ->where('e.status', EnrolmentStatus::Registered)
            ->whereIn('e.offering_id', $ids)
            ->orderBy('e.offering_id')
            ->pluck('e.id', 'e.offering_id')
            ->all();
    }

    /**
     * The lessons this learner may open in these offerings: unlocked, published and inside the window.
     *
     * @param  list<string>  $ids
     */
    public function lessons(User $user, array $ids): Builder
    {
        return ReportRelease::lesson(
            DB::table('modules as m')
                ->whereIn('m.offering_id', $ids)
                ->whereIn('m.id', LessonAccess::unlocked($user->id))
        );
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, int>
     */
    private function totals(User $user, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->lessons($user, $ids)
            ->groupBy('m.offering_id')
            ->select('m.offering_id', DB::raw('count(*) as aggregate'))
            ->pluck('aggregate', 'offering_id')
            ->all();
    }

    /**
     * @param  list<string>  $ids
     * @param  list<string>  $enrolmentIds
     * @return array<string, int>
     */
    private function completed(User $user, array $ids, array $enrolmentIds, ?Carbon $since = null): array
    {
        if ($enrolmentIds === []) {
            return [];
        }

        return DB::table('lesson_progress as lp')
            ->join('modules as m', 'm.id', '=', 'lp.module_id')
            ->whereIn('lp.enrolment_id', $enrolmentIds)
            ->whereNotNull('lp.completed_at')
            ->when($since !== null, fn (Builder $query): Builder => $query->where('lp.completed_at', '>=', $since))
            ->whereIn('lp.module_id', $this->lessons($user, $ids)->select('m.id'))
            ->groupBy('m.offering_id')
            ->select('m.offering_id', DB::raw('count(*) as aggregate'))
            ->pluck('aggregate', 'offering_id')
            ->all();
    }
}
