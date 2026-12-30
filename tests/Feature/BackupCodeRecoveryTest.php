<?php

namespace Tests\Feature;

use App\Enums\MfaMethod;
use App\Models\AuditLog;
use App\Models\Credential;
use App\Models\LoginEvent;
use App\Models\User;
use App\Services\Security\BackupCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AuthenticatorFlows;
use Tests\TestCase;

final class BackupCodeRecoveryTest extends TestCase
{
    use AuthenticatorFlows, RefreshDatabase;

    public function test_backup_code_use_forces_re_enrollment_and_rotates_codes(): void
    {
        $this->freezeSecond();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $oldSecret = $this->setupSecret();
        $codes = $this->confirmAndAcknowledge($oldSecret);
        $this->post('/logout');
        $this->signIn($user);
        $this->get('/dashboard')->assertRedirect(route('security.challenge'));

        $this->post('/security/challenge/backup-code', ['backup_code' => 'AAAA-BBBB-CCCC'])
            ->assertSessionHasErrors('backup_code');
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.backup_failed']);
        $this->assertSame(10, app(BackupCodes::class)->remaining($user));

        $this->post('/security/challenge/backup-code', ['backup_code' => '  '.strtolower($codes[0]).'  '])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.challenge'));
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.backup_used']);
        $this->assertSame(0, Credential::where('user_id', $user->id)->whereIn('kind', ['totp', 'backup_code'])->count());
        $this->assertSame(MfaMethod::Authenticator, $user->fresh()->mfa_method);

        $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        $this->assertSame('setup', $page['props']['stage']);
        $this->assertSame('authenticator', $page['props']['method']);
        $this->assertNotSame($oldSecret, $page['props']['setup']['secret']);
        $this->assertSame(MfaMethod::Authenticator->recoveryNotice(), $page['props']['notice']);
        $this->post('/security/challenge/method', ['method' => 'email'])->assertForbidden();
        $this->assertSame(MfaMethod::Authenticator, $user->fresh()->mfa_method);
        $newSecret = $page['props']['setup']['secret'];
        $this->get('/dashboard')->assertRedirect(route('security.challenge'));
        $this->post('/security/challenge/backup-code', ['backup_code' => $codes[1]])
            ->assertSessionHasErrors('backup_code');
        $this->post('/security/challenge', ['code' => $this->code($newSecret)])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.backup-codes'));
        $newCodes = $this->get('/security/backup-codes')->assertOk()->viewData('page')['props']['codes'];
        $this->assertCount(10, $newCodes);
        $this->assertSame([], array_intersect($codes, $newCodes));
        $this->post('/security/backup-codes', ['acknowledged' => 1])->assertRedirect(route('insights.dashboard'));
        $this->post('/logout');
        $this->travel(60)->seconds();
        $this->signIn($user);
        $this->post('/security/challenge', ['code' => $this->code($oldSecret)])->assertSessionHasErrors('code');
        $this->post('/security/challenge', ['code' => $this->code($newSecret)])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('insights.dashboard'));

        $events = LoginEvent::where('user_id', $user->id)->get()->map(fn (LoginEvent $event): string => $event->outcome->value)->all();
        $this->assertContains('mfa.backup_issued', $events);
        $this->assertContains('mfa.backup_acknowledged', $events);
        $this->assertContains('mfa.backup_used', $events);
        $this->assertContains('mfa.backup_failed', $events);
        $this->assertStringNotContainsString($codes[0], LoginEvent::all()->toJson());
        $this->assertStringNotContainsString($newCodes[0], AuditLog::all()->toJson());
        foreach (Credential::where('user_id', $user->id)->where('kind', 'backup_code')->get() as $row) {
            $this->assertStringNotContainsString($row->protected_value, json_encode($newCodes, JSON_THROW_ON_ERROR));
        }
    }

    public function test_backup_code_consumption_is_single_use_and_removes_every_code(): void
    {
        $user = User::factory()->create();
        $backups = app(BackupCodes::class);
        $codes = $backups->replaceActive($user);

        $this->assertTrue($backups->recover($user, $codes[0]));
        $this->assertFalse($backups->recover($user, $codes[0]));
        $this->assertFalse($backups->recover($user, $codes[1]));
        $this->assertSame(0, $backups->remaining($user));
        $this->assertSame(0, Credential::where('user_id', $user->id)->count());
        $this->assertSame(1, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.backup_used')->count());
        $this->assertSame(2, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.backup_failed')->count());
    }
}
