<?php

namespace App\Services\Academics;

use Illuminate\Database\Eloquent\Collection;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams every course the catalogue lists for the active filters, across all pages, with
 * the columns the table shows. It reads courses and curricula only: no answer keys,
 * attempts or unpublished grades.
 */
final class AcademicCoreCatalogueExport
{
    private const COLUMNS = ['Code', 'Title', 'Units', 'Level', 'Semester', 'Type', 'Prerequisite', 'State'];

    private const CHUNK = 250;

    public function __construct(
        private readonly AcademicCoreCatalogue $catalogue,
        private readonly AcademicCoreCatalogueRows $rows,
    ) {}

    /**
     * @param  array{q?: string|null, level?: string|null, semester?: int|string|null, requirement?: string|null}  $filters
     */
    public function download(array $filters = []): StreamedResponse
    {
        return response()->streamDownload(function () use ($filters): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                throw new RuntimeException('Could not open the curriculum catalogue stream.');
            }

            try {
                $this->line($output, self::COLUMNS);
                $this->catalogue->courses($filters)->chunk(self::CHUNK, function (Collection $courses) use ($output): void {
                    foreach ($this->rows->for($courses) as $row) {
                        $this->line($output, $this->columns($row));
                    }
                });
            } finally {
                fclose($output);
            }
        }, 'curriculum-catalogue.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param  resource  $output  @param  list<string>  $columns */
    private function line($output, array $columns): void
    {
        if (fputcsv($output, $columns, escape: '') === false) {
            throw new RuntimeException('Could not write the curriculum catalogue export.');
        }
    }

    /** @param  array<string, mixed>  $row  @return list<string> */
    private function columns(array $row): array
    {
        return [
            $this->text((string) $row['code']),
            $this->text($row['title'] === null ? 'Untitled course' : (string) $row['title']),
            (string) ($row['units'] ?? ''),
            $this->text((string) ($row['level'] ?? 'Not placed')),
            $row['semester'] === null ? '' : (string) $row['semester'],
            $this->type($row['requirement']),
            $this->text((string) ($row['prerequisite'] ?? '')),
            $this->state($row['state']),
        ];
    }

    private function type(?string $requirement): string
    {
        if ($requirement === null) {
            return 'Not placed';
        }

        return $requirement === 'core' ? 'Compulsory' : 'Elective';
    }

    private function state(?string $state): string
    {
        return $state === null ? 'Not placed' : ucfirst($state);
    }

    /** Neutralise spreadsheet formula injection in any free-text column. */
    private function text(string $value): string
    {
        return preg_match('/\A(?:\s*[=+\-@]|[\t\r\n])/', $value) ? "'".$value : $value;
    }
}
