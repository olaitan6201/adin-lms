<?php

namespace App\Services\Academics;

use App\Models\Course;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AcademicCoreCatalogue
{
    private const ROWS_PER_PAGE = 25;

    public function __construct(private readonly AcademicCoreCatalogueRows $rows) {}

    /**
     * @param  array{q?: string|null, level?: string|null, semester?: int|string|null, requirement?: string|null}  $filters
     * @return array{
     *     rows: list<array<string, mixed>>, total: int,
     *     previous: int|null, next: int|null,
     *     current: int, last: int, from: int|null, to: int|null
     * }
     */
    public function read(int $page = 1, array $filters = []): array
    {
        $query = $this->courses($filters);
        $total = (clone $query)->count();
        $courses = $query->simplePaginate(self::ROWS_PER_PAGE, ['courses.id', 'courses.code'], 'course_page', $page);

        return [
            'rows' => $this->rows->for($courses->getCollection()),
            'total' => $total,
            'previous' => $courses->onFirstPage() ? null : max(1, $courses->currentPage() - 1),
            'next' => $courses->hasMorePages() ? $courses->currentPage() + 1 : null,
            'current' => $courses->currentPage(),
            'last' => max(1, (int) ceil($total / self::ROWS_PER_PAGE)),
            'from' => $courses->firstItem(),
            'to' => $courses->lastItem(),
        ];
    }

    public function definition(Course $course): array
    {
        return $this->rows->for(new \Illuminate\Database\Eloquent\Collection([$course]))[0];
    }

    /**
     * The catalogue page a course sits on under the current filters, so a direct
     * course link opens the drawer on the page that holds its row.
     *
     * @param  array{q?: string|null, level?: string|null, semester?: int|string|null, requirement?: string|null}  $filters
     */
    public function pageFor(string $code, array $filters = []): int
    {
        $before = $this->courses($filters)->where('courses.code', '<', $code)->count();

        return intdiv($before, self::ROWS_PER_PAGE) + 1;
    }

    /**
     * @return array{levels: list<string>, semesters: list<int>, requirements: list<string>}
     */
    public function options(): array
    {
        return [
            'levels' => DB::table('programme_levels as levels')
                ->join('curriculum_courses as entries', 'entries.programme_level_id', '=', 'levels.id')
                ->distinct()
                ->orderBy('levels.label')
                ->pluck('levels.label')
                ->all(),
            'semesters' => DB::table('curriculum_courses')
                ->distinct()
                ->orderBy('semester_position')
                ->pluck('semester_position')
                ->map(fn (int|string $value): int => (int) $value)
                ->values()
                ->all(),
            'requirements' => ['core', 'elective', 'general_studies'],
        ];
    }

    /**
     * The courses the catalogue lists for these filters, in table order. The export
     * walks the same query so a filtered download matches the filtered table.
     *
     * @param  array{q?: string|null, level?: string|null, semester?: int|string|null, requirement?: string|null}  $filters
     */
    public function courses(array $filters = []): Builder
    {
        return $this->filtered($filters)->orderBy('courses.code');
    }

    /**
     * @param  array{q?: string|null, level?: string|null, semester?: int|string|null, requirement?: string|null}  $filters
     */
    private function filtered(array $filters): Builder
    {
        $query = Course::query();
        $term = $filters['q'] ?? null;

        if (is_string($term) && trim($term) !== '') {
            $like = '%'.addcslashes(mb_strtolower(trim($term)), '\\%_').'%';

            $query->where(function (Builder $query) use ($like): void {
                $query->whereRaw('lower(courses.code) like ?', [$like])
                    ->orWhereExists(fn ($sub) => $sub->selectRaw('1')
                        ->from('curriculum_courses')
                        ->whereColumn('curriculum_courses.course_id', 'courses.id')
                        ->whereRaw('lower(curriculum_courses.title) like ?', [$like]))
                    ->orWhereExists(fn ($sub) => $sub->selectRaw('1')
                        ->from('course_revisions')
                        ->whereColumn('course_revisions.course_id', 'courses.id')
                        ->whereRaw('lower(course_revisions.title) like ?', [$like]));
            });
        }

        $ids = $this->matchingPlacementIds($filters);

        if ($ids !== null) {
            $query->whereIn('courses.id', $ids);
        }

        return $query;
    }

    /**
     * The catalogue row is defined by a course's newest placement, so the placement
     * facets are matched against that same row and not against superseded versions.
     *
     * @param  array{level?: string|null, semester?: int|string|null, requirement?: string|null}  $filters
     * @return list<string>|null Null when no placement facet is active.
     */
    private function matchingPlacementIds(array $filters): ?array
    {
        $level = $filters['level'] ?? null;
        $semester = $filters['semester'] ?? null;
        $requirement = $filters['requirement'] ?? null;

        if ($level === null && $semester === null && $requirement === null) {
            return null;
        }

        $placements = DB::table('curriculum_courses as entries')
            ->join('curricula as versions', 'versions.id', '=', 'entries.curriculum_id')
            ->leftJoin('programme_levels as levels', 'levels.id', '=', 'entries.programme_level_id')
            ->orderBy('versions.version')
            ->orderBy('entries.id')
            ->get([
                'entries.course_id', 'entries.semester_position', 'entries.category',
                'entries.compulsory', 'levels.label as level_label',
            ]);

        return $placements->groupBy('course_id')
            ->filter(fn (Collection $rows): bool => $this->matchesPlacement($rows->last(), $level, $semester, $requirement))
            ->keys()
            ->all();
    }

    private function matchesPlacement(object $placement, ?string $level, int|string|null $semester, ?string $requirement): bool
    {
        if ($level !== null && $placement->level_label !== $level) {
            return false;
        }

        if ($semester !== null && (int) $placement->semester_position !== (int) $semester) {
            return false;
        }

        return $requirement === null || $this->requirement($placement) === $requirement;
    }

    private function requirement(object $placement): ?string
    {
        if ($placement->category !== null) {
            return $placement->category;
        }

        if ($placement->compulsory === null) {
            return null;
        }

        return in_array($placement->compulsory, [true, 1, '1', 't'], true) ? 'core' : 'elective';
    }
}
