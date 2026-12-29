<?php

namespace Tests\Feature;

use App\Jobs\SendStaffInvitation;
use App\Mail\CommunityNoticeMail;
use App\Mail\StaffInvitation;
use App\Models\Department;
use App\Models\Invitation;
use App\Models\RoleGrant;
use App\Models\SystemConfiguration;
use App\Models\User;
use App\Services\Operations\InstitutionBranding;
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
            preg_match('~https?://[^\s"\'<>]+~', $body, $match);
            $emailedUrl = $match[0] ?? null;
            $this->assertStringContainsString('&signature=', $body);
            $this->assertStringNotContainsString('&amp;', $body);
            $this->assertStringContainsString('ACCOUNT INVITATION', $body);
            $this->assertStringContainsString('Set up your Head of department account', $body);
            $this->assertStringContainsString(e(config('branding.institution')), $body);
            $this->assertStringContainsString('Learning portal', $body);
            $this->assertStringContainsString('data:image/png;base64,', $body);
            $this->assertStringContainsString('Automated message; do not reply.', $body);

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

    public function test_shared_html_layout_renders_institution_branding_for_both_mailables(): void
    {
        config(['branding.palette' => 'navy', 'branding.portal' => 'Adin LMS']);
        $actor = User::factory()->create();
        SystemConfiguration::forceCreate([
            'key' => 'branding.identity',
            'value' => ['institution' => 'North & East College'],
            'updated_by' => $actor->id,
        ]);

        $identity = app(InstitutionBranding::class)->emailIdentity();
        $this->assertSame('North & East College', $identity['institution']);
        $this->assertSame('Adin LMS', $identity['portal']);
        $this->assertStringStartsWith("\x89PNG", $identity['logoBytes']);
        $this->assertSame('#19385B', $identity['palette']['primary']);
        $this->assertSame('#EFF3F8', $identity['palette']['tint']);

        $invitation = Invitation::factory()->create(['role' => 'registrar', 'full_name' => 'Ada Registrar']);
        $acceptUrl = 'http://localhost/invitations/abc?expires=1&signature=sig';
        $staff = (new StaffInvitation($invitation, $acceptUrl))->render();
        $this->assertStringContainsString('North &amp; East College', $staff);
        $this->assertStringContainsString('Learning portal', $staff);
        $this->assertStringContainsString('#19385B', $staff);
        $this->assertStringContainsString('data:image/png;base64,', $staff);
        $this->assertStringContainsString('href="'.$acceptUrl.'"', $staff);
        $this->assertStringContainsString('Your invitation to join Adin LMS is ready to accept.', $staff);

        $notice = (new CommunityNoticeMail)->render();
        $this->assertStringContainsString('North &amp; East College', $notice);
        $this->assertStringContainsString('LMS NOTIFICATION', $notice);
        $this->assertStringContainsString('You have a new notification', $notice);
        $this->assertStringContainsString('Open your inbox', $notice);
        $this->assertStringContainsString(route('community.inbox'), $notice);
        $this->assertStringContainsString('For your privacy, this email does not include the notice content.', $notice);
        $this->assertStringContainsString('#19385B', $notice);
        $this->assertStringContainsString('data:image/png;base64,', $notice);
        $this->assertStringContainsString('Automated message; do not reply.', $notice);
    }

    public function test_plain_text_mail_views_mirror_delivery_copy(): void
    {
        $this->assertSame(
            'You have a new notification. Sign in to the LMS to view your inbox.',
            trim(view('mail.text.community-notice')->render()),
        );
        $text = view('mail.text.staff-invitation', [
            'fullName' => 'Ada Registrar',
            'role' => 'Registrar',
            'acceptUrl' => 'http://localhost/invitations/abc?expires=1&signature=sig',
            'expires' => '1 January 2027',
        ])->render();
        $this->assertStringContainsString('http://localhost/invitations/abc?expires=1&signature=sig', $text);
        $this->assertStringContainsString('Registrar', $text);
        $this->assertStringNotContainsString('<', $text);
        $this->assertStringNotContainsString('&amp;', $text);
    }
}
