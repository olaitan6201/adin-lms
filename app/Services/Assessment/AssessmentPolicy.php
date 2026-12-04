<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\ItemKind;
use App\Enums\Assessment\RoundingRule;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AssessmentPolicy
{
    public const MAX_CRITERIA = 50;

    public const MAX_LEVELS = 20;

    private const WEIGHT_SCALE = 8;

    public static function normalize(array $data): array
    {
        if (($data['components'] ?? []) !== []) {
            return self::normalizeComponents($data);
        }

        $rounding = RoundingRule::tryFrom((string) ($data['rounding'] ?? ''));
        if ($rounding === null || $rounding === RoundingRule::None) {
            throw ValidationException::withMessages(['rounding' => 'A rounding policy is required.']);
        }

        $weights = BigDecimal::zero();
        $items = [];
        foreach ($data['items'] ?? [] as $row) {
            $kind = ItemKind::tryFrom((string) ($row['kind'] ?? ''));
            if ($kind === null) {
                throw ValidationException::withMessages(['items' => 'Unknown assessment kind.']);
            }

            $weights = $weights->plus((string) $row['weight']);
            $items[] = [
                'id' => $row['id'] ?? null,
                'title' => (string) $row['title'],
                'kind' => $kind,
                'weight_percent' => (string) $row['weight'],
                'maximum_score' => (string) $row['maximum'],
                'rubric' => self::rubric($row, $kind),
            ];
        }

        if ($items === [] || ! $weights->isEqualTo(100)) {
            throw ValidationException::withMessages(['items' => 'Item weights must total 100%.']);
        }

        $boundaries = self::boundaries($data['boundaries'] ?? []);

        return compact('rounding', 'boundaries', 'items');
    }

    /**
     * The lecturer's component setup: each enabled component holds one percentage, and its member
     * items receive shares of that percentage in proportion to their maxima. The shares are exact at
     * eight decimal places so the item total still equals 100 and a learner's total reads
     * (sum of points / sum of maxima) × component weight for equal maxima.
     */
    private static function normalizeComponents(array $data): array
    {
        if (($data['items'] ?? []) !== []) {
            throw ValidationException::withMessages(['components' => 'Configure components or items, not both.']);
        }

        $total = BigDecimal::zero();
        $components = [];
        $items = [];
        foreach ($data['components'] ?? [] as $row) {
            $preset = ComponentPresets::find((string) ($row['key'] ?? ''));
            if ($preset === null) {
                throw ValidationException::withMessages(['components' => 'Unknown assessment component.']);
            }

            $weight = BigDecimal::of((string) ($row['weight'] ?? ''));
            if ($weight->isNegative() || $weight->isZero()) {
                throw ValidationException::withMessages(['components' => 'Every enabled component needs a positive weight.']);
            }

            $total = $total->plus($weight);
            $members = self::members($row, $preset['kind']);
            $shares = self::distribute($weight, array_column($members, 'maximum'));
            foreach ($members as $index => $member) {
                $items[] = [
                    'id' => null,
                    'title' => $member['title'],
                    'kind' => $preset['kind'],
                    'weight_percent' => $shares[$index],
                    'maximum_score' => $member['maximum'],
                    'rubric' => $member['rubric'],
                    'component' => ['title' => $preset['title'], 'weight' => self::plain($weight)],
                ];
            }

            $components[] = ['title' => $preset['title'], 'weight' => self::plain($weight)];
        }

        if ($components === [] || ! $total->isEqualTo(100)) {
            throw ValidationException::withMessages(['components' => 'Component weights must total 100%.']);
        }

        return [
            'rounding' => RoundingRule::HalfUp,
            'boundaries' => self::boundaries(ComponentPresets::boundaries()),
            'components' => $components,
            'items' => $items,
        ];
    }

    /**
     * @return list<array{title: string, maximum: string, rubric: array<string, mixed>}>
     */
    private static function members(array $row, ItemKind $kind): array
    {
        $titles = [];
        $members = [];
        foreach ($row['items'] ?? [] as $itemRow) {
            $title = trim((string) ($itemRow['title'] ?? ''));
            if ($title === '' || in_array($title, $titles, true)) {
                throw ValidationException::withMessages(['components' => 'Component items need distinct titles.']);
            }

            $maximum = BigDecimal::of((string) ($itemRow['maximum'] ?? ''));
            if ($maximum->isNegative() || $maximum->isZero()) {
                throw ValidationException::withMessages(['components' => 'Every component item needs a positive maximum.']);
            }

            $titles[] = $title;
            $members[] = [
                'title' => $title,
                'maximum' => self::plain($maximum),
                'rubric' => self::rubric($itemRow, $kind),
            ];
        }

        if ($members === []) {
            throw ValidationException::withMessages(['components' => 'Every enabled component needs at least one item.']);
        }

        return $members;
    }

    /**
     * Splits a component weight across its items in proportion to their maxima, keeping the exact
     * eight-decimal sum equal to the component weight.
     *
     * @param  list<string>  $maxima
     * @return list<string>
     */
    private static function distribute(BigDecimal $weight, array $maxima): array
    {
        $units = $weight->toScale(self::WEIGHT_SCALE)->getUnscaledValue();
        $ceiling = BigDecimal::zero();
        foreach ($maxima as $maximum) {
            $ceiling = $ceiling->plus($maximum);
        }

        $shares = [];
        $allocated = BigInteger::zero();
        foreach ($maxima as $maximum) {
            $share = BigRational::of($units)->multipliedBy($maximum)->dividedBy($ceiling->toBigRational())
                ->toScale(0, RoundingMode::Down)
                ->toBigInteger();
            $shares[] = $share;
            $allocated = $allocated->plus($share);
        }

        $remainder = $units->minus($allocated)->toInt();
        for ($index = 0; $index < $remainder; $index++) {
            $position = $index % count($shares);
            $shares[$position] = $shares[$position]->plus(1);
        }

        return array_map(
            fn (BigInteger $units): string => self::plain(BigDecimal::ofUnscaledValue($units, self::WEIGHT_SCALE)),
            $shares,
        );
    }

    private static function plain(BigDecimal $value): string
    {
        return (string) $value->toScale(self::WEIGHT_SCALE)->strippedOfTrailingZeros();
    }

    public static function rubric(array $row, ItemKind $kind): array
    {
        $guide = trim((string) ($row['rubric'] ?? ''));
        $criteria = $row['criteria'] ?? [];
        if ($criteria === []) {
            return ['guide' => $guide];
        }

        if ($kind !== ItemKind::Assignment) {
            throw ValidationException::withMessages(['items' => 'Scored rubrics are supported only for assignments.']);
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
                    throw ValidationException::withMessages(['items' => 'Level points exceed the item maximum.']);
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
                throw ValidationException::withMessages(['items' => 'Each rubric criterion needs two to twenty levels.']);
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
            throw ValidationException::withMessages(['items' => 'Too many rubric criteria.']);
        }

        if (! $total->isEqualTo($maximum)) {
            throw ValidationException::withMessages(['items' => 'Criterion maxima must total the item maximum.']);
        }

        return ['guide' => $guide, 'criteria' => $normalized];
    }

    /** @return list<array{minimum:string,grade:string}> */
    private static function boundaries(array $rows): array
    {
        $boundaries = [];
        $coversZero = false;
        foreach ($rows as $row) {
            $minimum = BigDecimal::of((string) $row['minimum']);
            $coversZero = $coversZero || $minimum->isZero();
            $boundaries[] = ['minimum' => (string) $minimum, 'grade' => (string) $row['grade']];
        }

        if ($boundaries === [] || ! $coversZero) {
            throw ValidationException::withMessages(['boundaries' => 'Grade boundaries must include zero.']);
        }

        return $boundaries;
    }
}
