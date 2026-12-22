<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalCurriculumWriter;
use App\Services\Portal\PortalHydration;
use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\GateBank;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * A load that promises nothing, on the engine where a read can hold a row.
 *
 * A preview reports the counters the real load would reach and writes no register, and the plan it weighs is the
 * row an officer may be editing at the same moment. Holding it for the length of a batch would stop the curriculum
 * desk to answer a question the desk can answer itself. SQLite emits no locking clause, so only PostgreSQL can be
 * asked whether the preview really reads without holding and the load still waits.
 */
#[Group('row-lock')]
final class PortalPreviewLockTest extends TestCase
{
    use BuildsPortalCatalogue, GateBank;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_preview_reads_a_plan_another_connection_holds_and_the_load_waits_for_it(): void
    {
        $this->openGateDatabase();
        $this->publishApproved();
        $plan = DB::table('curricula')->where([
            'programme_id' => $this->programme('BSC'),
            'version' => PortalCurriculumWriter::PLAN_VERSION,
        ])->sole();
        DB::table('curricula')->where('id', $plan->id)->update(['status' => 'approved', 'updated_at' => now()]);

        $holder = DB::connection(self::HOLDER);
        $holder->beginTransaction();
        $holder->table('curricula')->where('id', $plan->id)->sharedLock()->get(['id']);
        DB::statement("set lock_timeout = '500ms'");

        try {
            $preview = $this->load(writes: false);
            $this->assertSame(3, count($this->refusalsFor($preview, 'the reviewed or approved plan keeps its assigned courses unchanged.')));

            try {
                $this->load();
                $this->fail('The load placed its requirements while another connection held the plan.');
            } catch (QueryException $error) {
                $this->assertStringContainsString('canceling statement due to lock timeout', $error->getMessage());
            }
        } finally {
            $holder->rollBack();
            DB::statement('set lock_timeout = 0');
        }

        $this->assertSame('approved', DB::table('curricula')->where('id', $plan->id)->value('status'));
        $this->assertSame(0, DB::transactionLevel());
    }

    private function load(bool $writes = true): PortalHydrationLedger
    {
        return app(PortalHydration::class)->run($writes);
    }
}
