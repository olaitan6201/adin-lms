<?php

namespace Tests\Feature;

use App\Jobs\SendStaffInvitation;
use App\Mail\StaffInvitation;
use App\Models\Department;
use App\Models\Invitation;
use App\Models\RoleGrant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class InvitationEmailTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_the_emailed_signed_link_accepts_the_invitation(): void
    {
        Queue::fake();
        Mail::fake();
        $department = Department::factory()->create();
        $this->academicUser();
        $this->post('/accounts', [
            'full_name' => 'Invited Head',
            'email' => 'invited.head@example.test',
            'role' => 'head_of_department',
            'reference' => $department->code,
        ])->assertSessionHasNoErrors();

        $invitation = Invitation::query()->where('email', 'invited.head@example.test')->sole();
        (new SendStaffInvitation($invitation->id))->handle();

        $emailedUrl = null;
        Mail::assertSent(StaffInvitation::class, function (StaffInvitation $mail) use (&$emailedUrl): bool {
            $body = $mail->render();
            preg_match('~https?://\S+~', $body, $match);
            $emailedUrl = $match[0] ?? null;
            $this->assertStringContainsString('&signature=', $body);
            $this->assertStringNotContainsString('&amp;', $body);

            return true;
        });
        $this->assertNotNull($emailedUrl);

        $this->app->make('auth')->guard()->logout();
        $this->get($emailedUrl)->assertOk();
        $this->post($emailedUrl, [
            'password' => 'a-long-password-12',
            'password_confirmation' => 'a-long-password-12',
        ])->assertRedirect(route('security.challenge'));

        $account = User::query()->where('email', 'invited.head@example.test')->sole();
        $this->assertAuthenticatedAs($account);
        $grant = RoleGrant::query()->where('user_id', $account->id)->sole();
        $this->assertSame('head_of_department', $grant->role->code->value);
        $this->assertSame('accepted', $invitation->fresh()->status->value);
    }
}
