<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\GradeScaleAction;
use App\Models\AcademicSession;
use App\Models\AuditLog;
use App\Models\EntryCohort;
use App\Models\GradeScaleVersion;
use App\Models\User;
use Brick\Math\Exception\NumberFormatException;
use Illuminate\Validation\ValidationException;

/** Writes the saved and removed receipts for a set scale or a cohort override. */
final class GradeScaleAudit
{
    public const SUBJECT = 'assessment.grade_boundaries';

    public function __construct(private readonly GradeBoundaryRows $rows) {}

    /** @param list<array{minimum: string, grade: string, points: string}> $after */
    public function saved(
        User $actor,
        AcademicSession $session,
        ?EntryCohort $cohort,
        ?GradeScaleVersion $previous,
        int $version,
        array $after,
    ): void {
        AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'subject_key' => self::SUBJECT,
            'action' => GradeScaleAction::Saved->value,
            'occurred_at' => now(),
            'details' => [
                'set' => $this->sessionDetails($session),
                'cohort' => $cohort === null ? null : $this->cohortDetails($cohort),
                'before' => $this->stored($previous),
                'version' => $version,
                'after' => $after,
            ],
        ]);
    }

    public function removed(
        User $actor,
        AcademicSession $session,
        EntryCohort $cohort,
        GradeScaleVersion $before,
    ): void {
        AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'subject_key' => self::SUBJECT,
            'action' => GradeScaleAction::Removed->value,
            'occurred_at' => now(),
            'details' => [
                'set' => $this->sessionDetails($session),
                'cohort' => $this->cohortDetails($cohort),
                'before' => $this->stored($before),
                'version' => null,
                'after' => [],
            ],
        ]);
    }

    /** @return array{id: string, code: string, label: string} */
    private function sessionDetails(AcademicSession $session): array
    {
        return ['id' => $session->id, 'code' => $session->label, 'label' => $session->label];
    }

    /** @return array{id: string, code: string, label: string} */
    private function cohortDetails(EntryCohort $cohort): array
    {
        return ['id' => $cohort->id, 'code' => $cohort->code, 'label' => $cohort->label];
    }

    /** @return list<array{minimum: string, grade: string, points: string}> */
    private function stored(?GradeScaleVersion $version): array
    {
        if ($version === null) {
            return [];
        }

        try {
            return $this->rows->normalise($version->boundaries);
        } catch (ValidationException|NumberFormatException) {
            return [];
        }
    }
}
