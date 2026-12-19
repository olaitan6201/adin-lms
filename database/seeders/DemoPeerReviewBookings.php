<?php

namespace Database\Seeders;

use App\Enums\Assessment\PeerReviewState;
use App\Enums\EnrolmentStatus;
use App\Models\Assignment;
use App\Models\Enrolment;
use App\Models\SubmissionReview;
use App\Models\SubmissionVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The bookings a paired peer round leaves behind, written in the shape `AssignPeerReviews` and `SubmitPeerReview`
 * write them: two readers per script, taken by rotation from the registered roster, never the author of the work in
 * front of them, each booking in the state its figure implies and written under the account its holder actually
 * holds — a review with no author behind it would be a booking the desk cannot decode.
 */
final class DemoPeerReviewBookings
{
    /** The readers each paired script is booked for, blind and advisory — the plan the settings desk opens on. */
    public const READERS = 2;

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

    /**
     * The scripts the pairing took: the newest revision of each hand-in, oldest work first — the rows the desk
     * lists — capped here so a script that came in afterwards is left without a booking.
     *
     * @return Collection<int, SubmissionVersion>
     */
    public function scripts(Assignment $assignment): Collection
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

    /** The instant the round was paired: the deadline, or the last hand-in it took once the work was in. */
    public function opening(Assignment $assignment, Collection $scripts): CarbonImmutable
    {
        $handIn = CarbonImmutable::parse((string) $scripts->last()->submitted_at);
        $due = CarbonImmutable::parse((string) $assignment->due_at);

        return $handIn->gt($due) ? $handIn : $due;
    }

    /**
     * @param  Collection<int, SubmissionVersion>  $scripts
     */
    public function record(Assignment $assignment, Collection $scripts, CarbonImmutable $pairing): void
    {
        $roster = $this->roster($assignment);

        foreach ($scripts as $step => $version) {
            $this->book($assignment, $version, $this->readers($roster, $version, $step), $step, $pairing);
        }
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
