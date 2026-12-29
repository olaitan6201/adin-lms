<?php

namespace Tests\Feature;

use App\Enums\InvitationStatus;
use App\Jobs\SendStaffInvitation;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class InvitationReissueTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_resending_pending_invitation_revokes_old_link_and_issues_fresh_one(): void
    {
        Queue::fake();
        $admin = $this->academicUser();
        $old = Invitation::factory()->create([
            'email' => 'reissue@example.test',
            'full_name' => 'Reissue Person',
            'role' => 'registrar',
            'scope_key' => 'institution',
            'invited_by' => $admin->id,
            'expires_at' => now()->addDay(),
        ]);

        $this->get('/admin/people?q=reissue@example.test')
            ->assertInertia(fn (Assert $page) => $page
                ->has('invitations', 1)
                ->where('invitations.0.id', $old->id)
                ->where('invitations.0.full_name', 'Reissue Person')
                ->where('invitations.0.status', 'pending')
                ->where('invitations.0.resend_href', route('accounts.invitations.resend', $old, false)));

        $this->post("/accounts/invitations/{$old->id}/resend")
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Invitation resent to reissue@example.test.')
            ->assertRedirect(route('accounts.index', ['q' => 'reissue@example.test']));

        $this->assertSame(InvitationStatus::Revoked, $old->fresh()->status);
        $new = Invitation::where('email', 'reissue@example.test')->where('status', InvitationStatus::Pending)->sole();
        $this->assertNotSame($old->id, $new->id);
        $this->assertSame('Reissue Person', $new->full_name);
        $this->assertSame('registrar', $new->role->value);
        $this->assertSame('institution', $new->scope_key);
        $this->assertSame($admin->id, $new->invited_by);
        $this->assertTrue($new->expires_at->isFuture());
        Queue::assertPushed(SendStaffInvitation::class, fn (SendStaffInvitation $job): bool => $job->invitationId === $new->id);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'subject_key' => "invitations:{$old->id}",
            'action' => 'account.invitation_revoked',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'subject_key' => "invitations:{$new->id}",
            'action' => 'account.invitation_reissued',
        ]);

        $this->app->make('auth')->guard()->logout();
        $oldLink = URL::temporarySignedRoute('invitations.accept', now()->addMinutes(5), ['invitation' => $old->id]);
        $this->get($oldLink)->assertInertia(fn (Assert $page) => $page
            ->component('Auth/AcceptInvitation')
            ->where('invalid', true));
        $newLink = URL::temporarySignedRoute('invitations.accept', $new->expires_at, ['invitation' => $new->id]);
        $this->get($newLink)->assertInertia(fn (Assert $page) => $page
            ->component('Auth/AcceptInvitation')
            ->where('invalid', false)
            ->where('email', 'reissue@example.test'));
    }

    public function test_expired_invitation_is_listed_and_resend_creates_pending_replacement(): void
    {
        Queue::fake();
        $admin = $this->academicUser();
        $expired = Invitation::factory()->expired()->create([
            'email' => 'expired.invite@example.test',
            'full_name' => 'Expired Invite',
            'invited_by' => $admin->id,
        ]);
        $accepted = Invitation::factory()->create(['email' => 'accepted.invite@example.test']);
        $accepted->forceFill(['status' => InvitationStatus::Accepted, 'accepted_at' => now()])->save();
        $revoked = Invitation::factory()->create(['email' => 'revoked.invite@example.test']);
        $revoked->forceFill(['status' => InvitationStatus::Revoked])->save();

        $this->get('/admin/people')
            ->assertInertia(fn (Assert $page) => $page
                ->has('invitations', 1)
                ->where('invitations.0.id', $expired->id)
                ->where('invitations.0.status', 'expired'));

        $oldExpiry = $expired->expires_at;
        $this->post("/accounts/invitations/{$expired->id}/resend")
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('accounts.index', ['q' => 'expired.invite@example.test']));

        $this->assertSame(InvitationStatus::Revoked, $expired->fresh()->status);
        $replacement = Invitation::where('email', 'expired.invite@example.test')
            ->where('status', InvitationStatus::Pending)
            ->sole();
        $this->assertTrue($replacement->expires_at->greaterThan($oldExpiry));
        Queue::assertPushed(SendStaffInvitation::class, fn (SendStaffInvitation $job): bool => $job->invitationId === $replacement->id);

        $this->get('/admin/people?q=expired.invite@example.test')
            ->assertInertia(fn (Assert $page) => $page
                ->has('invitations', 1)
                ->where('invitations.0.id', $replacement->id)
                ->where('invitations.0.status', 'pending'));
    }

    public function test_accepted_and_existing_accounts_cannot_be_reissued(): void
    {
        Queue::fake();
        $this->academicUser();
        $accepted = Invitation::factory()->create(['email' => 'claimed@example.test']);
        $accepted->forceFill(['status' => InvitationStatus::Accepted, 'accepted_at' => now()])->save();
        User::factory()->create(['email' => 'claimed@example.test']);
        $expired = Invitation::factory()->expired()->create(['email' => 'claimed@example.test']);

        $this->post("/accounts/invitations/{$accepted->id}/resend")
            ->assertSessionHasErrors(['invitation' => 'This invitation was already accepted. The recipient can sign in directly.']);
        $this->assertSame(InvitationStatus::Accepted, $accepted->fresh()->status);

        $this->post("/accounts/invitations/{$expired->id}/resend")
            ->assertSessionHasErrors(['invitation' => 'An account already uses this email. The recipient can sign in directly.']);
        $this->assertSame(InvitationStatus::Pending, $expired->fresh()->status);
        $this->assertSame(2, Invitation::count());
        Queue::assertNothingPushed();
    }

    public function test_only_account_managers_can_reissue_invitations(): void
    {
        Queue::fake();
        $this->academicUser('ict_admin');
        $invitation = Invitation::factory()->create();

        $this->post("/accounts/invitations/{$invitation->id}/resend")->assertForbidden();
        $this->assertSame(InvitationStatus::Pending, $invitation->fresh()->status);
        Queue::assertNothingPushed();
    }
}
