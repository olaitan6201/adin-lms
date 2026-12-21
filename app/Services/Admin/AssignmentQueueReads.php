<?php

namespace App\Services\Admin;

use App\Enums\EnrolmentStatus;
use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\Enrolment;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionVersion;
use App\Services\Integrity\OriginalityDeskReads;
use Illuminate\Support\Collection;

/**
 * Batch reads behind the assignment marking queue: submissions, their latest versions, attempt counts,
 * recipients, attached files, scores, originality state and cohort totals for the assignments currently on
 * screen.
 */
final class AssignmentQueueReads
{
    public function __construct(private OriginalityDeskReads $originality) {}

    /**
     * @param  Collection<int, Assignment>  $assignments
     * @return array<string, mixed>
     */
    public function for(Collection $assignments): array
    {
        $submissions = Submission::query()
            ->whereIn('assignment_id', $assignments->pluck('id'))
            ->get(['id', 'assignment_id', 'enrolment_id']);
        $versions = SubmissionVersion::query()
            ->whereIn('submission_id', $submissions->pluck('id'))
            ->get(['id', 'submission_id', 'revision', 'submitted_at', 'receipt', 'body'])
            ->sortByDesc('revision');
        $latest = $versions->unique('submission_id')->keyBy('id');
        $scores = AssessmentScore::query()
            ->whereIn('item_id', $assignments->pluck('item_id'))
            ->whereNotNull('submission_version_id')
            ->get(['item_id', 'enrolment_id', 'submission_version_id', 'points', 'feedback', 'revision', 'released_at']);

        return [
            'submissions' => $submissions->groupBy('assignment_id'),
            'assignmentsOf' => $latest->mapWithKeys(fn (SubmissionVersion $version): array => [
                $version->id => $submissions->firstWhere('id', $version->submission_id)?->assignment_id,
            ]),
            'versionsOf' => $this->latestVersions($submissions, $latest),
            'attempts' => $versions->groupBy('submission_id')->map->count(),
            'recipients' => $this->recipients($latest->keys()),
            'files' => $this->files($latest->keys()),
            'scoredVersions' => $scores->pluck('submission_version_id')->flip(),
            'versionScores' => $scores
                ->sortByDesc('revision')
                ->unique(fn (AssessmentScore $score): string => $score->submission_version_id.'|'.$score->enrolment_id)
                ->groupBy('submission_version_id'),
            'totals' => $this->totals($assignments),
            'originality' => $this->originality->summaries($latest->keys()->all()),
        ];
    }

    /**
     * @param  Collection<int, Submission>  $submissions
     * @param  Collection<string, SubmissionVersion>  $latest
     * @return Collection<string, SubmissionVersion>
     */
    private function latestVersions(Collection $submissions, Collection $latest): Collection
    {
        return $submissions
            ->mapWithKeys(fn (Submission $submission): array => [
                $submission->id => $latest->firstWhere('submission_id', $submission->id),
            ])
            ->filter();
    }

    /** @param Collection<int, string> $versionIds @return Collection<string, Collection<int, SubmissionRecipient>> */
    private function recipients(Collection $versionIds): Collection
    {
        return SubmissionRecipient::query()
            ->whereIn('version_id', $versionIds)
            ->with([
                'enrolment.student:id,user_id,matric_number,source_name',
                'enrolment.student.user:id,full_name',
            ])
            ->get()
            ->groupBy('version_id');
    }

    /** @param Collection<int, string> $versionIds @return Collection<string, Collection<int, SubmissionFile>> */
    private function files(Collection $versionIds): Collection
    {
        return SubmissionFile::query()
            ->whereIn('version_id', $versionIds)
            ->with('file:id,filename,size_bytes')
            ->get()
            ->groupBy('version_id');
    }

    /** @param Collection<int, Assignment> $assignments @return Collection<string, int> */
    private function totals(Collection $assignments): Collection
    {
        return Enrolment::query()
            ->whereIn('offering_id', $assignments->map(fn ($assignment): string => $assignment->item->gradebook->offering_id)->unique())
            ->where('status', EnrolmentStatus::Registered->value)
            ->selectRaw('offering_id, count(*) as total')
            ->groupBy('offering_id')
            ->pluck('total', 'offering_id');
    }
}
