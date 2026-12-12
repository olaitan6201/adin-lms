<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedAuditAction;
use App\Models\AuditLog;
use App\Models\Lecturer;
use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The people registers read from the institutional feed: a learner, the session they hold, and the staff the
 * feed is not allowed to enroll.
 */
final class PortalPeopleHydrationTest extends TestCase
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
    public function a_learner_lands_on_the_portal_code_and_holds_no_account(): void
    {
        $ledger = $this->publishDelivery();

        $learner = DB::table('students')->where('external_student_id', 'STU-000001')->sole();
        $this->assertSame('ADIN-OU/2026/CSC/0001', $learner->matric_number);
        $this->assertSame('A. Bello', $learner->source_name);
        $this->assertSame('a.bello@adin.test', $learner->source_email);
        $this->assertSame('active', $learner->status);
        $this->assertNull($learner->user_id);
        $this->assertSame(0, DB::table('users')->count());
        $this->assertSame(2, $ledger->tables()['students']['created']);
    }

    #[Test]
    public function each_standing_the_portal_names_lands_on_the_register_as_itself(): void
    {
        $this->publishDelivery();
        PortalFeed::republish('students', ['student_code' => 'STU-000001'], [
            'status' => 'on_leave', 'status_detail' => 'on_leave',
        ]);
        PortalFeed::republish('students', ['student_code' => 'STU-000002'], [
            'status' => 'withdrawn', 'status_detail' => 'withdrawn',
        ]);

        $ledger = $this->publishDelivery();

        $this->assertSame('on_leave', $this->standing('STU-000001'));
        $this->assertSame('withdrawn', $this->standing('STU-000002'));
        $this->assertSame(2, $ledger->tables()['students']['updated']);
        $this->assertSame([], $this->about($ledger, 'STU-000001'));
    }

    #[Test]
    public function a_provisional_learner_is_recorded_as_provisional_and_not_as_active(): void
    {
        $this->publishDelivery();
        PortalFeed::republish('students', ['student_code' => 'STU-000001'], [
            'status' => 'active', 'status_detail' => 'provisional',
        ]);

        $this->publishDelivery();

        $this->assertSame('provisional', $this->standing('STU-000001'));
    }

    #[Test]
    public function a_learner_the_portal_suspends_is_written_and_not_reported_as_retired(): void
    {
        $this->publishDelivery();
        PortalFeed::republish('students', ['student_code' => 'STU-000001'], [
            'status' => 'suspended', 'status_detail' => 'suspended',
        ]);

        $ledger = $this->publishDelivery();

        $this->assertSame('suspended', $this->standing('STU-000001'));
        $this->assertSame([], $this->about($ledger, 'STU-000001'));
    }

    #[Test]
    public function a_standing_these_registers_cannot_hold_is_named_and_leaves_the_register_alone(): void
    {
        $this->publishDelivery();
        PortalFeed::republish('students', ['student_code' => 'STU-000001'], [
            'status' => 'excluded', 'status_detail' => 'excluded',
        ]);

        $ledger = $this->publishDelivery();

        $this->assertSame('active', $this->standing('STU-000001'));
        $this->assertStringContainsString('these registers cannot hold', $this->exceptionAbout($ledger, 'STU-000001'));
    }

    #[Test]
    public function a_registration_places_the_learner_in_the_session_with_their_programme_and_level(): void
    {
        $ledger = $this->publishDelivery();

        $place = DB::table('student_sessions')->where('student_id', $this->learner('STU-000001'))->sole();
        $this->assertSame($this->sessionId('2026-2027'), $place->session_id);
        $this->assertSame($this->programme('BSC'), $place->programme_id);
        $this->assertSame($this->level('100'), $place->level_id);
        $this->assertSame(2, $ledger->tables()['student_sessions']['created']);
    }

    #[Test]
    public function a_registration_the_portal_cancelled_leaves_the_place_it_earned(): void
    {
        $this->publishDelivery();
        $learner = $this->learner('STU-000002');
        $place = DB::table('student_sessions')->where('student_id', $learner)->value('id');
        PortalFeed::republish('student_registrations', ['registration_code' => 'REG-2026-2027-000002'], [
            'registration_status' => 'cancelled',
        ]);

        $ledger = $this->publishDelivery();

        $this->assertSame($place, DB::table('student_sessions')->where('student_id', $learner)->value('id'));
        $this->assertSame(2, DB::table('student_sessions')->count());
        $this->assertStringContainsString('is not a place in this session', $this->exceptionAbout($ledger, 'REG-2026-2027-000002'));
    }

    #[Test]
    public function staff_the_portal_rates_for_teaching_stay_out_until_a_person_enrolls_them(): void
    {
        $ledger = $this->publishDelivery();

        $eligible = $this->about($ledger, 'STF-00001');
        $this->assertCount(1, $eligible);
        $this->assertStringContainsString('Pass --with-lecturers', $eligible[0]);
        $this->assertSame([], $this->about($ledger, 'STF-00002'));

        $flagged = $this->publishDelivery(lecturers: true);

        $this->assertSame(0, DB::table('lecturers')->count());
        $this->assertSame(0, DB::table('users')->count());
        $this->assertStringContainsString('no lecturer here holds that staff number', $this->exceptionAbout($flagged, 'STF-00001'));
    }

    #[Test]
    public function the_feed_corrects_the_department_of_a_lecturer_a_person_enrolled(): void
    {
        $this->publishDelivery();
        $lecturer = Lecturer::factory()->create([
            'staff_number' => 'STF-00001',
            'department_id' => $this->department('BUS'),
        ]);

        $ledger = $this->publishDelivery(lecturers: true);

        $this->assertSame($this->department('CSC'), DB::table('lecturers')->where('id', $lecturer->id)->value('department_id'));
        $this->assertSame(1, $ledger->tables()['lecturers']['updated']);
        $this->assertSame(1, AuditLog::where('action', PortalFeedAuditAction::Corrected->value)
            ->where('subject_key', AuditLog::key('lecturers', $lecturer->id))
            ->count());
    }

    /**
     * Every reported line that names one record, so a pass can be shown to leave a row unmentioned.
     *
     * @return list<string>
     */
    private function about(PortalHydrationLedger $ledger, string $subject): array
    {
        return array_values(array_filter(
            $ledger->exceptions(),
            fn (string $reason): bool => str_contains($reason, $subject),
        ));
    }

    /**
     * The standing the register holds for one portal learner code.
     */
    private function standing(string $code): string
    {
        return (string) DB::table('students')->where('external_student_id', $code)->value('status');
    }

    /**
     * The level record the programme levels view placed for one level code.
     */
    private function level(string $code): string
    {
        return (string) DB::table('academic_levels')->where('label', $code)->value('id');
    }
}
