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
 * What a load that read only part of the feed is allowed to take.
 *
 * `--limit` caps every view, so a capped pass can reach a registration whose class it never read: the class stands in
 * the registers from an earlier load, but nobody weighed the session it runs in this time. A partial read has no more
 * claim on the register than a row the portal never proved, so the place is reported rather than taken, and the pass
 * that reads the class takes it.
 */
final class PortalCappedRosterTest extends TestCase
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
    public function a_capped_load_reports_the_place_whose_class_it_never_read(): void
    {
        $this->publishDelivery();
        $this->withdraw('STU-000001', 'GST111-2026-2027-1');

        // Two rows per view reaches CSC101 and CSC105 as classes and the withdrawal as the second enrolment row, so the
        // pass holds both sides of the place and read no session for the class named beside it.
        $ledger = $this->publishDelivery(limit: 2);

        $this->assertStringContainsString(
            'the classes this load read do not include GST111-2026-2027-1',
            $this->exceptionAbout($ledger, 'enrolments STU-000001/GST111-2026-2027-1'),
        );
        $this->assertSame('registered', $this->statusOf('STU-000001', 'GST111-2026-2027-1'));
        $this->assertSame(0, $ledger->tables()['enrolments']['updated']);
        $this->assertSame(1, $ledger->tables()['enrolments']['skipped']);

        // The refusal claims nothing: a receipt naming the withdrawn revision reads on the next pass as a place already
        // taken, and the load that could weigh the session would find nothing left to do.
        $this->assertSame(2, (int) $this->receipt('STU-000001', 'GST111-2026-2027-1')->source_revision);

        $full = $this->publishDelivery();

        $this->assertSame('withdrawn', $this->statusOf('STU-000001', 'GST111-2026-2027-1'));
        $this->assertSame(1, $full->tables()['enrolments']['updated']);
        $this->assertSame(3, (int) $this->receipt('STU-000001', 'GST111-2026-2027-1')->source_revision);
    }

    #[Test]
    public function a_capped_preview_counts_the_place_the_capped_load_refuses(): void
    {
        $this->publishDelivery();
        $this->withdraw('STU-000001', 'GST111-2026-2027-1');

        $preview = $this->publishDelivery(writes: false, limit: 2);
        $loaded = $this->publishDelivery(limit: 2);

        $this->assertSame($preview->tables()['enrolments'], $loaded->tables()['enrolments']);
        $this->assertSame($preview->totals(), $loaded->totals());
        $this->assertSame(0, DB::table('enrolments')->where('status', 'withdrawn')->count());
    }

    /** The institution's account of the place, published again as the learner gave it up. */
    private function withdraw(string $student, string $offering): void
    {
        PortalFeed::republish('enrolments', [
            'student_code' => $student,
            'offering_code' => $offering,
        ], ['status' => 'withdrawn']);
    }

    private function statusOf(string $student, string $offering): string
    {
        return (string) DB::table('enrolments')
            ->where(['student_id' => $this->learner($student), 'offering_id' => $this->offered($offering)])
            ->value('status');
    }

    private function receipt(string $student, string $offering): PortalFeedRecord
    {
        $place = DB::table('enrolments')->where([
            'student_id' => $this->learner($student),
            'offering_id' => $this->offered($offering),
        ])->sole();

        return PortalFeedRecord::query()->where(['view' => 'enrolments', 'target_id' => $place->id])->sole();
    }
}
