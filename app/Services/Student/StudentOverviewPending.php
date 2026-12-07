<?php

namespace App\Services\Student;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Assignments this learner still owes, mirroring the insights agenda's anti-join.
 *
 * @phpstan-type ScopeShape array{ids: list<string>, codes: array<string, string>, enrolmentIds: list<string>}
 */
final class StudentOverviewPending
{
    private const SHOW = 6;

    /**
     * @param  ScopeShape  $courses
     * @return array{rows: list<array<string, mixed>>, count: int, note: string}
     */
    public function build(array $courses): array
    {
        if ($courses['ids'] === []) {
            return ['rows' => [], 'count' => 0, 'note' => 'Nothing outstanding'];
        }

        $found = $this->rows($courses, $this->groupSizes($courses));

        return [
            'rows' => array_slice(array_map($this->strip(...), $found), 0, self::SHOW),
            'count' => count($found),
            'note' => $this->note($found),
        ];
    }

    /**
     * @param  ScopeShape  $courses
     * @param  array<string, int>  $sizes
     * @return list<array<string, mixed>>
     */
    private function rows(array $courses, array $sizes): array
    {
        return DB::table('assignments as a')
            ->join('assessment_items as i', 'i.id', '=', 'a.item_id')
            ->join('gradebooks as b', 'b.id', '=', 'i.gradebook_id')
            ->whereIn('b.offering_id', $courses['ids'])
            ->where('a.opens_at', '<=', now())
            ->where('a.closes_at', '>', now())
            ->whereNotExists(function ($query) use ($courses): void {
                $query->from('submissions as sub')
                    ->join('submission_versions as v', 'v.submission_id', '=', 'sub.id')
                    ->join('submission_recipients as r', 'r.version_id', '=', 'v.id')
                    ->whereIn('r.enrolment_id', $courses['enrolmentIds'])
                    ->whereColumn('sub.assignment_id', 'a.id');
            })
            ->orderBy('a.due_at')
            ->orderBy('a.id')
            ->get(['a.id', 'i.title', 'a.due_at', 'a.group_work', 'a.late_policy', 'b.offering_id'])
            ->map(fn (object $row): array => $this->row($row, $courses, $sizes))
            ->all();
    }

    /**
     * @param  array<string, int>  $sizes
     * @param  ScopeShape  $courses
     * @return array<string, mixed>
     */
    private function row(object $assignment, array $courses, array $sizes): array
    {
        $due = Carbon::parse($assignment->due_at)->timezone(config('app.timezone'));
        $late = json_decode((string) $assignment->late_policy, true)['allow'] ?? false;
        $size = $assignment->group_work ? ((int) ($sizes[$assignment->offering_id] ?? 0)) : 0;
        $state = match (true) {
            $size > 0 => 'Group of '.$size,
            $due->lte(now()->addDays(3)) || ($due->isPast() && $late === true) => 'Not submitted',
            default => 'Not started',
        };

        return [
            'id' => (string) $assignment->id,
            'title' => (string) $assignment->title,
            'code' => $courses['codes'][$assignment->offering_id] ?? 'Course',
            'due' => $due->format('j M, H:i'),
            'dueAt' => $due->getTimestamp(),
            'state' => $state,
            'tone' => match ($state) {
                'Not submitted' => 'amber',
                'Not started' => 'slate',
                default => 'sky',
            },
            'href' => route('assignments.show', $assignment->id, false),
        ];
    }

    /**
     * The sort key behind the tile note never reaches the page.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function strip(array $row): array
    {
        return collect($row)->except('dueAt')->all();
    }

    /**
     * How large this learner's own study group is in each offering.
     *
     * @param  ScopeShape  $courses
     * @return array<string, int>
     */
    private function groupSizes(array $courses): array
    {
        if ($courses['enrolmentIds'] === []) {
            return [];
        }

        return DB::table('study_groups as sg')
            ->join('group_members as mate', 'mate.group_id', '=', 'sg.id')
            ->whereIn('sg.id', function ($query) use ($courses): void {
                $query->select('own.group_id')
                    ->from('group_members as own')
                    ->whereIn('own.enrolment_id', $courses['enrolmentIds']);
            })
            ->groupBy('sg.offering_id')
            ->select('sg.offering_id', DB::raw('count(*) as aggregate'))
            ->pluck('aggregate', 'sg.offering_id')
            ->map(fn ($count): int => (int) $count)
            ->all();
    }

    /**
     * The tile's secondary line: the soonest real pressure, or an honest empty phrase.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function note(array $rows): string
    {
        if ($rows === []) {
            return 'Nothing outstanding';
        }

        $now = Carbon::now()->startOfDay();
        $soon = array_values(array_filter($rows, fn (array $row): bool => $row['dueAt'] >= $now->getTimestamp()));

        if ($soon === []) {
            return count($rows).' past due';
        }

        $week = array_values(array_filter($soon, fn (array $row): bool => $row['dueAt'] <= $now->copy()->addDays(7)->getTimestamp()));

        if ($week === []) {
            return count($rows).' due later';
        }

        $days = (int) $now->diffInDays(Carbon::createFromTimestamp($week[0]['dueAt'])->startOfDay(), false);

        return $days <= 0
            ? count($week).' due today'
            : count($week).' due in '.$days.' '.Str::plural('day', $days);
    }
}
