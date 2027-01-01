<?php

namespace Tests\Feature\Integrations;

use App\Models\Student;
use App\Services\Integrations\PortalSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

final class PortalSessionTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesPortalLogin;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->student = Student::factory()->create();
        $this->configurePortal($this->student);
    }

    public function test_existing_student_signs_in_with_an_independent_encrypted_session_and_safe_destination(): void
    {
        $this->get(route('login'))->assertInertia(fn (Page $page) => $page
            ->where('institutionSignIn', '/integrations/oidc/login'))->assertDontSee('fixture-only');
        $this->withSession(['url.intended' => 'http://localhost:8000/student/courses']);
        $url = $this->callbackUrl();
        $oldSession = session()->getId();

        $this->get($url)->assertRedirect(route('student.courses'))->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSessionHas('security.token')->assertSessionHas(PortalSession::KEY)
            ->assertSessionMissing('url.intended')->assertSessionMissing('integrations.browser');
        $this->assertNotSame($oldSession, session()->getId());
        $this->assertAuthenticatedAs($this->student->user);
        $this->assertStringNotContainsString('synthetic-bearer', serialize(session()->all()));
        $this->assertDatabaseHas('auth_sessions', ['user_id' => $this->student->user_id, 'revoked_at' => null]);
        $this->assertDatabaseHas('login_events', ['outcome' => 'auth.sso_redirect', 'user_id' => null]);
        $this->assertDatabaseHas('login_events', ['outcome' => 'oidc.accepted', 'user_id' => $this->student->user_id]);
        Http::assertSentCount(4);
    }

    public function test_external_destinations_are_discarded_and_claims_never_go_to_the_browser(): void
    {
        $this->withSession(['url.intended' => 'https://other.example.test/student/courses']);
        $this->get($this->callbackUrl())->assertRedirect(route('student.overview'))
            ->assertDontSee('synthetic-bearer')->assertDontSee(self::SUBJECT);
    }

    public function test_denied_eligibility_cannot_create_an_authenticated_session_or_replay(): void
    {
        $this->infoStatus = 403;
        $callback = $this->callbackUrl();
        $this->get($callback)->assertForbidden()->assertDontSee('fixture-code')->assertSessionMissing(PortalSession::KEY);
        $this->get($callback)->assertForbidden();
        Http::assertSentCount(4);
        $this->assertGuest();
        $this->assertDatabaseCount('auth_sessions', 0);
        $this->assertDatabaseHas('login_events', ['outcome' => 'oidc.denied']);
    }

    public function test_outage_at_callback_blocks_sign_in_without_local_fallback(): void
    {
        $this->infoStatus = 503;
        $this->get($this->callbackUrl())->assertServiceUnavailable()->assertSessionMissing(PortalSession::KEY);
        $this->assertGuest();
        $this->assertDatabaseCount('auth_sessions', 0);
        $this->assertDatabaseHas('login_events', ['outcome' => 'oidc.unavailable']);
    }

    public function test_registration_change_during_login_prevents_exchange(): void
    {
        $callback = $this->callbackUrl();
        config(['student-sso.client_id' => 'replacement']);
        $this->get($callback)->assertForbidden();
        Http::assertNothingSent();
        $this->assertGuest();
    }
}
