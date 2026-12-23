<?php

namespace Tests\Support;

use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Support\Facades\DB;

/**
 * The delivery chain and the people the institution registered on it, on top of the catalogue rows.
 *
 * The codes are the shapes the published extract actually carries — an offering is its course and its term, a
 * learner is STU-000001 with a matric number the portal minted — because the register keys on them and the
 * roster importer validates their grammar. Two offerings share a term and a section: the feed cannot resolve a
 * curriculum placement from an offering that names only its course, so two rows with no placement in one
 * section is the state a portal-only install lands in and the fixture has to read it honestly.
 */
trait BuildsPortalDelivery
{
    protected bool $delivered = false;

    private bool $calendared = false;

    protected function publishDelivery(bool $writes = true, bool $lecturers = false, ?int $limit = null): PortalHydrationLedger
    {
        $this->deliver();

        return $this->publish($writes, $lecturers, $limit);
    }

    /**
     * The calendar alone, published. Hand intake registers an offering against a term the institution has
     * already named, so a test that wants the desk to arrive first stages the calendar without the feed's own
     * offerings beside it.
     */
    protected function deliverCalendar(): void
    {
        PortalFeed::boot();
        $this->calendar();
    }

    /**
     * The whole extract published to the feed with no load run. The console seam needs this because the command
     * under test is itself the loader: staging through a trait that also hydrates would let a broken pass hide
     * behind the pipeline the test is trying to exercise.
     */
    protected function stageFeed(): void
    {
        if ($this->published) {
            return;
        }

        $this->published = true;
        PortalFeed::boot();
        $this->rows();
        $this->deliver();
    }

    /**
     * The delivery rows published, without a load yet. A test that has to put a record of its own between the
     * calendar landing and the offerings arriving needs the feed to hold the rows before it reads them.
     */
    protected function deliver(): void
    {
        if (! $this->delivered) {
            $this->delivered = true;
            $this->deliveryRows();
        }
    }

    protected function deliveryRows(): void
    {
        PortalFeed::boot();
        $this->calendar();
        $this->offerings();
        $this->learners();
        $this->registrations();
        $this->staff();
    }

    private function calendar(): void
    {
        if ($this->calendared) {
            return;
        }

        $this->calendared = true;
        PortalFeed::insert('academic_sessions', [
            ['session_code' => '2026-2027', 'label' => '2026/2027', 'starts_on' => '2026-10-01', 'ends_on' => '2027-08-31', 'is_current' => '1', 'status' => 'active'],
            ['session_code' => '2027-2028', 'label' => '2027/2028', 'starts_on' => '2027-10-01', 'ends_on' => '2028-08-31', 'is_current' => '0', 'status' => 'active'],
        ]);
        PortalFeed::insert('terms', [
            ['term_code' => '2026-2027-1', 'session_code' => '2026-2027', 'position' => 1, 'label' => 'First', 'starts_on' => '2026-10-01', 'ends_on' => '2027-02-28', 'status' => 'active'],
            ['term_code' => '2026-2027-2', 'session_code' => '2026-2027', 'position' => 2, 'label' => 'Second', 'starts_on' => '2027-03-01', 'ends_on' => '2027-08-31', 'status' => 'active'],
            ['term_code' => '2027-2028-1', 'session_code' => '2027-2028', 'position' => 1, 'label' => 'First', 'starts_on' => '2027-10-01', 'ends_on' => '2028-02-28', 'status' => 'active'],
        ]);
    }

