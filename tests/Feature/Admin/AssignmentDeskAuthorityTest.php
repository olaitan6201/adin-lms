<?php

namespace Tests\Feature\Admin;

use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\SubmissionVersion;
use App\Policies\AssessmentItemPolicy;
use App\Services\Integrity\OriginalityCheck;
use Inertia\Testing\AssertableInertia as Assert;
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

    public function test_a_saved_mark_is_final_not_even_an_officer_may_revise_it(): void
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
        ])->assertConflict();

        $recorded = AuditLog::where('action', 'score.recorded')->sole();
        $this->assertSame($this->marker->id, $recorded->actor_id);
        $this->assertSame(6.0, (float) AssessmentScore::sole()->points);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'score.moderated']);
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
            'late_penalty' => 10,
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

    /**
     * The desk shows an officer the similarity standing of a hand-in they may mark, and withholds the door
     * to the report itself, which is drawn from the rest of the cohort and belongs to the course's teacher.
     */
    public function test_the_admin_desk_offers_no_report_door_to_a_reader_without_the_marking_right(): void
    {
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);
        app(OriginalityCheck::class)->run($version);

        $this->as($this->officer)->get('/admin/assignments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('queue.0.originality')
                ->where('queue.0.originalityUrl', null));
    }

    public function test_the_course_desk_offers_the_report_door_to_the_teacher_it_belongs_to(): void
    {
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);
        app(OriginalityCheck::class)->run($version);

        $this->as($this->marker)->get("/lecturer/courses/{$this->offering->id}/assignments")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('queue.0.originality')
                ->where('queue.0.originalityUrl', "/submission-versions/$version->id/originality"));
    }
}
