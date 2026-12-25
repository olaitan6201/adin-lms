<?php

namespace Tests\Feature\Insights;

use App\Enums\EnrolmentStatus;
use App\Enums\Learning\LessonKind;
use App\Enums\OfferingStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The learner's register: which published courses they hold a registered seat in, which lessons of those
 * courses they may open, and how many of those they finished.
 *
 * @see StudentDeskPending, StudentDeskAttendance, StudentDeskPhrases
 */
trait StudentDeskReads
{
    use CampusHandles;

    /**
     * The register lists published courses only; the academic record keeps a seat that was withdrawn, because a
     * result released while the course ran stays earned.
     *
     * @return array{ids: list<string>, codes: array<string, string>, titles: array<string, string>, enrolments: array<string, string>, credits: array<string, string>, units: string}
     */
    private function studentCourses(string $login, bool $record = false): array
    {
        $learner = $this->demoUser($login);
        $query = DB::table('offerings as o')
            ->leftJoin('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->leftJoin('courses as c', 'c.id', '=', 'cc.course_id')
            ->whereIn('o.id', $this->seatHolds($learner))
            ->orderBy('o.external_offering_id')->orderBy('o.id');

        if (! $record) {
            $query->where('o.status', OfferingStatus::Published->value);
        }

        $found = $query->get(['o.id', 'cc.title', 'cc.credits', 'c.code as course_code', 'o.external_offering_id']);
        $codes = $titles = $credits = [];

        foreach ($found as $offering) {
            $codes[$offering->id] = (string) ($offering->course_code ?: ($offering->external_offering_id ?: $offering->id));
            $titles[$offering->id] = $offering->title === null ? 'Course title pending' : (string) $offering->title;

            if ($offering->credits !== null) {
                $credits[$offering->id] = (string) $offering->credits;
            }
        }

        return [
            'ids' => $found->pluck('id')->all(), 'codes' => $codes, 'titles' => $titles,
            'enrolments' => $this->seatIds($learner, $found->pluck('id')->all()),
            'credits' => $credits, 'units' => $this->deskUnits($credits),
        ];
    }

    /** @return list<string> the offerings this learner holds a registered seat in */
    private function seatHolds(string $learner): array
    {
        return DB::table('enrolments as e')->join('students as p', 'p.id', '=', 'e.student_id')
            ->where('p.user_id', $learner)->where('e.status', EnrolmentStatus::Registered->value)
            ->pluck('e.offering_id')->all();
    }

    /** @param list<string> $ids @return array<string, string> enrolment id keyed by offering */
    private function seatIds(string $learner, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('enrolments as e')->join('students as p', 'p.id', '=', 'e.student_id')
            ->where('p.user_id', $learner)->where('e.status', EnrolmentStatus::Registered->value)
            ->whereIn('e.offering_id', $ids)->orderBy('e.offering_id')
            ->pluck('e.id', 'e.offering_id')->mapWithKeys(fn ($id, $offering): array => [(string) $offering => (string) $id])->all();
    }

    /** @return list<string> the lessons of these offerings this learner is allowed to open */
    private function openLessons(string $learner, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('modules as m')->whereIn('m.offering_id', $ids)
            ->where('m.kind', 'not like', LessonKind::DRAFT_PREFIX.'%')
            ->where(fn ($edge): Builder => $edge->whereNull('m.opens_at')->orWhere('m.opens_at', '<=', now()))
            ->where(fn ($edge): Builder => $edge->whereNull('m.closes_at')->orWhere('m.closes_at', '>', now()))
            ->where(fn ($gate): Builder => $gate->whereNull('m.prerequisite_id')->orWhereExists(
                fn ($done): Builder => $done->selectRaw('1')->from('lesson_progress as progress')
                    ->join('enrolments as seat', 'seat.id', '=', 'progress.enrolment_id')
                    ->join('students as person', 'person.id', '=', 'seat.student_id')
                    ->join('modules as prior', 'prior.id', '=', 'progress.module_id')
                    ->whereColumn('prior.offering_id', 'seat.offering_id')
                    ->whereColumn('seat.offering_id', 'm.offering_id')
                    ->whereColumn('progress.module_id', 'm.prerequisite_id')
                    ->where('seat.status', EnrolmentStatus::Registered->value)
                    ->whereNotNull('progress.completed_at')
                    ->where('person.user_id', $learner),
            ))
            ->pluck('m.id')->all();
    }

    /**
     * The lessons the register counts as available and as finished per course, plus the finishes inside the
     * last seven days, which is the trend the lessons card prints.
     *
     * @param  list<string>  $lessons
     * @return array{totals: array<string, int>, done: array<string, int>, week: int}
     */
    private function lessonTally(array $enrolmentIds, array $lessons, array $offeringIds): array
    {
        $totals = $this->tallyModules($lessons, $offeringIds);

        if ($enrolmentIds === [] || $lessons === []) {
            return ['totals' => $totals, 'done' => [], 'week' => 0];
        }

        $finished = fn (bool $recent): Builder => DB::table('lesson_progress as lp')
            ->join('modules as m', 'm.id', '=', 'lp.module_id')
            ->whereIn('lp.enrolment_id', $enrolmentIds)->whereIn('lp.module_id', $lessons)
            ->whereNotNull('lp.completed_at')
            ->when($recent, fn ($q): Builder => $q->where('lp.completed_at', '>=', now()->subDays(7)));

        return [
            'totals' => $totals,
            'done' => $this->keyedCounts($finished(false)->groupBy('m.offering_id')->selectRaw('m.offering_id, count(*) as aggregate')->get()),
            'week' => (int) $finished(true)->count(),
        ];
    }

    /** @param list<string> $lessons @return array<string, int> */
    private function tallyModules(array $lessons, array $offeringIds): array
    {
        if ($lessons === []) {
            return [];
        }

        return $this->keyedCounts(DB::table('modules')->whereIn('id', $lessons)->whereIn('offering_id', $offeringIds)
            ->groupBy('offering_id')->selectRaw('offering_id, count(*) as aggregate')->get());
    }

    /** @param Collection<int, object> $rows @return array<string, int> */
    private function keyedCounts(Collection $rows): array
    {
        return $rows->pluck('aggregate', 'offering_id')->mapWithKeys(fn ($n, $id): array => [(string) $id => (int) $n])->all();
    }
}
