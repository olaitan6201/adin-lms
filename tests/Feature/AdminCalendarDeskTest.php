<?php

namespace Tests\Feature;

use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\ClassSession;
use App\Models\Gradebook;
use App\Models\GradingPolicy;
use App\Models\Offering;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class AdminCalendarDeskTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    private Offering $offering;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
        $this->offering = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
    }

    public function test_the_desk_derives_events_from_sessions_and_deadlines(): void
    {
        $this->academicUser();
        $starts = now()->addDays(3)->setTime(9, 0);
        ClassSession::forceCreate([
            'offering_id' => $this->offering->id,
            'title' => 'Week 4 seminar',
            'status' => 'scheduled',
            'starts_at' => $starts,
            'ends_at' => $starts->copy()->addHour(),
        ]);
        $due = now()->addDays(5)->setTime(23, 59);

        $policy = GradingPolicy::forceCreate([
            'offering_id' => $this->offering->id,
            'name' => 'CSC101 policy',
            'version' => 1,
            'rounding_rule' => 'half_up',
        ]);
        $gradebook = Gradebook::forceCreate([
            'offering_id' => $this->offering->id,
            'policy_id' => $policy->id,
        ]);
        $item = AssessmentItem::forceCreate([
            'gradebook_id' => $gradebook->id,
            'title' => 'Journal entry set',
            'kind' => 'assignment',
            'weight_percent' => 10,
            'maximum_score' => 20,
        ]);
        Assignment::forceCreate([
            'item_id' => $item->id,
            'instructions' => 'Submit the ledger exercise.',
            'opens_at' => now()->subDay(),
            'due_at' => $due,
            'closes_at' => $due,
            'accepted_formats' => ['pdf'],
            'max_bytes' => 10485760,
            'late_policy' => [],
            'editable' => true,
            'group_work' => false,
        ]);

        $this->get('/admin/calendar')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Calendar')
            ->where('today', now()->format('Y-m-d'))
            ->where('events.0.title', 'Week 4 seminar')
            ->where('events.0.kind', 'Teaching')
            ->where('events.0.time', '09:00')
            ->where('events.1.title', 'Journal entry set')
            ->where('events.1.kind', 'Deadline')
            ->has('kinds', 3)
            ->has('milestones', 0));
    }

    public function test_people_without_calendar_authority_cannot_read_the_desk(): void
    {
        $this->academicUser('examination_officer');

        $this->get('/admin/calendar')->assertForbidden();
    }
}
