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

        $this->get('/admin/people')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('access', null));

        $this->academicUser();
        $this->get("/admin/people?account=$target->id")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('access', null)
                ->where('permissions.revoke_sessions', false));
    }
}
