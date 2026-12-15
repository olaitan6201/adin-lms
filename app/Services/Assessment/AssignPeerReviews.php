<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Enums\Assessment\PeerReviewState;
use App\Enums\EnrolmentStatus;
use App\Models\Assignment;
use App\Models\Enrolment;
use App\Models\GroupMember;
use App\Models\StudyGroup;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionReview;
use App\Models\SubmissionVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Books reviewers onto the work that has been handed in.
 *
 * The pool is the offering's own roster, in the shape the assignment was set: a registered enrolment each for
 * individual work, a whole study group each for group work, because a team that shared its answer writes one
 * review. A candidate is refused when it touches the work at all — its own enrolment among the version's frozen
 * recipients, or any member shared with the team that submitted it — so a learner never marks their own script
 * and a group never reviews a group it sits in.
 *
 * Candidates are taken by rotation from the author's own place in the pool, which spreads the load: with two
 * reviewers each, every learner is booked for the next two scripts rather than the whole cohort. Running it
 * again fills gaps only, never duplicates a booking and never disturbs a review already written.
 */
final class AssignPeerReviews
{
    public function __construct(private ScoreLedger $ledger) {}

    /**
     * @return array{booked: int, short: list<string>} `short` names the submissions that could not be filled
     */
    public function run(Assignment $assignment, User $actor): array
    {
        return DB::transaction(function () use ($actor, $assignment): array {
            $plan = PeerReviewSettings::plan($assignment);
            $locked = Assignment::lockForUpdate()->findOrFail($assignment->id);
            $pool = $this->pool($locked);
            $booked = 0;
            $short = [];

            foreach ($this->work($locked) as $version) {
                $filled = $this->fill($locked, $version, $pool, $plan['reviewers']);

                $booked += $filled['booked'];

                if ($filled['short']) {
                    $short[] = $version->id;
                }
            }

            $this->expire($locked, $plan);
            $this->ledger->audit(AssessmentEvent::PeerReviewAssigned, $locked, $actor->id, [
                'booked' => $booked,
                'short' => count($short),
                'reviewers' => $plan['reviewers'],
            ]);

            return ['booked' => $booked, 'short' => $short];
        });
    }

