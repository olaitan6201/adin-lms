<?php

namespace Tests\Feature\Portal;

use App\Models\OfficialRegistration;
use App\Models\PlacementUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalPlacement;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * What the handover leaves standing: a part the registers do not answer, a standing nobody has settled, and the
 * coverage limit of an export this route cannot integrate.
 */
final class PortalPlacementCoverageTest extends TestCase
{
    use BuildsPortalPlacement;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_preview_hands_nothing_and_writes_no_review_item(): void
    {
        $this->loadAcademics();
        $this->openRegistrations();

        $outcome = $this->hand($this->registrar(), writes: false);

        $this->assertSame(2, $outcome['queued']);
        $this->assertDatabaseEmpty('official_registrations');
        $this->assertDatabaseEmpty('placement_updates');
        $this->assertDatabaseEmpty('placement_acceptances');
        $this->assertDatabaseEmpty('enrolment_academic_contexts');
    }

    #[Test]
    public function a_standing_with_no_day_it_began_waits_for_a_person_to_name_one(): void
    {
        $this->loadAcademics();

        $outcome = $this->hand($this->registrar());

        $this->assertSame(0, $outcome['queued']);
        $this->assertStringContainsString('start', $this->gapAbout($outcome, 'REG-2026-2027-000001'));
    }

    #[Test]
    public function a_session_the_installation_never_received_is_reported_on_the_code_it_names(): void
    {
        $this->loadAcademics();
        $this->openRegistrations();
        $this->openRegistration('REG-2026-2027-000001', ['academic_session_code' => '2028-2029']);

        $outcome = $this->hand($this->registrar());

        $this->assertSame(1, $outcome['queued']);
        $this->assertStringContainsString('session 2028-2029', $this->gapAbout($outcome, 'REG-2026-2027-000001'));
    }

    #[Test]
    public function a_pathway_the_installation_never_received_is_reported_on_the_code_it_names(): void
    {
        $this->loadAcademics();
        $this->openRegistrations();
        $this->openRegistration('REG-2026-2027-000001', ['pathway_code' => 'BSC-HONOURS']);

        $outcome = $this->hand($this->registrar());

        $this->assertStringContainsString('pathway BSC-HONOURS', $this->gapAbout($outcome, 'REG-2026-2027-000001'));
    }

    #[Test]
    public function a_registration_the_portal_closed_is_counted_as_history_rather_than_handed(): void
    {
        $this->loadAcademics();
        $this->openRegistrations();
        $this->openRegistration('REG-2026-2027-000002', ['effective_to' => '2027-09-30']);

        $outcome = $this->hand($this->registrar());

        $this->assertSame(1, $outcome['queued']);
        $this->assertSame(1, $outcome['retired']);
        $this->assertSame([], $outcome['gaps']);
        $this->assertSame(1, PlacementUpdate::count());
    }

    #[Test]
    public function a_learner_the_portal_registers_twice_waits_for_an_officer_to_settle_it(): void
    {
        $this->loadAcademics();
        $this->openRegistrations();
        $this->publishSecondStanding();

        $outcome = $this->hand($this->registrar());

        $this->assertSame(1, $outcome['queued']);
        $this->assertStringContainsString('2 open registrations', $this->gapAbout($outcome, 'REG-2026-2027-000003'));
    }

    #[Test]
    public function a_number_another_learner_already_holds_is_reported_rather_than_repointed(): void
    {
        $this->loadAcademics();
        $actor = $this->registrar();
        $this->openRegistrations();
        $this->hand($actor);
        $held = PlacementUpdate::count();
        $this->openRegistration('REG-2026-2027-000002', ['effective_to' => '2027-09-30']);
        $this->openRegistration('REG-2026-2027-000001', ['student_code' => 'STU-000002']);

        $outcome = $this->hand($actor);

        $this->assertSame($held, PlacementUpdate::count());
        $this->assertStringContainsString('belongs to a different student', $this->gapAbout($outcome, 'REG-2026-2027-000001'));
    }

    #[Test]
    public function a_number_the_records_do_not_hold_in_that_shape_is_reported_without_a_label_guess(): void
    {
        $this->loadAcademics();
        $this->openRegistrations();
        PortalFeed::insert('student_registrations', [
            ['registration_code' => null, 'student_code' => 'STU-000009', 'academic_session_code' => '2026-2027', 'programme_code' => 'BSC', 'pathway_code' => 'BSC-DEFAULT', 'level_code' => '100', 'cohort_code' => '2026-2027-C1', 'registration_status' => 'registered', 'effective_from' => null],
            ['registration_code' => 'REG 000010', 'student_code' => 'STU-000010', 'academic_session_code' => '2026-2027', 'programme_code' => 'BSC', 'pathway_code' => 'BSC-DEFAULT', 'level_code' => '100', 'cohort_code' => '2026-2027-C1', 'registration_status' => 'registered', 'effective_from' => '2026-10-05'],
        ]);

        $outcome = $this->hand($this->registrar());

        $this->assertStringContainsString('names no registration code', $this->gapAbout($outcome, 'names no registration code'));
        $this->assertStringContainsString('the code REG 000010', $this->gapAbout($outcome, 'the code REG 000010'));
        $this->assertSame(2, $outcome['queued']);
        $this->assertSame(2, OfficialRegistration::count());
    }

    #[Test]
    public function a_standing_the_export_leaves_blank_is_named_as_unsettled_rather_than_as_an_empty_word(): void
    {
        $this->loadAcademics();
        $this->openRegistrations();
        PortalFeed::insert('student_registrations', [
            ['registration_code' => 'REG-2026-2027-000011', 'student_code' => 'STU-000011', 'academic_session_code' => '2026-2027', 'programme_code' => 'BSC', 'pathway_code' => 'BSC-DEFAULT', 'level_code' => '100', 'cohort_code' => '2026-2027-C1', 'registration_status' => '', 'effective_from' => '2026-10-05'],
        ]);

        $outcome = $this->hand($this->registrar());

        // A published cell that is blank reads as an empty string rather than as nothing, so the gap an officer reads
        // has to say the standing is unsettled instead of leaving the space where the standing was quoted.
        $this->assertStringContainsString('marks the registration with no standing', $this->gapAbout($outcome, 'REG-2026-2027-000011'));
        $this->assertSame(2, $outcome['queued']);
    }

    /** A second open standing for the learner the first registration already places. */
    private function publishSecondStanding(): void
    {
        PortalFeed::insert('student_registrations', [
            ['registration_code' => 'REG-2026-2027-000003', 'student_code' => 'STU-000001', 'academic_session_code' => '2026-2027', 'programme_code' => 'BSC', 'pathway_code' => 'BSC-DEFAULT', 'level_code' => '100', 'cohort_code' => '2026-2027-C1', 'registration_status' => 'registered', 'effective_from' => '2026-10-05'],
        ]);
    }

    /**
     * The one gap left standing about the record named.
     *
     * @param  array{gaps: list<string>}  $outcome
     */
    private function gapAbout(array $outcome, string $subject): string
    {
        $held = array_values(array_filter($outcome['gaps'], fn (string $gap): bool => str_contains($gap, $subject)));

        $this->assertCount(1, $held, 'nothing about '.$subject.' was left standing for a person.');

        return $held[0];
    }
}
