<?php

namespace App\Services\Lecturer;

use App\Enums\Assessment\ItemKind;
use App\Models\Gradebook;
use App\Models\Offering;

/**
 * The lecturer score sheet in the prototype's shape: one editable cell per assessment item, the
 * computed total, the grade and the workflow stage, with the score and compute endpoints only
 * where the domain accepts a direct mark from this lecturer. The CSV headings the download carries
 * come from the same builder the import validates against.
 */
final class LecturerGradebookSheet
{
    private const ABSENT = '—';

    public function __construct(
        private readonly LecturerSheetStage $stages,
        private readonly LecturerSheetLabels $labels,
        private readonly LecturerScoreSheetCsv $csv,
    ) {}

    /**
     * @param  array{columns: list<array<string, string>>, rows: list<array<string, mixed>>, counts: array<string, int>}  $read
     * @return array<string, mixed>
     */
    public function build(?Offering $offering, ?Gradebook $book, array $read, bool $canMark): array
    {
        $shorts = $this->labels->shorts(array_column($read['columns'], 'title'));
        $columns = [];
        foreach ($read['columns'] as $index => $column) {
            $columns[] = $this->column($column, $shorts[$index], $canMark, $offering);
        }

        $rows = array_map(fn (array $row): array => $this->row($row, $book, $columns), $read['rows']);
        $awaiting = count(array_filter($rows, fn (array $row): bool => $row['stage'] === 'awaiting'));

        return [
            'subtitle' => $offering === null ? '' : $this->labels->subtitle($offering, $read['columns']),
            'headings' => $this->csv->headings($read['columns']),
            'columns' => $columns,
            'rows' => $rows,
            'counts' => $this->stages->counts($read['counts'], $awaiting),
        ];
    }

    /** @param  array<string, string>  $column */
    private function column(array $column, string $short, bool $canMark, ?Offering $offering): array
    {
        $direct = ItemKind::from($column['kind'])->acceptsDirectScores();

        return [
            'id' => $column['id'],
            'title' => $column['title'],
            'short' => $short,
            'maximum' => $column['maximum'],
            'direct' => $direct,
            'score' => $direct && $canMark && $offering !== null
                ? route('lecturer.gradebook.score', ['offering' => $offering->id, 'item' => $column['id']], absolute: false)
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $columns
     * @return array<string, mixed>
     */
    private function row(array $row, ?Gradebook $book, array $columns): array
    {
        $stage = $this->stages->stage($row['state']);
        $marks = $this->marks($row['marks'], $columns, $stage['key'] === 'entered');
        $complete = $marks !== [] && collect($marks)->every(fn (array $mark): bool => $mark['value'] !== '');
        $awaiting = $stage['key'] === 'entered' && ! $complete;

        return [
            'id' => $row['id'],
            'student' => $row['student'],
            'matric' => $row['matric'],
            'marks' => $marks,
            'total' => $row['total'] === null ? null : rtrim($row['total'], '%'),
            'grade' => $row['grade'],
            'stage' => $awaiting ? 'awaiting' : $stage['key'],
            'stageLabel' => $awaiting ? 'Awaiting result' : $stage['label'],
            'stageTone' => $stage['tone'],
            'evidence' => $row['evidence'],
            'compute' => $this->computeUrl($book, $row['id'], $stage['key'], $complete, $columns),
        ];
    }

    /**
     * @param  list<string>  $marks
     * @param  list<array<string, mixed>>  $columns
     * @return list<array<string, mixed>>
     */
    private function marks(array $marks, array $columns, bool $editable): array
    {
        return array_map(function (array $column, int $index) use ($marks, $editable): array {
            $points = $marks[$index] ?? self::ABSENT;

            return [
                'item' => $column['id'],
                'points' => $points,
                'value' => $points === self::ABSENT ? '' : $points,
                'editable' => $editable && $column['score'] !== null,
            ];
        }, $columns, array_keys($columns));
    }

    /** @param  list<array<string, mixed>>  $columns */
    private function computeUrl(?Gradebook $book, string $enrolment, string $stage, bool $complete, array $columns): ?string
    {
        $markable = collect($columns)->contains(fn (array $column): bool => $column['score'] !== null);
        $open = $stage === 'entered';

        if ($book === null || ! $markable || ! $complete || ! $open) {
            return null;
        }

        return route('assessment.compute', ['book' => $book->id, 'enrolment' => $enrolment], absolute: false);
    }
}
