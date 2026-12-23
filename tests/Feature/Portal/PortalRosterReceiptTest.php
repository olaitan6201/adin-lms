<?php

namespace Tests\Feature\Portal;

use App\Models\PortalFeedRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * What the enrolment receipts answer for, when the importer that owns the register declines a row.
 *
 * A receipt line states what these registers took: the source revision landed and the record it became. The feed
 * cannot read that off the importer, which answers only whether a registration changed, so the line is written from
 * the pair the entry was applied to. These tests hold the line to what actually landed, because a revision recorded
 * beside a refusal is read on the next pass as one already taken, and the contradiction a person has to settle
 * arrives as a replay that changed nothing.
 */
final class PortalRosterReceiptTest extends TestCase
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
    public function a_registration_the_importer_refused_leaves_the_receipt_on_the_revision_it_took(): void
    {
        $this->publishDelivery();
        $place = DB::table('enrolments')->where([
            'student_id' => $this->learner('STU-000001'),
            'offering_id' => $this->offered('CSC101-2026-2027-1'),
        ])->sole();
        $took = PortalFeedRecord::query()->where('view', 'enrolments')->where('target_id', $place->id)->sole();

        // The portal publishes the registration again at revision 2 while a desk upload has already moved that row
        // to another status at the same revision, so the importer stops rather than choose which account to believe.
        DB::connection(PortalFeed::CONNECTION)->table('enrolments')
            ->where(['student_code' => 'STU-000001', 'offering_code' => 'CSC101-2026-2027-1'])
            ->update(['source_revision' => 2]);
        DB::table('enrolments')->where('id', $place->id)->update(['source_revision' => 2, 'status' => 'withdrawn']);

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString('conflicting status at the same revision', $this->exceptionAbout($ledger, 'STU-000001'));
        $this->assertSame('withdrawn', DB::table('enrolments')->where('id', $place->id)->value('status'));

        // The receipt answers what the register holds, so a row the load refused keeps the revision and the payload
        // of the load that came before it, and the refusal stands where the registers left it.
        $held = PortalFeedRecord::query()->where('view', 'enrolments')->where('target_id', $place->id)->sole();
        $this->assertSame($took->source_revision, $held->source_revision, 'A revision the load refused is not one it took.');
        $this->assertSame($took->payload_digest, $held->payload_digest);

        // The same refusal for a registration the feed has never receipted leaves no line behind either: a row the
        // registers do not hold is not a source row the feed accepted, so nothing can later read it as one.
        PortalFeedRecord::query()->where('view', 'enrolments')->where('target_id', $place->id)->delete();
        $short = PortalFeedRecord::query()->where('view', 'enrolments')->count();

        $this->publishDelivery();

        $this->assertSame($short, PortalFeedRecord::query()->where('view', 'enrolments')->count(), 'A registration the load refused is not a row it took, so no line names it.');
    }
}
