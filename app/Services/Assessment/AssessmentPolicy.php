<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\ItemKind;
use App\Enums\Assessment\RoundingRule;
use App\Models\Gradebook;
use Brick\Math\BigDecimal;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AssessmentPolicy
{
    public const MAX_CRITERIA = 50;

    public const MAX_LEVELS = 20;

    /**
     * The gradebook setup written to a policy: the lecturer's components, the items they cover, and the
     * grade scale pinned from the admission sets on the roster. A course with no set keeps the
     * institutional A–F scale ungrouped.
     *
     * @param  array<string, array{version: int, boundaries: list<array{minimum: string, grade: string, points?: string|null}>}>|null  $setScales
     */
    public static function normalize(array $data, ?array $setScales = null, ?Gradebook $book = null): array
    {
        $policy = ['rounding' => RoundingRule::HalfUp] + ComponentWeights::normalize($data['components'] ?? [], $book);

        if ($setScales !== null) {
            $groups = [];
            foreach ($setScales as $cohortId => $scale) {
                $groups[] = [
                    'cohort_id' => $cohortId,
                    'version' => $scale['version'],
                    'boundaries' => self::boundaries($scale['boundaries']),
                ];
            }

            return $policy + ['boundary_groups' => $groups];
        }

        return $policy + [
            'boundaries' => self::boundaries(ComponentPresets::boundaries()),
            'grade_scale_version' => null,
        ];
    }

    public static function rubric(array $row, ItemKind $kind): array
    {
        $guide = trim((string) ($row['rubric'] ?? ''));
        $criteria = $row['criteria'] ?? [];
        if ($criteria === []) {
            return ['guide' => $guide];
        }

        if ($kind !== ItemKind::Assignment) {
            throw ValidationException::withMessages(['criteria' => 'Scored rubrics are supported only for assignments.']);
        }

        $maximum = BigDecimal::of((string) $row['maximum']);
        $total = BigDecimal::zero();
        $normalized = [];
        foreach ($criteria as $criterion) {
            $levels = [];
            $criterionMaximum = BigDecimal::zero();
            foreach ($criterion['levels'] ?? [] as $level) {
                $points = BigDecimal::of((string) $level['points']);
                if ($points->isNegative() || $points->isGreaterThan($maximum)) {
                    throw ValidationException::withMessages(['criteria' => 'Level points exceed the item maximum.']);
                }

                if ($criterionMaximum->isLessThan($points)) {
                    $criterionMaximum = $points;
                }

                $levels[] = [
                    'id' => (string) Str::uuid7(),
                    'label' => (string) $level['label'],
                    'points' => (string) $points,
                    'description' => $level['description'] ?? null,
                ];
            }

            if (count($levels) < 2 || count($levels) > self::MAX_LEVELS) {
                throw ValidationException::withMessages(['criteria' => 'Each rubric criterion needs two to twenty levels.']);
            }

            $total = $total->plus($criterionMaximum);
            $normalized[] = [
                'id' => (string) Str::uuid7(),
                'title' => (string) $criterion['title'],
                'description' => $criterion['description'] ?? null,
                'levels' => $levels,
            ];
        }

        if (count($normalized) > self::MAX_CRITERIA) {
            throw ValidationException::withMessages(['criteria' => 'Too many rubric criteria.']);
        }

        if (! $total->isEqualTo($maximum)) {
            throw ValidationException::withMessages(['criteria' => 'Criterion maxima must total the item maximum.']);
        }

        return ['guide' => $guide, 'criteria' => $normalized];
    }

    /** @param list<array{minimum:string,grade:string,points?:string|null}> $rows */
    private static function boundaries(array $rows): array
    {
        $boundaries = [];
        $coversZero = false;
        foreach ($rows as $row) {
            $minimum = BigDecimal::of((string) $row['minimum']);
            $coversZero = $coversZero || $minimum->isZero();
            $points = $row['points'] ?? null;
            $boundaries[] = [
                'minimum' => (string) $minimum,
                'grade' => (string) $row['grade'],
                'points' => $points === null || $points === '' ? null : (string) BigDecimal::of((string) $points),
            ];
        }

        if ($boundaries === [] || ! $coversZero) {
            throw ValidationException::withMessages(['boundaries' => 'Grade boundaries must include zero.']);
        }

        return $boundaries;
    }
}
