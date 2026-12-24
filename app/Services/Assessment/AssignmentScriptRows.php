<?php

namespace App\Services\Assessment;

use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\SubmissionFile;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionVersion;
use Illuminate\Support\Collection;

/**
 * The submission rows the assignment page is assembled from: the script, who holds it, its files, and the marks on it.
 *
 * Each row used to be assembled on its own — one read for the recipients, one for the files, one for the mark
 * revisions and one for their criteria — so a cohort of three hundred scripts cost the desk well over a thousand
 * queries. Every one of those is now read once for the whole cohort and keyed by version, and the newest mark
 * revision is ranked by the database so the feedback a learner is shown never depends on result order.
 *
 * The visibility rules are untouched: SubmissionVisibility still decides which versions a learner can reach and which
 * scores are released to them, so a marker's cohort view and a learner's own view keep their separate gates.
 */
final class AssignmentScriptRows
{
    /** @var list<string> The columns the marker's score panel renders, plus the key its rows are grouped by. */
    private const MARK_COLUMNS = ['id', 'submission_version_id', 'points', 'feedback', 'marked_file_id', 'revision', 'released_at'];

    /** @var list<string> A learner is shown the newest released sentence and the marked copies, nothing else. */
    private const LEARNER_COLUMNS = ['id', 'submission_version_id', 'feedback', 'marked_file_id', 'revision'];

    public function __construct(private SubmissionVisibility $visibility) {}

    /** @return Collection<int, array<string, mixed>> In the order the desk lists them: newest hand-in first. */
    public function read(Assignment $assignment, bool $marker, ?string $learner): Collection
    {
        $versions = $this->visibility->versions($assignment, $marker, $learner)
            ->latest('submitted_at')
            ->get();

        if ($versions->isEmpty()) {
            return collect();
        }

        $held = $versions->pluck('id');
        $marks = $this->marks($held, $marker, $learner);
        $files = $this->files($held);
        $recipients = $marker ? $this->recipients($held) : [];

        return $versions->map(fn (SubmissionVersion $version): array => $this->row(
            $assignment,
            $version,
            $marker,
            $marks->get($version->id, collect()),
            $files[$version->id] ?? collect(),
            $recipients[$version->id] ?? collect(),
        ));
    }

    /** @return array<string, mixed> */
    private function row(Assignment $assignment, SubmissionVersion $version, bool $marker, Collection $scores, Collection $files, Collection $recipients): array
    {
        return $version->only('id', 'revision', 'receipt', 'body', 'note') + [
            'late' => $version->submitted_at->gt($assignment->due_at),
            'feedback' => $marker ? null : $scores->first()?->feedback,
            'markedFiles' => ! $marker && $assignment->return_marked_script ? $this->markedFiles($scores) : [],
            'scores' => $marker ? $scores->values() : collect(),
            'recipients' => $recipients,
            'files' => $files,
        ];
    }

    /** The marked copies released to this learner, once each. @return Collection<int, string> */
    private function markedFiles(Collection $scores): Collection
    {
        return $scores->pluck('marked_file_id')->filter()->unique()->values();
    }

    /**
     * Every mark touching the scripts on show, newest revision first within each version. A marker reads the whole
     * revision trail with its criteria; a learner's rows are already limited to their own released marks.
     *
     * @param  Collection<int, string>  $versions
     * @return Collection<string, Collection<int, AssessmentScore>>
     */
    private function marks(Collection $versions, bool $marker, ?string $learner): Collection
    {
        $scores = $this->visibility->scores($marker, $learner)
            ->whereIn('submission_version_id', $versions)
            ->orderByDesc('revision')
            ->orderByDesc('id')
            ->get($marker ? self::MARK_COLUMNS : self::LEARNER_COLUMNS);

        if ($marker) {
            $this->visibility->criterionFeedback($scores);
        }

        return $scores->groupBy('submission_version_id');
    }

    /** @param  Collection<int, string>  $versions  @return array<string, Collection<int, string>> */
    private function files(Collection $versions): array
    {
        return SubmissionFile::query()
            ->whereIn('version_id', $versions)
            ->orderBy('file_id')
            ->get(['version_id', 'file_id'])
            ->groupBy('version_id')
            ->map(fn (Collection $held): Collection => $held->pluck('file_id'))
            ->all();
    }

    /** @param  Collection<int, string>  $versions  @return array<string, Collection<int, string|null>> */
    private function recipients(Collection $versions): array
    {
        return SubmissionRecipient::query()
            ->whereIn('version_id', $versions)
            ->with('enrolment.student:id,matric_number')
            ->orderBy('enrolment_id')
            ->get(['id', 'version_id', 'enrolment_id'])
            ->groupBy('version_id')
            ->map(fn (Collection $held): Collection => $held->pluck('enrolment.student.matric_number'))
            ->all();
    }
}
