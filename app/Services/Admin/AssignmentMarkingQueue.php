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
     * The report door is absent unless the desk says the viewer holds it, so a refused fetch is never offered.
     *
     * @param  Collection<int, Assignment>  $assignments
     * @param  (Closure(SubmissionVersion): string)|null  $markUrl
     * @param  (Closure(Assignment): bool)|null  $reportsDoor
     * @return array{rows: list<array<string, mixed>>, awaiting: int, stats: array<string, array<string, int>>}
     */
    public function build(Collection $assignments, ?Closure $markUrl = null, ?Closure $reportsDoor = null): array
    {
        $context = $this->reads->for($assignments);
        $rows = $this->rows($assignments, $context, $markUrl, $reportsDoor);

        return [
            'rows' => $rows,
            'awaiting' => collect($rows)->where('status', 'awaiting marking')->count(),
            'stats' => $this->stats($assignments, $context),
        ];
    }

    /**
     * Every latest version stays on the desk; a saved mark changes its status instead of removing it.
     *
     * @param  Collection<int, Assignment>  $assignments
     * @param  array<string, mixed>  $context
     * @param  (Closure(SubmissionVersion): string)|null  $markUrl
     * @param  (Closure(Assignment): bool)|null  $reportsDoor
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $assignments, array $context, ?Closure $markUrl, ?Closure $reportsDoor): array
    {
        $rows = [];
        $assignments = $assignments->keyBy('id');

        foreach ($context['versionsOf'] as $version) {
            $assignment = $assignments->get($context['assignmentsOf']->get($version->id));
            if ($assignment === null) {
                continue;
            }

            $rows[] = $this->row($assignment, $version, $context, $markUrl, $reportsDoor);
        }

        return $rows;
    }

    /** @param array<string, mixed> $context @param (Closure(SubmissionVersion): string)|null $markUrl @param (Closure(Assignment): bool)|null $reportsDoor @return array<string, mixed> */
    private function row(Assignment $assignment, SubmissionVersion $version, array $context, ?Closure $markUrl, ?Closure $reportsDoor): array
    {
        $students = $context['recipients']
            ->get($version->id, collect())
            ->map(fn (SubmissionRecipient $recipient) => $recipient->enrolment?->student)
            ->filter();
        $file = $context['files']->get($version->id, collect())->first()?->file;
        $isLate = $version->submitted_at->gt($assignment->due_at);
        $scored = $context['scoredVersions']->has($version->id);
        $scores = $scored ? $context['versionScores']->get($version->id, collect()) : collect();
        $points = $scores->first()?->points;
        $readable = $reportsDoor !== null && $reportsDoor($assignment);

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
            'status' => $scored ? 'marked' : 'awaiting marking',
            'late' => $isLate,
            'latePenalty' => $isLate ? $assignment->latePenaltyPercent() : 0,
            'score' => $points === null ? null : (float) $points,
            'feedback' => $scores->pluck('feedback')->filter()->first(),
            'returned' => $scores->isNotEmpty() && $scores->every(fn ($score): bool => $score->released_at?->lte(now()) ?? false),
            'return' => route('assignments.return', ['version' => $version->id], absolute: false),
            'returnMarkedScript' => $assignment->return_marked_script,
            'body' => $version->body,
            'file' => $file?->filename,
            'size' => $file === null ? null : DeskFiles::size((int) $file->size_bytes),
            'fileId' => $file?->id,
            'download' => $file === null ? null : route(
                'assignments.download',
                ['assignment' => $assignment->id, 'file' => $file->id],
                absolute: false,
            ),
            'originality' => $context['originality'][$version->id] ?? null,
            'originalityUrl' => $readable
                ? route('originality.show', ['version' => $version->id], absolute: false)
                : null,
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
                'marked' => $versions->filter(fn (SubmissionVersion $version): bool => $context['scoredVersions']->has($version->id))->count(),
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
