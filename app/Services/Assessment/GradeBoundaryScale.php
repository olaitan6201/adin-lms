<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\GradeScaleAction;
use App\Models\AuditLog;
use App\Models\GradeScaleVersion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\NumberFormatException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The institution's A–F grade boundaries, configured by the examination officer. Every save is a
 * new immutable version; a gradebook activation snapshots the active version onto its policy, so
 * editing the scale never rewrites results that were already released.
 */
final class GradeBoundaryScale
{
    public const AUDIT_SUBJECT = 'assessment.grade_boundaries';

    public const MAX_ROWS = 40;

    /** @return list<array{minimum: string, grade: string, points: string}> */
    public function current(): array
    {
        return $this->snapshot()['boundaries'];
    }

    /** @return array{version: ?int, boundaries: list<array{minimum: string, grade: string, points: string}>} */
    public function snapshot(): array
    {
        $active = GradeScaleVersion::query()->orderByDesc('version')->first();
        if ($active === null) {
            return ['version' => null, 'boundaries' => ComponentPresets::boundaries()];
        }

        try {
            return ['version' => (int) $active->version, 'boundaries' => $this->normalise($active->boundaries)];
        } catch (ValidationException|NumberFormatException) {
            return ['version' => (int) $active->version, 'boundaries' => ComponentPresets::boundaries()];
        }
    }

    /** @param list<array{minimum: string, grade: string, points?: string|null}> $rows */
    public function save(User $actor, array $rows): GradeScaleVersion
    {
        $boundaries = $this->normalise($rows);

        return DB::transaction(function () use ($actor, $boundaries): GradeScaleVersion {
            $before = $this->current();
            $previous = GradeScaleVersion::query()->lockForUpdate()->orderByDesc('version')->first();

            $record = GradeScaleVersion::forceCreate([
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
                'details' => ['before' => $before, 'version' => (int) $record->version, 'after' => $boundaries],
            ]);

            return $record;
        }, 3);
    }

    /**
     * Scales saved before points became editable carry none; reading one assigns the positional
     * 5…0 scale it was displayed with, so an existing institution scale is never lost.
     *
     * @param  list<array{minimum: string, grade: string, points?: string|null}>  $rows
     * @return list<array{minimum: string, grade: string, points: string}>
     */
    public function normalise(array $rows): array
    {
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['boundaries' => 'Provide at most forty grade boundaries.']);
        }

        $boundaries = [];
        $coversZero = false;
        foreach ($rows as $row) {
            $minimum = BigDecimal::of((string) ($row['minimum'] ?? ''));
            $grade = trim((string) ($row['grade'] ?? ''));
            if ($minimum->isNegative() || $minimum->isGreaterThan(100)) {
                throw ValidationException::withMessages(['boundaries' => 'Every boundary must lie between 0 and 100.']);
            }

            if ($grade === '') {
                throw ValidationException::withMessages(['boundaries' => 'Every boundary needs a grade label.']);
            }

            $rawPoints = $row['points'] ?? null;
            $points = $rawPoints === null || $rawPoints === '' ? null : BigDecimal::of((string) $rawPoints);
            if ($points !== null && ($points->isNegative() || $points->isGreaterThan(100))) {
                throw ValidationException::withMessages(['boundaries' => 'Every grade point value must lie between 0 and 100.']);
            }

            $coversZero = $coversZero || $minimum->isZero();
            $boundaries[] = [
                'minimum' => (string) $minimum,
                'grade' => $grade,
                'points' => $points === null ? null : (string) $points,
            ];
        }

        if ($boundaries === [] || ! $coversZero) {
            throw ValidationException::withMessages(['boundaries' => 'Grade boundaries must include zero.']);
        }

        usort($boundaries, fn (array $left, array $right): int => BigDecimal::of($right['minimum'])->compareTo(BigDecimal::of($left['minimum'])));

        $lowest = count($boundaries) - 1;
        foreach ($boundaries as $index => $boundary) {
            if ($boundary['points'] === null) {
                $boundaries[$index]['points'] = (string) ($lowest - $index);
            }
        }

        return $boundaries;
    }
}