    /**
     * The parties that may be booked, in a stable order. A candidate carries the enrolments it stands for, and
     * those are what the self-check compares against; an empty team is left out because it cannot write anything.
     *
     * @return list<array{key: string, enrolment: string|null, group: string|null, members: list<string>}>
     */
    private function pool(Assignment $assignment): array
    {
        $offering = $assignment->item->gradebook->offering_id;

        if (! $assignment->group_work) {
            return Enrolment::where('offering_id', $offering)
                ->where('status', EnrolmentStatus::Registered)
                ->orderBy('id')
                ->get(['id'])
                ->map(fn (Enrolment $row): array => $this->unit($row->id, $row->id, null, [$row->id]))
                ->values()
                ->all();
        }

        $teams = GroupMember::whereIn('enrolment_id', $this->roster($offering))
            ->get(['group_id', 'enrolment_id'])
            ->groupBy('group_id');

        return StudyGroup::where('offering_id', $offering)
            ->orderBy('id')
            ->get(['id'])
            ->map(fn (StudyGroup $team): array => $this->unit(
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
     * @param  list<string>  $members
     * @return array{key: string, enrolment: string|null, group: string|null, members: list<string>}
     */
    private function unit(string $key, ?string $enrolment, ?string $group, array $members): array
    {
        return ['key' => $key, 'enrolment' => $enrolment, 'group' => $group, 'members' => $members];
    }

    /** @return Collection<int, string> */
    private function roster(string $offering): Collection
    {
        return Enrolment::where('offering_id', $offering)
            ->where('status', EnrolmentStatus::Registered)
            ->pluck('id');
    }

    /**
     * One row per handed-in script: the newest revision of each submission, because a reviewer is booked against
     * the work the learner last stood behind, ordered by submission so the pairing is the same whichever order
     * the queries returned in.
     *
     * @return list<SubmissionVersion>
     */
    private function work(Assignment $assignment): array
    {
        return SubmissionVersion::whereHas('submission', fn ($q) => $q->where('assignment_id', $assignment->id))
            ->with('submission')
            ->orderByDesc('revision')
            ->get()
            ->unique('submission_id')
            ->sortBy(fn (SubmissionVersion $version): string => (string) $version->submission_id)
            ->values()
            ->all();
    }

    /**
     * @param  list<array{key: string, enrolment: string|null, group: string|null, members: list<string>}>  $pool
     * @return array{booked: int, short: bool}
     */
    private function fill(Assignment $assignment, SubmissionVersion $version, array $pool, int $want): array
    {
        $held = self::authors($version);
        $booked = $this->bookings($version);
        $needed = max(0, $want - $booked->filter(fn (SubmissionReview $row): bool => $row->state->covers())->count());
        $next = 1 + (int) $booked->max('alias');
        $made = 0;

        foreach ($this->rotation($version, $pool, $held) as $unit) {
            if ($needed === 0) {
                break;
            }

            if ($this->engaged($booked, $unit) || array_intersect($unit['members'], $held) !== []) {
                continue;
            }

            SubmissionReview::forceCreate([
                'assignment_id' => $assignment->id,
                'submission_version_id' => $version->id,
                'reviewer_enrolment_id' => $unit['enrolment'],
                'reviewer_group_id' => $unit['group'],
                'alias' => $next++,
                'state' => PeerReviewState::Assigned->value,
                'assigned_at' => now(),
            ]);
            $needed--;
            $made++;
        }

        return ['booked' => $made, 'short' => $needed > 0];
    }

    /** @param  Collection<int, SubmissionReview>  $booked */
    private function engaged(Collection $booked, array $unit): bool
    {
        if ($unit['group'] !== null) {
            return $booked->contains(fn (SubmissionReview $row) => $row->reviewer_group_id === $unit['group']);
        }

        return $booked->contains(fn (SubmissionReview $row) => $row->reviewer_enrolment_id === $unit['enrolment']);
    }

    /** @return Collection<int, SubmissionReview> */
    private function bookings(SubmissionVersion $version): Collection
    {
        return SubmissionReview::where('submission_version_id', $version->id)
            ->get(['id', 'alias', 'state', 'reviewer_enrolment_id', 'reviewer_group_id']);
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
    private function rotation(SubmissionVersion $version, array $pool, array $held): array
    {
        $size = count($pool);

        if ($size === 0) {
            return [];
        }

        $anchor = $this->anchor($pool, $held);

        return collect($pool)
            ->sortBy(fn (array $unit, int $index): string => sprintf(
                '%04d-%s',
                ($index - $anchor + $size) % $size,
                $unit['key'],
            ))
            ->values()
            ->all();
    }

    /** @param  list<array{key: string, members: list<string>}>  $pool */
    private function anchor(array $pool, array $held): int
    {
        foreach ($pool as $index => $unit) {
            if (array_intersect($unit['members'], $held) !== []) {
                return $index;
            }
        }

        return 0;
    }

    /**
     * A booking whose window has shut is closed on the record rather than left looking outstanding, so the lecturer
     * reads the shortfall they actually have instead of work that will never arrive.
     *
     * @param  array<string, mixed>  $plan
     */
    private function expire(Assignment $assignment, array $plan): void
    {
        $now = CarbonImmutable::now(config('app.timezone'));

        if (PeerReviewSettings::open($plan, $now, $assignment)) {
            return;
        }

        SubmissionReview::where('assignment_id', $assignment->id)
            ->where('state', PeerReviewState::Assigned->value)
            ->update(['state' => PeerReviewState::Expired->value]);
    }
}
