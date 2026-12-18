<?php

namespace App\Services\Admin;

use App\Enums\Assessment\AssessmentWindow;
use App\Http\Requests\Assessment\AssessmentUpload;
use App\Models\Assignment;
use App\Models\Offering;
use App\Models\SubmissionVersion;
use App\Models\User;
use App\Services\Assessment\DeskFiles;
use App\Services\Assessment\PendingAssignmentItems;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Assignment desk reads: every configured assignment with its submission and marking standing, plus the
 * items the desk has opened but not configured yet.
 * Passing an offering narrows the read to that course and emits the lecturer URLs; without one the
 * read stays institution-wide and emits the admin URLs.
 */
final class AssignmentDeskPage
{
    public function __construct(
        private AssignmentMarkingQueue $marking,
        private PendingAssignmentItems $pending,
    ) {}

    /** @return array<string, mixed> */
    public function read(User $viewer, ?Offering $offering = null): array
    {
        $assignments = $this->assignments($offering);
        $queue = $this->marking->build($assignments, $this->markUrl($offering), $this->reportsDoor($viewer, $assignments));

        return [
            'assignments' => $assignments
                ->map(fn (Assignment $assignment): array => $this->row($assignment, $queue['stats'][$assignment->id], $offering))
                ->all(),
            'pending' => $this->pending->read($offering),
            'queue' => $queue['rows'],
            'awaiting' => $queue['awaiting'],
            'defaults' => $this->defaults($assignments->last()),
            'formats' => AssessmentUpload::FORMATS,
            'itemStore' => $offering === null
                ? route('admin.assignments.items.store', absolute: false)
                : route('lecturer.courses.assignments.items.store', ['offering' => $offering->id], absolute: false),
            'offeringLookup' => $offering === null ? route('admin.gradebook.offerings', absolute: false) : null,
            'filterLookup' => $offering === null
                ? route('admin.assignments.options', absolute: false)
                : route('lecturer.courses.assignments.options', ['offering' => $offering->id], absolute: false),
        ];
    }

    /** @return Collection<int, Assignment> */
    private function assignments(?Offering $offering): Collection
    {
        return Assignment::query()
            ->when(
                $offering !== null,
                fn (Builder $query) => $query->whereHas(
                    'item.gradebook',
                    fn (Builder $gradebook) => $gradebook->where('offering_id', $offering->id),
                ),
            )
            ->with([
                'item.gradebook.offering:id,external_offering_id,curriculum_course_id',
                'item.gradebook.offering.curriculumCourse:id,title,course_id',
                'item.gradebook.offering.curriculumCourse.course:id,code',
                'references.file:id,filename,size_bytes',
            ])
            ->orderBy('due_at')
            ->get();
    }

    private function markUrl(?Offering $offering): ?Closure
    {
        if ($offering === null) {
            return null;
        }

        return fn (SubmissionVersion $version): string => route(
            'lecturer.courses.assignments.mark',
            ['offering' => $offering->id, 'version' => $version->id],
            absolute: false,
        );
    }

    /**
     * Which hand-ins on this desk the viewer may read a similarity report for.
     *
     * The report is drawn from the other learners' scripts, so it stays with the course's teacher even where
     * the institutional examination authority may record a mark. The policy answers per item and every item of
     * an offering carries the same teaching right, so the desk asks once per offering rather than per row.
     *
     * @param  Collection<int, Assignment>  $assignments
     * @return Closure(Assignment): bool
     */
    private function reportsDoor(User $viewer, Collection $assignments): Closure
    {
        $markable = $assignments
            ->groupBy(fn (Assignment $assignment): string => $assignment->item->gradebook->offering_id)
            ->filter(fn (Collection $group): bool => Gate::forUser($viewer)->allows('mark', $group->first()->item))
            ->keys();

        return fn (Assignment $assignment): bool => $markable->contains($assignment->item->gradebook->offering_id);
    }

    /**
     * @param  array{submissions: int, late: int, marked: int, total: int}  $standing
     * @return array<string, mixed>
     */
    private function row(Assignment $assignment, array $standing, ?Offering $scope): array
    {
        $item = $assignment->item;
        $offering = $item->gradebook->offering;
        $window = AssessmentWindow::between($assignment->opens_at, $assignment->closes_at, CarbonImmutable::now());

        return [
            'id' => $assignment->id,
            'title' => $item->title,
            'course' => $offering->curriculumCourse?->course?->code ?? 'No course code',
            'due' => $this->moment($assignment->due_at),
            'state' => $window->value,
            'submissions' => $standing['submissions'],
            'total' => $standing['total'],
            'late' => $standing['late'],
            'marked' => $standing['marked'],
            'instructions' => $assignment->instructions,
            'attachments' => $this->attachments($assignment),
            'settings' => [
                'Opens' => $this->stamp($assignment->opens_at),
                'Closes' => $this->stamp($assignment->closes_at),
            ],
            'opensAt' => $this->instant($assignment->opens_at),
            'dueAt' => $this->instant($assignment->due_at),
            'closesAt' => $this->instant($assignment->closes_at),
            'formats' => $assignment->accepted_formats,
            'maxBytes' => (int) $assignment->max_bytes,
            'editable' => $assignment->editable,
            'groupWork' => $assignment->group_work,
            'allowLate' => (bool) ($assignment->late_policy['allow'] ?? false),
            'latePenalty' => $assignment->latePenaltyPercent(),
            'issueReceipt' => (bool) $assignment->issue_receipt,
            'returnMarkedScript' => (bool) $assignment->return_marked_script,
            'allowCommentThread' => (bool) $assignment->allow_comment_thread,
            'showRubricBeforeSubmission' => (bool) $assignment->show_rubric_before_submission,
            'maximum' => (float) $item->maximum_score,
            'rubric' => $item->rubric['criteria'] ?? [],
            'update' => $scope === null
                ? route('admin.assignments.update', ['assignment' => $assignment->id], absolute: false)
                : route(
                    'lecturer.courses.assignments.update',
                    ['offering' => $scope->id, 'assignment' => $assignment->id],
                    absolute: false,
                ),
        ];
    }

    private function attachments(Assignment $assignment): string
    {
        return $assignment->references
            ->map(fn ($reference): string => $reference->file->filename.' ('.DeskFiles::size((int) $reference->file->size_bytes).')')
            ->implode(', ');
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
            'latePenalty' => $last !== null && $last->latePenaltyPercent() > 0 ? $last->latePenaltyPercent() : 10,
            'issueReceipt' => (bool) ($last?->issue_receipt ?? true),
            'returnMarkedScript' => (bool) ($last?->return_marked_script ?? true),
            'allowCommentThread' => (bool) ($last?->allow_comment_thread ?? true),
            'showRubricBeforeSubmission' => (bool) ($last?->show_rubric_before_submission ?? false),
            'opensAt' => $this->instant(CarbonImmutable::now()),
            'closesAt' => $this->instant(CarbonImmutable::now()->addDays(7)),
        ];
    }

    private function moment(CarbonImmutable $at): string
    {
        return $at->timezone(config('app.timezone'))->format('d M, H:i');
    }

    private function stamp(CarbonImmutable $at): string
    {
        return $at->timezone(config('app.timezone'))->format('d M Y H:i');
    }

    /** The wire carries an offset so the browser can shift the instant into the editor's timezone. */
    private function instant(CarbonImmutable $at): string
    {
        return $at->utc()->toIso8601String();
    }
}
