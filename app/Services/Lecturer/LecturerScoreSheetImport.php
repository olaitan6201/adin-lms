<?php

namespace App\Services\Lecturer;

use App\Models\AssessmentItem;
use App\Models\Gradebook;
use App\Models\Offering;
use App\Models\User;
use App\Services\Admin\GradebookRows;
use App\Services\Assessment\ScoreLedger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The round trip for the sheet the lecturer downloads: the header must be this course's current
 * sheet, rows are matched by matric among the registered enrolments, and every accepted mark is a
 * new version in the score ledger written with the import reason. One rejected row rejects the file.
 */
final class LecturerScoreSheetImport
{
    private const REASON = 'Imported from the lecturer score sheet.';

    public function __construct(
        private readonly GradebookRows $rows,
        private readonly LecturerScoreSheetCsv $csv,
        private readonly LecturerScoreSheetChanges $changes,
        private readonly ScoreLedger $ledger,
    ) {}

    public function run(UploadedFile $file, Offering $offering, User $actor): int
    {
        $book = Gradebook::query()->where('offering_id', $offering->id)->firstOrFail();

        return DB::transaction(fn (): int => $this->apply($file, $book, (string) $actor->id));
    }

    private function apply(UploadedFile $file, Gradebook $book, string $actor): int
    {
        $read = $this->rows->for($book);
        $table = $this->csv->table($file);
        $this->guardHeader($table[0] ?? [], $this->csv->headings($read['columns']));
        $items = AssessmentItem::query()
            ->where('gradebook_id', $book->id)
            ->with('gradebook:id,offering_id')
            ->orderBy('id')
            ->get()
            ->keyBy('id');
        $changes = $this->changes->review($table, $read['columns'], $this->learners($read['rows']), $items);

        foreach ($changes as [$item, $enrolment, $points]) {
            $this->ledger->append($item, $enrolment, $points, self::REASON, $actor);
        }

        return count($changes);
    }

    /** @param list<array<string, mixed>> $rows @return array<string, list<array<string, mixed>>> */
    private function learners(array $rows): array
    {
        $learners = [];

        foreach ($rows as $row) {
            $learners[(string) $row['matric']][] = $row;
        }

        return $learners;
    }

    /** @param list<string> $actual @param list<string> $expected */
    private function guardHeader(array $actual, array $expected): void
    {
        if (array_map(fn (string $cell): string => trim($cell), $actual) !== $expected) {
            throw ValidationException::withMessages([
                'sheet' => "The uploaded file is not this course's score sheet. Download the sheet again and upload it unchanged.",
            ]);
        }
    }
}
