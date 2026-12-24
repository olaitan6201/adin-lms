<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\PeerReviewState;
use App\Models\Assignment;
use App\Models\SubmissionFile;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionReview;
use App\Models\SubmissionVersion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * What a lecturer sees of an assignment's peer review: the plan, how far the bookings have got, and the reviewers
 * behind every pseudonym. This is the only read that decodes — a learner's desk runs through PeerReviewReader,
 * which has no route to a reviewer's identity at all.
 *
 * A peer figure never joins a mark here. The desk reports the mean of the reviews written and states whether the
 * plan offers it to the marker, and the mark itself still comes from RecordSubmissionMark.
 *
 * Every script on the desk is read in one pass: the newest revision is ranked in SQL and the authors, files and
 * bookings arrive keyed by version, so a cohort of three hundred scripts costs a fixed number of queries instead of
 * seven per script.
 */
final class PeerReviewDesk
{
    /** @return array<string, mixed> */
    public function read(Assignment $assignment): array
    {
        $plan = $assignment->peerReview();
        $rows = $this->rows($assignment, PeerReviewSettings::closed($plan, $assignment));

        return [
            'peer' => PeerReviewSettings::wire($plan, $assignment),
            'counts' => $this->counts($rows),
            'rows' => $rows,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function rows(Assignment $assignment, bool $closed): array
    {
        $versions = $this->versions($assignment);

        if ($versions->isEmpty()) {
            return [];
        }

        $held = $versions->pluck('id');
        $authors = $this->authors($held);
        $files = $this->files($held);
        $bookings = $this->bookings($held);

        return $versions
            ->map(function (SubmissionVersion $version) use ($assignment, $closed, $authors, $files, $bookings): array {
                $reviews = $bookings[$version->id] ?? collect();

                return [
                    'version' => $version->id,
                    'revision' => $version->revision,
                    'submitted' => $version->submitted_at->toIso8601String(),
                    'late' => $version->submitted_at->gt($assignment->due_at),
                    'authors' => $authors[$version->id] ?? [],
                    'team' => $version->submission->group?->name,
                    'files' => $files[$version->id] ?? [],
                    'reviews' => $reviews->map(fn (SubmissionReview $review): array => $this->review($review, $closed))->values()->all(),
                    'aggregate' => $this->aggregate($reviews),
                ];
            })
            ->values()
            ->all();
    }

    /** One script, one row: the newest revision per submission, ranked by the database instead of by result order. */
    private function versions(Assignment $assignment): Collection
    {
        return SubmissionVersion::newestPerSubmission($assignment->id)
            ->with('submission.group')
            ->get();
    }

    /** @param  Collection<int, string>  $versions  @return array<string, list<string>> */
    private function authors(Collection $versions): array
    {
        return SubmissionRecipient::query()
            ->whereIn('version_id', $versions)
            ->with('enrolment.student:id,matric_number')
            ->orderBy('enrolment_id')
            ->get()
            ->groupBy('version_id')
            ->map(fn (Collection $held): array => $held->pluck('enrolment.student.matric_number')->filter()->values()->all())
            ->all();
    }

    /** @param  Collection<int, string>  $versions  @return array<string, list<string>> */
    private function files(Collection $versions): array
    {
        return SubmissionFile::query()
            ->whereIn('version_id', $versions)
            ->orderBy('file_id')
            ->get(['version_id', 'file_id'])
            ->groupBy('version_id')
            ->map(fn (Collection $held): array => $held->pluck('file_id')->all())
            ->all();
    }

    /** Every booking for the scripts on show, in the order a reviewer is read. @return Collection<string, Collection<int, SubmissionReview>> */
    private function bookings(Collection $versions): Collection
    {
        return SubmissionReview::query()
            ->whereIn('submission_version_id', $versions)
            ->with([
                'reviewer:id,student_id',
                'reviewer.student:id,matric_number',
                'reviewerGroup:id,name',
            ])
            ->orderBy('alias')
            ->get()
            ->groupBy('submission_version_id');
    }

    /** @return array<string, mixed> */
    private function review(SubmissionReview $review, bool $closed): array
    {
        $state = $review->shownState($closed);

        return [
            'id' => $review->id,
            'alias' => $review->aliasLabel(),
            'state' => $state->value,
            'stateLabel' => $state->label(),
            'points' => $review->points === null ? null : DeskPoints::show((string) $review->points),
            'written' => $review->submitted_at?->toIso8601String(),
            'comment' => $review->comment,
            'reviewer' => $this->reviewer($review),
        ];
    }

    /** @return array{matric: string, team: string|null}|null */
    private function reviewer(SubmissionReview $review): ?array
    {
        $team = $review->reviewerGroup?->name;

        if ($review->reviewer !== null) {
            return ['matric' => (string) $review->reviewer->student?->matric_number, 'team' => $team];
        }

        return $team === null ? null : ['matric' => $team, 'team' => $team];
    }

    /**
     * The mean of the reviews actually written, to two places, and how many contributed it. An empty mean is null
     * rather than zero: a script nobody has reviewed yet has no peer figure, and printing 0 would read as one.
     *
     * @param  Collection<int, SubmissionReview>  $reviews
     * @return array{reviews: int, mean: string|null}
     */
    private function aggregate(Collection $reviews): array
    {
        $marks = $reviews
            ->filter(fn (SubmissionReview $review): bool => $review->state === PeerReviewState::Submitted && $review->points !== null)
            ->map(fn (SubmissionReview $review): BigDecimal => BigDecimal::of((string) $review->points));

        if ($marks->isEmpty()) {
            return ['reviews' => 0, 'mean' => null];
        }

        $total = $marks->reduce(fn (BigDecimal $sum, BigDecimal $point): BigDecimal => $sum->plus($point), BigDecimal::zero());

        return [
            'reviews' => $marks->count(),
            'mean' => PercentPoints::of($total->dividedBy($marks->count(), PercentPoints::SCALE, RoundingMode::HalfUp)),
        ];
    }

    /**
     * How far the plan has got. `booked` counts the scripts that have at least one reviewer, which is the figure
     * that shows a lecturer whether the pairing ran; the state counts are the bookings themselves.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function counts(array $rows): array
    {
        $flat = collect($rows)->flatMap(fn (array $row): Collection => collect($row['reviews']));

        return [
            'scripts' => count($rows),
            'booked' => collect($rows)->filter(fn (array $row): bool => $row['reviews'] !== [])->count(),
            'written' => $flat->where('state', PeerReviewState::Submitted->value)->count(),
            'waiting' => $flat->where('state', PeerReviewState::Assigned->value)->count(),
            'declined' => $flat->where('state', PeerReviewState::Declined->value)->count(),
        ];
    }
}
