<?php

namespace Database\Seeders;

use App\Enums\Assessment\PeerInfluence;
use App\Enums\Assessment\PeerReviewState;
use App\Enums\EnrolmentStatus;
use App\Models\Assignment;
use App\Models\Enrolment;
use App\Models\SubmissionReview;
use App\Models\SubmissionVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The peer review an assignment has once its lecturer has paired the handed-in work.
 *
 * Both halves are written in the shape the product writes them. The plan goes into the column
 * `PeerReviewSettings::write` owns, and the bookings follow the rule `AssignPeerReviews` applies: two readers per
 * script, taken by rotation from the registered roster, never the author of the work in front of them. The pairing
 * is dated with the last hand-in it took, so any script that arrived afterwards is honestly unbooked and the desk
 * counts it as work with no reviewer yet.
 */
final class DemoPeerReviews
{
    /** The readers each paired script is booked for, blind and advisory — the plan the settings desk opens on. */
    private const READERS = 2;

    /** How long after the pairing the review window shuts, so the seeded round is still live on screen. */
    private const WINDOW_DAYS = 6;

    /**
     * One row per paired script, in the order the work came in: what each reader left. A null figure is a booking
     * its holder has not answered, so the desk shows a written review beside one still outstanding.
     */
    private const FIGURES = [
        ['7.50000000', '6.00000000'],
        ['8.50000000', '9.00000000'],
        ['5.50000000', null],
        ['9.50000000', null],
    ];

    /** The script whose second reader refused the booking rather than leaving it open. */
    private const REFUSAL = 3;

    /** Words a learner leaves beside a peer figure, cycled across the reviews written. */
    private const COMMENTS = [
        'Your steps were easy to follow. I only got lost at the second input because the labels were missing.',
        'The result matched what I got. One line per step would show how you reached it.',
        'It runs, but nothing says what the program is for, so I had to guess the inputs.',
        'Clear trace of the first rule, though the last step looks like it repeats the one before it.',
        'I followed all of it. Naming the variables after what they hold would help the next reader.',
    ];

    public function pair(Assignment $assignment): void
    {
        $scripts = $this->paired($assignment);

        if ($scripts->isEmpty()) {
            return;
        }

        $pairing = $this->pairing($assignment, $scripts);
        $roster = $this->roster($assignment);

        $this->plan($assignment, $pairing);

        foreach ($scripts as $step => $version) {
            $this->book($assignment, $version, $this->readers($roster, $version, $step), $step, $pairing);
        }
    }

    /**
     * The plan as the settings desk stores it: a window that opened with the pairing and shuts a week later, and an
     * advisory influence, which is the answer that keeps a peer figure off the mark ledger.
     */
    private function plan(Assignment $assignment, CarbonImmutable $pairing): void
    {
        $assignment->forceFill([
            'peer_review' => [
                'enabled' => true,
                'reviewers_per_submission' => self::READERS,
                'blind' => true,
                'opens_at' => $pairing->format('Y-m-d H:i:s'),
                'closes_at' => $pairing->addDays(self::WINDOW_DAYS)->format('Y-m-d H:i:s'),
                'influence' => PeerInfluence::Advisory->value,
                'weight' => 0,
            ],
        ])->save();
    }

    /**
     * The newest revision of every handed-in script, oldest hand-in first, capped at the figures above so a script
     * that came in afterwards is left without a booking.
     *
     * @return Collection<int, SubmissionVersion>
     */
    private function paired(Assignment $assignment): Collection
    {
        return SubmissionVersion::whereHas('submission', fn ($query) => $query->where('assignment_id', $assignment->id))
            ->with('submission:id,enrolment_id')
            ->orderByDesc('revision')
            ->get()
            ->unique('submission_id')
            ->sortBy(fn (SubmissionVersion $version): string => (string) $version->submitted_at)
            ->values()
            ->splice(0, count(self::FIGURES))
            ->values();
    }

    /** The instant the round was paired: the deadline, or the last hand-in the pairing took once the work was in. */
    private function pairing(Assignment $assignment, Collection $scripts): CarbonImmutable
    {
        $handIn = CarbonImmutable::parse((string) $scripts->last()->submitted_at);
        $due = CarbonImmutable::parse((string) $assignment->due_at);

        return $handIn->gt($due) ? $handIn : $due;
    }

    /** @return Collection<int, Enrolment> */
    private function roster(Assignment $assignment): Collection
    {
        $assignment->loadMissing('item.gradebook');

        return Enrolment::query()
            ->with('student:id,user_id')
            ->where('offering_id', $assignment->item->gradebook->offering_id)
            ->where('status', EnrolmentStatus::Registered->value)
            ->orderBy('id')
            ->get();
    }

    /**
     * The readers a script is booked to: the roster rotated to the place this script's step marks, so the load
     * spreads across the cohort instead of falling on whoever is first, with the author cut out of the turn.
     *
     * @return list<Enrolment>
     */
    private function readers(Collection $roster, SubmissionVersion $version, int $step): array
    {
        $author = (string) $version->submission->enrolment_id;
        $others = $roster->reject(fn (Enrolment $enrolment): bool => $enrolment->id === $author)->values();

        if ($others->isEmpty()) {
            return [];
        }

        $start = $step * self::READERS % $others->count();
        $turn = $others->slice($start)->concat($others->take($start));

        return $turn->unique('id')->take(self::READERS)->values()->all();
    }

    /**
     * One booking per reader, in the state its figure implies, written under the account the reader actually
     * holds — a review with no author behind it would be a booking the desk cannot decode.
     *
     * @param  list<Enrolment>  $readers
     */
    private function book(Assignment $assignment, SubmissionVersion $version, array $readers, int $step, CarbonImmutable $pairing): void
    {
        foreach ($readers as $seat => $reader) {
            $points = self::FIGURES[$step][$seat] ?? null;
            $state = $this->state($step, $points);
            $acted = $this->acted($pairing, $seat);
            $account = $reader->student?->user_id;

            SubmissionReview::updateOrCreate([
                'submission_version_id' => $version->id,
                'reviewer_enrolment_id' => $reader->id,
            ], [
                'assignment_id' => $assignment->id,
                'alias' => $seat + 1,
                'state' => $state->value,
                'assigned_at' => $pairing,
                'submitted_at' => $state === PeerReviewState::Submitted ? $acted : null,
                'submitted_by' => $state === PeerReviewState::Submitted ? $account : null,
                'declined_at' => $state === PeerReviewState::Declined ? $acted : null,
                'declined_by' => $state === PeerReviewState::Declined ? $account : null,
                'rubric_selections' => [],
                'comment' => $state === PeerReviewState::Submitted
                    ? self::COMMENTS[($step * self::READERS + $seat) % count(self::COMMENTS)]
                    : null,
                'points' => $points,
            ]);
        }
    }

    /** A figure means the reader wrote the review; a blank is still open, except the one booking refused. */
    private function state(int $step, ?string $points): PeerReviewState
    {
        if ($points !== null) {
            return PeerReviewState::Submitted;
        }

        return $step === self::REFUSAL ? PeerReviewState::Declined : PeerReviewState::Assigned;
    }

    /** A reader answered partway along the stretch the pairing opened, and never in the future. */
    private function acted(CarbonImmutable $pairing, int $seat): CarbonImmutable
    {
        $hours = max(1, (int) $pairing->diffInHours(CarbonImmutable::now()) - 1);
        $share = (int) ceil($hours * ($seat + 1) / (self::READERS + 1));

        return $pairing->addHours($share);
    }
}
