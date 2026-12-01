<?php

namespace Tests\Feature;

use App\Jobs\SendStaffInvitation;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * The people desk header action: staff invitations that complete by a signed
 * acceptance link. Session revocation lives on the profile register, not this desk.
 */
final class PeopleDeskHeaderActionsTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_the_people_desk_offers_no_session_monitor_action(): void
    {
        $this->academicUser();
        $this->get('/admin/people')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/People/Index')
            ->missing('sessions_href')
            ->where('permissions.provision', true)
            ->where('invite_href', '/accounts')
            ->where('reference_hrefs.faculty', '/accounts/references/faculty'));
        $this->get('/security/sessions')->assertNotFound();

        $this->academicUser('super_admin');
        $this->get('/admin/people')->assertInertia(fn (Assert $page) => $page
            ->missing('sessions_href')
            ->where('counts.accounts', 2));
        $this->get('/security/sessions')->assertNotFound();
    }

    public function test_the_invite_user_action_sends_an_invitation_without_creating_an_account(): void
    {
        Queue::fake();
        $this->academicUser();

        $this->post('/accounts', [
            'full_name' => 'New Officer',
            'email' => 'new.officer@example.test',
            'role' => 'registrar',
        ])->assertSessionHasNoErrors();

        $invitation = Invitation::query()->where('email', 'new.officer@example.test')->sole();
        $this->assertSame('pending', $invitation->status->value);
        $this->assertSame('registrar', $invitation->role->value);
        $this->assertDatabaseMissing('users', ['email' => 'new.officer@example.test']);
        Queue::assertPushed(SendStaffInvitation::class);
        $this->get('/admin/people?q=new.officer@example.test')
            ->assertInertia(fn (Assert $page) => $page->has('accounts', 0));
    }

    public function test_the_tab_counts_and_role_register_come_from_the_stores_they_count(): void
    {
        $this->academicUser();
        User::factory()->count(3)->create();

        $this->get('/admin/people')->assertInertia(fn (Assert $page) => $page
            ->where('counts.accounts', 4)
            ->where('counts.students', 0)
            ->where('counts.roles', 11)
            ->has('role_register', 11)
            ->where('role_register.1.code', 'institutional_admin')
            ->where('role_register.1.users', 1));
    }
}
