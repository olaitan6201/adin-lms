<?php

namespace Tests\Feature\Admin;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Gradebook;
use App\Models\SubmissionVersion;
use App\Policies\AssessmentItemPolicy;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;

class AssignmentDeskTest extends AssessmentCase
{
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
                ->where('queue.0.maximum', 10)
                ->where('awaiting', 1)
                ->where('defaults.formats', ['txt']));
    }

    public function test_officer_marks_a_submission_and_it_leaves_the_queue(): void
    {
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);

        $this->as($this->marker)->get('/admin/assignments')->assertForbidden();

        $this->as($this->officer)->post("/admin/assignments/versions/{$version->id}/mark", [
            'points' => '8.5',
            'reason' => 'Marked against the guide',
            'release' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/assignments');

        $this->assertDatabaseHas('assessment_scores', [
            'item_id' => $assignment->item_id,
            'enrolment_id' => $this->member->id,
            'points' => '8.5',
            'submission_version_id' => $version->id,
        ]);
        $this->assertNotNull(AuditLog::where('action', 'score.recorded')->firstOrFail()->details);
        $this->assertNotNull(AssessmentScore::firstOrFail()->released_at);
        $this->as($this->officer)->get('/admin/assignments')
            ->assertInertia(fn (Assert $page) => $page->where('assignments.0.marked', 1)->has('queue', 0));
    }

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
        ];

        $this->as($this->officer)->post('/admin/assignments', $payload)
            ->assertSessionHasNoErrors()->assertRedirect('/admin/assignments');
        $this->assertDatabaseHas('assignments', ['item_id' => $item->id]);
        $this->assertSame('Lab report: titration', $item->fresh()->title);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment.configured']);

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
        $this->assertSame($assignment->id, $audit->subject_key);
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

    private function configuredAssignment(): Assignment
    {
        $this->as($this->marker)->post($this->desk, [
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
        ])->assertSessionHasNoErrors();

        return Assignment::firstOrFail();
    }

    private function submit(Assignment $assignment): SubmissionVersion
    {
        $this->as($this->member->student->user)
            ->post("/assignments/{$assignment->id}", ['body' => 'My answer.'])
            ->assertSessionHasNoErrors();

        return SubmissionVersion::firstOrFail();
    }
}
