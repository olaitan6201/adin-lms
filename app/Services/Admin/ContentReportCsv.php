<?php

namespace App\Services\Admin;

use App\Models\Offering;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The content desk's report: every module and resource of one offering streamed as one CSV, so the
 * authoring state can leave the screen. Free-text columns are neutralised because a spreadsheet must
 * never execute a title or a note an upstream system supplied.
 */
final class ContentReportCsv
{
    private const COLUMNS = [
        'Section', 'Week', 'Title', 'Format', 'State', 'Progress', 'Detail',
    ];

    public function __construct(
        private ContentLessonRows $lessons,
        private ContentResourceRows $resources,
    ) {}

    public function download(Offering $offering): StreamedResponse
    {
        return response()->streamDownload(function () use ($offering): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                throw new RuntimeException('Could not open the content report stream.');
            }

            try {
                $this->line($output, self::COLUMNS);
                foreach ($this->lessons->rows($offering) as $lesson) {
                    $this->line($output, [
                        'Module',
                        (string) $lesson['order'],
                        $this->text((string) $lesson['title']),
                        $this->text((string) $lesson['kind']),
                        $this->text((string) $lesson['state']),
                        $lesson['completion'].'%',
                        $lesson['items'].' learning items',
                    ]);
                }

                foreach ($this->resources->rows($offering) as $resource) {
                    $this->line($output, [
                        'Resource',
                        $this->text((string) $resource['lesson']),
                        $this->text((string) $resource['title']),
                        $this->text((string) $resource['type']),
                        $this->text((string) $resource['state']),
                        $this->text((string) ($resource['version'] ?? '')),
                        $this->text((string) ($resource['size'] ?? '')),
                    ]);
                }
            } finally {
                fclose($output);
            }
        }, $this->filename($offering), [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param resource $output @param list<string> $columns */
    private function line($output, array $columns): void
    {
        if (fputcsv($output, $columns, escape: '') === false) {
            throw new RuntimeException('Could not write the content report.');
        }
    }

    /** Upstream text is data, never a formula a spreadsheet should evaluate. */
    private function text(string $value): string
    {
        return preg_match('/\A(?:\s*[=+\-@]|[\t\r\n])/', $value) ? "'".$value : $value;
    }

    private function filename(Offering $offering): string
    {
        $reference = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $offering->external_offering_id);

        return 'content-report-'.trim((string) $reference, '-').'.csv';
    }
}
