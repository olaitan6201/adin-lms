<?php

namespace App\Services\Assessment;

use App\Enums\EnrolmentStatus;
use App\Models\Assignment;
use App\Models\Enrolment;
use App\Models\GroupMember;
use App\Models\StudyGroup;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionVersion;
use Illuminate\Support\Collection;

/**
 * Who may be booked to review a script, and in which order they are reached.
 *
 * The pool is the offering's own roster, in the shape the assignment was set: a registered enrolment each for
 * individual work, a whole study group each for group work, because a team that shared its answer writes one
 * review. A candidate is refused when it touches the work at all — its own enrolment among the version's frozen
 * recipients, or any member shared with the team that submitted it — so a learner never marks their own script
 * and a group never reviews a group it sits in.
 *
 * Candidates are taken by rotation from the author's own place in the pool, which spreads the load: with two
 * reviewers each, every learner is booked for the next two scripts rather than the whole cohort.
 */
final class PeerReviewPool
{
    /**
     * The parties that may be booked, in a stable order. A candidate carries the enrolments it stands for, and
     * those are what the self-check compares against; an empty team is left out because it cannot write anything.
     *
     * @return list<array{key: string, enrolment: string|null, group: string|null, members: list<string>}>
     */
    public static function candidates(Assignment $assignment): array
    {
        $offering = $assignment->item->gradebook->offering_id;

        if (! $assignment->group_work) {
            return Enrolment::where('offering_id', $offering)
                ->where('status', EnrolmentStatus::Registered)
                ->orderBy('id')
                ->get(['id'])
                ->map(fn (Enrolment $row): array => self::unit($row->id, $row->id, null, [$row->id]))
                ->values()
                ->all();
        }

        $teams = GroupMember::whereIn('enrolment_id', self::roster($offering))
            ->get(['group_id', 'enrolment_id'])
            ->groupBy('group_id');

        return StudyGroup::where('offering_id', $offering)
            ->orderBy('id')
            ->get(['id'])
            ->map(fn (StudyGroup $team): array => self::unit(
                $team->id,
                null,
                $team->id,
                $teams->get($team->id, new Collection)->pluck('enrolment_id')->sort()->values()->all(),
            ))
            ->filter(fn (array $unit): bool => $unit['members'] !== [])
            ->values()
            ->all();
    }

    /**
     * Everyone who stood behind this script. The frozen recipients are the record of who submitted it; the team's
     * current membership is added because a learner moved into the authoring group after the hand-in is still
     * reviewing their own work. Both halves are what a pairing and a write compare against, from one place.
     *
     * @return list<string>
     */
    public static function authors(SubmissionVersion $version): array
    {
        $frozen = SubmissionRecipient::where('version_id', $version->id)->pluck('enrolment_id')->all();
        $team = $version->submission->group_id;
        $current = $team === null ? [] : GroupMember::where('group_id', $team)->pluck('enrolment_id')->all();

        return array_values(array_unique([...$frozen, ...$current]));
    }

    /**
     * The pool ordered by distance from the authoring party's place in it, ties broken on the candidate's key. The
     * author sorts first and is then refused by the membership check, so each script starts at its nearest
     * neighbour and the cohort turns one step along.
     *
     * @param  list<array{key: string, enrolment: string|null, group: string|null, members: list<string>}>  $pool
     * @param  list<string>  $held
     * @return list<array{key: string, enrolment: string|null, group: string|null, members: list<string>}>
     */
    public static function orderedFrom(array $pool, array $held): array
    {
        $size = count($pool);

        if ($size === 0) {
            return [];
        }

        $anchor = self::anchor($pool, $held);

        return collect($pool)
            ->sortBy(fn (array $unit, int $index): string => sprintf(
                '%04d-%s',
                ($index - $anchor + $size) % $size,
                $unit['key'],
            ))
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $members
     * @return array{key: string, enrolment: string|null, group: string|null, members: list<string>}
     */
    private static function unit(string $key, ?string $enrolment, ?string $group, array $members): array
    {
        return ['key' => $key, 'enrolment' => $enrolment, 'group' => $group, 'members' => $members];
    }

    /** @return Collection<int, string> */
    private static function roster(string $offering): Collection
    {
        return Enrolment::where('offering_id', $offering)
            ->where('status', EnrolmentStatus::Registered)
            ->pluck('id');
    }

    /** @param  list<array{key: string, members: list<string>}>  $pool */
    private static function anchor(array $pool, array $held): int
    {
        foreach ($pool as $index => $unit) {
            if (array_intersect($unit['members'], $held) !== []) {
                return $index;
            }
        }

        return 0;
    }
}
