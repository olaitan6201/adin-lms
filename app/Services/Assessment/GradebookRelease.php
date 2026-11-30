<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\GradebookReleaseState;
use App\Enums\Assessment\ModerationStatus;
use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\GradebookPublication;
use Illuminate\Support\Collection;

/**
 * Classifies a gradebook sheet against the existing release machinery: the latest result revision
 * per registered learner under the book's policy, and the Grade::published() condition every
 * learner surface uses. Release stays defined there; this service only reads it.
 */
final class GradebookRelease
{
    /**
     * Desk header props: release state, pending counts and the newest published version.
     *
     * @return array<string, mixed>
     */
    public function panel(Gradebook $book): array
    {
        $summary = $this->summarise($book);
        $latest = GradebookPublication::with('releasedBy:id,full_name')
            ->where('gradebook_id', $book->id)
            ->latest('version')
            ->first();

        return [
            'state' => $summary['state']->value,
            'learners' => $summary['learners'],
            'awaiting' => $summary['awaiting'],
            'unreleased' => $summary['unreleased'],
            'published' => $latest === null ? null : [
                'version' => $latest->version,
                'by' => $latest->releasedBy?->full_name ?? 'Unknown officer',
                'at' => $latest->released_at->timezone(config('app.timezone'))->format('d M Y, H:i'),
                'results' => $latest->results,
            ],
        ];
    }

    /**
     * @return array{state: GradebookReleaseState, learners: int, awaiting: int, unreleased: int, due: Collection<int, Grade>}
     */
    public function summarise(Gradebook $book): array
    {
        $learners = Enrolment::where('offering_id', $book->offering_id)
            ->where('status', EnrolmentStatus::Registered->value)
            ->orderBy('id')
            ->pluck('id');
        $results = $this->latestResults($book, $learners);
        $released = $this->released($results);
        $approved = $results->filter(fn (Grade $grade): bool => $grade->moderation_status === ModerationStatus::Approved);
        $due = $approved
            ->reject(fn (Grade $grade): bool => $released->contains($grade->id))
            ->sortBy(fn (Grade $grade): string => (string) $grade->enrolment_id)
            ->values();

        return [
            'state' => match (true) {
                $learners->isEmpty() => GradebookReleaseState::NoLearners,
                $learners->count() > $approved->count() => GradebookReleaseState::AwaitingApproval,
                $due->isNotEmpty() => GradebookReleaseState::Ready,
                default => GradebookReleaseState::Released,
            },
            'learners' => $learners->count(),
            'awaiting' => max($learners->count() - $approved->count(), 0),
            'unreleased' => $due->count(),
            'due' => $due,
        ];
    }

    /** @param Collection<int, string> $learners @return Collection<string, Grade> */
    private function latestResults(Gradebook $book, Collection $learners): Collection
    {
        if ($learners->isEmpty()) {
            return collect();
        }

        return Grade::where('policy_id', $book->policy_id)
            ->whereIn('enrolment_id', $learners)
            ->orderByDesc('revision')
            ->get(['id', 'enrolment_id', 'revision', 'grade', 'total_percent', 'moderation_status', 'published_at'])
            ->unique('enrolment_id')
            ->keyBy('enrolment_id');
    }

    /**
     * Release is the domain query the learner sheet endpoint answers with, never a local guess.
     *
     * @param  Collection<string, Grade>  $results
     * @return Collection<int, string>
     */
    private function released(Collection $results): Collection
    {
        if ($results->isEmpty()) {
            return collect();
        }

        return Grade::published()->whereIn('id', $results->pluck('id'))->pluck('id');
    }
}
