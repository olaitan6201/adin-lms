<?php

namespace Tests\Feature\Integrations;

use App\Models\AuthSession;
use App\Models\Lecturer;
use App\Models\Student;
use App\Models\User;
use App\Notifications\AccountResetLink;
use Database\Seeders\AuthoritySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

final class StudentCutoverTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesPortalLogin;

    public function test_outage_and_disabling_registration_or_mapping_never_restore_local_password_access(): void
    {
        $student = Student::factory()->create();
        $this->configurePortal($student);
        config(['student-sso.cutover_user_ids' => [$student->user_id]]);
        $this->infoStatus = 503;
        $this->get($this->callbackUrl())->assertServiceUnavailable();
        $this->post('/login', ['email' => $student->user->email, 'password' => 'password'])->assertSessionHasErrors('email');

        config(['student-sso.enabled' => false, 'student-sso.mappings' => []]);
        $this->post('/login', ['email' => $student->matric_number, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseCount('auth_sessions', 0);
        Http::assertSentCount(4);
    }

    public function test_legacy_session_is_revoked_before_a_protected_write_and_not_restored_by_rollback(): void
    {
        $user = Student::factory()->create()->user;
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirectToRoute('student.overview');
        config(['student-sso.cutover_user_ids' => [$user->id]]);
        $this->patchJson(route('profile.update'), ['full_name' => 'Not applied'])->assertUnauthorized();
        $this->assertSame($user->full_name, $user->fresh()->full_name);
        $this->assertNotNull(AuthSession::sole()->revoked_at);
        config(['student-sso.cutover_user_ids' => []]);
        $this->get(route('profile.edit'))->assertRedirectToRoute('login');
        $this->assertGuest();
    }

    public function test_recovery_is_neutral_and_pre_cutover_link_cannot_change_the_password(): void
    {
        Notification::fake();
        $user = Student::factory()->create()->user;
        $token = Password::createToken($user);
        config(['student-sso.cutover_user_ids' => [$user->id]]);
        $this->post(route('password.email'), ['email' => strtoupper($user->email)])
            ->assertRedirectToRoute('password.request')->assertSessionHas('link_requested', true);
        Notification::assertNothingSent();
        $this->post(route('password.update'), [
            'email' => $user->email, 'token' => $token,
            'password' => 'a new passphrase', 'password_confirmation' => 'a new passphrase',
        ])->assertSessionHasErrors('token');
        $this->assertSame($user->password_hash, $user->fresh()->password_hash);
        $this->assertSame($user->auth_version, $user->fresh()->auth_version);
    }

    public function test_covered_student_cannot_request_a_new_link_but_an_unselected_student_can(): void
    {
        Notification::fake();
        $covered = Student::factory()->create()->user;
        $other = Student::factory()->create()->user;
        config(['student-sso.cutover_user_ids' => [$covered->id]]);
        foreach ([$covered, $other] as $user) {
            $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('link_requested', true);
        }
        Notification::assertNothingSentTo($covered);
        Notification::assertSentTo($other, AccountResetLink::class);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $covered->email]);
        $this->post('/login', ['email' => $other->email, 'password' => 'password'])->assertRedirectToRoute('student.overview');
        $this->assertAuthenticatedAs($other);
    }

    public function test_staff_and_mixed_role_accounts_keep_recovery_and_local_mfa(): void
    {
        Notification::fake();
        $this->seed(AuthoritySeeder::class);
        $staff = User::factory()->create();
        $mixed = Student::factory()->create()->user;
        Lecturer::factory()->create(['user_id' => $mixed->id]);
        config(['student-sso.cutover_user_ids' => [$staff->id, $mixed->id]]);
        foreach ([$staff, $mixed] as $user) {
            $this->artisan('authority:grant', [
                'user' => $user->id, 'role' => 'institutional_admin', 'scope' => 'institution',
            ])->assertSuccessful();
            $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('link_requested', true);
            Notification::assertSentTo($user, AccountResetLink::class);
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
            $this->assertAuthenticatedAs($user);
            $this->get(route('admin.overview'))->assertRedirectToRoute('security.challenge');
            $this->post(route('logout'))->assertRedirectToRoute('home');
        }
    }

    public function test_invalid_cohort_configuration_does_not_silently_allow_passwords(): void
    {
        $user = Student::factory()->create()->user;
        $credentials = ['email' => $user->email, 'password' => 'password'];
        $this->post('/login', $credentials)->assertRedirectToRoute('student.overview');
        config(['student-sso.cutover_user_ids' => ['not-a-uuid']]);
        $this->post(route('logout'))->assertRedirectToRoute('home');
        $this->post('/login', $credentials)->assertServiceUnavailable();
        config(['student-sso.cutover_user_ids' => null]);
        $this->post('/login', $credentials)->assertServiceUnavailable();
        $this->assertGuest();
    }
}
