<?php

namespace App\Services\Integrity;

use App\Contracts\Integrity\OriginalityChecker;
use App\Contracts\Integrity\OriginalityIndex;
use App\Models\Assignment;
use App\Models\File;
use App\Models\SubmissionFile;
use App\Models\SubmissionVersion;
use Illuminate\Support\Facades\DB;

/**
 * Assembles the set of scripts one hand-in is compared against.
 *
 * The comparison set is fixed before any text is read: the other scripts handed in to the same
 * assignment, reached through that assignment's own offering. A similarity score is only meaningful
 * inside the cohort a marker is responsible for, and another course's work in front of a stranger is a
 * disclosure however useful it would be — so the boundary is a join condition rather than a filter
 * applied after the fact.
 *
 * Files and standing reports are fetched in one query each. A cohort of two hundred scripts costs two
 * reads, not six hundred.
 */
final class OriginalityCohort
{
    public function __construct(private OriginalityRecords $records) {}

    /**
     * @return array{indexes: list<OriginalityIndex>, attachments: array<string, list<File>>}
     */
    public function signatures(
        SubmissionVersion $subject,
        Assignment $assignment,
        string $offering,
        OriginalityChecker $checker,
    ): array {
        $members = $this->members($subject, $assignment, $offering);
        $attachments = $this->attachments(array_merge([$subject], $members));
        $reports = $this->records->standing($members);
        $indexes = [];

        foreach ($members as $member) {
            $indexes[] = $this->records->fingerprint(
                $member,
                $checker,
                $attachments[$member->id] ?? [],
                $assignment,
                $offering,
                $reports->get($member->id),
            );
        }

        return ['indexes' => $indexes, 'attachments' => $attachments];
    }

    /**
     * Every other hand-in for this assignment, at the revision that will be marked.
     *
     * A script that cannot be reached through this offering is not in the cohort however alike the
     * wording. Earlier revisions of the same learner's own submission are left out: a student repeating
     * themselves is not a match worth a marker's attention.
     *
     * @return list<SubmissionVersion>
     */
    private function members(SubmissionVersion $subject, Assignment $assignment, string $offering): array
    {
        $submissions = DB::table('submissions')
            ->join('assignments', 'assignments.id', '=', 'submissions.assignment_id')
            ->join('assessment_items', 'assessment_items.id', '=', 'assignments.item_id')
            ->join('gradebooks', 'gradebooks.id', '=', 'assessment_items.gradebook_id')
            ->where('submissions.assignment_id', $assignment->id)
            ->where('gradebooks.offering_id', $offering)
            ->where('submissions.id', '!=', $subject->submission_id)
            ->pluck('submissions.id');

        if ($submissions->isEmpty()) {
            return [];
        }

        return SubmissionVersion::query()
            ->whereIn('submission_id', $submissions)
            ->orderByDesc('revision')
            ->get(['id', 'submission_id', 'revision', 'body'])
            ->unique('submission_id')
            ->values()
            ->all();
    }

    /**
     * @param  list<SubmissionVersion>  $versions
     * @return array<string, list<File>> version id => attached files
     */
    private function attachments(array $versions): array
    {
        $grouped = [];

        foreach ($versions as $version) {
            $grouped[$version->id] = [];
        }

        foreach (SubmissionFile::query()->whereIn('version_id', array_keys($grouped))->with('file')->get() as $link) {
            if ($link->file !== null) {
                $grouped[$link->version_id][] = $link->file;
            }
        }

        return $grouped;
    }
}
