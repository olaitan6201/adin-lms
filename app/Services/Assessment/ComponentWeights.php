<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Gradebook;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * Turns the lecturer's enabled components into the weighted item rows the gradebook stores. Each
 * component holds one percentage; its member items receive shares of it in proportion to their maxima,
 * at eight decimal places, so the item total stays exactly 100. See WeightShares for the arithmetic.
 *
 * The members are the course's own records, never names typed into the grading policy: an assignment
 * already on the gradebook keeps its title, maximum and rubric, and an assignments component with no
 * assignment set yet keeps its percentage in reserve until one is.
 */
final class ComponentWeights
{
    /**
     * @param  list<array{key: string, weight: string}>  $rows
     * @return array{
     *     components: list<array{title: string, weight: string}>,
     *     items: list<array<string, mixed>>
     * }
     */
    public static function normalize(array $rows, ?Gradebook $book = null): array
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

            self::assertWithinLimits($preset, $weight);

            $total = $total->plus($weight);
            $members = self::members($preset, $weight, $book);
            $shares = WeightShares::distribute($weight, array_column($members, 'maximum'));
            foreach ($members as $index => $member) {
                $items[] = [
                    'id' => $member['id'],
                    'title' => $member['title'],
                    'kind' => $preset['kind'],
                    'weight_percent' => $shares[$index],
                    'maximum_score' => $member['maximum'],
                    'rubric' => $member['rubric'],
                    'component' => ['title' => $preset['title'], 'weight' => WeightShares::plain($weight)],
                ];
            }

            $components[] = ['title' => $preset['title'], 'weight' => WeightShares::plain($weight)];
        }

        if ($components === [] || ! $total->isEqualTo(100)) {
            throw ValidationException::withMessages(['components' => 'Component weights must total 100%.']);
        }

        return compact('components', 'items');
    }

    /**
     * The institutional range for one component's percentage. Continuous assessment may not carry more
     * than the cap, and the final examination may not carry less than its floor, so a course cannot be
     * graded on coursework alone or an exam reduced below the certified share.
     *
     * @param  array{key: string, title: string, kind: ItemKind, weight: string}  $preset
     */
    private static function assertWithinLimits(array $preset, BigDecimal $weight): void
    {
        $ceiling = ComponentPresets::ceiling($preset['key']);
        if ($ceiling !== null && $weight->isGreaterThan(BigDecimal::of($ceiling))) {
            throw ValidationException::withMessages([
                'components' => $preset['title'].' may not exceed '.$ceiling.'%.',
            ]);
        }

        $floor = ComponentPresets::floor($preset['key']);
        if ($floor !== null && $weight->isLessThan(BigDecimal::of($floor))) {
            throw ValidationException::withMessages([
                'components' => $preset['title'].' must carry at least '.$floor.'%.',
            ]);
        }
    }

    /**
     * The records a component aggregates. Assignments are the course's own assignment records, so a
     * component with none yet has nothing to share its percentage between and waits for them. The
     * single-score components are one entry each, taken from the gradebook when it already has one.
     *
     * @param  array{key: string, title: string, kind: ItemKind, weight: string}  $preset
     * @return list<array{id: string|null, title: string, maximum: string, rubric: array<string, mixed>}>
     */
    private static function members(array $preset, BigDecimal $weight, ?Gradebook $book): array
    {
        $recorded = $book === null
            ? collect()
            : AssessmentItem::where('gradebook_id', $book->id)
                ->where('kind', $preset['kind']->value)
                ->orderBy('id')
                ->get();

        if ($recorded->isNotEmpty()) {
            return $recorded->map(fn (AssessmentItem $item): array => self::member($item, $preset))->all();
        }

        if ($preset['kind'] === ItemKind::Assignment) {
            return [];
        }

        return [[
            'id' => null,
            'title' => $preset['title'],
            'maximum' => WeightShares::plain($weight),
            'rubric' => ['guide' => ''],
        ]];
    }

    /**
     * @param  array{key: string, title: string, kind: ItemKind, weight: string}  $preset
     * @return array{id: string|null, title: string, maximum: string, rubric: array<string, mixed>}
     */
    private static function member(AssessmentItem $item, array $preset): array
    {
        return [
            'id' => $item->id,
            'title' => $item->title,
            'maximum' => self::maximum($item),
            'rubric' => is_array($item->rubric) ? $item->rubric : ['guide' => ''],
        ];
    }

    public static function maximum(AssessmentItem $item): string
    {
        $maximum = BigDecimal::of((string) $item->maximum_score);
        if ($maximum->isNegative() || $maximum->isZero()) {
            throw ValidationException::withMessages([
                'components' => $item->title.' needs a maximum before the component can be weighted.',
            ]);
        }

        return WeightShares::plain($maximum);
    }
}
