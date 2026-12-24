<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedOutcome;
use App\Models\PortalFeedRecord;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalReceipts;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * What a later load may and may not do to a record the feed has already accepted.
 *
 * The receipt line is the only ordering these registers have: a portal row says which revision it carries, and
 * nothing in the view says whether the LMS has already taken a newer one. So a load that arrives behind what was
 * accepted leaves the register alone, and a row that contradicts the accepted payload at the very same revision is
 * reported for a person to reconcile rather than guessed into a write. A counter that is not a number is refused
 * outright, because the walk cannot resume from it and reading it as zero would place it ahead of every revision
 * the register holds — while a counter that is one whole second wearing a fraction is that second, since the
 * publisher derives it from a timestamp.
 */
final class PortalRowStandingTest extends TestCase
{
    use BuildsPortalReceipts;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_row_behind_the_revision_the_feed_accepted_leaves_the_register_alone(): void
    {
        $this->publishFaculties();
        $this->hydrate();
        $this->acceptRevision('FOC', 9);

        $ledger = $this->hydrate();

        $run = $this->runs('faculties')->last();
        $this->assertSame(2, $run->rows_read);
        $this->assertSame(1, $run->rows_refused);
        $this->assertSame(PortalFeedOutcome::Completed, $run->outcome);

        // The stale row is not written and not receipted: the line keeps the revision and payload the newer load
        // took, which is the record the operator needs in order to reconcile the two.
        $line = $this->facultyLine('FOC');
        $this->assertSame(9, $line->source_revision);
        $this->assertSame('Faculty of Computing', DB::table('faculties')->where('code', 'FOC')->value('name'));
        $this->assertSame((string) $this->runs('faculties')->first()->id, (string) $line->run_id);
        $this->assertSame([
            'faculties FOC: the feed accepted revision 9 and this load carries 1, so the register stands.',
        ], $ledger->exceptions());
    }

    #[Test]
    public function a_payload_the_feed_never_took_at_the_accepted_revision_is_left_for_reconciliation(): void
    {
        $this->publishFaculties();
        $this->hydrate();
        $this->acceptDigest('FOC', str_repeat('0', 64));

        $ledger = $this->hydrate();

        $run = $this->runs('faculties')->last();
        $this->assertSame(1, $run->rows_refused);
        $this->assertSame(PortalFeedOutcome::Completed, $run->outcome);
        $this->assertSame(str_repeat('0', 64), $this->facultyLine('FOC')->payload_digest);
        $this->assertSame([
            'faculties FOC: revision 1 carries a payload the feed did not accept, which this load leaves for reconciliation.',
        ], $ledger->exceptions());
    }

    #[Test]
    public function a_row_beyond_the_one_the_feed_accepted_still_writes_the_register(): void
    {
        $this->publishFaculties();
        $this->hydrate();
        $held = $this->facultyLine('FOC');

        PortalFeed::republish('faculties', ['faculty_code' => 'FOC'], ['name' => 'Faculty of Computing and Informatics']);
        $this->hydrate();

        $taken = $this->facultyLine('FOC');
        $this->assertSame(2, $taken->source_revision);
        $this->assertNotSame($held->payload_digest, $taken->payload_digest);
        $this->assertSame('Faculty of Computing and Informatics', DB::table('faculties')->where('code', 'FOC')->value('name'));
    }

    #[Test]
    public function a_counter_that_is_not_a_number_stops_the_load_and_names_the_row(): void
    {
        $this->publishFaculties();
        DB::connection(PortalFeed::CONNECTION)->table('faculties')
            ->where('faculty_code', 'FBA')
            ->update(['source_revision' => 'later']);

        try {
            $this->hydrate();
            $this->fail('A view whose ordering column is not a counter cannot be walked, let alone receipted as complete.');
        } catch (DomainException $thrown) {
            $this->assertSame('Portal faculties row faculties FBA publishes later where a replay counter belongs.', $thrown->getMessage());
        }

        // Both faculties sat in the batch that met the broken counter, so neither the register nor the receipt
        // claims the row the walk had already placed. A later load that fixes the counter takes both.
        $this->assertSame(0, DB::table('faculties')->count());
        $this->assertSame(0, PortalFeedRecord::where('view', 'faculties')->count());

        $failed = $this->runs('faculties')->sole();
        $this->assertSame(PortalFeedOutcome::Failed, $failed->outcome);
        $this->assertSame(0, $failed->rows_read);
        $this->assertSame([$thrown->getMessage()], $failed->gaps);
    }

    #[Test]
    public function a_counter_that_carries_only_a_zero_fraction_is_the_second_the_view_meant(): void
    {
        // The institutional students view derives its counter from a greatest() over a datetime and a bare string, so
        // the server hands the whole second back wearing a fraction. Refusing it would leave that view — the largest
        // the feed carries — forever unsealed, which is the bug this case pins.
        PortalFeed::boot();
        PortalFeed::insert('faculties', [
            ['faculty_code' => 'FOC', 'name' => 'Faculty of Computing', 'status' => 'active', 'source_revision' => '95634476.000000'],
        ]);

        $this->hydrate();

        $taken = $this->facultyLine('FOC');
        $this->assertSame(95634476, $taken->source_revision);
        $this->assertSame(PortalFeedOutcome::Completed, $this->runs('faculties')->sole()->outcome);
    }

    #[Test]
    public function a_counter_that_changes_inside_the_second_the_feed_accepted_is_named_not_rounded(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('faculties', [
            ['faculty_code' => 'FOC', 'name' => 'Faculty of Computing', 'status' => 'active', 'source_revision' => '95634476.5'],
        ]);

        try {
            $this->hydrate();
            $this->fail('A counter that moved inside its own second was read as the second it landed in.');
        } catch (DomainException $thrown) {
            // Rounding a real fraction would make newer news look current: the receipt would carry the same second
            // the row already held, and a later load at that second would take the changed payload as a contradiction.
            $this->assertSame('Portal faculties row faculties FOC publishes 95634476.5 where a replay counter belongs.', $thrown->getMessage());
        }

        $this->assertSame(0, PortalFeedRecord::where('view', 'faculties')->count());
    }

    private function acceptRevision(string $code, int $revision): void
    {
        PortalFeedRecord::where('id', $this->facultyLine($code)->id)->update(['source_revision' => $revision]);
    }

    private function acceptDigest(string $code, string $digest): void
    {
        PortalFeedRecord::where('id', $this->facultyLine($code)->id)->update(['payload_digest' => $digest]);
    }
}
