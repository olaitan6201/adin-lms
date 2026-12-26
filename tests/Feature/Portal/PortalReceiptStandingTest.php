<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalHydrationRun;
use App\Services\Portal\PortalReader;
use App\Services\Portal\PortalReceiptStanding;
use App\Services\Portal\PortalRow;
use App\Services\Portal\PortalViewFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalReceipts;
use Tests\Support\PortalFeed;
use Tests\Support\QueryLog;
use Tests\TestCase;

/**
 * What a batch knows about the records it carries, and how often it has to ask.
 *
 * The receipts table orders these registers, so a walk that asked it one row at a time paid one read per row on the
 * feed's hottest path — and still could not see the row beside it. A published view is one row per record, and the
 * fixture keys every table on the contract, so a snapshot that names one record twice is expressed here at the
 * standing seam rather than in published rows: a fan-out arrives as two rows the walk has to decide between. It
 * takes one and reports the repeat instead of writing twice and letting the receipt's upsert choose the payload the
 * institution meant. A repeat carrying a newer counter is different news and still advances the register, as it does
 * across loads.
 */
final class PortalReceiptStandingTest extends TestCase
{
    use BuildsPortalReceipts;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_record_named_twice_in_one_batch_is_taken_once_and_reported(): void
    {
        $first = $this->faculty('FOC', 'Faculty of Computing', 4);
        $repeat = $this->faculty('FOC', 'Faculty of Computing and Informatics', 4);
        $other = $this->faculty('FBA', 'Faculty of Business', 4);

        $receipts = PortalReceiptStanding::forBatch([$first, $repeat, $other]);

        $this->assertNull($receipts->refusal($first));
        $receipts->took($first);

        $this->assertSame(
            'faculties FOC: this snapshot names it at revision 4 and again at 4, so the walk keeps the row it took and reports the repeat.',
            $receipts->refusal($repeat),
        );
        $this->assertNull($receipts->refusal($other));
    }

    #[Test]
    public function a_repeat_carrying_a_newer_counter_advances_the_batch_and_the_record_it_outranks(): void
    {
        $first = $this->faculty('FOC', 'Faculty of Computing', 1);
        $newer = $this->faculty('FOC', 'Faculty of Computing and Informatics', 3);
        $older = $this->faculty('FOC', 'Faculty of Computing', 2);

        $receipts = PortalReceiptStanding::forBatch([$first, $newer, $older]);
        $receipts->took($first);

        $this->assertNull($receipts->refusal($newer));
        $receipts->took($newer);

        // The note moved to the revision the batch last took, so the row behind it is declined against 3 and not 1.
        $this->assertSame(
            'faculties FOC: this snapshot names it at revision 3 and again at 2, so the walk keeps the row it took and reports the repeat.',
            $receipts->refusal($older),
        );
    }

    #[Test]
    public function a_row_whose_receipt_line_was_dropped_gives_the_record_its_own_turn_again(): void
    {
        $first = $this->faculty('FOC', 'Faculty of Computing', 4);
        $repeat = $this->faculty('FOC', 'Faculty of Computing', 4);

        $receipts = PortalReceiptStanding::forBatch([$first, $repeat]);
        $receipts->took($first);
        $receipts->retract($first);

        $this->assertNull($receipts->refusal($repeat));
    }

    #[Test]
    public function a_batch_asks_the_receipts_once_for_every_row_it_carries(): void
    {
        $this->publishFourFaculties();
        $feed = new PortalViewFeed(new PortalReader);

        $feed->walk(new PortalHydrationRun(true), 'faculties', $this->writer());

        DB::enableQueryLog();
        $replay = new PortalHydrationRun(true);
        $feed->walk($replay, 'faculties', $this->writer());
        $reads = collect(QueryLog::lines())
            ->filter(fn (array $query): bool => str_starts_with($query['query'], 'select * from "portal_feed_records"'))
            ->values();
        DB::disableQueryLog();

        $this->assertCount(1, $reads);
        $this->assertStringContainsString('"key_digest" in (?, ?, ?, ?)', $reads[0]['query']);
        $this->assertCount(4, DB::table('faculties')->get());
        $this->assertSame(0, $replay->ledger()->refusals());
    }

    /** One faculty as its view publishes it, with the counter and payload a test needs. */
    private function faculty(string $code, string $name, int $revision): PortalRow
    {
        return PortalRow::from('faculties', [
            'faculty_code' => $code,
            'name' => $name,
            'short_name' => null,
            'dean_staff_code' => null,
            'faculty_email' => null,
            'campus_code' => null,
            'status' => 'active',
            'valid_from' => null,
            'valid_to' => null,
            'source_revision' => $revision,
            'last_seen_at' => '2026-12-01 09:00:00',
        ]);
    }

    private function publishFourFaculties(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('faculties', [
            ['faculty_code' => 'FOC', 'name' => 'Faculty of Computing', 'status' => 'active'],
            ['faculty_code' => 'FBA', 'name' => 'Faculty of Business', 'status' => 'active'],
            ['faculty_code' => 'FSH', 'name' => 'Faculty of Science', 'status' => 'active'],
            ['faculty_code' => 'FLW', 'name' => 'Faculty of Law', 'status' => 'active'],
        ]);
    }

    /** The write one faculties row turns into, which is what the feed's own faculties writer does with it. */
    private function writer(): callable
    {
        return function (PortalHydrationRun $run, PortalRow $row): void {
            $run->place('faculties', 'faculties', ['code' => $row->required('faculty_code')], ['name' => $row->required('name')]);
        };
    }
}
