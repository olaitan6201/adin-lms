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
        $versions = SubmissionVersion::whereHas('submission', fn ($q) => $q->where('assignment_id', $assignment->id))
            ->with('submission.group')
            ->orderByDesc('revision')
            ->get()
            ->unique('submission_id')
            ->sortBy(fn (SubmissionVersion $version): string => (string) $version->submission_id)
            ->values();

        return $versions->map(fn (SubmissionVersion $version): array => [
            'version' => $version->id,
            'revision' => $version->revision,
            'submitted' => $version->submitted_at->toIso8601String(),
            'late' => $version->submitted_at->gt($assignment->due_at),
            'authors' => $this->authors($version),
            'team' => $version->submission->group?->name,
            'files' => $this->files($version),
            'reviews' => $this->reviews($version, $closed),
            'aggregate' => $this->aggregate($version),
        ])->values()->all();
    }

    /** @return list<string> */
    private function authors(SubmissionVersion $version): array
    {
        return SubmissionRecipient::where('version_id', $version->id)
            ->with('enrolment.student:id,matric_number')
            ->get()
            ->pluck('enrolment.student.matric_number')
            ->filter()
            ->values()
            ->all();
    }

    /** @return list<string> */
    private function files(SubmissionVersion $version): array
    {
        return SubmissionFile::where('version_id', $version->id)->pluck('file_id')->all();
    }

    /**
     * Every booking for this script, in the order the reviewer is read: the pseudonym, its state, and the roster
     * row behind it. `reviewer` is null only where a booking was never made, and a team booking names the team and
     * the members who may write it.
     *
     * @return list<array<string, mixed>>
     */
    private function reviews(SubmissionVersion $version, bool $closed): array
    {
        return SubmissionReview::where('submission_version_id', $version->id)
            ->with([
                'reviewer:id,student_id',
                'reviewer.student:id,matric_number',
                'reviewerGroup:id,name',
            ])
            ->orderBy('alias')
            ->get()
            ->map(fn (SubmissionReview $review): array => [
                'id' => $review->id,
                'alias' => $review->aliasLabel(),
                'state' => $review->shownState($closed)->value,
                'stateLabel' => $review->shownState($closed)->label(),
                'points' => $review->points === null ? null : DeskPoints::show((string) $review->points),
                'written' => $review->submitted_at?->toIso8601String(),
                'comment' => $review->comment,
                'reviewer' => $this->reviewer($review),
            ])
            ->values()
            ->all();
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
     * @return array{reviews: int, mean: string|null}
     */
    private function aggregate(SubmissionVersion $version): array
    {
        $marks = SubmissionReview::where('submission_version_id', $version->id)
            ->where('state', PeerReviewState::Submitted->value)
            ->whereNotNull('points')
            ->pluck('points')
            ->map(fn ($points): BigDecimal => BigDecimal::of((string) $points));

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
