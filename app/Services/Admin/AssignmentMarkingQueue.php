<?php

namespace App\Services\Admin;

use App\Models\Assignment;
use App\Models\Submission;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionVersion;
use App\Services\Assessment\DeskFiles;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;

/**
 * Submission standing on the admin assignment desk: the versions waiting to be marked and the counts
 * each assignment row carries, both read from the same batch of records.
 */
final class AssignmentMarkingQueue
{
    public function __construct(private AssignmentQueueReads $reads) {}

    /**
     * The mark URL defaults to the admin route; a scoped desk passes the route its own offering uses.
     *
     * @param  Collection<int, Assignment>  $assignments
     * @param  (Closure(SubmissionVersion): string)|null  $markUrl
     * @return array{rows: list<array<string, mixed>>, stats: array<string, array<string, int>>}
     */
    public function build(Collection $assignments, ?Closure $markUrl = null): array
    {
        $context = $this->reads->for($assignments);

        return [
            'rows' => $this->rows($assignments, $context, $markUrl),
            'stats' => $this->stats($assignments, $context),
        ];
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     * @param  array<string, mixed>  $context
     * @param  (Closure(SubmissionVersion): string)|null  $markUrl
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $assignments, array $context, ?Closure $markUrl): array
    {
        $rows = [];

        foreach ($context['versionsOf'] as $version) {
            $assignment = $assignments->firstWhere('id', $context['assignmentsOf']->get($version->id));
            if ($assignment === null || $context['scoredVersions']->has($version->id)) {
                continue;
            }

            $rows[] = $this->row($assignment, $version, $context, $markUrl);
        }

        return $rows;
    }

    /** @param array<string, mixed> $context @param (Closure(SubmissionVersion): string)|null $markUrl @return array<string, mixed> */
    private function row(Assignment $assignment, SubmissionVersion $version, array $context, ?Closure $markUrl): array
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
            'attempt' => (int) $version->revision,
            'attempts' => (int) $context['attempts']->get($version->submission_id, 1),
            'receipt' => $version->receipt !== null,
            'status' => $isLate ? 'submitted late' : 'awaiting marking',
            'late' => $isLate,
            'score' => null,
            'body' => $version->body,
            'file' => $file?->filename,
            'size' => $file === null ? null : DeskFiles::size((int) $file->size_bytes),
            'fileId' => $file?->id,
            'download' => $file === null ? null : route(
                'assignments.download',
                ['assignment' => $assignment->id, 'file' => $file->id],
                absolute: false,
            ),
            'maximum' => (float) $assignment->item->maximum_score,
            'rubric' => $assignment->item->rubric['criteria'] ?? [],
            'mark' => $markUrl === null
                ? route('admin.assignments.mark', ['version' => $version->id], absolute: false)
                : $markUrl($version),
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
