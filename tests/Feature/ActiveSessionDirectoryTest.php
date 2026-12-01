<?php

namespace Tests\Feature;

use App\Models\AuthSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

class ActiveSessionDirectoryTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    /**
     * The standalone session monitor page is gone; the register renders on the profile for
     * operations staff and revocation stays a server-gated DELETE.
     */
    public function test_only_operations_can_see_and_revoke_individual_active_sessions(): void
    {
        $user = User::factory()->create();
        $make = fn () => AuthSession::forceCreate(['user_id' => $user->id, 'token_digest' => hash('sha256', random_bytes(32)),
            'last_seen' => now(), 'expires_at' => now()->addHour()]);
        $first = $make();
        $second = $make();
        $expired = $make();
        $expired->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->get('/security/sessions')->assertNotFound();
        $this->academicUser();
        $this->get('/profile')->assertInertia(fn (AssertableInertia $p) => $p->where('activeSessions', null));
        $this->delete("/security/sessions/$first->id")->assertForbidden();

        $operator = $this->academicUser('ict_admin');
        $this->get('/profile')->assertInertia(fn (AssertableInertia $p) => $p
            ->has('activeSessions.sessions', 2)
            ->missing('activeSessions.sessions.0.token_digest'));
        $this->delete("/security/sessions/$first->id", [], ['referer' => '/profile'])->assertRedirect('/profile');
        $this->get('/profile')->assertInertia(fn (AssertableInertia $p) => $p
            ->has('activeSessions.sessions', 1)
            ->where('activeSessions.sessions.0.id', $second->id));
        $this->assertNotNull($first->fresh()->revoked_at);
        $this->assertDatabaseHas('audit_logs', ['subject_key' => "auth_sessions:$first->id", 'actor_id' => $operator->id]);
    }
}