    private function offerings(): void
    {
        PortalFeed::insert('offerings', [
            $this->offering('CSC101-2026-2027-1', 'CSC101', '2026-2027-1'),
            $this->offering('CSC105-2026-2027-2', 'CSC105', '2026-2027-2', status: 'running', mode: 'face-to-face'),
            $this->offering('GST111-2026-2027-1', 'GST111', '2026-2027-1'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function offering(string $code, string $course, string $term, string $status = 'scheduled', string $mode = 'online'): array
    {
        return [
            'offering_code' => $code,
            'course_code' => $course,
            'academic_session_code' => substr($term, 0, 9),
            'term_code' => $term,
            'section_code' => 'A',
            'title' => 'The title the portal publishes for '.$course,
            'delivery_mode' => $mode,
            'mode_of_study' => 'full-time',
            'registered_count' => 0,
            'coordinator_staff_code' => null,
            'status' => $status,
        ];
    }

    private function learners(): void
    {
        PortalFeed::insert('students', [
            ['student_code' => 'STU-000001', 'matric_number' => 'ADIN-OU/2026/CSC/0001', 'full_name' => 'A. Bello', 'institutional_email' => 'a.bello@adin.test', 'status' => 'active', 'status_detail' => 'active', 'programme_code' => 'BSC', 'level_code' => '100', 'cohort_code' => '2026-2027-C1', 'entry_year' => '2026'],
            ['student_code' => 'STU-000002', 'matric_number' => 'ADIN-OU/2026/ABS/0001', 'full_name' => 'C. Danjuma', 'institutional_email' => 'c.danjuma@adin.test', 'status' => 'active', 'status_detail' => 'active', 'programme_code' => 'ABS', 'level_code' => '100', 'cohort_code' => '2026-2027-C2', 'entry_year' => '2026'],
        ]);
    }

    private function registrations(): void
    {
        PortalFeed::insert('student_registrations', [
            ['registration_code' => 'REG-2026-2027-000001', 'student_code' => 'STU-000001', 'academic_session_code' => '2026-2027', 'programme_code' => 'BSC', 'pathway_code' => 'BSC-DEFAULT', 'level_code' => '100', 'cohort_code' => '2026-2027-C1', 'registration_status' => 'registered', 'clearance_status' => 'cleared'],
            ['registration_code' => 'REG-2026-2027-000002', 'student_code' => 'STU-000002', 'academic_session_code' => '2026-2027', 'programme_code' => 'ABS', 'pathway_code' => 'ABS-DEFAULT', 'level_code' => '100', 'cohort_code' => '2026-2027-C2', 'registration_status' => 'registered', 'clearance_status' => 'cleared'],
        ]);
        PortalFeed::insert('enrolments', [
            ['student_code' => 'STU-000001', 'offering_code' => 'CSC101-2026-2027-1', 'registration_code' => 'REG-2026-2027-000001', 'status' => 'registered'],
            ['student_code' => 'STU-000001', 'offering_code' => 'GST111-2026-2027-1', 'registration_code' => 'REG-2026-2027-000001', 'status' => 'registered'],
            ['student_code' => 'STU-000002', 'offering_code' => 'CSC101-2026-2027-1', 'registration_code' => 'REG-2026-2027-000002', 'status' => 'registered'],
        ]);
    }

    private function staff(): void
    {
        PortalFeed::insert('staff', [
            ['staff_code' => 'STF-00001', 'full_name' => 'Dr O. Ade', 'institutional_email' => 'o.ade@adin.test', 'primary_department_code' => 'CSC', 'staff_category' => 'academic', 'status' => 'active', 'teaching_eligible' => '1'],
            ['staff_code' => 'STF-00002', 'full_name' => 'Mr B. Oyi', 'institutional_email' => 'b.oyi@adin.test', 'primary_department_code' => null, 'staff_category' => 'administrative', 'status' => 'active', 'teaching_eligible' => '0'],
        ]);
    }

    /**
     * One line of the portal's account of who runs the institution: a role code, the staff member it was given
     * to, and the place it applies in. Written as the view publishes it, portal vocabulary and all, so a test of
     * the authority pass exercises the reading rather than a translation the fixture already made.
     */
    private function assign(
        string $key,
        string $staff,
        string $role,
        string $scope,
        ?string $code = null,
    ): void {
        PortalFeed::insert('staff_role_assignments', [[
            'assignment_key' => $key,
            'staff_code' => $staff,
            'role_code' => $role,
            'scope_kind' => $scope,
            'scope_code' => $code,
            'valid_from' => '2026-10-01',
            'valid_to' => null,
        ]]);
    }

    /**
     * The portal's own record of the requirement an offering was scheduled against. Published only for the tests
     * that read the link: it is what ties a unit to a programme, both for the equivalences pass and for the
     * advisorship the roster scopes to a programme rather than to a place a grant can name.
     */
    private function answer(
        string $key,
        string $offering,
        string $requirement,
        ?string $reason = null,
        ?string $approved = null,
    ): void {
        PortalFeed::insert('offering_requirements', [[
            'link_key' => $key,
            'offering_code' => $offering,
            'requirement_key' => $requirement,
            'substitution_reason' => $reason,
            'approved_by_staff_code' => $approved,
            'approved_at' => $approved === null ? null : '2026-11-20 09:00:00',
        ]]);
    }

    private function faculty(string $code): string
    {
        return (string) DB::table('faculties')->where('code', $code)->value('id');
    }

    /**
     * The semester the calendar placed for one term of one session.
     */
    private function semester(string $session, int $position): string
    {
        $id = $this->sessionId($session);

        return (string) DB::table('semesters')->where(['session_id' => $id, 'position' => $position])->value('id');
    }

    private function sessionId(string $code): string
    {
        $label = str_replace('-', '/', $code);

        return (string) DB::table('academic_sessions')->where('label', $label)->value('id');
    }

    private function offered(string $code): ?string
    {
        $id = DB::table('offerings')->where('external_offering_id', $code)->value('id');

        return $id === null ? null : (string) $id;
    }

    private function learner(string $code): string
    {
        return (string) DB::table('students')->where('external_student_id', $code)->value('id');
    }
}
