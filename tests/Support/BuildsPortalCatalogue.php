<?php

namespace Tests\Support;

use App\Models\AuditLog;
use App\Services\Portal\PortalHydration;
use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Support\Facades\DB;

/**
 * The institutional catalogue stood up locally: two programmes in two departments sharing one course.
 *
 * The shared course is the point. A general studies unit is owned by the school that teaches it and required
 * by every programme, so a single-programme fixture could never show whether the feed keeps one record and
 * points two plans at it. Each row is written through the published contract, which means a writer that
 * invents a column fails here instead of against a live server, and one programme deliberately carries a
 * requirement naming a pathway the feed never published.
 */
trait BuildsPortalCatalogue
{
    use BuildsPortalApproval;

    protected bool $published = false;

    protected function publish(bool $writes = true, bool $lecturers = false, ?int $limit = null): PortalHydrationLedger
    {
        PortalFeed::boot();
        if (! $this->published) {
            $this->published = true;
            $this->rows();
        }

        return app(PortalHydration::class)->run($writes, null, $lecturers, null, $limit);
    }

    protected function rows(): void
    {
        PortalFeed::insert('faculties', [
            ['faculty_code' => 'FOC', 'name' => 'Computing', 'status' => 'active'],
            ['faculty_code' => 'FBA', 'name' => 'Business', 'status' => 'active'],
        ]);
        PortalFeed::insert('departments', [
            ['department_code' => 'CSC', 'faculty_code' => 'FOC', 'name' => 'Computer Science', 'status' => 'active'],
            ['department_code' => 'BUS', 'faculty_code' => 'FBA', 'name' => 'Business Administration', 'status' => 'active'],
        ]);
        PortalFeed::insert('programmes', [
            ['programme_code' => 'BSC', 'title' => 'Computer Science', 'owning_faculty_code' => 'FOC', 'owning_department_code' => 'CSC', 'status' => 'active'],
            ['programme_code' => 'ABS', 'title' => 'Accounting', 'owning_faculty_code' => 'FBA', 'owning_department_code' => 'BUS', 'status' => 'active'],
        ]);
        PortalFeed::insert('programme_levels', [
            ['programme_code' => 'BSC', 'level_code' => '100', 'label' => '100 Level', 'position' => 1, 'status' => 'active'],
            ['programme_code' => 'ABS', 'level_code' => '100', 'label' => '100 Level', 'position' => 1, 'status' => 'active'],
        ]);
        PortalFeed::insert('programme_pathways', [
            ['pathway_code' => 'BSC-DEFAULT', 'programme_code' => 'BSC', 'specialization_code' => null, 'name' => 'General', 'status' => 'active'],
            ['pathway_code' => 'ABS-DEFAULT', 'programme_code' => 'ABS', 'specialization_code' => null, 'name' => 'General', 'status' => 'active'],
        ]);
        PortalFeed::insert('courses', [
            ['course_code' => 'CSC101', 'title' => 'Introduction to Computer Science I', 'owning_department_code' => 'CSC', 'credit_units' => '3.00000000', 'level_code' => '100', 'level_of_study' => 'undergraduate', 'status' => 'active'],
            ['course_code' => 'CSC105', 'title' => 'Quantitative Methods I', 'owning_department_code' => 'CSC', 'credit_units' => '3.00000000', 'level_code' => '100', 'level_of_study' => 'undergraduate', 'status' => 'active'],
            ['course_code' => 'GST111', 'title' => 'Communication in English I', 'owning_department_code' => 'BUS', 'credit_units' => '2.00000000', 'level_code' => '100', 'level_of_study' => 'undergraduate', 'status' => 'active'],
        ]);
        PortalFeed::insert('programme_requirements', [
            $this->requirement('BSC-100-CSC101'),
            $this->requirement('BSC-100-CSC105', course: 'CSC105', category: 'elective', units: '4.00000000', compulsory: '0'),
            $this->requirement('BSC-100-GST111', course: 'GST111', category: 'general_studies', units: '2.00000000'),
            $this->requirement('ABS-100-GST111', programme: 'ABS', pathway: 'ABS-DEFAULT', course: 'GST111', category: 'general_studies', units: '2.00000000', semester: 2),
        ]);
    }

    /**
     * The wording the institution publishes beside its units. The extract carries a description for some courses
     * only, and the course desk asks for recorded text before it reviews a definition, so a test that walks an
     * imported unit to approval publishes the prose the import leaves blank.
     */
    protected function describeUnits(): void
    {
        foreach (['CSC101', 'CSC105', 'GST111'] as $code) {
            PortalFeed::republish('courses', ['course_code' => $code], [
                'description' => $code.' is taught across the term with weekly supervised work.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function requirement(
        string $key,
        string $programme = 'BSC',
        string $pathway = 'BSC-DEFAULT',
        string $course = 'CSC101',
        string $category = 'core',
        string $units = '3.00000000',
        string|int $semester = 1,
        string $compulsory = '1',
        string $level = '100',
        string $mode = 'individual',
    ): array {
        return [
            'requirement_key' => $key,
            'programme_code' => $programme,
            'pathway_code' => $pathway,
            'level_code' => $level,
            'course_code' => $course,
            'category' => $category,
            'requirement_mode' => $mode,
            'credit_units' => $units,
            'semester_position' => $semester,
            'is_compulsory' => $compulsory,
        ];
    }

    private function course(string $code): string
    {
        return (string) DB::table('courses')->where('code', $code)->value('id');
    }

    private function revision(string $code): string
    {
        return (string) DB::table('course_revisions')->where('course_id', $this->course($code))->value('id');
    }

    private function department(string $code): string
    {
        return (string) DB::table('departments')->where('code', $code)->value('id');
    }

    private function programme(string $code): string
    {
        return (string) DB::table('programmes')->where('code', $code)->value('id');
    }

    private function academic(string $code): string
    {
        return (string) DB::table('academic_programmes')->where('code', $code)->value('id');
    }

    private function pathway(string $programme): string
    {
        return (string) DB::table('academic_pathways')
            ->where('academic_programme_id', $this->academic($programme))
            ->value('id');
    }

    private function stage(string $programme, string $level): string
    {
        return (string) DB::table('programme_levels')
            ->where('academic_programme_id', $this->academic($programme))
            ->where('code', $level)
            ->value('id');
    }

    private function trail(): int
    {
        return AuditLog::where('subject_key', PortalHydrationLedger::SUBJECT)->count();
    }

    private function exceptionAbout(PortalHydrationLedger $ledger, string $subject): string
    {
        foreach ($ledger->exceptions() as $reason) {
            if (str_contains($reason, $subject)) {
                return $reason;
            }
        }

        $this->fail('No reported exception names '.$subject.'.');
    }

    /**
     * Every reported line naming one record, which is how a pass that quietly leaves a row out is told apart
     * from one that rejected it.
     *
     * @return list<string>
     */
    protected function refusalsFor(PortalHydrationLedger $ledger, string $subject): array
    {
        return array_values(array_filter(
            $ledger->exceptions(),
            function (string $reason) use ($subject): bool {
                return str_contains($reason, $subject);
            },
        ));
    }
}
