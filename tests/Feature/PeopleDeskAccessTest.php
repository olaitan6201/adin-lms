<?php

namespace Tests\Feature;

use App\Enums\RoleCode;
use App\Models\AuthSession;
use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class PeopleDeskAccessTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_details_drawer_payload_loads_for_one_account(): void
    {
        $this->academicUser('super_admin');
        $target = User::factory()->create(['email' => 'drawer@example.test']);
        app(ChangeRoleGrant::class)->apply($target->id, RoleCode::Registrar, 'institution', false);
        AuthSession::forceCreate([
            'user_id' => $target->id,
            'token_digest' => hash('sha256', 'drawer-one'),
            'last_seen' => now(),
            'expires_at' => now()->addHour(),
        ]);
        AuthSession::forceCreate([
            'user_id' => $target->id,
            'token_digest' => hash('sha256', 'drawer-two'),
            'last_seen' => now()->subMinutes(26),
            'expires_at' => now()->addMinutes(30),
        ]);
        $recent = AuthSession::where('token_digest', hash('sha256', 'drawer-one'))->firstOrFail();

        $this->get("/admin/people?account=$target->id")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('access.account.id', $target->id)
                ->where('access.account.full_name', $target->full_name)
                ->where('access.summary.id', $target->id)
                ->where('access.summary.full_name', $target->full_name)
                ->where('access.summary.email', $target->email)
                ->where('access.summary.unit', 'Institution-wide')
                ->where('access.summary.roles.0.code', 'registrar')
                ->where('access.editable', true)
                ->has('access.grants', 1)
                ->where('access.grants.0.role', 'registrar')
                ->where('access.grants.0.scope', 'Institution')
                ->where('access.grants_href', "/accounts/$target->id/access")
                ->has('access.reference_hrefs.faculty')
                ->has('access.sessions', 2)
                ->where('access.sessions.0.id', $recent->id)
                ->where('access.sessions.0.current', false)
                ->where('access.sessions.0.revoke_href', "/security/sessions/$recent->id")
                ->where('access.session_count', 2)
                ->where('permissions.revoke_sessions', true)
                ->where('idle_minutes', (int) config('session.lifetime'))
                ->missing('access.sessions.0.expires_at'));

        $this->get("/admin/people?q=not-on-page&account=$target->id")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('access.summary.id', $target->id)
                ->where('access.summary.roles.0.scope', 'institution'));

        $this->get('/admin/people')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('access', null));

        $this->academicUser();
        $this->get("/admin/people?account=$target->id")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('access', null)
                ->where('permissions.revoke_sessions', false));
    }

    public function test_setup_super_admins_and_the_viewer_have_no_drawer_payload(): void
    {
        $actor = $this->academicUser('super_admin');
        $setup = User::factory()->create(['email' => 'setup-holder@example.test']);
        app(ChangeRoleGrant::class)->apply($setup->id, RoleCode::SuperAdmin, 'institution', false);

        $this->get("/admin/people?account=$setup->id")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('access', null));
        $this->get("/admin/people?account=$actor->id")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('access', null));
    }

    public function test_off_page_deep_links_stay_closed_without_role_inspection(): void
    {
        $this->academicUser();
        $target = User::factory()->create(['email' => 'off-page@example.test']);
        app(ChangeRoleGrant::class)->apply($target->id, RoleCode::Registrar, 'institution', false);

        $this->get("/admin/people?q=absent&account=$target->id")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('access', null)
                ->where('permissions.inspect_roles', false)
                ->has('accounts', 0));

        $this->get('/admin/people?account=01aaaaaa-aaaa-7aaa-aaaa-aaaaaaaaaaaa')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('access', null));
    }

    public function test_the_drawer_role_options_exclude_the_setup_role(): void
    {
        $this->academicUser('super_admin');
        $target = User::factory()->create();

        $this->get("/admin/people?account=$target->id")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('access.roles', fn ($roles): bool => collect($roles)
                    ->pluck('code')
                    ->doesntContain('super_admin')));
    }
}
