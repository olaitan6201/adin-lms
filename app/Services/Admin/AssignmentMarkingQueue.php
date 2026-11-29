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
use App\Services\Assessment\DeskFiles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Submission standing on the admin assignment desk: the versions waiting to be marked and the counts
 * each assignment row carries, both read from the same batch of records.
 */
final class AssignmentMarkingQueue
{
    /**
     * @param  Collection<int, Assignment>  $assignments
     * @return array{rows: list<array<string, mixed>>, stats: array<string, array<string, int>>}
     */
    public function build(Collection $assignments): array
    {
        $context = $this->context($assignments);

        return [
            'rows' => $this->rows($assignments, $context),
            'stats' => $this->stats($assignments, $context),
        ];
    }

    /** @param Collection<int, Assignment> $assignments @return array<string, mixed> */
    private function context(Collection $assignments): array
    {
        $submissions = Submission::query()
            ->whereIn('assignment_id', $assignments->pluck('id'))
            ->get(['id', 'assignment_id', 'enrolment_id']);
        $versions = SubmissionVersion::query()
            ->whereIn('submission_id', $submissions->pluck('id'))
            ->get(['id', 'submission_id', 'revision', 'submitted_at'])
            ->sortByDesc('revision')
            ->unique('submission_id');
        $latest = $versions->keyBy('id');
        $scores = AssessmentScore::query()
            ->whereIn('item_id', $assignments->pluck('item_id'))
            ->whereNotNull('submission_version_id')
            ->get(['item_id', 'enrolment_id', 'submission_version_id']);

        return [
            'submissions' => $submissions->groupBy('assignment_id'),
            'assignmentsOf' => $versions->mapWithKeys(fn (SubmissionVersion $version): array => [
                $version->id => $submissions->firstWhere('id', $version->submission_id)?->assignment_id,
            ]),
            'versionsOf' => $this->latestVersions($submissions, $latest),
            'recipients' => $this->recipients($latest->keys()),
            'files' => $this->files($latest->keys()),
            'scoredVersions' => $scores->pluck('submission_version_id')->flip(),
            'marked' => $scores->groupBy('item_id')->map(fn (Collection $rows): Collection => $rows->pluck('enrolment_id')->unique()),
            'totals' => $this->totals($assignments),
        ];
    }

    /** @param Collection<int, Submission> $submissions @param Collection<string, SubmissionVersion> $latest @return Collection<string, SubmissionVersion> */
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

    /**
     * @param  Collection<int, Assignment>  $assignments
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $assignments, array $context): array
    {
        $rows = [];

        foreach ($context['versionsOf'] as $version) {
            $assignment = $assignments->firstWhere('id', $context['assignmentsOf']->get($version->id));
            if ($assignment === null || $context['scoredVersions']->has($version->id)) {
                continue;
            }

            $rows[] = $this->row($assignment, $version, $context);
        }

        return $rows;
    }

    /** @param array<string, mixed> $context @return array<string, mixed> */
    private function row(Assignment $assignment, SubmissionVersion $version, array $context): array
    {
        $students = $context['recipients']
            ->get($version->id, collect())
            ->map(fn (SubmissionRecipient $recipient) => $recipient->enrolment?->student)
            ->filter();
        $file = $context['files']->get($version->id, collect())->first()?->file;
        $isLate = $version->submitted_at->gt($assignment->due_at);

        return [
            'id' => $version->id,
            'student' => $students->map(fn ($student): string => $student->user?->full_name
                ?? $student->source_name ?? $student->matric_number ?? 'Student')->implode(', '),
            'matric' => $students->first()?->matric_number ?? 'No matric number',
            'assignmentId' => $assignment->id,
            'submitted' => $this->moment($version->submitted_at),
            'status' => $isLate ? 'submitted late' : 'awaiting marking',
            'late' => $isLate,
            'score' => null,
            'file' => $file?->filename,
            'size' => $file === null ? null : DeskFiles::size((int) $file->size_bytes),
            'maximum' => (float) $assignment->item->maximum_score,
            'rubric' => $assignment->item->rubric['criteria'] ?? [],
            'mark' => route('admin.assignments.mark', ['version' => $version->id], absolute: false),
        ];
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     * @param  array<string, mixed>  $context
     * @return array<string, array<string, int>>
     */
    private function stats(Collection $assignments, array $context): array
    {
        $stats = [];

        foreach ($assignments as $assignment) {
            $submissions = $context['submissions']->get($assignment->id, collect());
            $versions = $submissions
                ->map(fn (Submission $submission) => $context['versionsOf']->get($submission->id))
                ->filter();

            $stats[$assignment->id] = [
                'submissions' => $submissions->count(),
                'late' => $versions->filter(fn (SubmissionVersion $version): bool => $version->submitted_at->gt($assignment->due_at))->count(),
                'marked' => (int) $context['marked']->get($assignment->item_id)?->count(),
                'total' => (int) ($context['totals'][$assignment->item->gradebook->offering_id] ?? 0),
            ];
        }

        return $stats;
    }

    private function moment(CarbonImmutable $at): string
    {
        return $at->timezone(config('app.timezone'))->format('d M, H:i');
    }
}
