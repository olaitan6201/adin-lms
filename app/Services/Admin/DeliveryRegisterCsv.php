<?php

namespace App\Services\Admin;

use App\Models\Offering;
use App\Services\Roster\ImportRosterFile;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The delivery desk's CSV contract: the roster-feed header the import parses, and the offerings
 * register streamed for whichever filters the desk is narrowed to. Free-text columns are
 * neutralised so a spreadsheet cannot execute a value an upstream registrar system supplied.
 */
final class DeliveryRegisterCsv
{
    private const COLUMNS = [
        'External reference', 'Course code', 'Course title', 'Term', 'Section',
        'Mode', 'Instructors', 'Students', 'Completion (%)', 'State',
    ];

    public function __construct(
        private DeliveryOfferingRows $rows,
        private DeliveryRoster $roster,
    ) {}

    /**
     * The feed a registrar works from for one offering: the columns the desk import parses, prefilled
     * with the enrolments that offering already holds. Every identifier in the file came from the
     * desk or the upstream feed, so nobody has to type a reference from memory, and re-uploading the
     * sheet unchanged reconciles nothing because each row keeps its revision.
     */
    public function template(?Offering $offering): string
    {
        $output = fopen('php://temp', 'wb');
        if ($output === false) {
            throw new RuntimeException('Could not build the roster feed template.');
        }

        try {
            $this->line($output, ImportRosterFile::SCOPED_HEADER);
            foreach ($offering === null ? [] : $this->roster->worksheet($offering) as $row) {
                $this->line($output, array_map($this->text(...), $row));
            }

            rewind($output);

            return (string) stream_get_contents($output);
        } finally {
            fclose($output);
        }
    }

    public function download(array $filters): StreamedResponse
    {
        return response()->streamDownload(function () use ($filters): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                throw new RuntimeException('Could not open the delivery register stream.');
            }

            try {
                $this->line($output, self::COLUMNS);
                $this->rows->batch($filters, function (array $batch) use ($output): void {
                    $this->rows($output, $batch);
                });
            } finally {
                fclose($output);
            }
        }, $this->filename($filters), [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param resource $output @param list<string> $columns */
    private function line($output, array $columns): void
    {
        if (fputcsv($output, $columns, escape: '') === false) {
            throw new RuntimeException('Could not write the delivery register export.');
        }
    }

    /** @param resource $output @param list<array<string, mixed>> $batch */
    private function rows($output, array $batch): void
    {
        foreach ($batch as $row) {
            $this->line($output, [
                $this->text((string) ($row['external'] ?? '')),
                $this->text((string) ($row['code'] ?? '')),
                $this->text((string) ($row['title'] ?? '')),
                $this->text((string) ($row['term'] ?? '')),
                $this->text((string) ($row['section'] ?? '')),
                $this->word($row['mode']),
                $this->text(implode(', ', $row['instructors'])),
                (string) $row['students'],
                $row['completion'] === null ? '' : (string) $row['completion'],
                $this->word($row['state']),
            ]);
        }
    }

    /** Upstream text is data, never a formula a spreadsheet should evaluate. */
    private function text(string $value): string
    {
        return preg_match('/\A(?:\s*[=+\-@]|[\t\r\n])/', $value) ? "'".$value : $value;
    }

    /** The stored value is already the table's label with a lower-case first letter, so this only capitalises it. */
    private function word(mixed $value): string
    {
        return $value === null ? '' : ucfirst((string) $value);
    }

    /** Names the file for the narrowing it carries so it cannot be mistaken for the whole register. */
    private function filename(array $filters): string
    {
        $state = $filters['state'] ?? null;
        $suffix = $state === null ? '' : "-{$state}";
        $narrowed = array_diff_key($filters, array_flip(['state', 'offering_page'])) !== [] ? '-filtered' : '';

        return "delivery-offerings{$suffix}{$narrowed}.csv";
    }
}
