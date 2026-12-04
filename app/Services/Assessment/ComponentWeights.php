<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\ItemKind;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Turns the lecturer's enabled components into the weighted item rows the gradebook stores.
 * Each component holds one percentage; its member items receive shares of it in proportion to
 * their maxima, at eight decimal places, so the item total stays exactly 100.
 */
final class ComponentWeights
{
    private const WEIGHT_SCALE = 8;

    /**
     * @param  list<array{key: string, weight: string, items: list<array{title: string, maximum: string}>}>  $rows
     * @return array{
     *     components: list<array{title: string, weight: string}>,
     *     items: list<array<string, mixed>>
     * }
     */
    public static function normalize(array $rows): array
    {
        $total = BigDecimal::zero();
        $components = [];
        $items = [];
        foreach ($rows as $row) {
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

        return compact('components', 'items');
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
                'rubric' => AssessmentPolicy::rubric($itemRow, $kind),
            ];
        }

        if ($members === []) {
            throw ValidationException::withMessages(['components' => 'Every enabled component needs at least one item.']);
        }

        return $members;
    }

    /**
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
}
