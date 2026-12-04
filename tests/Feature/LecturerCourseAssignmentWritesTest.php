<?php

namespace Tests\Feature;

use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\Lecturer;
use App\Models\SubmissionVersion;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsAssignmentDesk;

class LecturerCourseAssignmentWritesTest extends AssessmentCase
{
    use BuildsAssignmentDesk;

    public function test_teaching_staff_configure_revise_and_mark_from_the_scoped_desk(): void
    {
        $this->setupItems(['assignment']);
        $item = AssessmentItem::firstOrFail();

        $this->as($this->marker)->post($this->scopedDesk(), $this->payload($item))
            ->assertSessionHasNoErrors()
            ->assertRedirect($this->scopedDesk());
        $assignment = Assignment::sole();
        $this->assertSame('Field report', $assignment->item->title);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'assignment.configured',
            'actor_id' => $this->marker->id,
        ]);

        $this->as($this->marker)
            ->put($this->scopedDesk().'/'.$assignment->id, $this->payload($item, [
                'title' => 'Field report: revised',
                'formats' => ['txt', 'pdf'],
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect($this->scopedDesk());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'assignment.revised',
            'actor_id' => $this->marker->id,
        ]);

        $version = $this->submit($assignment);
        $this->as($this->marker)->post($this->scopedDesk().'/marks/'.$version->id, [
            'points' => '7',
            'reason' => 'Marked from the course desk',
            'release' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect($this->scopedDesk());

        $this->assertDatabaseHas('assessment_scores', [
            'item_id' => $item->id,
            'enrolment_id' => $this->member->id,
            'points' => '7',
            'changed_by' => $this->marker->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'score.recorded',
            'actor_id' => $this->marker->id,
        ]);
    }

    public function test_an_examination_officer_can_write_through_the_scoped_desk(): void
    {
        Lecturer::factory()->create(['user_id' => $this->officer->id]);
        $this->setupItems(['assignment']);
        $item = AssessmentItem::firstOrFail();

        $this->as($this->officer)->post($this->scopedDesk(), $this->payload($item, [
            'title' => 'Institutional field report',
        ]))->assertSessionHasNoErrors()->assertRedirect($this->scopedDesk());
        $assignment = Assignment::sole();

        $this->as($this->officer)->put($this->scopedDesk().'/'.$assignment->id, $this->payload($item, [
            'title' => 'Institutional field report: revised',
        ]))->assertSessionHasNoErrors()->assertRedirect($this->scopedDesk());

        $version = $this->submit($assignment);
        $this->as($this->officer)->post($this->scopedDesk().'/marks/'.$version->id, [
            'points' => '9',
            'reason' => 'Moderated from the course desk',
            'release' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect($this->scopedDesk());

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'score.moderated',
            'actor_id' => $this->officer->id,
        ]);
    }

    public function test_offering_assignment_and_version_mismatches_are_rejected(): void
    {
        $this->configuredAssignment();
        $other = $this->foreignOffering();
        $foreignUrl = '/lecturer/courses/'.$other->item->gradebook->offering_id.'/assignments';

        $this->as($this->marker)->post($foreignUrl, $this->payload($other->item))->assertForbidden();
        $this->as($this->marker)->post($this->scopedDesk(), $this->payload($other->item))->assertNotFound();

        $this->as($this->officer)->post('/admin/assignments', $this->payload($other->item))
            ->assertSessionHasNoErrors();
        $foreign = Assignment::where('item_id', $other->item->id)->sole();

        $this->as($this->marker)->put($this->scopedDesk().'/'.$foreign->id, $this->payload($other->item))
            ->assertNotFound();

        $this->as($other->learner->student->user)
            ->post('/assignments/'.$foreign->id, ['body' => 'Recorded readings.'])
            ->assertSessionHasNoErrors();
        $version = SubmissionVersion::sole();

        $this->as($this->marker)->post($this->scopedDesk().'/marks/'.$version->id, [
            'points' => '5',
            'reason' => 'Wrong course',
        ])->assertNotFound();
    }

    private function scopedDesk(): string
    {
        return '/lecturer/courses/'.$this->offering->id.'/assignments';
    }

    /** @param  array<string, mixed>  $overrides @return array<string, mixed> */
    private function payload(AssessmentItem $item, array $overrides = []): array
    {
        return array_merge([
            'item' => $item->id,
            'title' => 'Field report',
            'instructions' => 'Answer the question.',
            'opens_at' => now()->subHour()->toDateTimeString(),
            'due_at' => now()->addHour()->toDateTimeString(),
            'closes_at' => now()->addDay()->toDateTimeString(),
            'formats' => ['txt'],
            'max_bytes' => 2048,
        ], $overrides);
    }
}
