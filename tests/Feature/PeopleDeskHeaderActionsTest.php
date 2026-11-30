<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * The two header actions the people desk offers: the live session monitor and account
 * provisioning. The session link is handed out with the same institutional authority the
 * session screen aborts on, so the header can neither advertise nor omit a screen by accident.
 */
final class PeopleDeskHeaderActionsTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_the_session_monitor_link_tracks_the_authority_that_opens_it(): void
    {
        $this->academicUser();
        $this->get('/admin/people')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/People/Index')
            ->where('sessions_href', null)
            ->where('permissions.provision', true)
            ->where('provision_href', '/accounts'));
        $this->get('/security/sessions')->assertForbidden();

        $this->academicUser('super_admin');
        $this->get('/admin/people')->assertInertia(fn (Assert $page) => $page
            ->where('sessions_href', '/security/sessions')
            ->where('counts.accounts', 2));
        $this->get('/security/sessions')->assertOk();
    }

    public function test_the_add_person_action_provisions_an_account_without_an_upstream_identity(): void
    {
        $this->academicUser();

        $this->post('/accounts', [
            'full_name' => 'New Officer',
            'email' => 'new.officer@example.test',
        ])->assertSessionHasNoErrors();

        $account = User::query()->where('email', 'new.officer@example.test')->sole();
        $this->assertSame('New Officer', $account->full_name);
        $this->assertDatabaseMissing('students', ['user_id' => $account->id]);
        $this->get('/admin/people?q=new.officer@example.test')
            ->assertInertia(fn (Assert $page) => $page->where('accounts.0.full_name', 'New Officer'));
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
