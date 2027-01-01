<?php

namespace Tests\Feature\Integrations;

use App\Models\AuthSession;
use App\Models\Lecturer;
use App\Models\Student;
use App\Services\Integrations\PortalSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PortalAccessTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesPortalLogin;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->student = Student::factory()->create();
        $this->configurePortal($this->student);
        $this->get($this->callbackUrl())->assertRedirectToRoute('student.overview');
    }

    public function test_denied_session_cannot_write_and_does_not_revive_on_reinstatement(): void
    {
        $this->infoStatus = 403;
        $original = $this->student->user->full_name;
        $this->patchJson(route('profile.update'), ['full_name' => 'Not applied'])->assertUnauthorized();
        $this->assertGuest();
        $this->assertSame($original, $this->student->user->fresh()->full_name);
        $this->assertNotNull(AuthSession::sole()->revoked_at);
        $this->assertDatabaseHas('login_events', ['outcome' => 'oidc.revoked']);
        $this->infoStatus = 200;
        $this->get(route('profile.edit'))->assertRedirectToRoute('login');
        Http::assertSentCount(5);
    }

    public function test_unavailable_dependency_blocks_without_renewal_then_allows_retry(): void
    {
        $expires = AuthSession::sole()->expires_at;
        $this->travel(1)->minute();
        $this->infoStatus = 503;
        $this->get(route('profile.edit'))->assertServiceUnavailable();
        $this->assertTrue($expires->eq(AuthSession::sole()->expires_at));
        $this->assertAuthenticated();

        $this->infoStatus = 200;
        $this->get(route('profile.edit'))->assertOk()->assertDontSee('synthetic-bearer');
        $this->assertTrue($expires->eq(AuthSession::sole()->expires_at));
        Http::assertSentCount(6);
    }

    public function test_local_logout_does_not_depend_on_provider_availability(): void
    {
        $this->infoStatus = 503;
        $this->post(route('logout'))->assertRedirectToRoute('home')->assertSessionMissing(PortalSession::KEY);
        $this->assertGuest();
        $this->assertNotNull(AuthSession::sole()->revoked_at);
        Http::assertSentCount(4);
    }

    public function test_subject_change_ends_session(): void
    {
        $this->infoSubject = 'different-student';
        $this->get(route('student.downloads'))->assertRedirectToRoute('login');
        $this->assertGuest();
    }

    public function test_mixed_role_change_requires_a_fresh_local_sign_in(): void
    {
        Lecturer::factory()->create(['user_id' => $this->student->user_id]);
        $this->get(route('profile.edit'))->assertRedirectToRoute('login');
        $this->assertGuest();
    }

    public function test_missing_encrypted_evidence_cannot_downgrade_to_a_password_session(): void
    {
        session()->forget(PortalSession::KEY);
        $this->get(route('profile.edit'))->assertRedirectToRoute('login');
        Http::assertSentCount(4);
        $this->assertGuest();
    }

    public function test_expired_token_cannot_be_reused_or_extended_by_local_activity(): void
    {
        $this->travel(16)->minutes();
        $this->get(route('profile.edit'))->assertRedirectToRoute('login');
        Http::assertSentCount(4);
        $this->assertGuest();
    }

    public function test_reenabling_registration_does_not_revive_a_session_revoked_during_rollback(): void
    {
        $session = AuthSession::sole();
        config(['student-sso.enabled' => false]);
        $this->get(route('profile.edit'))->assertRedirectToRoute('login')->assertSessionMissing(PortalSession::KEY);
        $this->assertGuest();
        $this->assertNotNull($session->fresh()->revoked_at);

        config(['student-sso.enabled' => true]);
        $this->get(route('profile.edit'))->assertRedirectToRoute('login');
        $this->assertGuest();
        $this->assertDatabaseMissing('auth_sessions', ['user_id' => $this->student->user_id, 'revoked_at' => null]);
        Http::assertSentCount(4);
    }

    public function test_locally_revoked_session_never_calls_the_provider_again(): void
    {
        AuthSession::sole()->forceFill(['revoked_at' => now()])->save();
        $this->get(route('profile.edit'))->assertRedirectToRoute('login');
        Http::assertSentCount(4);
        $this->assertGuest();
    }
}
