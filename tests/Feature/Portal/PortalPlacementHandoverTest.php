<?php

namespace Tests\Feature\Portal;

use App\Models\EnrolmentAcademicContext;
use App\Models\OfficialRegistration;
use App\Models\PlacementAcceptance;
use App\Models\PlacementUpdate;
use App\Models\Student;
use App\Services\Academics\OfficialPlacementRegister;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalPlacement;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * A current registration the portal publishes reaching the queue a registrar reviews, and the register's own
 * history deciding where in that queue it stands.
 */
final class PortalPlacementHandoverTest extends TestCase
{
    use BuildsPortalPlacement;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_current_registration_is_handed_as_one_review_item_that_unlocks_nothing(): void
    {
        $this->loadAcademics();
        $actor = $this->registrar();
        $this->openRegistrations();

        $outcome = $this->hand($actor);

        $this->assertSame(2, $outcome['queued']);
        $this->assertSame([], $outcome['gaps']);
        $this->assertSame(0, PlacementAcceptance::count());
        $this->assertSame(0, EnrolmentAcademicContext::count());

        $held = OfficialRegistration::where('registration_code', 'REG-2026-2027-000001')->sole();
        $this->assertSame($this->learnerId('STU-000001'), $held->student_id);

        $update = PlacementUpdate::where('official_registration_id', $held->id)->sole();
        $this->assertSame(1, $update->update_number);
        $this->assertSame($actor->id, $update->submitted_by);
        $this->assertSame($this->pathway('BSC'), $update->academic_pathway_id);
        $this->assertSame($this->sessionId('2026-2027'), $update->academic_session_id);
        $this->assertSame($this->cohort('2026-2027-C1'), $update->entry_cohort_id);
        $this->assertSame($this->stage('BSC', '100'), $update->programme_level_id);
        $this->assertSame('2026-10-05', $update->effective_on->toDateString());
    }

    #[Test]
    public function handing_an_unchanged_export_again_leaves_an_officer_nothing_to_read_twice(): void
    {
        $this->loadAcademics();
        $actor = $this->registrar();
        $this->openRegistrations();
        $this->hand($actor);

        $again = $this->hand($actor);

        $this->assertSame(0, $again['queued']);
        $this->assertSame(2, $again['current']);
        $this->assertSame(2, PlacementUpdate::count());
    }

    #[Test]
    public function a_standing_the_portal_moved_is_reviewed_at_the_registers_next_number_not_the_publishers_counter(): void
    {
        $this->loadAcademics();
        $actor = $this->registrar();
        $this->openRegistrations();
        $this->hand($actor);

        $held = OfficialRegistration::where('registration_code', 'REG-2026-2027-000001')->sole();
        $first = PlacementUpdate::where('official_registration_id', $held->id)->sole();
        $this->adoptStanding();
        app(OfficialPlacementRegister::class)->accept($actor, $first);
        $this->openRegistration('REG-2026-2027-000001', ['cohort_code' => '2026-2027-C2']);
        $this->stampRevision('REG-2026-2027-000001', 999_999_999);

        $outcome = $this->hand($actor);

        $this->assertSame(1, $outcome['queued']);
        $this->assertSame(1, $outcome['current']);
        $history = PlacementUpdate::where('official_registration_id', $held->id)->orderBy('update_number')->get();
        $this->assertSame([1, 2], $history->pluck('update_number')->all());
        $this->assertSame($this->cohort('2026-2027-C1'), $history[0]->entry_cohort_id);
        $this->assertSame($this->cohort('2026-2027-C2'), $history[1]->entry_cohort_id);
        $this->assertSame(1, PlacementAcceptance::count());
        $this->assertSame($first->id, PlacementAcceptance::sole()->placement_update_id);
    }

    #[Test]
    public function a_placement_an_officer_already_accepted_queues_no_second_item_for_the_same_standing(): void
    {
        $this->loadAcademics();
        $actor = $this->registrar();
        $this->openRegistration('REG-2026-2027-000001');
        $this->hand($actor);

        $held = OfficialRegistration::where('registration_code', 'REG-2026-2027-000001')->sole();
        $this->adoptStanding();
        $accepted = app(OfficialPlacementRegister::class)
            ->accept($actor, PlacementUpdate::where('official_registration_id', $held->id)->sole());

        $outcome = $this->hand($actor);

        $this->assertSame(0, $outcome['queued']);
        $this->assertSame(1, $outcome['current']);
        $this->assertSame($accepted->id, PlacementAcceptance::sole()->id);
        $this->assertSame($accepted->curriculum_adoption_decision_id, PlacementAcceptance::sole()->curriculum_adoption_decision_id);
        $this->assertSame(1, PlacementUpdate::count());
    }

    #[Test]
    public function a_second_pass_over_a_partly_standing_installation_hands_only_what_the_registers_answer(): void
    {
        $this->loadAcademics();
        $actor = $this->registrar();
        $this->openRegistration('REG-2026-2027-000001');

        $outcome = $this->hand($actor);

        $this->assertSame(1, $outcome['queued']);
        $this->assertSame(1, PlacementUpdate::count());
        $this->assertCount(1, $outcome['gaps']);
    }

    #[Test]
    public function both_passes_over_the_published_registrations_answer_from_one_read_of_the_feed(): void
    {
        $this->loadAcademics();
        $actor = $this->registrar();
        $this->openRegistrations();

        $apart = [];
        DB::listen(function (QueryExecuted $query) use (&$apart): void {
            $sql = strtolower($query->sql);
            $published = $query->connection->getName() === PortalFeed::CONNECTION;
            if ($published && str_starts_with($sql, 'select') && $query->connection->transactionLevel() === 0) {
                $apart[] = $query->sql;
            }
        });

        $outcome = $this->hand($actor);

        // A registration the portal opens between the tally and the rows would be handed against a count that never
        // saw it: whether a learner holds more than one open place is exactly what the tally decides, so both passes
        // have to answer from one moment of the feed.
        $this->assertSame(2, $outcome['queued']);
        $this->assertSame([], $apart, 'Every published read the handover takes should answer inside one portal transaction.');
    }

    private function learnerId(string $code): string
    {
        return (string) Student::query()->where('external_student_id', $code)->value('id');
    }
}
