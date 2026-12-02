<?php

namespace Tests\Feature\Admin;

use App\Enums\OfferingAuditAction;
use App\Models\AuditLog;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\User;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * The instructor allocation the delivery drawer writes: the team rows, the offering-scoped lecturer
 * grant that follows each person in and out, the audit of the change and the gates around the write.
 */
final class DeliveryAllocationTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    private Offering $offering;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
        $this->offering = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
    }

    public function test_saving_the_team_allocates_each_lecturer_and_opens_the_offering_to_them(): void
    {
        $this->academicUser();
        $lead = $this->lecturer('Lead Lecturer');
        $assistant = $this->lecturer('Assistant Lecturer');

        $this->post($this->url(), [
            'lead_lecturer_id' => $lead->id,
            'assistant_ids' => [$assistant->id],
        ])->assertRedirect('/admin/delivery')->assertSessionHas(
            'delivery_receipt',
            'DEMO-CSC101-2026-1 teaching team is saved: Lead Lecturer as lead, 1 teaching assistant.',
        );

        $this->assertSame($lead->id, $this->offering->fresh()->lead_lecturer_id);
        $this->assertEqualsCanonicalizing([$lead->id, $assistant->id], $this->allocated());
        $this->assertEqualsCanonicalizing(
            [$lead->user_id, $assistant->user_id],
            $this->grants(),
            'Each allocated lecturer holds the lecturer role for this offering only.',
        );
        $this->assertNotContains($this->seededLecturer()->id, $this->allocated());
        $this->assertSame(1, DB::table('access_scopes')->where('scope_key', "offering:{$this->offering->id}")->count());

        $audit = AuditLog::where('action', OfferingAuditAction::AllocationUpdated->value)->sole();
        $this->assertSame('offerings:'.$this->offering->id, $audit->subject_key);
        $this->assertSame($lead->id, $audit->details['after']['lead']);
        $this->assertEqualsCanonicalizing([$lead->id, $assistant->id], $audit->details['after']['team']);
        $this->assertSame([$this->seededLecturer()->id], $audit->details['before']['team']);
    }

    public function test_dropping_a_name_withdraws_that_person_without_touching_the_others(): void
    {
        $this->academicUser();
        $lead = $this->lecturer('Lead Lecturer');
        $dropped = $this->lecturer('Leaving Lecturer');
        $this->post($this->url(), [
            'lead_lecturer_id' => $lead->id,
            'assistant_ids' => [$dropped->id],
        ])->assertRedirect();

        $this->post($this->url(), ['lead_lecturer_id' => $lead->id, 'assistant_ids' => []])
            ->assertSessionHas('delivery_receipt', 'DEMO-CSC101-2026-1 teaching team is saved: Lead Lecturer as lead, 0 teaching assistants.');

        $this->assertSame([$lead->id], $this->allocated());
        $this->assertSame([$lead->user_id], $this->grants());
        $this->assertSame(2, AuditLog::where('action', OfferingAuditAction::AllocationUpdated->value)->count());
    }

    public function test_a_repeated_save_writes_the_same_team_once_and_leads_to_no_new_audit(): void
    {
        $this->academicUser();
        $lead = $this->lecturer('Lead Lecturer');
        $payload = ['lead_lecturer_id' => $lead->id, 'assistant_ids' => []];

        $this->post($this->url(), $payload)->assertRedirect();
        $this->post($this->url(), $payload)->assertRedirect();

        $this->assertSame([$lead->id], $this->allocated());
        $this->assertSame(1, AuditLog::where('action', OfferingAuditAction::AllocationUpdated->value)->count());
    }

    public function test_the_team_is_rejected_before_it_is_written_when_a_choice_is_not_a_lecturer(): void
    {
        $this->academicUser();
        $lead = $this->lecturer('Lead Lecturer');

        $this->post($this->url(), [
            'lead_lecturer_id' => $lead->id,
            'assistant_ids' => [$lead->id],
        ])->assertSessionHasErrors([
            'assistant_ids' => 'The lead instructor already teaches this offering as the lead, not as an assistant.',
        ]);
        $this->post($this->url(), ['lead_lecturer_id' => User::factory()->create()->id])
            ->assertSessionHasErrors(['lead_lecturer_id' => 'That lecturer is not on the staff register.']);
        $this->post($this->url(), ['lead_lecturer_id' => 'not-a-uuid'])
            ->assertSessionHasErrors('lead_lecturer_id');

        $this->assertSame($this->seededLecturer()->id, $this->offering->fresh()->lead_lecturer_id);
        $this->assertSame([$this->seededLecturer()->id], $this->allocated());
        $this->assertSame(0, AuditLog::where('action', OfferingAuditAction::AllocationUpdated->value)->count());
    }

    public function test_an_officer_cannot_allocate_their_own_staff_record(): void
    {
        $actor = $this->academicUser();
        $profile = $this->lecturer('Officer Lecturer', $actor);

        $this->post($this->url(), ['lead_lecturer_id' => $profile->id])
            ->assertSessionHasErrors(['lead_lecturer_id' => 'You cannot allocate your own staff record to an offering.']);

        $this->assertNotSame($profile->id, $this->offering->fresh()->lead_lecturer_id);
        $this->assertNotContains($profile->id, $this->allocated());
    }

    public function test_the_picker_search_answers_a_real_query_and_nothing_for_a_single_letter(): void
    {
        $this->academicUser();
        $lead = $this->lecturer('Searchable Lecturer');

        $this->getJson('/admin/delivery/lecturers?q=sear')->assertOk()->assertJsonFragment([
            'value' => $lead->id,
            'label' => 'Searchable Lecturer',
        ]);
        $this->getJson('/admin/delivery/lecturers?q=s')->assertOk()->assertJson(['options' => []]);
        $this->getJson('/admin/delivery/lecturers?q=sear')->assertHeaderContains('Cache-Control', 'no-store');
    }

    public function test_the_write_and_the_lookup_stay_behind_the_desk_gate(): void
    {
        $this->academicUser('ict_admin');
        $lead = $this->lecturer('Lead Lecturer');

        $this->post($this->url(), ['lead_lecturer_id' => $lead->id])->assertForbidden();
        $this->getJson('/admin/delivery/lecturers?q=lead')->assertForbidden();
        $this->assertSame([$this->seededLecturer()->id], $this->allocated());
    }

    private function url(): string
    {
        return "/admin/delivery/{$this->offering->id}/allocations";
    }

    private function lecturer(string $name, ?User $user = null): Lecturer
    {
        return Lecturer::factory()->for($user ?? User::factory()->create(['full_name' => $name]))
            ->create(['department_id' => $this->seededLecturer()->department_id]);
    }

    private function seededLecturer(): Lecturer
    {
        return Lecturer::whereStaffNumber('DEMO-L1')->sole();
    }

    /** @return list<string> */
    private function allocated(): array
    {
        return DB::table('teaching_allocations')->where('offering_id', $this->offering->id)
            ->orderBy('lecturer_id')->pluck('lecturer_id')->all();
    }

    /** @return list<string> lecturer accounts holding the lecturer role for this offering */
    private function grants(): array
    {
        return DB::table('role_grants')
            ->join('roles', 'roles.id', '=', 'role_grants.role_id')
            ->join('access_scopes', 'access_scopes.id', '=', 'role_grants.scope_id')
            ->where('roles.code', 'lecturer')
            ->where('access_scopes.scope_key', "offering:{$this->offering->id}")
            ->orderBy('role_grants.user_id')
            ->pluck('role_grants.user_id')
            ->all();
    }
}
