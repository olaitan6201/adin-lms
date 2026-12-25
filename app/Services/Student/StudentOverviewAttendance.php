<?php

namespace App\Services\Student;

use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The learner's own attendance register, read from the marks recorded against their classes. A class the
 * institution called off never happened, so the marks saved against it are not sessions the learner attended
 * or missed — the same rule the lecturer register applies to the sessions it lists and the cohort it counts
 * beside them.
 */
final class StudentOverviewAttendance
{
    /**
     * @param  list<string>  $offeringIds
     * @return array{rate: ?string, change: ?string, changeTone: ?string, changeLabel: string}
     */
    public function build(User $user, array $offeringIds): array
    {
        $rows = $this->rows($user, $offeringIds);
        $today = now()->toDateString();
        $current = $rows->filter(fn (object $row): bool => $this->running($row, $today));
        $previous = $this->previousTerm($rows->reject(fn (object $row): bool => $this->running($row, $today)));
        $now = $this->rate($current);
        $before = $previous === null ? null : $this->rate($previous);
        $trending = $now !== null && $before !== null;

        return [
            'rate' => $now === null ? null : $now.'%',
            'change' => $trending ? $this->change($now, $before) : null,
            'changeTone' => $trending ? $this->tone($now, $before) : null,
            'changeLabel' => $trending ? 'vs last semester' : $this->sessions((int) $current->count()),
        ];
    }

    /**
     * @param  list<string>  $offeringIds
     * @return Collection<int, object>
     */
    private function rows(User $user, array $offeringIds): Collection
    {
        if ($offeringIds === []) {
            return collect();
        }

        return DB::table('attendance as a')
            ->join('classes as cl', 'cl.id', '=', 'a.class_id')
            ->join('offerings as o', 'o.id', '=', 'cl.offering_id')
            ->leftJoin('semesters as t', 't.id', '=', 'o.semester_id')
            ->where('a.user_id', $user->id)
            ->whereIn('cl.offering_id', $offeringIds)
            ->where('cl.status', '!=', ClassStatus::Cancelled->value)
            ->get(['a.status', 't.id as term', 't.starts_on', 't.ends_on']);
    }

    /** A class with no term attached belongs to the register the learner is working in now. */
    private function running(object $row, string $today): bool
    {
        if ($row->term === null || $row->starts_on === null || $row->ends_on === null) {
            return true;
        }

        return Carbon::parse($row->starts_on)->toDateString() <= $today
            && Carbon::parse($row->ends_on)->toDateString() >= $today;
    }

    /** @param Collection<int, object> $rows @return ?Collection<int, object> */
    private function previousTerm(Collection $closed): ?Collection
    {
        $ended = $closed->filter(fn (object $row): bool => $row->ends_on !== null
            && Carbon::parse($row->ends_on)->toDateString() < now()->toDateString());

        if ($ended->isEmpty()) {
            return null;
        }

        $term = $ended->sortByDesc(fn (object $row): string => (string) $row->ends_on)->first()->term;

        return $ended->where('term', $term)->values();
    }

    /** @param Collection<int, object> $rows */
    private function rate(Collection $rows): ?string
    {
        $recorded = (int) $rows->count();

        if ($recorded === 0) {
            return null;
        }

        $present = (int) $rows->where('status', AttendanceStatus::Present->value)->count();

        return (string) round(100 * $present / $recorded);
    }

    private function change(?string $current, ?string $previous): ?string
    {
        if ($current === null || $previous === null) {
            return null;
        }

        return sprintf('%+d', (int) round((float) $current - (float) $previous)).'%';
    }

    private function tone(?string $current, ?string $previous): ?string
    {
        if ($current === null || $previous === null) {
            return null;
        }

        return match (true) {
            (float) $current > (float) $previous => 'up',
            (float) $current < (float) $previous => 'down',
            default => null,
        };
    }

    private function sessions(int $recorded): string
    {
        return $recorded.' '.Str::plural('session', $recorded).' recorded';
    }
}
