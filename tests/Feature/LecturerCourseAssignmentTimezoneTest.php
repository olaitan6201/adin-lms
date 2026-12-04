<?php

namespace Tests\Feature;

use App\Models\AssessmentItem;
use App\Models\Assignment;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsAssignmentDesk;

class LecturerCourseAssignmentTimezoneTest extends AssessmentCase
{
    use BuildsAssignmentDesk;

    public function test_offset_instants_are_persisted_in_the_application_timezone(): void
    {
        $this->setupItems(['assignment']);
        $item = AssessmentItem::firstOrFail();

        $this->as($this->marker)->post($this->scopedDesk(), $this->payload($item))
            ->assertSessionHasNoErrors()
            ->assertRedirect($this->scopedDesk());

        $assignment = Assignment::sole();
        $this->assertSame('2027-03-04 08:30:00', $assignment->opens_at->toDateTimeString());
        $this->assertSame('2027-03-05 08:30:00', $assignment->due_at->toDateTimeString());
        $this->assertSame('2027-03-06 08:30:00', $assignment->closes_at->toDateTimeString());
    }

    public function test_unparseable_wall_times_still_fail_validation(): void
    {
        $this->setupItems(['assignment']);
        $item = AssessmentItem::firstOrFail();

        $this->as($this->marker)
            ->post($this->scopedDesk(), $this->payload($item, ['opens_at' => 'not a date']))
            ->assertSessionHasErrors('opens_at');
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
            'opens_at' => '2027-03-04T09:30:00+01:00',
            'due_at' => '2027-03-05T09:30:00+01:00',
            'closes_at' => '2027-03-06T09:30:00+01:00',
            'formats' => ['txt'],
            'max_bytes' => 2048,
        ], $overrides);
    }
}
