<?php

namespace Tests\Feature\Insights;

use App\Enums\EnrolmentStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The cohort tables recounted from the departmental campus: each row is built from the tables the fixture
 * wrote, with the seat, visit, register and released-mark rules applied in plain reads rather than the report's
 * grouped queries, so a table that drops an offering, counts a withdrawn seat, credits an unvisited lesson or
 * averages an unreleased score disagrees with this oracle. The caller supplies DepartmentalQueries for the scope.
 */
trait DepartmentalCohortQueries
{
    /**
     * @return list<list<string|int>> one line per department of the scope, then the scope total
     */
    private function completionRows(?string $faculty, string $total): array
    {
        $rows = [];
        foreach ($this->units($faculty) as $unit) {
            $rows[] = $this->completionRow($unit, $this->offerings($faculty, $unit), $this->seated($faculty, $unit));
        }

        $rows[] = $this->completionRow($total, $this->offerings($faculty), $this->seated($faculty));

        return $rows;
    }

    /**
     * @param  Collection<int, object>  $offerings  every offering the line covers, seated or not
     * @param  Collection<int, object>  $seats  the registered seats held against those offerings
     * @return list<string|int>
     */
    private function completionRow(string $label, Collection $offerings, Collection $seats): array
    {
        $completed = $seats->whereNotNull('completed_at')->count();

        return [$label, $offerings->count(), $seats->count(), $completed, $this->rate($completed, $seats->count())];
    }

    /** @return list<list<string|int>> one line per offering, its registrations beside the lessons they visited */
    private function engagementRows(?string $faculty): array
    {
        $rows = [];
        foreach ($this->offerings($faculty) as $offering) {
            $seats = $this->seated($faculty, null, (string) $offering->id);
            $visits = $this->lessonVisits((string) $offering->id);
            $engaged = $visits->pluck('enrolment')->unique()->count();
            $label = $offering->external_offering_id ?? $offering->title ?? $offering->id;
            $rows[] = [$label, $seats->count(), $engaged, $visits->count(), $this->rate($engaged, $seats->count())];
        }

        return $rows;
    }

    /** @return list<list<string|int>> one line per class, with its register tallied against the cohort */
    private function attendanceRows(?string $faculty): array
    {
        $rows = [];
        foreach ($this->offerings($faculty) as $offering) {
            $seats = $this->seated($faculty, null, (string) $offering->id);
            foreach ($this->classesOf((string) $offering->id) as $class) {
                $marks = DB::table('attendance')->where('class_id', $class->id)->whereIn('user_id', $seats->pluck('user'))
                    ->get(['status']);
                $rows[] = [$offering->external_offering_id, $class->title, $this->tally($marks, 'present'),
                    $this->tally($marks, 'absent'), $this->tally($marks, 'excused'), $seats->count() - $marks->count()];
            }
        }

        return $rows;
    }

    /** @return list<list<string|int>> one line per examination, averaged over each seat's released mark only */
    private function examinationRows(?string $faculty): array
    {
        $rows = [];
        foreach ($this->papers($faculty) as $paper) {
            $points = $this->releasedPoints($paper);
            $mean = $points === [] ? '—' : number_format(array_sum($points) / count($points), 2, '.', '');
            $rows[] = [$paper->external_offering_id, $paper->title, count($points), $mean, (string) $paper->maximum_score];
        }

        return $rows;
    }

