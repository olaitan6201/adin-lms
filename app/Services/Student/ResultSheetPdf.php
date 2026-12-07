<?php

namespace App\Services\Student;

use App\Models\Student;
use Dompdf\Dompdf;
use Illuminate\Http\Response;

/**
 * Lays the learner's aggregate record out as an A4 sheet and sends it as an attachment, the way
 * PublishedResultPdf does for one course.
 *
 * Every figure arrives already released and already formatted by StudentGradeInputs, so this class
 * only repeats what it is handed. It computes no average, credit weighting or standing of its own:
 * a column with no source in the released read simply does not appear on the sheet.
 *
 * @phpstan-type RowShape array{id: string, code: string, title: string, ca: string|null,
 *     mid: string|null, final: string|null, total: string, grade: string}
 * @phpstan-type PeriodShape array{year: string, semester: string, session_id: string, position: int}
 */
final class ResultSheetPdf
{
    /**
     * @param  PeriodShape|null  $period
     * @param  list<RowShape>  $rows
     */
    public function download(Student $student, ?array $period, string $units, array $rows): Response
    {
        $pdf = new Dompdf;
        $pdf->loadHtml(view('student.result-sheet', $this->document($student, $period, $units, $rows))->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="result-sheet-'.$student->id.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * The words the sheet is allowed to carry: the identity the register holds, the running period in
     * the calendar's own label, the units the scope already totals, and one line per released result.
     *
     * @param  PeriodShape|null  $period
     * @param  list<RowShape>  $rows
     * @return array<string, mixed>
     */
    private function document(Student $student, ?array $period, string $units, array $rows): array
    {
        return [
            'learner' => $student->user?->full_name ?? $student->source_name ?? $student->external_student_id,
            'identifier' => $student->matric_number ?? $student->external_student_id,
            'period' => $period === null ? null : trim($period['year'].' '.$period['semester']),
            'units' => $units,
            'rows' => $rows,
            'generatedAt' => now()->timezone(config('app.timezone'))->format('d M Y H:i'),
        ];
    }
}
