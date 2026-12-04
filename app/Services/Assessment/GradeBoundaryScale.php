<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\GradeScaleAction;
use App\Models\AuditLog;
use App\Models\SystemConfiguration;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\NumberFormatException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The institution's A–F grade boundaries, configured once by the examination officer. Every
 * gradebook activation applies this scale, and the lecturer's setup preview reads it here; the
 * per-course amendments on the gradebook desk stay the officer's as well.
 */
final class GradeBoundaryScale
{
    public const KEY = 'assessment.grade_boundaries';

    public const MAX_ROWS = 40;

    /** @return list<array{minimum: string, grade: string, points: string}> */
    public function current(): array
    {
        $stored = SystemConfiguration::query()->where('key', self::KEY)->first()?->value;
        $rows = is_array($stored) ? ($stored['boundaries'] ?? null) : null;

        if (! is_array($rows) || $rows === []) {
            return ComponentPresets::boundaries();
        }

        try {
            return $this->normalise($rows);
        } catch (ValidationException|NumberFormatException) {
            return ComponentPresets::boundaries();
        }
    }

    /** @param list<array{minimum: string, grade: string, points?: string|null}> $rows */
    public function save(User $actor, array $rows): void
    {
        $boundaries = $this->normalise($rows);

        DB::transaction(function () use ($actor, $boundaries): void {
            $before = $this->current();
            SystemConfiguration::unguarded(fn () => SystemConfiguration::updateOrCreate(
                ['key' => self::KEY],
                ['value' => ['boundaries' => $boundaries], 'updated_by' => $actor->id],
            ));
            AuditLog::forceCreate([
                'actor_id' => $actor->id,
                'subject_key' => self::KEY,
                'action' => GradeScaleAction::Saved->value,
                'occurred_at' => now(),
                'details' => ['before' => $before, 'after' => $boundaries],
            ]);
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