    /** @return Builder the registered seats of the scope, one row per seat, labelled with its department */
    private function members(?string $faculty): Builder
    {
        return DB::table('enrolments as e')->join('students as p', 'p.id', '=', 'e.student_id')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')->join('offerings as o', 'o.id', '=', 'e.offering_id')
            ->leftJoin('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->leftJoin('courses as c', 'c.id', '=', 'cc.course_id')
            ->leftJoin('departments as d', 'd.id', '=', 'c.department_id')
            ->where('e.status', EnrolmentStatus::Registered->value)
            ->whereIn('e.offering_id', $this->scope($faculty)->select('o.id'))
            ->selectRaw('e.id as enrolment, e.offering_id as offering, e.completed_at, u.id as user, '
                ."coalesce(d.code, 'Unassigned') as unit");
    }

    /** @return Collection<int, object> the seats of one department, or of one offering, of the scope */
    private function seated(?string $faculty, ?string $unit = null, ?string $offering = null): Collection
    {
        return $this->members($faculty)->when($unit, fn (Builder $q): Builder => $q
            ->whereRaw('coalesce(d.code, ?) = ?', ['Unassigned', $unit]))
            ->when($offering, fn (Builder $q): Builder => $q->where('o.id', $offering))->get();
    }

    /** @return Collection<int, object> the visits that belong to one offering's own lessons */
    private function lessonVisits(string $offering): Collection
    {
        return DB::table('lesson_progress as lp')->join('modules as m', 'm.id', '=', 'lp.module_id')
            ->join('enrolments as e', 'e.id', '=', 'lp.enrolment_id')
            ->where('m.offering_id', $offering)->where('e.offering_id', $offering)
            ->where('e.status', EnrolmentStatus::Registered->value)->whereNotNull('lp.last_seen')
            ->select('e.id as enrolment')->get();
    }

    /** @return Collection<int, object> the classes of one offering, in the order the register table prints them */
    private function classesOf(string $offering): Collection
    {
        return DB::table('classes')->where('offering_id', $offering)->orderBy('title')->orderBy('id')->get(['id', 'title']);
    }

    /**
     * @return Collection<int, object> every examination item of the scope with the offering it belongs to
     */
    private function papers(?string $faculty): Collection
    {
        return $this->scope($faculty)->join('gradebooks as b', 'b.offering_id', '=', 'o.id')
            ->join('assessment_items as i', 'i.gradebook_id', '=', 'b.id')
            ->join('examinations as x', 'x.item_id', '=', 'i.id')
            ->select('o.id as offering', 'o.external_offering_id', 'i.id as item', 'i.title', 'i.maximum_score')
            ->orderBy('o.external_offering_id')->orderBy('i.title')->orderBy('i.id')->get();
    }

    /**
     * @return list<int> the newest released mark of every seat that holds one, which is what the mean averages
     */
    private function releasedPoints(object $paper): array
    {
        $scores = DB::table('assessment_scores as sc')->join('enrolments as e', 'e.id', '=', 'sc.enrolment_id')
            ->join('students as p', 'p.id', '=', 'e.student_id')->where('sc.item_id', $paper->item)
            ->where('sc.released_at', '<=', now())->where('e.status', EnrolmentStatus::Registered->value)
            ->select('sc.enrolment_id as enrolment', 'sc.revision', 'sc.points')->get();
        $newest = [];
        foreach ($scores as $score) {
            $held = $newest[$score->enrolment] ?? null;
            if ($held === null || $score->revision > $held->revision) {
                $newest[$score->enrolment] = $score;
            }
        }

        return array_map(fn (object $score): int => (int) $score->points, array_values($newest));
    }

    private function tally(Collection $marks, string $status): int
    {
        return $marks->where('status', $status)->count();
    }

    /**
     * @return list<string> the departments holding an offering of the scope, in the order the rollup prints them
     */
    private function units(?string $faculty): array
    {
        return $this->scope($faculty)->selectRaw('coalesce(d.code, ?) as unit', ['Unassigned'])->distinct()
            ->orderBy('unit')->pluck('unit')->all();
    }

    /** @return Collection<int, object> the offerings of the scope, optionally of one department */
    private function offerings(?string $faculty, ?string $unit = null): Collection
    {
        return $this->scope($faculty)
            ->when($unit, fn (Builder $q): Builder => $q->whereRaw('coalesce(d.code, ?) = ?', ['Unassigned', $unit]))
            ->select('o.id', 'o.external_offering_id', 'cc.title')
            ->orderBy('o.external_offering_id')->orderBy('o.id')->get();
    }

    private function rate(int $count, int $denominator): string
    {
        return $denominator === 0 ? '—' : number_format(100 * $count / $denominator, 2).'%';
    }
}
