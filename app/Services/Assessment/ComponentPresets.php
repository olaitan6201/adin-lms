<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\ItemKind;

/**
 * The five assessment components a lecturer may enable when configuring a gradebook, in the
 * prototype's order, with the institution's default weight for each and its initial A–F scale.
 * The scale itself stays the examination officer's: this is the fallback until the institution
 * scale is saved under the assessment settings.
 */
final class ComponentPresets
{
    /** The largest share any component other than the final examination may carry. */
    private const CEILING = '20';

    /** The smallest share the final examination may carry, so the certified exam stays the largest. */
    private const FINAL_FLOOR = '40';

    private const FINAL_KEY = 'exam';

    /** @var list<array{key: string, title: string, kind: ItemKind, weight: string}> */
    private const COMPONENTS = [
        ['key' => 'assignment', 'title' => 'Assignments and quizzes', 'kind' => ItemKind::Assignment, 'weight' => '20'],
        ['key' => 'attendance', 'title' => 'Participation', 'kind' => ItemKind::Attendance, 'weight' => '10'],
        ['key' => 'manual', 'title' => 'Mid-term', 'kind' => ItemKind::Manual, 'weight' => '20'],
        ['key' => 'continuous', 'title' => 'Practical', 'kind' => ItemKind::Continuous, 'weight' => '10'],
        ['key' => 'exam', 'title' => 'Final', 'kind' => ItemKind::Exam, 'weight' => '40'],
    ];

    /** @return list<array{key: string, title: string, kind: ItemKind, weight: string}> */
    public static function all(): array
    {
        return self::COMPONENTS;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_column(self::COMPONENTS, 'key');
    }

    /** The highest percentage a component may be given, or null when it is bounded below instead. */
    public static function ceiling(string $key): ?string
    {
        return $key === self::FINAL_KEY ? null : self::CEILING;
    }

    /** The lowest percentage a component may be given, or null when it is capped instead. */
    public static function floor(string $key): ?string
    {
        return $key === self::FINAL_KEY ? self::FINAL_FLOOR : null;
    }

    /** @return ?array{key: string, title: string, kind: ItemKind, weight: string} */
    public static function find(string $key): ?array
    {
        return self::firstWhere('key', $key);
    }

    /** @return ?array{key: string, title: string, kind: ItemKind, weight: string} */
    public static function findByTitle(string $title): ?array
    {
        return self::firstWhere('title', $title);
    }

    /** @return ?array{key: string, title: string, kind: ItemKind, weight: string} */
    private static function firstWhere(string $field, string $value): ?array
    {
        foreach (self::COMPONENTS as $component) {
            if ($component[$field] === $value) {
                return $component;
            }
        }

        return null;
    }

    /** @return list<array{minimum: string, grade: string, points: string}> */
    public static function boundaries(): array
    {
        return [
            ['minimum' => '70', 'grade' => 'A', 'points' => '5'],
            ['minimum' => '60', 'grade' => 'B', 'points' => '4'],
            ['minimum' => '50', 'grade' => 'C', 'points' => '3'],
            ['minimum' => '45', 'grade' => 'D', 'points' => '2'],
            ['minimum' => '40', 'grade' => 'E', 'points' => '1'],
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
        ];
    }
}
