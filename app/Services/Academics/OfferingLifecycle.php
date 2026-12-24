<?php

namespace App\Services\Academics;

use App\Enums\OfferingAuditAction;
use App\Enums\OfferingDeliveryMode;
use App\Enums\OfferingLifecycleAction;
use App\Enums\OfferingStatus;
use App\Models\AuditLog;
use App\Models\CurriculumCourse;
use App\Models\Offering;
use App\Models\TeachingAllocation;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type Preparation array{
 *     curriculum_course_id: string, semester_id: string, section: string, delivery_mode: value-of<OfferingDeliveryMode>
 * }
 * @phpstan-type CopySource array{source_id: string}
 */
class OfferingLifecycle
{
    public const MODES = [
        OfferingDeliveryMode::Online->value,
        OfferingDeliveryMode::Blended->value,
        OfferingDeliveryMode::FaceToFace->value,
    ];

    public function __construct(private DeliveryCopy $copy) {}

    /**
     * @param  'prepare'|'copy'|'publish'|'unpublish'|'archive'  $action
     * @param  ($action is 'prepare' ? Preparation : ($action is 'copy' ? CopySource : array{}))  $data
     */
    public function change(Offering $offering, string $action, array $data, User $actor): void
    {
        $operation = OfferingLifecycleAction::from($action);

        try {
            DB::transaction(function () use ($offering, $operation, $data, $actor): void {
                $locked = Offering::lockForUpdate()->findOrFail($offering->id);

                if (! $operation->allows($locked->status)) {
                    throw ValidationException::withMessages([
                        'status' => 'This action is unavailable in the current state.',
                    ]);
                }

                $from = $locked->status;

                switch ($operation) {
                    case OfferingLifecycleAction::Prepare:
                        $this->prepare($locked, $data);
                        break;
                    case OfferingLifecycleAction::Copy:
                        $this->copy->into($locked, $data['source_id']);
                        break;
                    case OfferingLifecycleAction::Publish:
                        $this->publish($locked, $actor);
                        break;
                    case OfferingLifecycleAction::Archive:
                        $locked->status = OfferingStatus::Archived;
                        break;
                    case OfferingLifecycleAction::Unpublish:
                        $locked->status = OfferingStatus::Unpublished;
                        break;
                }

                $locked->save();
                $this->audit($locked, $operation, $from, $actor);
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            if ($operation !== OfferingLifecycleAction::Prepare) {
                throw $error;
            }

            throw ValidationException::withMessages([
                'section' => 'This course section already exists in the selected semester.',
            ]);
        }
    }

    /** @param Preparation $data */
    private function prepare(Offering $offering, array $data): void
    {
        if ($offering->taught_course_revision_id !== null && (
            $data['curriculum_course_id'] !== $offering->curriculum_course_id
            || $data['semester_id'] !== $offering->semester_id
            || $data['section'] !== $offering->section
        )) {
            throw ValidationException::withMessages([
                'status' => 'This offering has a recorded course revision. Its course, term and section cannot change.',
            ]);
        }

        $entry = CurriculumCourse::sharedLock()->findOrFail($data['curriculum_course_id']);
        if (! $this->isApprovedEntry($entry, $offering)) {
            throw ValidationException::withMessages([
                'curriculum_course_id' => 'Select an approved curriculum course.',
            ]);
        }

        $offering->forceFill([
            'curriculum_course_id' => $data['curriculum_course_id'],
            'semester_id' => $data['semester_id'],
            'section' => $data['section'],
            'delivery_mode' => $data['delivery_mode'],
        ]);
    }

    private function publish(Offering $offering, User $actor): void
    {
        $entry = $offering->curriculumCourse()->sharedLock()->first();

        if (! $offering->external_offering_id
            || ! $offering->section
            || ! $offering->semester_id
            || ! in_array($offering->delivery_mode, self::MODES, true)
            || ! $this->isApprovedEntry($entry, $offering)
            || ! TeachingAllocation::where('offering_id', $offering->id)->exists()) {
            throw ValidationException::withMessages([
                'status' => 'Complete academic details and assign a lecturer before publishing.',
            ]);
        }

        $offering->forceFill([
            'status' => OfferingStatus::Published,
            'taught_course_revision_id' => $offering->taught_course_revision_id ?? $entry->course_revision_id,
            'approved_at' => now(),
            'approved_by' => $actor->id,
        ]);
    }

    /**
     * Publishing, withdrawing and archiving decide whether students can reach an offering, so the ledger
     * records who moved it and between which states. Preparation and structure copy stay unaudited here:
     * their owners already write the richer row, including the copied source.
     */
    private function audit(Offering $offering, OfferingLifecycleAction $operation, OfferingStatus $from, User $actor): void
    {
        $action = match ($operation) {
            OfferingLifecycleAction::Publish => OfferingAuditAction::OfferingPublished,
            OfferingLifecycleAction::Unpublish => OfferingAuditAction::OfferingUnpublished,
            OfferingLifecycleAction::Archive => OfferingAuditAction::OfferingArchived,
            default => null,
        };

        if ($action === null) {
            return;
        }

        AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'subject_key' => AuditLog::subject($offering),
            'action' => $action->value,
            'occurred_at' => now(),
            'details' => ['from' => $from->value, 'to' => $offering->status->value],
        ]);
    }

    private function isApprovedEntry(?CurriculumCourse $entry, Offering $offering): bool
    {
        if ($entry === null) {
            return false;
        }

        $entry->curriculum()->sharedLock()->first();
        $entry->courseRevision()->sharedLock()->first();

        return CurriculumCourse::eligibleForDelivery()->whereKey($entry->id)->exists()
            && ($offering->taught_course_revision_id === null
                || $offering->taught_course_revision_id === $entry->course_revision_id);
    }
}
