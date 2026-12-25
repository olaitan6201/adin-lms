<?php

namespace Tests\Feature\Insights;

use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What the class registers say about this learner's sessions, and the percentage the attendance card prints.
 *
 * A mark recorded against a class the institution called off is not a session anyone attended, so it belongs to
 * neither side of the ratio; the same rule decides which sessions the register lists and downloads.
 */
trait StudentDeskAttendance
{
    /**
     * The card, and the per-course meter the same figure produces: the term running today is the value, the
     * newest ended term is what it is measured against.
     *
     * @param  list<string>  $offeringIds
     * @return array{rate: ?string, change: ?string, changeTone: ?string, changeLabel: string}
     */
    private function attendanceCard(string $login, array $offeringIds): array
    {
        $marks = $this->attendanceMarks($this->demoUser($login), $offeringIds);
        $today = today()->toDateString();
        $current = $marks->filter(fn (object $row): bool => $this->termRuns($row, $today));
        $ended = $this->previousTerm($marks->reject(fn (object $row): bool => $this->termRuns($row, $today)));
        $now = $this->attendanceRate($current);
        $before = $ended === null ? null : $this->attendanceRate($ended);
        $trending = $now !== null && $before !== null;

        return [
            'rate' => $now === null ? null : $now.'%',
            'change' => $trending ? sprintf('%+d', (int) round((float) $now - (float) $before)).'%' : null,
            'changeTone' => $trending ? ($now > $before ? 'up' : ($now < $before ? 'down' : null)) : null,
            'changeLabel' => $trending ? 'vs last semester' : $this->sessions($current->count()),
        ];
    }

    /**
     * @param  list<string>  $offeringIds
     * @return Collection<int, object{status: string, offering: string, term: ?string, starts_on: ?string, ends_on: ?string}>
     */
    private function attendanceMarks(string $learner, array $offeringIds): Collection
    {
        if ($offeringIds === []) {
            return collect();
        }

        return DB::table('attendance as a')
            ->join('classes as cl', 'cl.id', '=', 'a.class_id')
            ->join('offerings as o', 'o.id', '=', 'cl.offering_id')
            ->leftJoin('semesters as t', 't.id', '=', 'o.semester_id')
            ->where('a.user_id', $learner)->whereIn('cl.offering_id', $offeringIds)
            ->where('cl.status', '!=', ClassStatus::Cancelled->value)
            ->get(['a.status', 'cl.offering_id as offering', 't.id as term', 't.starts_on', 't.ends_on']);
    }

    /** @param Collection<int, object> $rows @return ?string the rounded percentage of sessions present */
    private function attendanceRate(Collection $rows): ?string
    {
        if ($rows->count() === 0) {
            return null;
        }

        $present = $rows->where('status', AttendanceStatus::Present->value)->count();

        return (string) round(100 * $present / $rows->count());
    }

    /** A mark whose term is missing or undated belongs to the register the learner is working in now. */
    private function termRuns(object $row, string $today): bool
    {
        if ($row->term === null || $row->starts_on === null || $row->ends_on === null) {
            return true;
        }

        return (string) $row->starts_on <= $today && (string) $row->ends_on >= $today;
    }

    /** @param Collection<int, object> $closed @return ?Collection<int, object> the marks of the newest ended term */
    private function previousTerm(Collection $closed): ?Collection
    {
        $ended = $closed->filter(fn (object $row): bool => $row->ends_on !== null && (string) $row->ends_on < today()->toDateString());

        if ($ended->isEmpty()) {
            return null;
        }

        return $ended->where('term', $ended->sortByDesc(fn (object $row): string => (string) $row->ends_on)->first()->term);
    }

    private function sessions(int $recorded): string
    {
        return $recorded.' '.Str::plural('session', $recorded).' recorded';
    }
}
