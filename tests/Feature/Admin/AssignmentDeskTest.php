<?php

namespace Tests\Feature\Admin;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Gradebook;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsAssignmentDesk;

class AssignmentDeskTest extends AssessmentCase
{
    use BuildsAssignmentDesk;

    public function test_officer_sees_assignments_and_the_awaiting_queue(): void
    {
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);

        $this->as($this->officer)->get('/admin/assignments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Assignments')
                ->has('assignments', 1)
                ->where('assignments.0.title', 'Essay')
                ->where('assignments.0.submissions', 1)
                ->where('assignments.0.total', 1)
                ->where('assignments.0.state', 'open')
                ->has('queue', 1)
                ->where('queue.0.id', $version->id)
                ->where('queue.0.status', 'awaiting marking')
                ->where('queue.0.score', null)
                ->where('queue.0.attempt', 1)
                ->where('queue.0.attempts', 1)
                ->where('queue.0.receipt', true)
                ->where('queue.0.body', 'My answer.')
                ->where('queue.0.fileId', null)
                ->where('queue.0.download', null)
                ->where('queue.0.maximum', 10)
                ->where('awaiting', 1)
                ->where('filterLookup', '/admin/assignments/options')
                ->where('defaults.formats', ['txt']));
    }

    public function test_the_officer_queue_filter_lookup_searches_every_assignment(): void
    {
        $assignment = $this->configuredAssignment();

        $this->as($this->officer)->getJson('/admin/assignments/options?q=Ess')
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $assignment->id)
            ->assertJsonPath('options.0.label', 'Essay');
    }

    public function test_officer_marks_a_submission_and_it_stays_in_the_queue_as_marked(): void
    {
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);

        $this->as($this->marker)->get('/admin/assignments')->assertForbidden();

        $this->as($this->officer)->post("/admin/assignments/versions/{$version->id}/mark", [
            'points' => '8.5',
            'reason' => 'Marked against the guide',
            'feedback' => 'Good structure',
            'release' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/assignments');

        $this->assertDatabaseHas('assessment_scores', [
            'item_id' => $assignment->item_id,
            'enrolment_id' => $this->member->id,
            'points' => '8.5',
            'submission_version_id' => $version->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'score.moderated',
            'actor_id' => $this->officer->id,
        ]);
        $this->assertNotNull(AssessmentScore::firstOrFail()->released_at);
        $this->as($this->officer)->get('/admin/assignments')
            ->assertInertia(fn (Assert $page) => $page
                ->where('assignments.0.marked', 1)
                ->where('assignments.0.submissions', 1)
                ->where('awaiting', 0)
                ->has('queue', 1)
                ->where('queue.0.status', 'marked')
                ->where('queue.0.score', 8.5)
                ->where('queue.0.feedback', 'Good structure'));
    }

    public function test_a_late_version_is_marked_with_the_configured_penalty(): void
    {
        $this->as($this->officer)->post($this->desk, [
            'rounding' => 'half_up',
            'boundaries' => [['minimum' => '0', 'grade' => 'F'], ['minimum' => '70', 'grade' => 'A']],
            'items' => [['title' => 'Essay', 'kind' => 'assignment', 'weight' => '100', 'maximum' => '10']],
        ])->assertSessionHasNoErrors();
        $item = AssessmentItem::firstOrFail();
        $this->as($this->marker)->post("/assessment-items/{$item->id}/assignment", [
            'instructions' => 'Answer the question.',
            'opens_at' => now()->subDays(2),
            'due_at' => now()->subDay(),
            'closes_at' => now()->addDay(),
            'formats' => ['txt'],
            'max_bytes' => 1000,
            'allow_late' => 1,
            'late_penalty' => 10,
        ])->assertSessionHasNoErrors();
        $assignment = Assignment::firstOrFail();
        $version = $this->submit($assignment);

        $this->as($this->marker)->post("/submission-versions/{$version->id}/marks", [
            'points' => '10',
            'reason' => 'Marked against the guide',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('assessment_scores', [
            'item_id' => $assignment->item_id,
            'enrolment_id' => $this->member->id,
            'points' => '9.00',
        ]);
        $audit = AuditLog::where('action', 'score.recorded')->firstOrFail();
        $this->assertSame(10, $audit->details['late_penalty_percent']);
        $this->assertSame('10', $audit->details['points_before_penalty']);
        $this->as($this->officer)->get('/admin/assignments')
            ->assertInertia(fn (Assert $page) => $page
                ->where('assignments.0.latePenalty', 10)
                ->where('queue.0.late', true)
                ->where('queue.0.latePenalty', 10));
    }

    public function test_feedback_and_return_settings_are_stored_and_read_back(): void
    {
        $this->as($this->officer)->post($this->desk, [
            'rounding' => 'half_up',
            'boundaries' => [['minimum' => '0', 'grade' => 'F'], ['minimum' => '70', 'grade' => 'A']],
            'items' => [['title' => 'Essay', 'kind' => 'assignment', 'weight' => '100', 'maximum' => '10']],
        ])->assertSessionHasNoErrors();
        $item = AssessmentItem::firstOrFail();
        $this->as($this->marker)->post("/assessment-items/{$item->id}/assignment", [
            'instructions' => 'Answer the question.',
            'opens_at' => now()->subHour(),
            'due_at' => now()->addHour(),
            'closes_at' => now()->addDay(),
            'formats' => ['txt'],
            'max_bytes' => 1000,
            'issue_receipt' => 0,
            'return_marked_script' => 0,
            'allow_comment_thread' => 1,
            'show_rubric_before_submission' => 1,
        ])->assertSessionHasNoErrors();
        $assignment = Assignment::firstOrFail();

        $this->assertFalse($assignment->issue_receipt);
        $this->assertFalse($assignment->return_marked_script);
        $this->assertTrue($assignment->allow_comment_thread);
        $this->assertTrue($assignment->show_rubric_before_submission);
        $this->as($this->officer)->get('/admin/assignments')
            ->assertInertia(fn (Assert $page) => $page
                ->where('assignments.0.issueReceipt', false)
                ->where('assignments.0.returnMarkedScript', false)
                ->where('assignments.0.allowCommentThread', true)
                ->where('assignments.0.showRubricBeforeSubmission', true)
                ->where('defaults.issueReceipt', false)
                ->where('defaults.returnMarkedScript', false)
                ->where('defaults.allowCommentThread', true)
                ->where('defaults.showRubricBeforeSubmission', true));
    }

    public function test_officer_configures_an_unassigned_item_once(): void
    {
        $this->configuredAssignment();
        $book = Gradebook::firstOrFail();
        $item = AssessmentItem::forceCreate([
            'gradebook_id' => $book->id,
            'title' => 'Lab report',
            'kind' => ItemKind::Assignment,
            'weight_percent' => '0',
            'maximum_score' => '20',
            'rubric' => null,
        ]);
        $payload = [
            'item' => $item->id,
            'title' => 'Lab report: titration',
            'instructions' => 'Record every reading and show your calculation.',
            'opens_at' => now()->subHour(),
            'due_at' => now()->addDay(),
            'closes_at' => now()->addDays(2),
            'formats' => ['pdf'],
            'max_bytes' => 2048,
            'allow_late' => 1,
            'late_penalty' => 10,
        ];

        $this->as($this->officer)->post('/admin/assignments', $payload)
            ->assertSessionHasNoErrors()->assertRedirect('/admin/assignments');
        $this->assertDatabaseHas('assignments', ['item_id' => $item->id]);
        $this->assertSame(
            ['allow' => true, 'penalty_percent' => 10],
            Assignment::where('item_id', $item->id)->firstOrFail()->late_policy,
        );
        $this->assertSame('Lab report: titration', $item->fresh()->title);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'assignment.configured',
            'actor_id' => $this->officer->id,
        ]);

        $this->as($this->officer)->post('/admin/assignments', $payload)->assertSessionHasErrors('item');
        $this->assertSame(2, Assignment::count());
    }

    public function test_officer_revises_an_assignment_with_an_audit_record(): void
    {
        $assignment = $this->configuredAssignment();

        $this->as($this->officer)->put("/admin/assignments/{$assignment->id}", [
            'title' => 'Essay: revised',
            'instructions' => 'Use two sources.',
            'opens_at' => now()->subHours(2),
            'due_at' => now()->addHours(2),
            'closes_at' => now()->addDays(3),
            'formats' => ['pdf', 'docx'],
            'max_bytes' => 4096,
            'editable' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/assignments');

        $fresh = $assignment->fresh();
        $this->assertSame('Use two sources.', $fresh->instructions);
        $this->assertSame(['pdf', 'docx'], $fresh->accepted_formats);
        $this->assertSame('Essay: revised', $fresh->item->title);
        $audit = AuditLog::where('action', 'assignment.revised')->firstOrFail();
        $this->assertSame('assignments:'.$assignment->id, $audit->subject_key);
        $this->assertSame($this->officer->id, $audit->actor_id);
        $this->assertArrayHasKey('before', $audit->details);
    }

    public function test_item_lookup_lists_only_unconfigured_assignment_items(): void
    {
        $this->configuredAssignment();
        AssessmentItem::forceCreate([
            'gradebook_id' => Gradebook::firstOrFail()->id,
            'title' => 'Lab report',
            'kind' => ItemKind::Assignment,
            'weight_percent' => '0',
            'maximum_score' => '20',
            'rubric' => null,
        ]);

        $this->as($this->officer)->getJson('/admin/assignments/items?q=Lab')
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.label', 'Lab report');
        $this->as($this->officer)->getJson('/admin/assignments/items?q=Essay')
            ->assertOk()->assertJsonCount(0, 'options');
        $this->as($this->officer)->getJson('/admin/assignments/items?q=L')->assertOk()->assertJsonCount(0, 'options');
    }
}
