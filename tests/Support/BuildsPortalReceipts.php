<?php

namespace Tests\Support;

use App\Models\PortalFeedRecord;
use App\Models\PortalFeedRun;
use App\Services\Portal\PortalHydration;
use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A two-faculty register published through the portal feed, and the receipts one hydration run left for it.
 *
 * Faculties are the smallest view that a walk can complete, refuse and cap, so the fixture stays short enough to
 * read the receipt against: two rows, one code the tests hold, and nothing else the feed has to resolve first.
 */
trait BuildsPortalReceipts
{
    protected function publishFaculties(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('faculties', [
            ['faculty_code' => 'FOC', 'name' => 'Faculty of Computing', 'status' => 'active'],
            ['faculty_code' => 'FBA', 'name' => 'Faculty of Business', 'status' => 'active'],
        ]);
    }

    /**
     * The runs one view left, oldest first. A UUIDv7 identifier sorts by the moment it opened.
     *
     * @return Collection<int, PortalFeedRun>
     */
    protected function runs(string $view): Collection
    {
        return PortalFeedRun::where('view', $view)->orderBy('id')->get();
    }

    /** The receipt line the register row under this portal code carries. */
    protected function facultyLine(string $code): PortalFeedRecord
    {
        $id = (string) DB::table('faculties')->where('code', $code)->value('id');

        return PortalFeedRecord::where('view', 'faculties')->where('target_id', $id)->sole();
    }

    protected function hydrate(bool $writes = true, ?int $limit = null): PortalHydrationLedger
    {
        return app(PortalHydration::class)->run($writes, null, false, null, $limit);
    }
}
