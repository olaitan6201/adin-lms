<?php

namespace Tests\Feature\Portal;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The registration an enrolment names, weighed before the importer is reached.
 *
 * `registration_code` is the export's proof that a registration put a learner in a class, so a row that answers to
 * nothing, to a standing the portal no longer holds open, to another learner, or to a year the class does not run in
 * enrols nobody. These cases hold the feed to its own side of that: report the row, leave the register standing, and
 * let a preview count exactly what the load refuses.
 */
final class PortalEnrolmentProofTest extends TestCase
{
    use BuildsPortalCatalogue;
    use BuildsPortalDelivery;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function an_enrolment_the_portal_publishes_no_registration_for_is_reported_rather_than_taken(): void
    {
        $this->publishDelivery();
        $this->enrol('STU-000001', 'CSC105-2026-2027-2', null);

        $ledger = $this->publishDelivery();

        $this->assertSame(3, DB::table('enrolments')->count());
        $this->assertStringContainsString(
            'publishes no registration behind it, so the place in a class rests on nothing',
            $this->exceptionAbout($ledger, 'enrolments STU-000001/CSC105-2026-2027-2'),
        );
    }

    #[Test]
    public function an_enrolment_naming_a_registration_the_export_does_not_publish_is_reported(): void
    {
        $this->publishDelivery();
        $this->enrol('STU-000001', 'CSC105-2026-2027-2', 'REG-2031-2032-000007');

        $ledger = $this->publishDelivery();

        $this->assertSame(3, DB::table('enrolments')->count());
        $this->assertStringContainsString(
            'carry no registration named REG-2031-2032-000007',
            $this->exceptionAbout($ledger, 'enrolments STU-000001/CSC105-2026-2027-2'),
        );
    }

    #[Test]
    public function an_enrolment_under_another_learners_registration_enrols_no_second_person(): void
    {
        $this->publishDelivery();
        $this->enrol('STU-000001', 'CSC105-2026-2027-2', 'REG-2026-2027-000002');

        $ledger = $this->publishDelivery();

        // The registration is published and the learner is enrolled elsewhere, so only the pairing is false: the
        // place is refused and the register keeps the three classes the export proved.
        $this->assertSame(3, DB::table('enrolments')->count());
        $this->assertStringContainsString(
            'the registration REG-2026-2027-000002 belongs to the learner STU-000002, not the one it enrols',
            $this->exceptionAbout($ledger, 'enrolments STU-000001/CSC105-2026-2027-2'),
        );
    }

    #[Test]
    public function a_registration_in_another_year_does_not_open_this_years_class(): void
    {
        $this->publishDelivery();
        PortalFeed::insert('student_registrations', [[
            'registration_code' => 'REG-2027-2028-000003',
            'student_code' => 'STU-000001',
            'academic_session_code' => '2027-2028',
            'programme_code' => 'BSC',
            'pathway_code' => 'BSC-DEFAULT',
            'level_code' => '100',
            'registration_status' => 'registered',
            'effective_from' => '2027-10-01',
        ]]);
        $this->enrol('STU-000001', 'CSC105-2026-2027-2', 'REG-2027-2028-000003');

        $ledger = $this->publishDelivery();

        // A move between years is a placement a registrar records, not news an enrolment row carries, so the class
        // stays closed to the registration that belongs to the year above it.
        $this->assertSame(3, DB::table('enrolments')->count());
        $this->assertStringContainsString(
            'registers the learner in session 2027-2028, not the 2026-2027 the class runs in',
            $this->exceptionAbout($ledger, 'enrolments STU-000001/CSC105-2026-2027-2'),
        );
    }

    #[Test]
    public function a_class_the_portal_sequences_in_no_year_reports_the_enrolment_that_leans_on_it(): void
    {
        $this->publishDelivery();
        PortalFeed::republish('offerings', ['offering_code' => 'CSC105-2026-2027-2'], ['academic_session_code' => null]);
        $this->enrol('STU-000001', 'CSC105-2026-2027-2', 'REG-2026-2027-000001');

        $ledger = $this->publishDelivery();

        $this->assertSame(3, DB::table('enrolments')->count());
        $this->assertStringContainsString(
            'the portal sequences CSC105-2026-2027-2 in no session',
            $this->exceptionAbout($ledger, 'enrolments STU-000001/CSC105-2026-2027-2'),
        );
    }

    #[Test]
    public function an_enrolment_under_a_registration_the_portal_withdrew_is_reported_rather_than_taken(): void
    {
        $this->publishDelivery();
        PortalFeed::republish('student_registrations', ['registration_code' => 'REG-2026-2027-000001'], ['registration_status' => 'withdrawn']);
        $this->enrol('STU-000001', 'CSC105-2026-2027-2', 'REG-2026-2027-000001');

        $ledger = $this->publishDelivery();

        // The learner held the place while the class was taken; giving it up is a registrar's move, not a standing an
        // enrolment row still proves, so the row is reported and the register keeps the places it holds.
        $this->assertSame(3, DB::table('enrolments')->count());
        $this->assertStringContainsString(
            'the portal marks the registration withdrawn, so the place it names is not taken',
            $this->exceptionAbout($ledger, 'enrolments STU-000001/CSC105-2026-2027-2'),
        );
    }

    #[Test]
    public function a_preview_reports_the_enrolment_the_load_refuses(): void
    {
        $this->publishDelivery();
        $this->enrol('STU-000001', 'CSC105-2026-2027-2', 'REG-2026-2027-000002');

        $preview = $this->publishDelivery(writes: false);
        $loaded = $this->publishDelivery();

        $this->assertSame($preview->tables()['enrolments'], $loaded->tables()['enrolments']);
        $this->assertSame($preview->totals(), $loaded->totals());
        $this->assertSame(3, DB::table('enrolments')->count());
    }

    /**
     * A place the export claims for one learner in one class, proved by the registration code beside it.
     */
    private function enrol(string $student, string $offering, ?string $registration): void
    {
        PortalFeed::insert('enrolments', [[
            'student_code' => $student,
            'offering_code' => $offering,
            'registration_code' => $registration,
            'status' => 'registered',
        ]]);
    }
}
