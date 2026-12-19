<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\IntegrityEvent;
use App\Models\AuditLog;
use App\Models\ExaminationAttempt;
use Illuminate\Support\Str;
use Tests\Support\BuildsStrictHall;

/**
 * What a breach costs: the hall counts the offences itself, ends the paper at the limit the candidate accepted,
 * and keeps the running tally out of the hands it is counting.
 */
class ExamViolationTest extends AssessmentCase
{
    use BuildsStrictHall;

    public function test_the_hall_counts_each_distinct_breach_and_ignores_a_replay(): void
    {
        $exam = $this->strictSitting(['auto_submit_on_breach' => 0]);
        $this->accept($exam);
        $attempt = $this->open($exam);

        $this->breach($attempt, IntegrityEvent::FullscreenExit)->assertNoContent();
        $this->assertSame(1, $attempt->refresh()->violation_count);
        $this->breach($attempt, IntegrityEvent::FullscreenExit)->assertNoContent();
        $this->assertSame(1, $attempt->violation_count, 'The same kind again inside the window is one offence.');
        $this->breach($attempt, IntegrityEvent::DevToolsOpen)->assertNoContent();
        $this->assertSame(2, $attempt->refresh()->violation_count, 'A different rule broken in the same moment is not swallowed.');
        $this->breach($attempt, IntegrityEvent::PageHidden)->assertNoContent();
        $this->assertSame(3, $attempt->refresh()->violation_count, 'The limit is a threshold, not a wall on the count.');

        $receipt = (string) Str::uuid();
        $this->breach($attempt, IntegrityEvent::CopyAttempt, $receipt)->assertNoContent();
        $this->assertSame(4, $attempt->refresh()->violation_count);
        $this->breach($attempt, IntegrityEvent::CopyAttempt, $receipt)->assertNoContent();
        $this->assertSame(4, $attempt->violation_count, 'A resent answer for one observation cannot charge twice.');
        $this->breach($attempt, IntegrityEvent::PrintAttempt)->assertForbidden();
        $this->signal($attempt, ['event' => IntegrityEvent::Acknowledged->value])->assertJsonValidationErrors('event');

        $this->travel(11)->seconds();
        $this->breach($attempt, IntegrityEvent::FullscreenExit)->assertNoContent();
        $this->signal($attempt, ['event' => IntegrityEvent::PageHidden->value])->assertNoContent();
        $this->assertSame(6, $attempt->refresh()->violation_count, 'A page that lost its receipt is still believed once.');
        $this->assertNull($attempt->submitted_at);
        $this->assertSame(
            6,
            AuditLog::whereIn('action', IntegrityEvent::reportable())->where('attempt_id', $attempt->id)->count(),
        );
        $this->assertFalse(AuditLog::where('action', IntegrityEvent::AutoSubmitted->value)->exists());
    }

    public function test_a_focused_but_covered_window_is_recorded_without_being_charged(): void
    {
        $exam = $this->strictSitting(['block_tab_switching' => 1, 'max_violations' => 2]);
        $this->accept($exam);
        $attempt = $this->open($exam);
        $this->breach($attempt, IntegrityEvent::WindowBlur)->assertNoContent();
        $this->breach($attempt, IntegrityEvent::WindowBlur)->assertNoContent();
        $this->assertSame(0, $attempt->refresh()->violation_count, 'A notification is not misconduct.');
        $this->assertSame(1, AuditLog::where('action', IntegrityEvent::WindowBlur->value)->count());
    }

    public function test_the_hall_ends_the_paper_at_the_limit_and_records_why(): void
    {
        $exam = $this->strictSitting(['max_violations' => 2]);
        $this->accept($exam);
        $attempt = $this->open($exam);
        $this->breach($attempt, IntegrityEvent::FullscreenExit)->assertNoContent();
        $this->assertNull($attempt->refresh()->submitted_at);

        $this->breach($attempt, IntegrityEvent::PageHidden)->assertNoContent();
        $attempt->refresh();
        $this->assertSame(2, $attempt->violation_count);
        $this->assertNotNull($attempt->submitted_at);
        $this->assertNotNull($attempt->flagged_at);
        $this->assertNotSame('active', $attempt->state->value);
        $breach = AuditLog::where('action', IntegrityEvent::AutoSubmitted->value)->sole();
        $this->assertSame($attempt->id, $breach->attempt_id);
        $this->assertSame(2, $breach->details['violations']);
        $this->assertSame(2, $breach->details['limit']);
        $this->assertSame(IntegrityEvent::PageHidden->value, $breach->details['through']);

        $this->breach($attempt, IntegrityEvent::DevToolsOpen)->assertConflict();
        $this->assertSame(2, $attempt->refresh()->violation_count, 'A shut paper takes no more offences.');
    }

    public function test_the_tally_reaches_the_invigilator_and_never_the_candidate(): void
    {
        $attempt = $this->breached();
        $paper = $this->page($this->candidate(), "/attempts/$attempt->id");

        $this->assertSame(array_values(array_diff($this->policyKeys(), ['seb_keys', 'seb_certificate'])), array_keys($paper['integrity']), 'The candidate reads every switch the hall runs, and never the browser keys behind one of them.');
        $this->assertSame(3, $paper['integrity']['max_violations']);
        foreach (['violation_count', 'flagged_at', 'acknowledged_at', 'visibility_receipts', 'candidates', 'signals', 'seb_keys', 'seb_certificate', 'BEGIN CERTIFICATE'] as $private) {
            $this->assertStringNotContainsString($private, (string) json_encode($paper, JSON_THROW_ON_ERROR));
        }

        $desk = $this->page($this->marker, "/examinations/$attempt->exam_id/integrity");
        $this->assertFalse($desk['flagged']);
        $this->assertSame(2, $desk['candidates'][0]['violations']);
        $this->assertFalse($desk['candidates'][0]['flagged']);
        $this->assertTrue($desk['candidates'][0]['accepted']);
        $this->assertNull($desk['candidates'][0]['ended']);
        $this->assertSame(
            ['Copy or right-click attempted', 'Developer tools opened'],
            array_column($desk['signals']['data'], 'event'),
        );
        $this->assertSame([true, true], array_column($desk['signals']['data'], 'charge'));
        $this->assertSame(2, $attempt->refresh()->violation_count);
    }

    public function test_a_flagged_paper_is_the_one_the_filter_leaves_behind(): void
    {
        $attempt = $this->breached();
        $attempt->forceFill(['flagged_at' => now(), 'submitted_at' => now()])->save();
        $desk = $this->page($this->marker, "/examinations/$attempt->exam_id/integrity?flagged=1");

        $this->assertTrue($desk['flagged']);
        $this->assertSame([$attempt->id], array_column($desk['candidates'], 'attempt'));
        $this->assertCount(2, $desk['signals']['data'], 'The ledger the filter leaves is the flagged paper itself.');
    }

    /** A strict paper the candidate has already breached twice, the tally left where the hall put it. */
    private function breached(): ExaminationAttempt
    {
        $exam = $this->strictSitting(['auto_submit_on_breach' => 0]);
        $this->accept($exam);
        $attempt = $this->open($exam);
        $this->breach($attempt, IntegrityEvent::DevToolsOpen)->assertNoContent();
        $this->breach($attempt, IntegrityEvent::CopyAttempt)->assertNoContent();

        return $attempt;
    }
}
