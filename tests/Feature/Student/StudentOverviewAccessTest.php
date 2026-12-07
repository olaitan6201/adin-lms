<?php

namespace Tests\Feature\Student;

use App\Models\User;
use App\Services\Identity\WorkspaceLanding;
use Tests\Feature\Insights\InsightCase;

/**
 * Who may open the learner desk, and where each role lands after a session starts.
 */
final class StudentOverviewAccessTest extends InsightCase
{
    public function test_the_desk_refuses_lecturers_staff_accounts_and_plain_platform_users(): void
    {
        foreach (['lecturer', 'officer'] as $login) {
            $this->loginAs($login);
            $this->get(route('student.overview'))->assertForbidden();
        }

        $plain = User::factory()->create();
        $this->actingAs($plain)->withSession(['security.mfa_user' => $plain->id]);
        $this->get(route('student.overview'))->assertForbidden();
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $this->get(route('student.overview'))->assertRedirect(route('login'));
    }

    public function test_a_learner_lands_on_the_desk_after_password_sign_in_and_can_open_it(): void
    {
        $this->post('/login', ['email' => 'ada@demo.example.test', 'password' => 'password'])
            ->assertRedirect(route('student.overview'));
        $headers = $this->get(route('student.overview'))->assertOk()->headers;

        $this->assertStringContainsString('private', (string) $headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $headers->get('Cache-Control'));
    }

    public function test_each_role_lands_on_its_own_workspace_and_only_learners_move(): void
    {
        $landing = app(WorkspaceLanding::class);
        $lecturer = User::where('email', 'lecturer@demo.example.test')->firstOrFail();
        $officer = User::where('email', 'officer@demo.example.test')->firstOrFail();
        $plain = User::factory()->create();

        $this->assertSame('student.overview', $landing->routeName($this->student()));
        $this->assertSame('lecturer.overview', $landing->routeName($lecturer));
        $this->assertSame('admin.overview', $landing->routeName($officer));
        $this->assertSame('insights.dashboard', $landing->routeName($plain));
        $this->assertSame('login', $landing->routeName(null));
    }

    private function student(): User
    {
        return User::where('email', 'tunde@demo.example.test')->firstOrFail();
    }
}
