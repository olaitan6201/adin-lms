<?php

namespace App\Http\Controllers\Student;

use App\Enums\Assessment\AssessmentEvent;
use App\Http\Controllers\Controller;
use App\Models\Grade;
use App\Services\Academics\AcademicPeriod;
use App\Services\Assessment\ScoreLedger;
use App\Services\Student\ResultSheetPdf;
use App\Services\Student\StudentGradeInputs;
use App\Services\Student\StudentOverviewCourses;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The learner's aggregate result sheet: the download the results screen's header control points at.
 *
 * The rows come from the two reads the screen itself uses — StudentOverviewCourses for the scope and
 * StudentGradeInputs for the released revisions — so the document and the screen cannot disagree, and
 * no result that has not been approved and published reaches the page. A learner with nothing released
 * is met the way the neighbouring learner records are: an absent document, never an empty sheet.
 */
final class ResultSheetController extends Controller
{
    public function __invoke(
        Request $request,
        StudentOverviewCourses $courses,
        StudentGradeInputs $grades,
        AcademicPeriod $period,
        ScoreLedger $ledger,
        ResultSheetPdf $sheet,
    ): Response {
        $learner = $request->user();
        $student = $learner->student;
        abort_unless($student !== null, 403);
        $scope = $courses->record($learner);
        $rows = $grades->rows($scope);
        abort_if($rows === [], 404, 'No published result has been released to you yet.');

        $this->record($rows, $ledger, (string) $learner->id);

        return $sheet->download($student, $period->current(), $scope['units'], $rows);
    }

    /**
     * One `grade.export` entry per revision the document carries, against the grade row itself — the
     * subject the per-course sheet audits. The rows already hold those ids, so the trail costs no
     * second read of the grades table and no figure is taken from a different source.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function record(array $rows, ScoreLedger $ledger, string $actor): void
    {
        $keys = array_map(fn (array $row): array => ['id' => $row['id']], $rows);

        foreach (Grade::query()->hydrate($keys) as $grade) {
            $ledger->audit(AssessmentEvent::GradeExported, $grade, $actor, ['scope' => 'aggregate']);
        }
    }
}
