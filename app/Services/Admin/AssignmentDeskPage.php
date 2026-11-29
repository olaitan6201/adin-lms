<?php

namespace App\Services\Admin;

use App\Enums\Assessment\AssessmentWindow;
use App\Enums\EnrolmentStatus;
use App\Http\Requests\Assessment\AssessmentUpload;
use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\Enrolment;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Admin assignment desk reads: every configured assignment with its submission and marking standing.
 */
final class AssignmentDeskPage
{
    /** @return array<string, mixed> */
    public function read(): array
    {
        $assignments = Assignment::query()
            ->with([
                'item.gradebook.offering:id,external_offering_id,curriculum_course_id',
                'item.gradebook.offering.curriculumCourse:id,title,course_id',
                'item.gradebook.offering.curriculumCourse.course:id,code',
                'references.file:id,filename,size_bytes',
            ])
            ->orderBy('due_at')
            ->get();
        $context = $this->context($assignments);
        $queue = $this->queue($assignments, $context);

        return [
            'assignments' => $assignments->map(fn (Assignment $assignment): array => $this->row($assignment, $context))->all(),
            'queue' => $queue,
            'awaiting' => count($queue),
            'defaults' => $this->defaults($assignments->last()),
            'formats' => AssessmentUpload::FORMATS,
            'itemLookup' => route('admin.assignments.items', absolute: false),
            'store' => route('admin.assignments.store', absolute: false),
        ];
    }

    /** @return array<string, mixed> */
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
        $recipients = SubmissionRecipient::query()
            ->whereIn('version_id', $latest->keys())
            ->with([
                'enrolment.student:id,user_id,matric_number,source_name',
                'enrolment.student.user:id,full_name',
            ])
            ->get()
            ->groupBy('version_id');
        $files = SubmissionFile::query()
            ->whereIn('version_id', $latest->keys())
            ->with('file:id,filename,size_bytes')
            ->get()
            ->groupBy('version_id');
        $scores = AssessmentScore::query()
            ->whereIn('item_id', $assignments->pluck('item_id'))
            ->whereNotNull('submission_version_id')
            ->get(['item_id', 'enrolment_id', 'submission_version_id']);
        $byAssignment = $submissions->groupBy('assignment_id');
        $submissionsById = $submissions->keyBy('id');

