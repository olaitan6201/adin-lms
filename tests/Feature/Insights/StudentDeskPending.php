<?php

namespace Tests\Feature\Insights;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The assignments the learner still owes: an assignment counts against them while its window is open and no
 * submission names their seat as a recipient.
 */
trait StudentDeskPending
{
    /**
     * @param  list<string>  $offeringIds
     * @param  list<string>  $enrolmentIds
     * @param  array<string, string>  $codes
     * @return array{rows: list<array<string, mixed>>, count: int, note: string}
     */
    private function pendingAssignments(array $offeringIds, array $enrolmentIds, array $codes): array
    {
        if ($offeringIds === [] || $enrolmentIds === []) {
            return ['rows' => [], 'count' => 0, 'note' => 'Nothing outstanding'];
        }

        $found = DB::table('assignments as a')
            ->join('assessment_items as i', 'i.id', '=', 'a.item_id')
            ->join('gradebooks as b', 'b.id', '=', 'i.gradebook_id')
            ->whereIn('b.offering_id', $offeringIds)
            ->where('a.opens_at', '<=', now())->where('a.closes_at', '>', now())
            ->whereNotExists(fn (Builder $filed): Builder => $filed->from('submissions as sub')
                ->join('submission_versions as v', 'v.submission_id', '=', 'sub.id')
                ->join('submission_recipients as r', 'r.version_id', '=', 'v.id')
                ->whereIn('r.enrolment_id', $enrolmentIds)->whereColumn('sub.assignment_id', 'a.id'))
            ->orderBy('a.due_at')->orderBy('a.id')
            ->get(['a.id', 'i.title', 'a.due_at', 'a.group_work', 'a.late_policy', 'b.offering_id']);

        return $this->pendingShape($found, $codes, $this->groupSizes($enrolmentIds));
    }

    /**
     * @param  Collection<int, object>  $found
     * @param  array<string, string>  $codes
     * @param  array<string, int>  $sizes
     * @return array{rows: list<array<string, mixed>>, count: int, note: string}
     */
    private function pendingShape(Collection $found, array $codes, array $sizes): array
    {
        $rows = $found->map(fn (object $row): array => $this->pendingRow($row, $codes, $sizes))->values()->all();
        $soon = array_values(array_filter($rows, fn (array $row): bool => $row['dueAt'] >= now()->startOfDay()->getTimestamp()));
        $week = array_values(array_filter($soon, fn (array $row): bool => $row['dueAt'] <= now()->startOfDay()->addDays(7)->getTimestamp()));

        return [
            'rows' => array_map(fn (array $row): array => collect($row)->except('dueAt')->all(), $rows),
            'count' => count($rows),
            'note' => $this->pendingNote(count($rows), $soon, $week),
        ];
    }

    /**
     * A group task reads as the group that has to file it; otherwise a task due within three days — or one
     * already past its hour whose policy still lets it in — is overdue, and the rest have simply not begun.
     *
     * @param  array<string, string>  $codes
     * @param  array<string, int>  $sizes
     * @return array<string, mixed>
     */
    private function pendingRow(object $assignment, array $codes, array $sizes): array
    {
        $due = Carbon::parse($assignment->due_at)->timezone(config('app.timezone'));
        $group = $assignment->group_work ? (int) ($sizes[$assignment->offering_id] ?? 0) : 0;
        $state = match (true) {
            $group > 0 => 'Group of '.$group,
            $due->lte(now()->addDays(3)) => 'Not submitted',
            $due->isPast() && (($this->lateAllows((string) $assignment->late_policy))) => 'Not submitted',
            default => 'Not started',
        };

        return [
            'id' => (string) $assignment->id,
            'title' => (string) $assignment->title,
            'code' => $codes[$assignment->offering_id] ?? 'Course',
            'due' => $due->format('j M, H:i'),
            'dueAt' => $due->getTimestamp(),
            'state' => $state,
            'tone' => match ($state) {
                'Not submitted' => 'amber',
                'Not started' => 'slate',
                default => 'sky',
            },
        ];
    }

    /** @param list<string> $seats Whether one of these seats has filed this assignment. */
    private function seatFiled(string $assignment, array $seats): bool
    {
        return DB::table('submissions as sub')->join('submission_versions as v', 'v.submission_id', '=', 'sub.id')
            ->join('submission_recipients as r', 'r.version_id', '=', 'v.id')
            ->where('sub.assignment_id', $assignment)->whereIn('r.enrolment_id', $seats)->exists();
    }

    /** Whether the stored late policy still admits a submission after the hour. */
    private function lateAllows(string $policy): bool
    {
        return (json_decode($policy, true)['allow'] ?? false) === true;
    }

    /** @param list<string> $enrolmentIds @return array<string, int> members of the learner's study group, per offering */
    private function groupSizes(array $enrolmentIds): array
    {
        $sizes = DB::table('study_groups as sg')
            ->join('group_members as mate', 'mate.group_id', '=', 'sg.id')
            ->whereIn('sg.id', fn (Builder $pick): Builder => $pick->select('mate_of.group_id')
                ->from('group_members as mate_of')->whereIn('mate_of.enrolment_id', $enrolmentIds))
            ->groupBy('sg.offering_id')->selectRaw('sg.offering_id, count(*) as aggregate')->get();

        return $this->keyedCounts($sizes);
    }

    /** @return string the pending tile's secondary line */
    private function pendingNote(int $total, array $soon, array $week): string
    {
        if ($total === 0) {
            return 'Nothing outstanding';
        }

        if ($soon === []) {
            return $total.' past due';
        }

        if ($week === []) {
            return $total.' due later';
        }

        $days = (int) now()->startOfDay()->diffInDays(
            Carbon::createFromTimestamp($week[0]['dueAt'])->startOfDay(), false,
        );

        return $days <= 0
            ? count($week).' due today'
            : count($week).' due in '.$days.' '.Str::plural('day', $days);
    }
}
