<?php

namespace Tests\Feature;

use App\Models\Credential;
use App\Models\LoginEvent;
use App\Services\Security\TotpEnrollment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\AuthenticatorFlows;
use Tests\TestCase;

final class BackupCodeOnboardingTest extends TestCase
{
    use AuthenticatorFlows, RefreshDatabase;

    public function test_confirmation_issues_hashed_codes_and_acknowledgment_unlocks_the_workspace(): void
    {
        $this->freezeSecond();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $secret = $this->setupSecret();
        $this->post('/security/challenge', ['code' => $this->code($secret)])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.backup-codes'));

        $this->assertSame(10, Credential::where('user_id', $user->id)->where('kind', 'backup_code')->count());
        $this->assertSame(10, Credential::where('user_id', $user->id)->where('kind', 'backup_code')->whereNotNull('expires_at')->count());
        $this->get('/dashboard')->assertRedirect(route('security.challenge'));
        $page = $this->get('/security/backup-codes')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->viewData('page');
        $codes = $page['props']['codes'];
        $this->assertSame('Security/BackupCodes', $page['component']);
        $this->assertCount(10, $codes);
        $this->assertSame($user->email, $page['props']['account']);

        $rows = Credential::where('user_id', $user->id)->where('kind', 'backup_code')->get();
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/\A[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}\z/', $code);
            $this->assertDatabaseMissing('credentials', ['protected_value' => $code]);
            $this->assertDatabaseMissing('credentials', ['lookup_digest' => $code]);
        }
        foreach ($rows as $row) {
            $this->assertStringNotContainsString($row->protected_value, json_encode($codes, JSON_THROW_ON_ERROR));
        }

        $this->post('/security/backup-codes', [])->assertSessionHasErrors('acknowledged');
        $this->get('/dashboard')->assertRedirect(route('security.challenge'));
        $this->post('/security/backup-codes', ['acknowledged' => 1])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('insights.dashboard'));
        $this->get('/dashboard')->assertOk();
        $this->get('/security/backup-codes')->assertRedirect(route('insights.dashboard'));
        $this->get('/security/challenge')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Security/Challenge')
            ->where('stage', 'challenge')
            ->where('setup', null));

        $events = LoginEvent::where('user_id', $user->id)->get()->map(fn (LoginEvent $event): string => $event->outcome->value)->all();
        $this->assertContains('mfa.backup_issued', $events);
        $this->assertContains('mfa.backup_acknowledged', $events);
        $this->assertStringNotContainsString($codes[0], LoginEvent::all()->toJson());
    }

    public function test_expired_backup_display_requires_reverification_and_rotates_codes(): void
    {
        $this->freezeSecond();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $secret = $this->setupSecret();
        $this->post('/security/challenge', ['code' => $this->code($secret)])->assertRedirect(route('security.backup-codes'));
        $first = $this->get('/security/backup-codes')->assertOk()->viewData('page')['props']['codes'];

        $this->travel(16)->minutes();
        $this->get('/security/backup-codes')->assertRedirect(route('security.challenge'));
        $this->get('/dashboard')->assertRedirect(route('security.challenge'));
        $this->post('/security/challenge', ['code' => $this->code($secret)])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.backup-codes'));
        $page = $this->get('/security/backup-codes')->assertOk()->viewData('page');
        $second = $page['props']['codes'];
        $this->assertCount(10, $second);
        $this->assertNotSame($first, $second);
        $this->assertSame(10, Credential::where('user_id', $user->id)->where('kind', 'backup_code')->count());
        $this->post('/security/backup-codes', ['acknowledged' => 1])->assertRedirect(route('insights.dashboard'));
        $this->get('/dashboard')->assertOk();
    }

    public function test_active_factor_without_backup_codes_must_confirm_a_fresh_set(): void
    {
        $this->freezeSecond();
        $user = $this->privilegedUser();
        $secret = app(TotpEnrollment::class)->issue($user);
        $past = app(Google2FA::class)->oathTotp($secret, intdiv(now()->timestamp, 30) - 1);
        $this->assertTrue(app(TotpEnrollment::class)->verify($user, $past));
        $this->signIn($user);
        $this->post('/security/challenge', ['code' => $this->code($secret)])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.backup-codes'));
        $this->get('/dashboard')->assertRedirect(route('security.challenge'));
        $codes = $this->get('/security/backup-codes')->assertOk()->viewData('page')['props']['codes'];
        $this->assertCount(10, $codes);
        $this->post('/security/backup-codes', ['acknowledged' => 1])->assertRedirect(route('insights.dashboard'));
        $this->assertSame(10, Credential::where('user_id', $user->id)->where('kind', 'backup_code')->whereNull('expires_at')->count());
    }
}
