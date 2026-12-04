<?php

namespace App\Services\Lecturer;

use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * The score sheet's CSV contract, shared by the download the lecturer edits and the import that reads
 * it back. The header is built here and served with the sheet, so the export and the import cannot
 * disagree about a column; the cell decoder mirrors the export's spreadsheet-safe prefix.
 */
final class LecturerScoreSheetCsv
{
    private const LEAD = ['Student', 'Matric'];

    private const TAIL = ['Total', 'Grade', 'State'];

    /**
     * @param  list<array<string, string>>  $columns
     * @return list<string>
     */
    public function headings(array $columns): array
    {
        $items = array_map(fn (array $column): string => $column['title'].' /'.$column['maximum'], $columns);

        return [...self::LEAD, ...$items, ...self::TAIL];
    }

    /**
     * @return list<list<string>>
     */
    public function table(UploadedFile $file): array
    {
        $handle = fopen($file->getPathname(), 'rb');

        if ($handle === false) {
            throw new RuntimeException('Could not read the uploaded score sheet.');
        }

        try {
            $table = [];

            while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $table[] = array_map(fn (mixed $cell): string => $this->cell((string) $cell), $row);
            }

            return $table;
        } finally {
            fclose($handle);
        }
    }

    /** Undo the export's byte-order mark and the apostrophe it prefixes to spreadsheet formulas. */
    private function cell(string $value): string
    {
        $value = (string) preg_replace('/\A\xEF\xBB\xBF/', '', $value);

        return preg_match("/\\A'(?=\\s*[=+@\\-\\t\\r])/u", $value) === 1 ? substr($value, 1) : $value;
    }
}
