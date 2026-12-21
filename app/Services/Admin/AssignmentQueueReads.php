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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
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
            ->get(['id', 'assignment_id', 'enrolment_id'])->keyBy('id');
        [$latest, $attempts] = $this->crowned($submissions->keys());
        $scores = $this->newestScores($assignments);

        return [
            'submissions' => $submissions->groupBy('assignment_id'),
            'assignmentsOf' => $latest->mapWithKeys(fn (SubmissionVersion $version): array => [
                $version->id => $submissions->get($version->submission_id)?->assignment_id,
            ]),
            'versionsOf' => $latest->keyBy('submission_id'),
            'attempts' => $attempts,
            'recipients' => $this->recipients($latest->keys()),
            'files' => $this->files($latest->keys()),
            'scoredVersions' => $scores->pluck('submission_version_id')->flip(),
            'versionScores' => $scores->groupBy('submission_version_id'),
            'totals' => $this->totals($assignments),
            'originality' => $this->originality->summaries($latest->keys()->all()),
        ];
    }

    /**
     * The newest version of each submission beside how many attempts it has taken. The queue shows one version per
     * submission and counts the rest, so the superseded bodies are read as a grouped maximum and a count in SQL
     * rather than carried to the desk to be thrown away by the bucketful.
     *
     * @param  Collection<int, string>  $submissionIds
     * @return array{0: Collection<string, SubmissionVersion>, 1: Collection<string, int>}
     */
    private function crowned(Collection $submissionIds): array
    {
        $attempts = $this->crowns($submissionIds)->get()->pluck('attempts', 'submission_id');
        $latest = SubmissionVersion::query()
            ->joinSub($this->crowns($submissionIds), 'crown', fn (JoinClause $join) => $join
                ->on('crown.submission_id', '=', 'submission_versions.submission_id')
                ->on('crown.revision', '=', 'submission_versions.revision'))
            ->whereIn('submission_versions.submission_id', $submissionIds)
            ->get(['submission_versions.id', 'submission_versions.submission_id', 'submission_versions.revision',
                'submission_versions.submitted_at', 'submission_versions.receipt', 'submission_versions.body'])
            ->keyBy('id');

        return [$latest, $attempts];
    }

    /**
     * @param  Collection<int, string>  $submissionIds
     * @return Builder<SubmissionVersion>
     */
    private function crowns(Collection $submissionIds): Builder
    {
        return SubmissionVersion::query()
            ->whereIn('submission_id', $submissionIds)
            ->selectRaw('submission_id, max(revision) as revision, count(*) as attempts')
            ->groupBy('submission_id');
    }

    /**
     * The newest revision of every score the queue reads, newest first so the desk's first look at a group is the
     * mark it shows. The versioned score ledger keeps every revision an assignment has ever held.
     *
     * @param  Collection<int, Assignment>  $assignments
     * @return Collection<int, AssessmentScore>
     */
    private function newestScores(Collection $assignments): Collection
    {
        $items = $assignments->pluck('item_id');

        return AssessmentScore::query()
            ->joinSub($this->scoreCrowns($items), 'newest', fn (JoinClause $join) => $join
                ->on('newest.submission_version_id', '=', 'assessment_scores.submission_version_id')
                ->on('newest.enrolment_id', '=', 'assessment_scores.enrolment_id')
                ->on('newest.revision', '=', 'assessment_scores.revision'))
            ->whereIn('assessment_scores.item_id', $items)
            ->whereNotNull('assessment_scores.submission_version_id')
            ->orderByDesc('assessment_scores.revision')
            ->get(['assessment_scores.item_id', 'assessment_scores.enrolment_id', 'assessment_scores.submission_version_id',
                'assessment_scores.points', 'assessment_scores.feedback', 'assessment_scores.revision', 'assessment_scores.released_at']);
    }

    /**
     * @param  Collection<int, string>  $items
     * @return Builder<AssessmentScore>
     */
    private function scoreCrowns(Collection $items): Builder
    {
        return AssessmentScore::query()
            ->whereIn('item_id', $items)
            ->whereNotNull('submission_version_id')
            ->selectRaw('submission_version_id, enrolment_id, max(revision) as revision')
            ->groupBy('submission_version_id', 'enrolment_id');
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
