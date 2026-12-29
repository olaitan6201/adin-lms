<?php

namespace Tests\Feature;

use App\Jobs\SendStaffInvitation;
use App\Models\Department;
use App\Models\Invitation;
use App\Models\RoleGrant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * The signed invitation acceptance link: only a pending, unexpired invitation
 * creates the account with the granted role, and the link is refused otherwise.
 */
final class InvitationAcceptanceTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_an_administrator_cannot_invite_an_existing_account_or_a_student(): void
    {
        $this->academicUser();
        $existing = User::factory()->create();
        $this->post('/accounts', ['full_name' => 'Again', 'email' => $existing->email, 'role' => 'registrar'])
            ->assertSessionHasErrors('email');
        $this->post('/accounts', ['full_name' => 'Learner', 'email' => 'learner@example.test', 'role' => 'student'])
            ->assertSessionHasErrors('role');
        $this->post('/accounts', ['full_name' => 'Root', 'email' => 'root@example.test', 'role' => 'super_admin'])
            ->assertSessionHasErrors('role');
    }

    public function test_a_live_invitation_blocks_a_second_invitation_for_the_same_email(): void
    {
        $this->academicUser();
        $data = ['full_name' => 'Twice', 'email' => 'twice@example.test', 'role' => 'registrar'];
        $this->post('/accounts', $data)->assertSessionHasNoErrors();
        $this->post('/accounts', $data)->assertSessionHasErrors('email');
    }

    public function test_a_scoped_role_requires_its_scope_reference(): void
    {
        $this->academicUser();
        $this->post('/accounts', [
            'full_name' => 'Unscoped Dean',
            'email' => 'unscoped.dean@example.test',
            'role' => 'dean',
        ])->assertSessionHasErrors('reference');
    }

    public function test_the_signed_link_shows_the_form_and_acceptance_grants_the_invited_role(): void
    {
        Queue::fake();
        $department = Department::factory()->create();
        $this->academicUser();
        $this->post('/accounts', [
            'full_name' => 'Scoped Head',
            'email' => 'scoped.head@example.test',
            'role' => 'head_of_department',
            'reference' => $department->code,
        ])->assertSessionHasNoErrors();
        $invitation = Invitation::query()->where('email', 'scoped.head@example.test')->sole();
        $this->assertSame("department:{$department->id}", $invitation->scope_key);
        Queue::assertPushed(SendStaffInvitation::class);
        // The recipient signs out first: the acceptance routes live behind the guest middleware.
        $this->app->make('auth')->guard()->logout();

        $link = URL::temporarySignedRoute('invitations.accept', $invitation->expires_at, ['invitation' => $invitation->id]);
        $this->get($link)->assertInertia(fn (Assert $page) => $page
            ->component('Auth/AcceptInvitation')
            ->where('invalid', false)
            ->where('email', 'scoped.head@example.test')
            ->where('role', 'Head of department'));

        $this->post($link, [
            'password' => 'a-long-password-12',
            'password_confirmation' => 'a-long-password-12',
        ])->assertRedirect(route('security.challenge'));

        $account = User::query()->where('email', 'scoped.head@example.test')->sole();
        $this->assertSame('Scoped Head', $account->full_name);
        $this->assertAuthenticatedAs($account);
        $this->get(route('security.challenge'))->assertOk();
        $grant = RoleGrant::query()->where('user_id', $account->id)->sole();
        $this->assertSame('head_of_department', $grant->role->code->value);
        $invitation->refresh();
        $this->assertSame('accepted', $invitation->status->value);
        $this->assertNotNull($invitation->accepted_at);
        $this->assertDatabaseHas('audit_logs', ['subject_key' => "users:{$account->id}", 'action' => 'role.granted']);
        $this->assertDatabaseHas('audit_logs', ['subject_key' => "invitations:{$invitation->id}", 'action' => 'account.invitation_accepted']);

        $this->app->make('auth')->guard()->logout();
        $this->post($link, ['password' => 'a-long-password-12', 'password_confirmation' => 'a-long-password-12'])
            ->assertSessionHasErrors('password');
    }

    public function test_acceptance_signs_in_a_non_mfa_role_and_routes_to_its_workspace(): void
    {
        Queue::fake();
        $this->academicUser();
        $this->post('/accounts', [
            'full_name' => 'Invited Guardian',
            'email' => 'guardian@example.test',
            'role' => 'guardian',
        ])->assertSessionHasNoErrors();
        $invitation = Invitation::query()->where('email', 'guardian@example.test')->sole();
        $this->app->make('auth')->guard()->logout();

        $link = URL::temporarySignedRoute('invitations.accept', $invitation->expires_at, ['invitation' => $invitation->id]);
        $this->get($link)->assertOk();
        $this->post($link, [
            'password' => 'a-long-password-12',
            'password_confirmation' => 'a-long-password-12',
        ])->assertRedirect(route('insights.dashboard'));

        $account = User::query()->where('email', 'guardian@example.test')->sole();
        $this->assertAuthenticatedAs($account);
        $this->assertSame('guardian', RoleGrant::query()->where('user_id', $account->id)->sole()->role->code->value);
        $this->assertSame('accepted', $invitation->fresh()->status->value);
    }

    public function test_an_expired_invitation_shows_the_invalid_page_and_refuses_acceptance(): void
    {
        $invitation = Invitation::factory()->expired()->create();
        $link = URL::temporarySignedRoute('invitations.accept', now()->addMinutes(5), ['invitation' => $invitation->id]);
        $this->get($link)->assertInertia(fn (Assert $page) => $page
            ->component('Auth/AcceptInvitation')
            ->where('invalid', true));
        $this->post($link, ['password' => 'a-long-password-12', 'password_confirmation' => 'a-long-password-12'])
            ->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => $invitation->email]);
    }

    public function test_a_missing_signature_is_refused(): void
    {
        $invitation = Invitation::factory()->create();
        $this->get("/invitations/{$invitation->id}/accept")->assertForbidden();
    }
}
