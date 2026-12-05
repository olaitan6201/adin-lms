<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\GradeScaleAction;
use App\Models\AcademicSession;
use App\Models\AuditLog;
use App\Models\EntryCohort;
use App\Models\GradeScaleVersion;
use App\Models\User;
use Brick\Math\Exception\NumberFormatException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The A–F scale an admission set is graded on. The set is the academic session learners were
 * admitted into, so one save covers every entry cohort inside it; a cohort may carry its own
 * override when it is deliberately graded differently. Every save is a new immutable version, and
 * a gradebook activation pins the effective version onto its policy.
 */
final class GradeBoundaryScale
{
    public const AUDIT_SUBJECT = 'assessment.grade_boundaries';

    public function __construct(private readonly GradeBoundaryRows $rows) {}

    /** @return array{version: ?int, boundaries: list<array{minimum: string, grade: string, points: string}>} */
    public function setSnapshot(AcademicSession $session): array
    {
        return $this->read(GradeScaleVersion::query()
            ->where('academic_session_id', $session->id)
            ->whereNull('entry_cohort_id'));
    }

    /** @return array{version: ?int, boundaries: list<array{minimum: string, grade: string, points: string}>} */
    public function overrideSnapshot(EntryCohort $cohort): array
    {
        return $this->read(GradeScaleVersion::query()->where('entry_cohort_id', $cohort->id));
    }

    /**
     * What a gradebook pins for a cohort: its own override when one is saved, otherwise the scale
     * of the set it belongs to.
     *
     * @return array{version: ?int, boundaries: list<array{minimum: string, grade: string, points: string}>, scope: ?string}
     */
    public function effective(EntryCohort $cohort, ?AcademicSession $session): array
    {
        $override = $this->overrideSnapshot($cohort);
        if ($override['version'] !== null) {
            return $override + ['scope' => 'cohort'];
        }
        if ($session === null) {
            return ['version' => null, 'boundaries' => [], 'scope' => null];
        }

        return $this->setSnapshot($session) + ['scope' => 'set'];
    }

    /** @return array{version: ?int, boundaries: list<array{minimum: string, grade: string, points: string}>, scope: string} */
    public function setDraft(AcademicSession $session): array
    {
        $snapshot = $this->setSnapshot($session);

        return ($snapshot['version'] === null
            ? ['version' => null, 'boundaries' => ComponentPresets::boundaries()]
            : $snapshot) + ['scope' => 'set'];
    }

    /** @return array{version: ?int, boundaries: list<array{minimum: string, grade: string, points: string}>, scope: string} */
    public function overrideDraft(EntryCohort $cohort, AcademicSession $session): array
    {
        $override = $this->overrideSnapshot($cohort);
        if ($override['version'] !== null) {
            return $override + ['scope' => 'cohort'];
        }

        return $this->setDraft($session) + ['scope' => 'cohort'];
    }

    /** @param list<array{minimum: string, grade: string, points?: string|null}> $rows */
    public function saveSet(User $actor, AcademicSession $session, array $rows): GradeScaleVersion
    {
        return $this->store($actor, $session, null, $rows);
    }

    /** @param list<array{minimum: string, grade: string, points?: string|null}> $rows */
    public function saveOverride(User $actor, EntryCohort $cohort, AcademicSession $session, array $rows): GradeScaleVersion
    {
        return $this->store($actor, $session, $cohort, $rows);
    }

    public function removeOverride(User $actor, EntryCohort $cohort, AcademicSession $session): void
    {
        DB::transaction(function () use ($actor, $cohort, $session): void {
            $active = GradeScaleVersion::query()
                ->where('entry_cohort_id', $cohort->id)
                ->lockForUpdate()
                ->orderByDesc('version')
                ->first();
            if ($active === null) {
                return;
            }

            GradeScaleVersion::query()->where('entry_cohort_id', $cohort->id)->update(['supersedes_id' => null]);
            GradeScaleVersion::query()->where('entry_cohort_id', $cohort->id)->delete();

            AuditLog::forceCreate([
                'actor_id' => $actor->id,
                'subject_key' => self::AUDIT_SUBJECT,
                'action' => GradeScaleAction::Removed->value,
                'occurred_at' => now(),
                'details' => [
                    'set' => $this->sessionDetails($session),
                    'cohort' => $this->cohortDetails($cohort),
                    'before' => $this->stored($active),
                    'version' => null,
                    'after' => [],
                ],
            ]);
        }, 3);
    }

    /** @param list<array{minimum: string, grade: string, points?: string|null}> $rows */
    private function store(User $actor, AcademicSession $session, ?EntryCohort $cohort, array $rows): GradeScaleVersion
    {
        $boundaries = $this->rows->normalise($rows);

        return DB::transaction(function () use ($actor, $session, $cohort, $boundaries): GradeScaleVersion {
            $query = GradeScaleVersion::query()->lockForUpdate();
            if ($cohort !== null) {
                $query->where('entry_cohort_id', $cohort->id);
            } else {
                $query->where('academic_session_id', $session->id)->whereNull('entry_cohort_id');
            }

            $previous = $query->orderByDesc('version')->first();
            $record = GradeScaleVersion::forceCreate([
                'entry_cohort_id' => $cohort?->id,
                'academic_session_id' => $session->id,
                'version' => 1 + (int) $previous?->version,
                'boundaries' => $boundaries,
                'created_by' => $actor->id,
                'supersedes_id' => $previous?->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            AuditLog::forceCreate([
                'actor_id' => $actor->id,
                'subject_key' => self::AUDIT_SUBJECT,
                'action' => GradeScaleAction::Saved->value,
                'occurred_at' => now(),
                'details' => [
                    'set' => $this->sessionDetails($session),
                    'cohort' => $cohort === null ? null : $this->cohortDetails($cohort),
                    'before' => $this->stored($previous),
                    'version' => (int) $record->version,
                    'after' => $boundaries,
                ],
            ]);

            return $record;
        }, 3);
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

    /** @return array{version: ?int, boundaries: list<array{minimum: string, grade: string, points: string}>} */
    private function read(Builder $query): array
    {
        $active = $query->orderByDesc('version')->first();
        if ($active === null) {
            return ['version' => null, 'boundaries' => []];
        }

        try {
            return ['version' => (int) $active->version, 'boundaries' => $this->rows->normalise($active->boundaries)];
        } catch (ValidationException|NumberFormatException) {
            return ['version' => null, 'boundaries' => []];
        }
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
