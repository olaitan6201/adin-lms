<?php

namespace Tests\Support;

use App\Services\Portal\PortalHydration;
use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Support\Facades\DB;

/**
 * The programme registers stood up without the courses and plans that read them.
 *
 * One school, one programme and two levels is the whole shape the programme pass answers, and its pathway row
 * carries no specialization code — the case the pass cannot settle by itself. A test that wants the pathway
 * placed records an approved track with {@see holdTrack()} and {@see nameTrack()}, then loads again: a track
 * hangs off a department, so the department arrives with the first load and an officer approves beneath it.
 */
trait BuildsPortalProgrammes
{
    private bool $programmeRows = false;

    protected function publishProgrammes(): PortalHydrationLedger
    {
        PortalFeed::boot();
        if (! $this->programmeRows) {
            $this->programmeRows = true;
            $this->programmeRows();
        }

        return $this->hydrate();
    }

    /**
     * @param  ?string  $track  the specialization code the view publishes beside the pathway
     */
    protected function programmeRows(?string $track = null): void
    {
        PortalFeed::insert('faculties', [['faculty_code' => 'FOC', 'name' => 'Computing', 'status' => 'active']]);
        PortalFeed::insert('departments', [['department_code' => 'CSC', 'faculty_code' => 'FOC', 'name' => 'Computer Science', 'status' => 'active']]);
        PortalFeed::insert('programmes', [[
            'programme_code' => 'BSC',
            'title' => 'Computer Science',
            'owning_faculty_code' => 'FOC',
            'owning_department_code' => 'CSC',
            'status' => 'active',
        ]]);
        PortalFeed::insert('programme_levels', [
            ['programme_code' => 'BSC', 'level_code' => '100', 'label' => '100 Level', 'position' => 1, 'status' => 'active'],
            ['programme_code' => 'BSC', 'level_code' => '200', 'label' => '200 Level', 'position' => 2, 'status' => 'active'],
        ]);
        PortalFeed::insert('programme_pathways', [[
            'pathway_code' => 'BSC-DEFAULT',
            'programme_code' => 'BSC',
            'specialization_code' => $track,
            'name' => 'General',
            'status' => 'active',
        ]]);
    }

    protected function republishProgrammeRows(?string $track = null): void
    {
        PortalFeed::republish('programme_pathways', ['pathway_code' => 'BSC-DEFAULT'], [
            'specialization_code' => $track,
        ]);
    }

    /**
     * The track an officer records under one school, which is a register record and never a feed creation.
     *
     * @return string the identifier of the track
     */
    protected function holdTrack(string $school, string $code, string $name = 'General track'): string
    {
        $id = (string) str()->uuid7();
        DB::table('specializations')->insert([
            'id' => $id,
            'department_id' => $this->school($school),
            'code' => $code,
            'name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /** The mapping the installation names, which is the operator's decision the pathway pass reads. */
    protected function nameTrack(string $code): void
    {
        config(['portal.general_track' => $code]);
    }

    /**
     * A school these registers hold locally that the published feed says owns nothing, which is what makes a
     * move observable rather than a no-op.
     */
    protected function anotherSchool(string $code = 'MTH'): string
    {
        $id = (string) str()->uuid7();
        DB::table('departments')->insert([
            'id' => $id,
            'faculty_id' => $this->school('FOC', 'faculties'),
            'code' => $code,
            'name' => 'Mathematics',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function school(string $code, string $table = 'departments'): string
    {
        return (string) DB::table($table)->where('code', $code)->value('id');
    }

    protected function hydrate(bool $writes = true): PortalHydrationLedger
    {
        return app(PortalHydration::class)->run($writes);
    }

    protected function exceptionAbout(PortalHydrationLedger $ledger, string $subject): string
    {
        foreach ($ledger->exceptions() as $reason) {
            if (str_contains($reason, $subject)) {
                return $reason;
            }
        }

        $this->fail('No reported exception names '.$subject.'.');
    }
}
