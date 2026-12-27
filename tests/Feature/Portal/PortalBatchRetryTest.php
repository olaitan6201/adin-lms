<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedOutcome;
use App\Models\PortalFeedRecord;
use App\Services\Portal\PortalHydrationRun;
use App\Services\Portal\PortalReader;
use App\Services\Portal\PortalRow;
use App\Services\Portal\PortalViewFeed;
use Illuminate\Database\Concerns\ManagesTransactions;
use Illuminate\Support\Facades\DB;
use PDOException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalReceipts;
use Tests\Support\GateSchema;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The debt a retried batch owes the rows it thought it had written.
 *
 * A batch is written under {@see ManagesTransactions}, which answers a deadlock at
 * the outermost level by rolling the transaction back and running the same closure again. Nothing in PHP rolls
 * back with it: the records the failed attempt resolved, the receipt lines it buffered and the rows it counted
 * all stay where they were. A run that keeps them reads a cached identifier for a row its own rollback deleted,
 * so it receipts a record the registers do not hold — and counts the same source row on both attempts.
 */
final class PortalBatchRetryTest extends TestCase
{
    use BuildsPortalReceipts;
    use GateSchema;

    protected function setUp(): void
    {
        parent::setUp();

        // The retry is the thing under test, and Laravel only retries a deadlock at the outermost transaction
        // level: the transaction {@see \Illuminate\Foundation\Testing\RefreshDatabase} opens around every test
        // sits above a batch, so the framework would hand back a DeadlockException and never run it again. The
        // schema is built per test instead, on a database this test is the only reader of — on a server engine
        // the suite's own database is shared by the rest of the run, and a drop table answers with a commit.
        $this->openGateSchema();
        $this->artisan('migrate:fresh');
    }

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_batch_retried_after_a_deadlock_receipts_the_rows_it_actually_placed(): void
    {
        $this->publishFaculties();
        $feed = new PortalViewFeed(new PortalReader);
        $run = new PortalHydrationRun(true);
        $reached = 0;

        $feed->walk($run, 'faculties', function (PortalHydrationRun $placed, PortalRow $row) use (&$reached): void {
            $key = ['code' => $row->required('faculty_code')];
            $placed->place($row->view, 'faculties', $key, ['name' => $row->required('name')]);
            if ($reached++ === 1) {
                throw $this->deadlock();
            }
        });

        // The retry has to place both faculties again: an identifier the rolled-back attempt remembered names
        // nothing, and a receipt that points at it is a promise the registers cannot keep.
        $this->assertSame(2, DB::table('faculties')->count());
        $this->assertSame(PortalFeedOutcome::Completed, $this->runs('faculties')->sole()->outcome);
        $this->assertSame(2, PortalFeedRecord::where('view', 'faculties')->count());
        foreach (PortalFeedRecord::where('view', 'faculties')->get() as $line) {
            $this->assertNotNull($line->target_id);
            $this->assertTrue(DB::table('faculties')->where('id', $line->target_id)->exists());
        }
    }

    #[Test]
    public function a_batch_retried_after_a_deadlock_counts_each_source_row_once(): void
    {
        $this->publishFaculties();
        $feed = new PortalViewFeed(new PortalReader);
        $run = new PortalHydrationRun(true);
        $reached = 0;

        $feed->walk($run, 'faculties', function (PortalHydrationRun $placed, PortalRow $row) use (&$reached): void {
            $key = ['code' => $row->required('faculty_code')];
            $placed->place($row->view, 'faculties', $key, ['name' => $row->required('name')]);
            if ($reached++ === 1) {
                throw $this->deadlock();
            }
        });

        $sealed = $this->runs('faculties')->sole();

        // Two faculties were published and one batch reached them twice, so the walk covers its own position
        // once: a run that reports four rows read claims a load longer than the view it walked.
        $this->assertSame(2, $sealed->rows_read);
        $this->assertSame(DB::table('faculties')->count(), $sealed->rows_read);
        $this->assertSame(0, $sealed->rows_refused);
    }

    #[Test]
    public function a_capped_batch_retried_after_a_deadlock_reads_to_its_own_cap_rather_than_the_last_attempt(): void
    {
        $this->publishFaculties();
        $feed = new PortalViewFeed(new PortalReader, 1);
        $run = new PortalHydrationRun(true);
        $failed = false;

        $feed->walk($run, 'faculties', function (PortalHydrationRun $placed, PortalRow $row) use (&$failed): void {
            $key = ['code' => $row->required('faculty_code')];
            $placed->place($row->view, 'faculties', $key, ['name' => $row->required('name')]);
            if (! $failed) {
                $failed = true;
                throw $this->deadlock();
            }
        });

        $capped = $this->runs('faculties')->sole();

        // The rolled-back attempt had already reached the cap, so a retry that keeps that position writes nothing
        // and seals a partial run whose only receipt names a faculty its transaction deleted.
        $this->assertSame(1, $capped->rows_read);
        $this->assertSame(PortalFeedOutcome::Partial, $capped->outcome);
        $this->assertSame(1, DB::table('faculties')->count());
        $line = PortalFeedRecord::where('view', 'faculties')->sole();
        $this->assertNotNull($line->target_id);
        $this->assertTrue(DB::table('faculties')->where('id', $line->target_id)->exists());
    }

    private function deadlock(): PDOException
    {
        return new PDOException('SQLSTATE[40001]: Serialization error: deadlock detected', 40001);
    }
}
