<?php

namespace Tests\Feature;

use App\Enums\MfaMethod;
use App\Models\Credential;
use App\Models\LoginEvent;
use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use Database\Seeders\AuthoritySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

final class AuthenticatorOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_abandoned_setup_resumes_its_key_and_expires_into_a_fresh_one(): void
    {
        $this->withoutVite();
        $this->freezeSecond();
        $user = User::factory()->create();
        $this->seed(AuthoritySeeder::class);
        app(ChangeRoleGrant::class)->apply($user->id, 'ict_admin', 'institution', false);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();

        $first = $this->setupSecret($user);
        $this->assertSame(1, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.issued')->count());
        $this->travel(5)->minutes();
        $this->assertSame($first, $this->setupSecret($user));
        $this->assertSame(1, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.issued')->count());

        $this->travel(11)->minutes();
        $oldCode = $this->code($first);
        $this->post('/security/challenge', ['code' => $oldCode])->assertSessionHasErrors('code');
        $this->get('/dashboard')->assertRedirect(route('security.challenge'));

        $second = $this->setupSecret($user);
        $this->assertNotSame($first, $second);
        $this->assertSame(1, Credential::where('user_id', $user->id)->where('kind', 'totp')->count());
        $this->assertSame(2, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.issued')->count());
        $this->assertStringContainsString(' ', $this->setupKey($user));
        $issuer = rawurlencode((string) config('app.name'));
        $this->assertSame(
            'otpauth://totp/'.$issuer.':'.rawurlencode($user->email).'?secret='.$second.'&issuer='.$issuer,
            $this->setupUri($user),
        );
        $qr = $this->setupQrDataUri($user);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $qr);
        $svg = base64_decode(substr($qr, strlen('data:image/svg+xml;base64,')), true);
        $this->assertIsString($svg);
        $this->assertStringStartsWith('<svg ', $svg);
        $this->assertStringContainsString('width="280"', $svg);

        $this->post('/security/challenge', ['code' => $this->code($second)])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.backup-codes'));
        $this->post('/security/backup-codes', ['acknowledged' => 1])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('insights.dashboard'));
        $this->assertNull(Credential::where('user_id', $user->id)->where('kind', 'totp')->sole()->expires_at);
        $this->assertSame(MfaMethod::Authenticator, $user->fresh()->mfa_method);
    }

    public function test_active_factor_challenge_exposes_no_setup_secret(): void
    {
        $this->withoutVite();
        $this->freezeSecond();
        $user = User::factory()->create();
        $this->seed(AuthoritySeeder::class);
        app(ChangeRoleGrant::class)->apply($user->id, 'ict_admin', 'institution', false);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $secret = $this->setupSecret($user);
        $this->post('/security/challenge', ['code' => $this->code($secret)])->assertRedirect(route('security.backup-codes'));
        $this->post('/security/backup-codes', ['acknowledged' => 1])->assertRedirect(route('insights.dashboard'));
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();

        $page = $this->get('/security/challenge')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->viewData('page');
        $this->assertSame('challenge', $page['props']['stage']);
        $this->assertSame('authenticator', $page['props']['method']);
        $this->assertNull($page['props']['setup']);
        $this->assertStringNotContainsString($secret, json_encode($page['props'], JSON_THROW_ON_ERROR));
        $this->assertSame([], DB::table('audit_logs')->where('action', 'like', '%mfa%')->get()->all());
    }

    private function setupSecret(User $user): string
    {
        $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        if ($page['props']['stage'] === 'choose') {
            $this->post('/security/challenge/method', ['method' => 'authenticator'])
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('security.challenge'));
            $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        }
        $this->assertSame('setup', $page['props']['stage']);

        return $page['props']['setup']['secret'];
    }

    private function setupKey(User $user): string
    {
        return $this->get('/security/challenge')->assertOk()->viewData('page')['props']['setup']['key'];
    }

    private function setupUri(User $user): string
    {
        return $this->get('/security/challenge')->assertOk()->viewData('page')['props']['setup']['uri'];
    }

    private function setupQrDataUri(User $user): string
    {
        return $this->get('/security/challenge')->assertOk()->viewData('page')['props']['setup']['qr_data_uri'];
    }

    private function code(string $secret): string
    {
        return app(Google2FA::class)->oathTotp($secret, intdiv(now()->timestamp, 30));
    }
}
