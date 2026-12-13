<?php

namespace App\Services\Student;

use App\Models\User;

/**
 * The learner's course references, read through the register's own scope so the picker can never offer a
 * course the page would refuse to show a checklist for.
 */
final class StudentCourseOptions
{
    private const LIMIT = 20;

    private const MINIMUM = 2;

    public function __construct(private readonly StudentOverviewCourses $courses) {}

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    public function query(User $user, string $term): array
    {
        $needle = mb_strtolower(trim($term));

        if (mb_strlen($needle) < self::MINIMUM) {
            return [];
        }

        $chosen = array_filter(
            $this->courses->build($user)['rows'],
            fn (array $row): bool => str_contains(mb_strtolower($row['code'].' '.$row['title']), $needle),
        );

        return array_map(
            fn (array $row): array => [
                'value' => $row['id'],
                'label' => $row['code'].' · '.$row['title'],
                'description' => $row['code'],
            ],
            array_slice(array_values($chosen), 0, self::LIMIT),
        );
    }
}
