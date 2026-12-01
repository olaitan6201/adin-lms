<?php

namespace App\Services\Academics;

use App\Models\Course;

final class AcademicCoreCatalogue
{
    private const ROWS_PER_PAGE = 25;

    public function __construct(private readonly AcademicCoreCatalogueRows $rows) {}

    /**
     * @return array{
     *     rows: list<array<string, mixed>>, total: int,
     *     previous: int|null, next: int|null
     * }
     */
    public function read(int $page = 1): array
    {
        $total = Course::query()->count();
        $courses = Course::query()->orderBy('code')
            ->simplePaginate(self::ROWS_PER_PAGE, ['id', 'code'], 'course_page', $page);

        return [
            'rows' => $this->rows->for($courses->getCollection()),
            'total' => $total,
            'previous' => $courses->onFirstPage() ? null : max(1, $courses->currentPage() - 1),
            'next' => $courses->hasMorePages() ? $courses->currentPage() + 1 : null,
        ];
    }
}
