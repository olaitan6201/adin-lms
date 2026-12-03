<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\OfferingDeliveryMode;
use App\Models\AcademicSession;
use App\Models\AllocationRequest;
use App\Models\AuditLog;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\User;
use Database\Seeders\AuthoritySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsLecturerRecords;
use Tests\TestCase;

class LecturerAllocationRequestTest extends TestCase
{
    use BuildsLecturerRecords;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** @return array{user: User, taught: Offering, open: Offering} */
    private function fixture(): array
    {
        $this->seed(AuthoritySeeder::class);
        $term = Semester::factory()->create([
            'session_id' => AcademicSession::factory()->create()->id,
            'position' => 1,
            'starts_on' => now()->subMonth()->toDateString(),
            'ends_on' => now()->addMonths(2)->toDateString(),
        ]);
        $user = User::factory()->create(['full_name' => 'Amara Okeke', 'status' => AccountStatus::Active]);
        $lecturer = Lecturer::factory()->create(['user_id' => $user->id]);
        $taught = $this->offering($term, 'ALL101', 'Taught Course', OfferingDeliveryMode::Online);
        $open = $this->offering($term, 'ALL102', 'Unteached Course', OfferingDeliveryMode::Blended);
        $this->allocate($user, $lecturer, $taught);
        $this->withSession(['security.mfa_user' => $user->id]);

        return ['user' => $user, 'taught' => $taught, 'open' => $open];
    }

    public function test_guests_are_redirected_and_non_lecturers_are_forbidden(): void
    {
        $this->post('/lecturer/allocations/requests', ['offering_id' => (string) Str::uuid()])
            ->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->post('/lecturer/allocations/requests', ['offering_id' => (string) Str::uuid()])
            ->assertForbidden();
    }

    public function test_a_lecturer_files_a_request_that_is_recorded_and_audited(): void
    {
        $fixture = $this->fixture();

        $this->actingAs($fixture['user'])
            ->post('/lecturer/allocations/requests', [
                'offering_id' => $fixture['open']->id,
                'note' => '  I have capacity this term.  ',
            ])
            ->assertRedirect('/lecturer/courses')
            ->assertSessionHas('status', 'Your allocation request was sent to the academic office.');

        $request = AllocationRequest::sole();
        $this->assertSame($fixture['user']->lecturer->id, $request->lecturer_id);
        $this->assertSame($fixture['open']->id, $request->offering_id);
        $this->assertSame('I have capacity this term.', $request->note);

        $audit = AuditLog::where('action', 'allocation.requested')->sole();
        $this->assertSame($fixture['user']->id, $audit->actor_id);
        $this->assertSame(AuditLog::subject($request), $audit->subject_key);

        $this->get('/lecturer/courses')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('flash', 'Your allocation request was sent to the academic office.'));
    }

    public function test_a_request_for_an_offering_the_lecturer_already_teaches_is_refused(): void
    {
        $fixture = $this->fixture();

        $this->actingAs($fixture['user'])
            ->post('/lecturer/allocations/requests', ['offering_id' => $fixture['taught']->id])
            ->assertSessionHasErrors('offering_id');

        $this->assertDatabaseCount('allocation_requests', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'allocation.requested']);
    }

    public function test_the_lookup_offers_only_offerings_the_lecturer_does_not_teach(): void
    {
        $fixture = $this->fixture();

        $response = $this->actingAs($fixture['user'])->getJson('/lecturer/allocations/offerings?q=ALL1');
        $response->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $fixture['open']->id)
            ->assertJsonPath('options.0.label', 'ALL102 · Unteached Course');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));

        $this->actingAs($fixture['user'])
            ->getJson('/lecturer/allocations/offerings?q=A')
            ->assertOk()
            ->assertJsonCount(0, 'options');
    }

    public function test_a_non_lecturer_cannot_use_the_lookup(): void
    {
        $this->fixture();

        $this->actingAs(User::factory()->create())
            ->getJson('/lecturer/allocations/offerings?q=ALL1')
            ->assertForbidden();
    }
}
