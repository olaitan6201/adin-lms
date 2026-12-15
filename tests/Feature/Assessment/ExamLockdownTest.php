<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\IntegrityEvent;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use Illuminate\Support\Str;
use Tests\Support\BuildsStrictHall;

/**
 * The examination hall's door: no clock runs until the candidate has accepted the conditions they are judged
 * by, and those conditions cannot shift underneath them once they have started.
 */
class ExamLockdownTest extends AssessmentCase
{
    use BuildsStrictHall;

    public function test_a_candidate_cannot_open_a_strict_paper_before_accepting_its_rules(): void
    {
        $exam = $this->strictSitting();
        $this->start($exam)->assertSessionHasErrors(['form' => self::HALL_REFUSAL]);
        $this->assertSame(0, ExaminationAttempt::count());
        $this->as($this->candidate())->postJson("/examinations/$exam->id/start")->assertJsonValidationErrors('form');
        $this->assertFalse(AuditLog::where('action', IntegrityEvent::Acknowledged->value)->exists());
        $this->as($this->candidate())->postJson('/attempts/'.Str::uuid().'/visibility-signal')->assertNotFound();

        $peer = $this->outsideTheDesk();
        $this->as($this->candidate())->postJson("/examinations/{$peer->exam->id}/acknowledge")->assertNotFound();
        // The lecturer who set the rules cannot accept them on a candidate's behalf: the door is enrolment.
        $this->as($this->marker)->postJson("/examinations/$exam->id/acknowledge")->assertNotFound();

        $this->accept($exam);
        $this->accept($exam);
        $this->assertSame(1, AuditLog::where('action', IntegrityEvent::Acknowledged->value)->count());
        $attempt = $this->open($exam);
        $this->assertNotNull($attempt->acknowledged_at);
        $this->assertSame(0, $attempt->violation_count);
        $this->assertNull($attempt->flagged_at);
        // A paper already open is resumed, not refused for a second acceptance.
        $this->start($exam)->assertRedirect();
        $this->assertSame(1, ExaminationAttempt::count());
    }

    public function test_conditions_that_changed_have_to_be_accepted_again(): void
    {
        $exam = $this->strictSitting();
        $this->accept($exam);
        $this->conditions($exam, ['block_devtools' => 0]);
        $this->start($exam)->assertSessionHasErrors(['form' => self::HALL_REFUSAL]);
        $this->assertSame(0, ExaminationAttempt::count(), 'An acceptance of other rules opens nothing.');

        $this->accept($exam);
        $this->assertSame(2, AuditLog::where('action', IntegrityEvent::Acknowledged->value)->count());
        $this->assertNotNull($this->open($exam)->acknowledged_at);
    }

    /**
     * The full-screen condition is a door, not a caption: the server refuses a start whose press did not claim
     * the browser is full screen. The claim is the candidate's answer to the rule they accepted, not proof —
     * a page cannot show a server its own window — so the refusal is the honest maximum a hall can enforce.
     */
    public function test_a_paper_that_must_be_sat_full_screen_is_not_opened_from_a_window(): void
    {
        $exam = $this->strictSitting();

        // Rules first: a candidate who has not read them has a step to take before the window is discussed.
        $this->bareStart($exam)->assertSessionHasErrors(['form' => self::HALL_REFUSAL]);

        $this->accept($exam);
        $this->bareStart($exam)->assertSessionHasErrors(['form' => self::FULLSCREEN_REFUSAL]);
        $this->assertSame(0, ExaminationAttempt::count(), 'A press that never claimed full screen opens nothing on a sitting that asks for it.');

        $this->open($exam);
        $this->assertSame(1, ExaminationAttempt::count(), 'The same door opens for a press that carries the claim.');
    }

    public function test_the_conditions_are_frozen_once_a_candidate_has_started(): void
    {
        $exam = $this->strictSitting();
        $this->accept($exam);
        $this->open($exam);
        $this->as($this->marker)->post("/examinations/$exam->id/integrity", ['require_fullscreen' => 0])
            ->assertConflict();
        $this->assertTrue($exam->fresh()->lockdown()['require_fullscreen']);
        $this->assertSame(3, $exam->fresh()->lockdown()['max_violations']);
    }

    public function test_an_older_two_switch_row_still_reads_as_a_complete_policy(): void
    {
        $exam = $this->strictSitting();
        $exam->forceFill(['security_policy' => ['observe_visibility' => true]])->save();
        $this->conditions($exam, ['max_violations' => 4]);

        $this->assertSame($this->policyKeys(), array_keys($this->page($this->marker, "/examinations/$exam->id/integrity")['policy']));
        $this->assertSame(
            ['max_violations' => 4, 'observe_visibility' => true, 'prevent_print' => false, 'require_fullscreen' => false],
            array_intersect_key(
                $exam->fresh()->lockdown(),
                array_flip(['observe_visibility', 'max_violations', 'require_fullscreen', 'prevent_print']),
            ),
            'A partial post keeps the switch the row already held and leaves the rest closed.',
        );
        $this->assertSame(2, AuditLog::where('action', IntegrityEvent::PolicySet->value)->count(), 'Every shift through the door left its own note.');
        $this->assertSame($exam->fresh()->lockdown(), $this->page($this->marker, "/examinations/$exam->id/integrity")['policy']);
    }

    public function test_a_paper_that_only_keeps_a_note_still_asks_for_nothing(): void
    {
        $exam = $this->passiveSitting();
        $attempt = $this->open($exam);
        $this->assertNull($attempt->acknowledged_at);
        $this->breach($attempt, IntegrityEvent::PageHidden)->assertNoContent();
        $this->assertSame(0, $attempt->refresh()->violation_count);
        $this->assertSame(1, AuditLog::where('action', IntegrityEvent::PageHidden->value)->count());
    }
}
