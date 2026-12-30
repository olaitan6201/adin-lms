<?php

namespace Tests\Feature;

use App\Models\Credential;
use App\Models\LoginEvent;
use App\Models\User;
use App\Services\Security\BackupCodes;
use App\Services\Security\TotpEnrollment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\AuthenticatorFlows;
use Tests\TestCase;

final class BackupCodeProfileTest extends TestCase
{
    use AuthenticatorFlows, RefreshDatabase;

    public function test_profile_shows_status_and_regeneration_is_shown_once(): void
    {
        $this->freezeSecond();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $oldCodes = $this->confirmAndAcknowledge($this->setupSecret());

        $page = $this->get('/profile')->assertOk()->viewData('page');
        $this->assertSame('Account/Profile', $page['component']);
        $this->assertTrue($page['props']['security']['authenticatorActive']);
        $this->assertSame('authenticator', $page['props']['security']['mfaMethod']);
        $this->assertTrue($page['props']['security']['mfaActive']);
        $this->assertSame(10, $page['props']['security']['backupCodesRemaining']);
        $this->assertTrue($page['props']['security']['canRegenerate']);
        $this->assertNull($page['props']['security']['newBackupCodes']);

        $this->post('/security/backup-codes/regenerate')
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));
        $page = $this->get('/profile')->assertOk()->viewData('page');
        $newCodes = $page['props']['security']['newBackupCodes'];
        $this->assertCount(10, $newCodes);
        $this->assertSame([], array_intersect($oldCodes, $newCodes));
        $this->assertSame(10, $page['props']['security']['backupCodesRemaining']);
        $this->assertSame(10, Credential::where('user_id', $user->id)->where('kind', 'backup_code')->whereNull('expires_at')->count());
        $again = $this->get('/profile')->assertOk()->viewData('page');
        $this->assertNull($again['props']['security']['newBackupCodes']);
        $this->assertSame([], LoginEvent::where('outcome', 'mfa.backup_regenerated')->where('user_id', $user->id)->get()
            ->filter(fn (LoginEvent $event): bool => str_contains($event->toJson(), $newCodes[0]))->all());

        $backups = app(BackupCodes::class);
        $this->assertFalse($backups->recover($user, $oldCodes[0]));
        $this->assertTrue($backups->recover($user, $newCodes[0]));
        $this->assertSame(0, $backups->remaining($user));
    }

    public function test_regeneration_requires_an_active_factor_and_verified_session(): void
    {
        $plain = User::factory()->create();
        $this->actingAs($plain)->post('/security/backup-codes/regenerate')->assertForbidden();

        $student = User::factory()->create();
        $totp = app(TotpEnrollment::class);
        $secret = $totp->issue($student);
        $past = app(Google2FA::class)->oathTotp($secret, intdiv(now()->timestamp, 30) - 1);
        $this->assertTrue($totp->verify($student, $past));
        app(BackupCodes::class)->replaceActive($student);
        $this->actingAs($student)->post('/security/backup-codes/regenerate')->assertForbidden();

        $this->app->make('auth')->guard()->logout();
        $user = $this->privilegedUser();
        $this->actingAs($user)->post('/security/backup-codes/regenerate')->assertRedirect(route('security.challenge'));
        $this->actingAs($user)->get('/profile')->assertRedirect(route('security.challenge'));
    }
}
