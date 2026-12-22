<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalReader;
use App\Services\Portal\PortalRegistrationIndex;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The published registrations read by the code an enrolment answers to.
 *
 * A registration code is the institution's name for one record and these registers hold no copy of it until a
 * registrar accepts one, so the index has to answer from the export alone. These cases separate what a reader can be
 * shown: a row that names a learner and a session, a row missing one of the two, a row whose standing the portal
 * holds elsewhere or left blank, a code the view carries no row for, and a row the institution corrected after the
 * first reading.
 */
final class PortalRegistrationIndexTest extends TestCase
{
    private PortalRegistrationIndex $index;

    protected function setUp(): void
    {
        parent::setUp();

        PortalFeed::boot();
        $this->index = new PortalRegistrationIndex(new PortalReader);
    }

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_code_answers_the_learner_and_session_published_beside_it(): void
    {
        $this->publish(['registration_code' => 'REG-04d9c1f2-88', 'student_code' => 'STU-000001', 'academic_session_code' => '2026-2027']);

        $this->assertSame(['student' => 'STU-000001', 'session' => '2026-2027'], $this->index->registration('REG-04d9c1f2-88'));
    }

    #[Test]
    public function a_row_without_the_learner_it_registers_names_no_registration_and_says_why(): void
    {
        $this->publish(['registration_code' => 'REG-2026-000002', 'student_code' => '', 'academic_session_code' => '2026-2027']);

        $this->assertNull($this->index->registration('REG-2026-000002'));
        $this->assertStringContainsString('without the learner and session it registers', $this->index->reason('REG-2026-000002'));
    }

    #[Test]
    public function a_code_the_view_carries_no_row_for_is_reported_as_the_portals_absence(): void
    {
        $this->publish(['registration_code' => 'REG-2026-000001', 'student_code' => 'STU-000001', 'academic_session_code' => '2026-2027']);

        $this->assertNull($this->index->registration('REG-2026-000009'));
        $this->assertStringContainsString('carry no registration named REG-2026-000009', $this->index->reason('REG-2026-000009'));
    }

    #[Test]
    public function a_row_rewritten_later_answers_as_the_view_now_reads(): void
    {
        $this->publish(['registration_code' => 'REG-2026-000001', 'student_code' => 'STU-000001', 'academic_session_code' => '2026-2027']);
        PortalFeed::republish('student_registrations', ['registration_code' => 'REG-2026-000001'], ['academic_session_code' => '2027-2028']);

        $this->assertSame('2027-2028', $this->index->registration('REG-2026-000001')['session']);
    }

    #[Test]
    public function a_registration_the_portal_marks_withdrawn_proves_no_place_and_names_the_standing(): void
    {
        $this->publish(['registration_code' => 'REG-2026-000004', 'student_code' => 'STU-000001', 'academic_session_code' => '2026-2027', 'registration_status' => 'withdrawn']);

        $this->assertNull($this->index->registration('REG-2026-000004'), 'A place the institution gave up is not a place an enrolment can lean on.');
        $this->assertStringContainsString('the portal marks the registration withdrawn', $this->index->reason('REG-2026-000004'));
    }

    #[Test]
    public function a_registration_the_export_leaves_blank_stands_as_unsettled_rather_than_live(): void
    {
        $this->publish(['registration_code' => 'REG-2026-000005', 'student_code' => 'STU-000001', 'academic_session_code' => '2026-2027', 'registration_status' => null]);

        $this->assertNull($this->index->registration('REG-2026-000005'));
        $this->assertStringContainsString('with no standing', $this->index->reason('REG-2026-000005'));
    }

    #[Test]
    public function a_standing_withdrawn_after_the_first_reading_closes_the_code(): void
    {
        $this->publish(['registration_code' => 'REG-2026-000001', 'student_code' => 'STU-000001', 'academic_session_code' => '2026-2027']);
        PortalFeed::republish('student_registrations', ['registration_code' => 'REG-2026-000001'], ['registration_status' => 'cancelled']);

        $this->assertNull($this->index->registration('REG-2026-000001'));
        $this->assertStringContainsString('the portal marks the registration cancelled', $this->index->reason('REG-2026-000001'));
    }

    /**
     * One published registration, with the columns a place in a session is recorded against.
     *
     * @param  array<string, mixed>  $row
     */
    private function publish(array $row): void
    {
        PortalFeed::insert('student_registrations', [$row + [
            'programme_code' => 'BSC',
            'pathway_code' => 'BSC-DEFAULT',
            'level_code' => '100',
            'cohort_code' => '2026-2027-C1',
            'registration_status' => 'registered',
            'clearance_status' => 'cleared',
            'effective_from' => '2026-10-01',
            'effective_to' => null,
        ]]);
    }
}
