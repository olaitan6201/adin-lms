<?php

namespace Tests\Support;

use App\Services\Portal\PortalHydration;
use App\Services\Portal\PortalHydrationLedger;

/**
 * The institution's own skeleton, published the way the portal spells it: two faculties and their departments, two
 * sessions carrying three terms between them, and one entry cohort.
 *
 * Nothing a programme or a learner hangs on is here, because the structure pass is judged on whether the records
 * beneath it can be placed at all — a fixture carrying a curriculum reads a curriculum gap as a structural one. The
 * names are the ones the export carries rather than the desk's shorthand, so a load that corrects a name is
 * noticed instead of matched away.
 */
trait BuildsPortalStructure
{
    protected bool $structured = false;

    /**
     * @return PortalHydrationLedger the record of a real load of the institutional skeleton
     */
    protected function publishStructure(): PortalHydrationLedger
    {
        PortalFeed::boot();
        if (! $this->structured) {
            $this->structured = true;
            $this->structureRows();
        }

        return app(PortalHydration::class)->run(true);
    }

    protected function structureRows(): void
    {
        PortalFeed::insert('faculties', [
            ['faculty_code' => 'FOC', 'name' => 'Faculty of Computing', 'status' => 'active'],
            ['faculty_code' => 'FBA', 'name' => 'Faculty of Business', 'status' => 'active'],
        ]);
        PortalFeed::insert('departments', [
            ['department_code' => 'CSC', 'faculty_code' => 'FOC', 'name' => 'Computer Science', 'status' => 'active'],
            ['department_code' => 'BUS', 'faculty_code' => 'FBA', 'name' => 'Business Studies', 'status' => 'active'],
        ]);
        PortalFeed::insert('academic_sessions', [
            ['session_code' => '2026-2027', 'label' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31', 'status' => 'active'],
            ['session_code' => '2025-2026', 'label' => '2025/2026', 'starts_on' => '2025-09-01', 'ends_on' => '2026-07-31', 'status' => 'active'],
        ]);
        PortalFeed::insert('terms', [
            ['term_code' => '2026-2027-1', 'session_code' => '2026-2027', 'position' => 1, 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-15', 'status' => 'active'],
            ['term_code' => '2026-2027-2', 'session_code' => '2026-2027', 'position' => 2, 'starts_on' => '2027-01-10', 'ends_on' => '2027-05-30', 'status' => 'active'],
            ['term_code' => '2025-2026-1', 'session_code' => '2025-2026', 'position' => 1, 'starts_on' => '2025-09-01', 'ends_on' => '2025-12-15', 'status' => 'active'],
        ]);
        PortalFeed::insert('cohorts', [['cohort_code' => 'FT-2026', 'label' => '2026 Full-time', 'status' => 'active']]);
    }
}
