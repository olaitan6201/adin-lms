<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

/**
 * Rebuilds the downloaded score sheet in the exact shape the browser writes: every cell quoted,
 * CRLF line endings, and the spreadsheet-safe apostrophe the export prefixes to a formula-like cell.
 * Tests edit these rows and upload them back, so the import is exercised on the real file contract.
 */
trait BuildsScoreSheetCsv
{
    /**
     * @param  array<string, mixed>  $sheet
     * @return list<list<string>>
     */
    private function exportedRows(array $sheet): array
    {
        return array_map(fn (array $row): array => [
            (string) $row['student'],
            (string) $row['matric'],
            ...array_map(fn (array $mark): string => (string) $mark['points'], $row['marks']),
            (string) ($row['total'] ?? '—'),
            (string) ($row['grade'] ?? '—'),
            (string) $row['stageLabel'],
        ], $sheet['rows']);
    }

    /**
     * @param  list<string>  $headings
     * @param  list<list<string>>  $rows
     */
    private function scoreSheetCsv(array $headings, array $rows): string
    {
        $lines = [$headings, ...$rows];

        return implode("\r\n", array_map(
            fn (array $line): string => implode(',', array_map(fn (string $cell): string => $this->quote($cell), $line)),
            $lines,
        ));
    }

    private function uploadScoreSheet(User $user, string $offering, string $csv): TestResponse
    {
        return $this->withSession(['security.mfa_user' => $user->id])
            ->actingAs($user->fresh())
            ->post('/lecturer/gradebook/'.$offering.'/import', [
                'sheet' => UploadedFile::fake()->createWithContent('gradebook.csv', $csv),
            ]);
    }

    private function quote(string $cell): string
    {
        $safe = preg_match('/^\s*[=+@\-\t\r]/', $cell) === 1 ? "'".$cell : $cell;

        return '"'.str_replace('"', '""', $safe).'"';
    }
}
