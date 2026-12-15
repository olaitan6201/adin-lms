<?php

namespace Tests\Feature\Admin;

use App\Enums\OfferingAuditAction;
use App\Models\AuditLog;
use App\Models\Offering;
use App\Models\User;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AcademicAccess;
use Tests\Support\StoredJson;
use Tests\TestCase;

/**
 * The publication decision on the delivery desk: the register only offers the transition the lifecycle
 * admits from a row's state, the write re-runs those rules under a row lock, and each outcome is
 * attributed to the officer who made it.
 */
final class DeliveryPublicationTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    private Offering $published;

    private Offering $draft;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
        $this->published = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
        $this->draft = Offering::whereExternalOfferingId('DEMO-CSC101-2026-2')->firstOrFail();
    }

    /** A row cannot offer a transition the server would refuse, so the desk carries one link per state. */
    public function test_the_register_links_only_the_transition_the_lifecycle_admits(): void
    {
        $this->academicUser();

        $this->get('/admin/delivery')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('offerings.0.external', 'DEMO-CSC101-2026-1')
            ->where('offerings.0.publish', null)
            ->where('offerings.0.unpublish', "/admin/delivery/{$this->published->id}/unpublish")
            ->where('offerings.1.external', 'DEMO-CSC101-2026-2')
            ->where('offerings.1.publish', "/admin/delivery/{$this->draft->id}/publish")
            ->where('offerings.1.unpublish', null));
    }

    public function test_publishing_and_unpublishing_stop_at_the_permission(): void
    {
        $this->academicUser('ict_admin');

        $this->post("/admin/delivery/{$this->draft->id}/publish")->assertForbidden();
        $this->post("/admin/delivery/{$this->published->id}/unpublish")->assertForbidden();
        $this->assertSame('draft', $this->draft->fresh()->status->value);
        $this->assertSame('published', $this->published->fresh()->status->value);
    }

    /** An offering nobody has been assigned to cannot be released, however complete its register looks. */
    public function test_an_incomplete_offering_cannot_be_published(): void
    {
        $this->academicUser();
        $unstaffed = Offering::factory()->create([
            'curriculum_course_id' => $this->draft->curriculum_course_id,
            'semester_id' => $this->draft->semester_id,
        ]);

        $this->post("/admin/delivery/{$unstaffed->id}/publish")
            ->assertSessionHasErrors(['status' => 'Complete academic details and assign a lecturer before publishing.']);
        $this->assertSame('draft', $unstaffed->fresh()->status->value);
        $this->assertSame(0, AuditLog::where('action', OfferingAuditAction::OfferingPublished->value)->count());
    }

    public function test_a_withdrawn_offering_returns_to_the_students_it_was_published_to(): void
    {
        $user = $this->academicUser();

        $this->post("/admin/delivery/{$this->published->id}/unpublish")
            ->assertRedirect('/admin/delivery')
            ->assertSessionHas('delivery_receipt', 'DEMO-CSC101-2026-1 is unpublished. Enrolments, submissions and results are kept.');
        $this->assertSame('unpublished', $this->published->fresh()->status->value);

        $this->post("/admin/delivery/{$this->published->id}/publish")
            ->assertRedirect('/admin/delivery')
            ->assertSessionHas('delivery_receipt', 'DEMO-CSC101-2026-1 is published. Enrolled students can reach it now.');
        $this->assertSame('published', $this->published->fresh()->status->value);
        $this->assertSame($user->id, $this->published->fresh()->approved_by);

        $this->assertSame(
            StoredJson::ordered(['from' => 'unpublished', 'to' => 'published']),
            StoredJson::ordered($this->audit(OfferingAuditAction::OfferingPublished, $user)->details),
        );
        $this->assertSame(
            StoredJson::ordered(['from' => 'published', 'to' => 'unpublished']),
            StoredJson::ordered($this->audit(OfferingAuditAction::OfferingUnpublished, $user)->details),
        );
    }

    /** A state that already holds the decision refuses the repeat, which keeps the ledger honest. */
    public function test_an_offering_cannot_be_published_twice(): void
    {
        $user = $this->academicUser();

        $this->post("/admin/delivery/{$this->published->id}/publish")->assertSessionHasErrors('status');
        $this->assertSame('published', $this->published->fresh()->status->value);
        $this->assertSame(0, AuditLog::where('action', OfferingAuditAction::OfferingPublished->value)
            ->where('actor_id', $user->id)
            ->count());
    }

    private function audit(OfferingAuditAction $action, User $actor): AuditLog
    {
        return AuditLog::where('action', $action->value)
            ->where('actor_id', $actor->id)
            ->where('subject_key', 'offerings:'.$this->published->id)
            ->latest('occurred_at')
            ->firstOrFail();
    }
}
