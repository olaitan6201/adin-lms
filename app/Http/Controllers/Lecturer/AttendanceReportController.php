<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Models\Offering;
use App\Policies\LearningPolicy;
use App\Services\Lecturer\AttendanceReport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The attendance report download for one offering the lecturer is allocated to.
 */
final class AttendanceReportController extends Controller
{
    public function __invoke(
        Request $request,
        Offering $offering,
        LearningPolicy $policy,
        AttendanceReport $report,
    ): StreamedResponse {
        abort_unless($policy->allocated($request->user()->id, $offering), 403);

        return response()->streamDownload(
            function () use ($offering, $report): void {
                $stream = fopen('php://output', 'wb');
                fputcsv($stream, $report->headings(), escape: '');

                foreach ($report->rows($offering) as $row) {
                    fputcsv($stream, array_map($this->cell(...), $row), escape: '');
                }

                fclose($stream);
            },
            $report->filename($offering),
            ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store'],
        );
    }

    /** A leading formula character is neutralised before the value reaches a spreadsheet. */
    private function cell(string|int $value): string|int
    {
        if (! is_string($value)) {
            return $value;
        }

        return preg_match('/^\s*[=+@\-\t\r]/', $value) === 1 ? "'{$value}" : $value;
    }
}
