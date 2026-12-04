<?php

namespace Tests\Feature;

use App\Models\AssessmentItem;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsAssignmentDesk;

class LecturerCourseAssignmentsTest extends AssessmentCase
{
    use BuildsAssignmentDesk;

    public function test_the_scoped_desk_reads_only_the_route_offering_with_lecturer_links(): void
    {
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);
        $foreign = $this->foreignOffering();
        $this->as($this->officer)->post('/admin/assignments', [
            'item' => $foreign->item->id,
            'title' => 'Field report',
            'instructions' => 'Record the readings.',
            'opens_at' => now()->subHour(),
            'due_at' => now()->addDay(),
            'closes_at' => now()->addDays(2),
            'formats' => ['txt'],
            'max_bytes' => 2048,
        ])->assertSessionHasNoErrors();

        $this->as($this->marker)->get($this->scopedDesk())
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('Lecturer/CourseAssignments')
                ->has('assignments', 1)
                ->where('assignments.0.id', $assignment->id)
                ->where('assignments.0.update', $this->updateUrl($assignment->id))
                ->has('queue', 1)
                ->where('queue.0.id', $version->id)
                ->where('queue.0.mark', $this->markUrl($version->id))
                ->where('queue.0.attempt', 1)
                ->where('queue.0.attempts', 1)
                ->where('queue.0.receipt', true)
                ->where('queue.0.download', null)
                ->where('itemLookup', $this->itemsUrl())
                ->where('store', $this->scopedDesk()));
    }

    public function test_an_unallocated_lecturer_cannot_read_or_write_the_scoped_desk(): void
    {
        $this->setupItems(['assignment']);
        $item = AssessmentItem::firstOrFail();
        $outsider = Lecturer::factory()->create()->user;

        $this->as($outsider)->get($this->scopedDesk())->assertForbidden();
        $this->as($outsider)->getJson($this->itemsUrl().'?q=assign')->assertForbidden();
        $this->as($outsider)->post($this->scopedDesk(), $this->payload($item))->assertForbidden();
        $this->actingAs(User::factory()->create())->get($this->scopedDesk())->assertForbidden();
    }

    public function test_the_item_lookup_is_scoped_to_the_route_offering(): void
    {
        $this->setupItems(['assignment']);
        $item = AssessmentItem::firstOrFail();
        $this->foreignOffering();

        $this->as($this->marker)->getJson($this->itemsUrl().'?q=assign')
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $item->id);

        $this->as($this->marker)->getJson($this->itemsUrl().'?q=Field')
            ->assertOk()
            ->assertJsonCount(0, 'options');
    }

    public function test_the_self_open_picker_links_the_scoped_desk(): void
    {
        $this->as($this->marker)->get('/lecturer/assignments')
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('Lecturer/CourseAssignmentsPicker')
                ->where('lookup', route('lecturer.classroom.offerings', [], false))
                ->where('template', '/lecturer/courses/OFFERING/assignments'));

        $this->actingAs(User::factory()->create())->get('/lecturer/assignments')->assertForbidden();
    }

    private function scopedDesk(): string
    {
        return $this->deskUrl($this->offering);
    }

    private function deskUrl(Offering $offering): string
    {
        return '/lecturer/courses/'.$offering->id.'/assignments';
    }

    private function itemsUrl(): string
    {
        return $this->scopedDesk().'/items';
    }

    private function updateUrl(string $assignment): string
    {
        return $this->scopedDesk().'/'.$assignment;
    }

    private function markUrl(string $version): string
    {
        return $this->scopedDesk().'/marks/'.$version;
    }

    /** @return array<string, mixed> */
    private function payload(AssessmentItem $item): array
    {
        return [
            'item' => $item->id,
            'title' => 'Field report',
            'instructions' => 'Answer the question.',
            'opens_at' => now()->subHour()->toDateTimeString(),
            'due_at' => now()->addHour()->toDateTimeString(),
            'closes_at' => now()->addDay()->toDateTimeString(),
            'formats' => ['txt'],
            'max_bytes' => 2048,
        ];
    }
}
