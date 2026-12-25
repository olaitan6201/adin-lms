<?php

namespace Tests\Feature\Insights;

use App\Enums\EnrolmentStatus;

/**
 * LMS-15-01's fail-closed clause: a departmental rollup wider than the published row limit is refused whole
 * rather than published truncated. The page keeps its rows off the table and names the limit, and the export
 * for the same selection answers 422 instead of streaming a part of the cohort.
 */
final class DepartmentalReportLimitTest extends InsightCase
{
    use DepartmentalCampus;

    public function test_a_rollup_past_the_published_row_limit_is_refused(): void
    {
        $campus = $this->departmentalCampus();
        $this->widenTheCampus($campus, 500);
        $this->loginAs('officer');

        foreach (['completion', 'engagement'] as $family) {
            $report = $this->data('/reports?family='.$family);
            $this->assertSame([], $report['table']['rows'], 'A refused '.$family.' report still published rows.');
            $this->assertNotNull($report['limitMessage'], 'The '.$family.' report published past its row limit.');
            $this->get('/reports/export/pdf?family='.$family)->assertUnprocessable();
        }
    }

    /** Records a department and one taught, registered offering for each row past the report's published limit. */
    private function widenTheCampus(array $campus, int $extra): void
    {
        $now = now();
        foreach (range(1, $extra) as $index) {
            $number = str_pad((string) $index, 3, '0', STR_PAD_LEFT);
            $department = $this->record('departments', [
                'faculty_id' => $campus['faculty'], 'code' => "DEMO-X$number", 'name' => "Overflow $number School",
            ]);
            $course = $this->record('courses', ['department_id' => $department, 'code' => "DEMO-X$number"]);
            $entry = $this->record('curriculum_courses', [
                'curriculum_id' => $campus['curriculum'], 'course_id' => $course, 'title' => "Overflow $number",
                'description' => "Row $number of the overflow campus.", 'credits' => '1.0',
                'level_id' => $campus['level'], 'semester_position' => 1, 'compulsory' => true,
            ]);
            $offering = $this->record('offerings', [
                'external_offering_id' => "DEMO-X$number-2027-1", 'curriculum_course_id' => $entry,
                'semester_id' => $campus['termRunning'], 'section' => 'A', 'delivery_mode' => 'blended',
                'status' => 'published', 'approved_by' => $campus['officer'], 'approved_at' => $now,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $seat = $this->record('enrolments', [
                'student_id' => $campus['ada'], 'offering_id' => $offering, 'enrolled_at' => $now,
                'status' => EnrolmentStatus::Registered->value, 'source_revision' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->record('lesson_progress', [
                'enrolment_id' => $seat, 'module_id' => $this->record('modules', [
                    'offering_id' => $offering, 'title' => "Overflow lesson $number", 'position' => 1,
                    'kind' => 'chapter', 'created_at' => $now, 'updated_at' => $now,
                ]), 'last_seen' => $now, 'completed_at' => null,
            ]);
        }
    }
}
