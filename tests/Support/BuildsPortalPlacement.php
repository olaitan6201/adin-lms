<?php

namespace Tests\Support;

use App\Enums\CurriculumStatus;
use App\Models\Curriculum;
use App\Models\CurriculumAdoption;
use App\Models\CurriculumAdoptionDecision;
use App\Models\EntryCohort;
use App\Models\User;
use App\Services\Portal\PortalHydrationLedger;
use App\Services\Portal\PortalPlacementHandover;
use Illuminate\Support\Facades\DB;

/**
 * The portal as an installation with dated registrations and approved tracks holds them, plus the handover that
 * reads the standing out of it.
 *
 * A registration the feed publishes with no start date is a standing nobody can review — the placement desk takes
 * the day the institution says it began — so the fixture dates the rows it hands and leaves the rest as the
 * published extract carries them. The cohorts a registration names are published here rather than in the delivery
 * rows because a placement is pinned through a cohort, and an install that never received one has nothing to hand.
 */
trait BuildsPortalPlacement
{
    use AcademicAccess;
    use BuildsPortalCatalogue;
    use BuildsPortalDelivery;

    private bool $cohorted = false;

    /** The whole extract loaded on an installation whose tracks an officer has approved. */
    protected function loadAcademics(): PortalHydrationLedger
    {
        $this->publishCohorts();

        return $this->publishApprovedDelivery();
    }

    /**
     * @param  array<string, mixed>  $changed
     */
    protected function publishCohorts(array $changed = []): void
    {
        if ($this->cohorted) {
            return;
        }

        $this->cohorted = true;
        PortalFeed::boot();
        PortalFeed::insert('cohorts', $this->cohortRows($changed));
    }

    /**
     * The standing published open from the day its session began, which is the shape a registrar can review.
     *
     * @param  array<string, mixed>  $changed
     */
    protected function openRegistration(string $code, array $changed = []): void
    {
        PortalFeed::republish('student_registrations', ['registration_code' => $code], ['effective_from' => '2026-10-05'] + $changed);
    }

    /** Both standings the delivery rows publish, dated so each states a registration an officer can review. */
    protected function openRegistrations(): void
    {
        foreach (['REG-2026-2027-000001', 'REG-2026-2027-000002'] as $code) {
            $this->openRegistration($code);
        }
    }

    /** The cohort a registration names, as this installation's register holds it. */
    protected function cohort(string $code): string
    {
        return (string) EntryCohort::query()->where('code', $code)->value('id');
    }

    /** The publisher's own counter pushed far ahead of anything this register has reviewed. */
    protected function stampRevision(string $code, int $revision): void
    {
        DB::connection(PortalFeed::CONNECTION)->table('student_registrations')
            ->where('registration_code', $code)->update(['source_revision' => $revision]);
    }

    /**
     * @param  array<string, mixed>  $changed
     * @return list<array<string, mixed>>
     */
    private function cohortRows(array $changed): array
    {
        $rows = [];
        foreach ([['C1', 'BSC', 'Computer Science'], ['C2', 'ABS', 'Accounting']] as [$suffix, $programme, $school]) {
            $rows[] = ['cohort_code' => '2026-2027-'.$suffix, 'label' => $school.' 2026 intake', 'programme_code' => $programme,
                'intake_session_code' => '2026-2027', 'intake_year' => '2026', 'status' => 'active'] + $changed;
        }

        return $rows;
    }

    /**
     * @return array{queued: int, current: int, retired: int, gaps: list<string>}
     */
    protected function hand(User $actor, bool $writes = true): array
    {
        return app(PortalPlacementHandover::class)->hand($actor, $writes);
    }

    /** An account these registers hold registrar authority over, whose name a handed tuple is filed under. */
    protected function registrar(): User
    {
        return $this->academicUser('registrar');
    }

    /**
     * The adoption an officer would have made for the plan one registration stands on: the plan the load placed
     * approved, then adopted for the session and cohort the registration names. The decision carries the same
     * tuple as the adoption because the register only holds an adoption whose decision states it identically.
     */
    protected function adoptStanding(string $programme = 'BSC', string $cohort = '2026-2027-C1'): CurriculumAdoption
    {
        $approver = User::factory()->create();
        $pathway = $this->pathway($programme);
        $curriculum = Curriculum::query()->where('academic_pathway_id', $pathway)->orderByDesc('version')->sole();
        $curriculum->forceFill([
            'status' => CurriculumStatus::Approved,
            'approved_by' => $approver->id,
            'approved_at' => now(),
        ])->save();

        [$session, $entry] = [$this->sessionId('2026-2027'), $this->cohort($cohort)];
        $pin = CurriculumAdoptionDecision::factory()->create([
            'academic_pathway_id' => $pathway,
            'academic_session_id' => $session,
            'entry_cohort_id' => $entry,
            'approved_by' => $approver->id,
            'curriculum_id' => $curriculum->id,
        ]);

        return CurriculumAdoption::factory()->for($pin, 'activeDecision')->create([
            'academic_pathway_id' => $pathway,
            'academic_session_id' => $session,
            'entry_cohort_id' => $entry,
        ]);
    }
}