        return [
            'submissions' => $byAssignment,
            'latest' => $versions->mapWithKeys(fn (SubmissionVersion $version): array => [
                $version->id => $submissionsById->get($version->submission_id)?->assignment_id,
            ]),
            'versionsOf' => $submissions->mapWithKeys(fn (Submission $submission): array => [
                $submission->id => $latest->firstWhere('submission_id', $submission->id),
            ])->filter(),
            'recipients' => $recipients,
            'files' => $files,
            'scoredVersions' => $scores->pluck('submission_version_id')->flip(),
            'marked' => $scores->groupBy('item_id')->map(fn (Collection $rows): Collection => $rows->pluck('enrolment_id')->unique()),
            'totals' => Enrolment::query()
                ->whereIn('offering_id', $assignments->map(fn (Assignment $assignment): string => $assignment->item->gradebook->offering_id)->unique())
                ->where('status', EnrolmentStatus::Registered->value)
                ->selectRaw('offering_id, count(*) as total')
                ->groupBy('offering_id')
                ->pluck('total', 'offering_id'),
        ];
    }

    /** @param array<string, mixed> $context
     *  @return array<string, mixed> */
    private function row(Assignment $assignment, array $context): array
    {
        $item = $assignment->item;
        $offering = $item->gradebook->offering;
        $submissions = $context['submissions']->get($assignment->id, collect());
        $latest = $submissions->map(fn (Submission $submission) => $context['versionsOf']->get($submission->id))->filter();
        $now = CarbonImmutable::now();
        $state = AssessmentWindow::between($assignment->opens_at, $assignment->closes_at, $now)->value;
        $late = $latest->filter(fn (SubmissionVersion $version): bool => $version->submitted_at->gt($assignment->due_at))->count();

        return [
            'id' => $assignment->id,
            'title' => $item->title,
            'course' => $offering->curriculumCourse?->course?->code ?? 'No course code',
            'due' => $assignment->due_at->timezone(config('app.timezone'))->format('d M, H:i'),
            'state' => $state,
            'submissions' => $submissions->count(),
            'total' => (int) ($context['totals'][$offering->id] ?? 0),
            'late' => $late,
            'marked' => (int) $context['marked']->get($item->id)?->count(),
            'instructions' => $assignment->instructions,
            'attachments' => $assignment->references
                ->map(fn ($reference): string => $reference->file->filename.' ('.$this->size($reference->file->size_bytes).')')
                ->implode(', '),
            'settings' => [
                'Opens' => $assignment->opens_at->timezone(config('app.timezone'))->format('d M Y H:i'),
                'Closes' => $assignment->closes_at->timezone(config('app.timezone'))->format('d M Y H:i'),
            ],
            'opensAt' => $assignment->opens_at->format('Y-m-d\TH:i'),
            'dueAt' => $assignment->due_at->format('Y-m-d\TH:i'),
            'closesAt' => $assignment->closes_at->format('Y-m-d\TH:i'),
            'formats' => $assignment->accepted_formats,
            'maxBytes' => (int) $assignment->max_bytes,
            'editable' => $assignment->editable,
            'groupWork' => $assignment->group_work,
            'allowLate' => (bool) ($assignment->late_policy['allow'] ?? false),
            'maximum' => (float) $item->maximum_score,
            'rubric' => $item->rubric['criteria'] ?? [],
            'update' => route('admin.assignments.update', ['assignment' => $assignment->id], absolute: false),
        ];
    }

    /** @param array<string, mixed> $context
     *  @return list<array<string, mixed>> */
    private function queue(Collection $assignments, array $context): array
    {
        $rows = [];
        foreach ($context['versionsOf'] as $version) {
            $assignmentId = $context['latest']->get($version->id);
            $assignment = $assignments->firstWhere('id', $assignmentId);
            if ($assignment === null || $context['scoredVersions']->has($version->id)) {
                continue;
            }

            $item = $assignment->item;
            $recipients = $context['recipients']->get($version->id, collect());
            $students = $recipients->map(fn ($recipient) => $recipient->enrolment?->student)->filter();
            $file = $context['files']->get($version->id, collect())->first()?->file;
            $rows[] = [
                'id' => $version->id,
                'student' => $students->map(fn ($student): string => $student->user?->full_name
                    ?? $student->source_name ?? $student->matric_number ?? 'Student')->implode(', '),
                'matric' => $students->first()?->matric_number ?? 'No matric number',
                'assignmentId' => $assignment->id,
                'submitted' => $version->submitted_at->timezone(config('app.timezone'))->format('d M, H:i'),
                'status' => $version->submitted_at->gt($assignment->due_at) ? 'submitted late' : 'awaiting marking',
                'late' => $version->submitted_at->gt($assignment->due_at),
                'score' => null,
                'file' => $file?->filename,
                'size' => $file === null ? null : $this->size($file->size_bytes),
                'maximum' => (float) $item->maximum_score,
                'rubric' => $item->rubric['criteria'] ?? [],
                'mark' => route('admin.assignments.mark', ['version' => $version->id], absolute: false),
            ];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function defaults(?Assignment $last): array
    {
        return [
            'formats' => $last?->accepted_formats ?? ['pdf', 'docx'],
            'maxBytes' => (int) ($last?->max_bytes ?? 5242880),
            'editable' => (bool) ($last?->editable ?? false),
            'groupWork' => (bool) ($last?->group_work ?? false),
            'allowLate' => (bool) ($last?->late_policy['allow'] ?? false),
            'opensAt' => CarbonImmutable::now()->format('Y-m-d\TH:i'),
            'closesAt' => CarbonImmutable::now()->addDays(7)->format('Y-m-d\TH:i'),
        ];
    }

    private function size(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1).' MB';
        }

        return max(1, (int) round($bytes / 1024)).' KB';
    }
}
