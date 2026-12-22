<?php

namespace Tests\Support;

use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Support\Facades\DB;

/**
 * The decision an officer makes between two loads, which the feed is not permitted to make for it.
 *
 * A pathway is recorded against a track and a track hangs off a department, so an installation that only reads
 * the portal sees its pathways reported on the load that lands its schools and placed on the one after a person
 * approves the general track each school teaches under. Composed into a fixture that drives the loads: the
 * wrappers here are load, approve, load again.
 */
trait BuildsPortalApproval
{
    /**
     * The general track an officer approves under each school the registers now hold, and the mapping naming it.
     */
    protected function approveTracks(): void
    {
        config(['portal.general_track' => 'GEN']);

        foreach (DB::table('departments')->pluck('id') as $school) {
            if (DB::table('specializations')->where(['department_id' => $school, 'code' => 'GEN'])->exists()) {
                continue;
            }

            DB::table('specializations')->insert([
                'id' => (string) str()->uuid7(),
                'department_id' => $school,
                'code' => 'GEN',
                'name' => 'General track',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * The catalogue as an installation that has approved its tracks holds it, which is what the programme
     * registers, the plans beneath them and every pass that reads a placement need before they can be tested.
     */
    protected function publishApproved(bool $writes = true, bool $lecturers = false): PortalHydrationLedger
    {
        $this->publish($writes, $lecturers);
        $this->approveTracks();

        return $this->publish($writes, $lecturers);
    }

    /**
     * The delivery chain on that installation. Without the approval no plan is placed, so nothing a delivery is
     * checked against arrives.
     */
    protected function publishApprovedDelivery(bool $writes = true, bool $lecturers = false): PortalHydrationLedger
    {
        $this->publishDelivery($writes, $lecturers);
        $this->approveTracks();

        return $this->publishDelivery($writes, $lecturers);
    }
}
