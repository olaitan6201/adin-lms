<?php

namespace App\Services\Lecturer;

use App\Models\AssessmentItem;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Reviews the uploaded rows against the marks already recorded and returns only the scores that
 * would change. A blank or em dash is no change, a value equal to the recorded mark is no change,
 * and a closed result or a non-direct item is refused rather than silently overwritten.
 */
final class LecturerScoreSheetChanges
{
    private const ABSENT = '—';

    public function __construct(private readonly LecturerScoreSheetCell $cell) {}

    /**
     * @param  list<list<string>>  $table
     * @param  list<array<string, string>>  $columns
     * @param  array<string, list<array<string, mixed>>>  $learners
     * @param  Collection<string, AssessmentItem>  $items
     * @return list<array{0: AssessmentItem, 1: string, 2: string}>
     */
    public function review(array $table, array $columns, array $learners, Collection $items): array
    {
        $changes = [];
        $seen = [];

        foreach (array_slice($table, 1) as $offset => $row) {
            $line = $offset + 2;

            if ($this->blank($row)) {
                continue;
            }

            $this->guardWidth($row, $columns, $line);
            $learner = $this->learner($row[1], $learners, $seen, $line);
            $changes = [...$changes, ...$this->rowChanges($row, $columns, $learner, $items, $line)];
        }

        return $changes;
    }

    /** @param array<string, list<array<string, mixed>>> $learners @param array<string, true> $seen */
    private function learner(string $cell, array $learners, array &$seen, int $line): array
    {
        $matric = trim($cell);

        if ($matric === '' || ! isset($learners[$matric])) {
            $this->fail($line, "no registered learner has the matric '{$matric}'.");
        }

        if (count($learners[$matric]) > 1) {
            $this->fail($line, "more than one registered learner has the matric '{$matric}'.");
        }

        if (isset($seen[$matric])) {
            $this->fail($line, "the matric '{$matric}' appears more than once in the sheet.");
        }

        $seen[$matric] = true;

        return $learners[$matric][0];
    }

    /**
     * @param  list<string>  $row
     * @param  list<array<string, string>>  $columns
     * @param  array<string, mixed>  $learner
     * @param  Collection<string, AssessmentItem>  $items
     * @return list<array{0: AssessmentItem, 1: string, 2: string}>
     */
    private function rowChanges(array $row, array $columns, array $learner, Collection $items, int $line): array
    {
        $changes = [];

        foreach ($columns as $index => $column) {
            $points = $this->cell->points($row[$index + 2], $column['title'], $column['maximum'], $line);
            $recorded = $learner['marks'][$index] ?? self::ABSENT;

            if ($points === null || $this->cell->unchanged($points, $recorded)) {
                continue;
            }

            if ($learner['state'] !== null) {
                $this->fail($line, $this->locked($learner['student'], (string) $learner['state']));
            }

            $item = $items->get($column['id']);

            if ($item === null || ! $item->kind->acceptsDirectScores()) {
                $this->fail($line, "the {$column['title']} column does not accept direct scores.");
            }

            $changes[] = [$item, (string) $learner['id'], $points];
        }

        return $changes;
    }

    private function locked(string $student, string $state): string
    {
        if (in_array($state, ['computed', 'correction_requested'], true)) {
            return "{$student}'s result is already in moderation; the score sheet is locked until it is approved.";
        }

        return "{$student}'s result is already {$state}; a correction needs an approved version.";
    }

    /** @param list<string> $row @param list<array<string, string>> $columns */
    private function guardWidth(array $row, array $columns, int $line): void
    {
        if (count($row) !== count($columns) + 5) {
            $this->fail($line, 'the row does not have the column count of the score sheet.');
        }
    }

    /** @param list<string> $row */
    private function blank(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim($cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function fail(int $line, string $message): never
    {
        throw ValidationException::withMessages(['sheet' => "Row {$line}: {$message}"]);
    }
}
