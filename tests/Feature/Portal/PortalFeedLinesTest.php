<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedOutcome;
use App\Models\PortalFeedRecord;
use App\Models\PortalFeedRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalReceipts;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The per-row half of a hydration receipt: one line for each source row the walk accepted.
 *
 * A line is what makes a replay safe to attempt and a stale revision visible, so it records what the LMS took —
 * the portal key, the revision and the payload digest beside the register row it placed — rather than the moment
 * the publisher last looked. The cases here are the ones that decide whether that is true after the portal edits
 * a row, after a load replays unchanged, and after a row arrives that the registers cannot hold.
 *
 * {@see PortalFeedReceiptsTest} covers the run row the same walk leaves behind.
 */
final class PortalFeedLinesTest extends TestCase
{
    use BuildsPortalReceipts;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_line_names_the_source_key_and_the_record_the_row_became(): void
    {
        $this->publishFaculties();

        $this->hydrate();

        $line = $this->facultyLine('FOC');
        $run = $this->runs('faculties')->sole();
        $this->assertSame(['faculty_code' => 'FOC'], $line->key_data);
        $this->assertSame(1, $line->source_revision);
        $this->assertSame('faculties', $line->target_table);
        $this->assertSame((string) $run->id, (string) $line->run_id);
        $this->assertSame((string) $run->id, (string) $line->complete_run_id);
        $this->assertSame(2, PortalFeedRecord::where('view', 'faculties')->count());
    }

    #[Test]
    public function a_replay_that_changed_nothing_leaves_a_second_run_and_the_same_lines(): void
    {
        $this->publishFaculties();
        $this->hydrate();

        $this->hydrate();

        $this->assertSame(2, PortalFeedRun::where('view', 'faculties')->count());
        $this->assertSame(2, PortalFeedRecord::where('view', 'faculties')->count());
        $this->assertSame(2, DB::table('faculties')->count());
        $this->assertSame(2, $this->runs('faculties')->last()->rows_read);
        $this->assertNotSame((string) $this->runs('faculties')->first()->id, (string) $this->runs('faculties')->last()->id);
    }

    #[Test]
    public function a_line_carries_the_revision_and_payload_the_lms_took_rather_than_the_moment_it_was_seen(): void
    {
        $this->publishFaculties();
        $this->hydrate();
        $untouched = $this->facultyLine('FOC');

        PortalFeed::republish('faculties', ['faculty_code' => 'FOC'], []);
        $this->hydrate();

        $restamped = $this->facultyLine('FOC');
        $this->assertSame(2, $restamped->source_revision);
        $this->assertSame($untouched->payload_digest, $restamped->payload_digest);

        PortalFeed::republish('faculties', ['faculty_code' => 'FOC'], ['name' => 'Faculty of Computing and Arts']);
        $this->hydrate();

        $this->assertNotSame($restamped->payload_digest, $this->facultyLine('FOC')->payload_digest);
    }

    #[Test]
    public function a_record_the_registers_cannot_hold_is_counted_and_named_rather_than_receipted(): void
    {
        $this->publishFaculties();
        PortalFeed::insert('faculties', [
            ['faculty_code' => 'FLX', 'name' => 'Faculty of Letters', 'status' => 'inactive'],
        ]);

        $ledger = $this->hydrate();

        $run = $this->runs('faculties')->sole();
        $this->assertSame(3, $run->rows_published);
        $this->assertSame(3, $run->rows_read);
        $this->assertSame(1, $run->rows_refused);
        $this->assertSame(PortalFeedOutcome::Completed, $run->outcome);
        $this->assertSame([], $run->gaps);

        $this->assertSame(0, DB::table('faculties')->where('code', 'FLX')->count());
        $this->assertSame(2, PortalFeedRecord::where('view', 'faculties')->count());
        $this->assertSame(['faculties FLX: the portal marks it inactive, which these registers cannot hold.'], $ledger->exceptions());
    }
}
