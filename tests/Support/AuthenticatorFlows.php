<?php

namespace Tests\Support;

use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use Database\Seeders\AuthoritySeeder;
use PragmaRX\Google2FA\Google2FA;

trait AuthenticatorFlows
{
    private function privilegedUser(): User
    {
        $this->seed(AuthoritySeeder::class);
        $user = User::factory()->create();
        app(ChangeRoleGrant::class)->apply($user->id, 'ict_admin', 'institution', false);

        return $user;
    }

    private function signIn(User $user): void
    {
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    private function submitMethod(string $method): void
    {
        $this->post('/security/challenge/method', ['method' => $method])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.challenge'));
    }

    private function setupSecret(): string
    {
        $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        if ($page['props']['stage'] === 'choose') {
            $this->submitMethod('authenticator');
            $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        }
        $this->assertSame('setup', $page['props']['stage']);

        return $page['props']['setup']['secret'];
    }

    private function code(string $secret): string
    {
        return app(Google2FA::class)->oathTotp($secret, intdiv(now()->timestamp, 30));
    }

    /** @return list<string> */
    private function confirmAndAcknowledge(string $secret): array
    {
        $this->post('/security/challenge', ['code' => $this->code($secret)])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.backup-codes'));
        $page = $this->get('/security/backup-codes')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->viewData('page');
        $this->assertSame('Security/BackupCodes', $page['component']);
        $codes = $page['props']['codes'];
        $this->post('/security/backup-codes', ['acknowledged' => 1])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('insights.dashboard'));

        return $codes;
    }
}
