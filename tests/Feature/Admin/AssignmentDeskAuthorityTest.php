<?php

namespace Tests\Feature\Admin;

use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\SubmissionVersion;
use App\Policies\AssessmentItemPolicy;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsAssignmentDesk;

/**
 * Who may write from the admin assignment desk, and what each write leaves behind.
 */
class AssignmentDeskAuthorityTest extends AssessmentCase
{
    use BuildsAssignmentDesk;

    public function test_desk_writes_are_authorized_by_the_assessment_policy(): void
    {
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);
        $policy = app(AssessmentItemPolicy::class);
        $learner = $this->member->student->user;

        $this->assertTrue($policy->administers($this->officer, $assignment->item));
        $this->assertTrue($policy->administers($this->marker, $assignment->item));
        $this->assertFalse($policy->administers($learner, $assignment->item));

        $this->as($learner)->post("/admin/assignments/versions/{$version->id}/mark", [
            'points' => '10',
            'reason' => 'Not the marker',
        ])->assertForbidden();
        $this->as($this->marker)->post("/admin/assignments/versions/{$version->id}/mark", [
            'points' => '10',
            'reason' => 'Not an admin desk actor',
        ])->assertForbidden();
        $this->assertDatabaseMissing('assessment_scores', ['submission_version_id' => $version->id]);
    }

    public function test_an_officer_remark_keeps_the_lecturer_revision_and_audits_it_as_moderation(): void
    {
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);
        $policy = app(AssessmentItemPolicy::class);

        $this->assertFalse($policy->mark($this->officer, $assignment->item));
        $this->assertTrue($policy->administers($this->officer, $assignment->item));

        $this->as($this->marker)->post("/submission-versions/{$version->id}/marks", [
            'points' => '6',
            'reason' => 'Marked against the guide',
        ])->assertRedirect();

        $this->as($this->officer)->post("/admin/assignments/versions/{$version->id}/mark", [
            'points' => '8.5',
            'reason' => 'Revised after the learner correction request',
            'release' => 1,
        ])->assertRedirect('/admin/assignments');

        $revisions = AssessmentScore::orderBy('revision')->get();
        $this->assertSame([1, 2], $revisions->pluck('revision')->all());
        $this->assertSame([6.0, 8.5], $revisions->map(fn (AssessmentScore $score): float => (float) $score->points)->all());
        $this->assertSame(
            [$this->marker->id, $this->officer->id],
            $revisions->pluck('changed_by')->all(),
            'An officer re-mark must add a revision, not overwrite the marker.',
        );

        $recorded = AuditLog::where('action', 'score.recorded')->sole();
        $moderated = AuditLog::where('action', 'score.moderated')->sole();
        $this->assertSame('assessment_scores:'.$revisions[0]->id, $recorded->subject_key);
        $this->assertSame($this->marker->id, $recorded->actor_id);
        $this->assertSame('assessment_scores:'.$revisions[1]->id, $moderated->subject_key);
        $this->assertSame($this->officer->id, $moderated->actor_id);
        $this->assertSame('Revised after the learner correction request', $moderated->details['reason']);
        $this->assertSame(6.0, (float) $moderated->details['previous_points']);
        $this->assertSame(1, $moderated->details['supersedes']);
        $this->assertSame($this->member->id, $moderated->details['learner_id']);
        $this->assertArrayNotHasKey('previous_points', $recorded->details);
    }

    public function test_a_teaching_marker_is_audited_as_recording_rather_than_moderating(): void
    {
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);

        $this->as($this->marker)->post("/submission-versions/{$version->id}/marks", [
            'points' => '6',
            'reason' => 'Marked against the guide',
        ])->assertRedirect();

        $this->assertDatabaseHas('audit_logs', ['action' => 'score.recorded']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'score.moderated']);
        $recorded = AuditLog::where('action', 'score.recorded')->sole();
        $this->assertArrayNotHasKey('supersedes', $recorded->details);
        $this->assertArrayNotHasKey('previous_points', $recorded->details);
    }

    public function test_an_officer_administers_an_offering_they_do_not_teach_and_each_write_names_them(): void
    {
        $foreign = $this->foreignOffering();
        $item = $foreign->item;
        $learner = $foreign->learner;

        $this->as($this->officer)->post('/admin/assignments', [
            'item' => $item->id,
            'title' => 'Field report',
            'instructions' => 'Record the readings and the calculation behind each one.',
            'opens_at' => now()->subHour(),
            'due_at' => now()->addDay(),
            'closes_at' => now()->addDays(2),
            'formats' => ['txt'],
            'max_bytes' => 2048,
            'allow_late' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/assignments');
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment.configured', 'actor_id' => $this->officer->id]);

        $assignment = Assignment::where('item_id', $item->id)->sole();
        $this->as($this->officer)->put("/admin/assignments/{$assignment->id}", [
            'title' => 'Field report: with risk notes',
            'instructions' => 'Add the risk you managed at each station.',
            'opens_at' => now()->subHours(2),
            'due_at' => now()->addDay(),
            'closes_at' => now()->addDays(2),
            'formats' => ['txt', 'pdf'],
            'max_bytes' => 4096,
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/assignments');
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment.revised', 'actor_id' => $this->officer->id]);

        $this->as($learner->student->user)->post("/assignments/{$assignment->id}", ['body' => 'Six stations, six readings.'])
            ->assertSessionHasNoErrors();
        $version = SubmissionVersion::sole();

        $this->as($this->marker)->post("/admin/assignments/versions/{$version->id}/mark", [
            'points' => '3',
            'reason' => 'Teaches a different offering',
        ])->assertForbidden();
        $this->as($this->officer)->post("/admin/assignments/versions/{$version->id}/mark", [
            'points' => '12',
            'reason' => 'Marked during the visit',
            'release' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/assignments');

        $this->assertDatabaseHas('assessment_scores', [
            'item_id' => $item->id,
            'enrolment_id' => $learner->id,
            'changed_by' => $this->officer->id,
            'reason' => 'Marked during the visit',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'score.moderated', 'actor_id' => $this->officer->id]);
    }
}
